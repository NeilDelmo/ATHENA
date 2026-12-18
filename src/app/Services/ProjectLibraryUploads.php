<?php

namespace App\Services;

use App\Models\ProjectDocument;
use App\Models\TopicProposal;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Normalizer;
use ZipArchive;

class ProjectLibraryUploads
{
    public const MAX_ENTRIES = 5000;

    public const MAX_FILE_BYTES = 25 * 1024 * 1024;

    private const MAX_DEPTH = 12;

    private const MAX_TOTAL_BYTES = 2 * 1024 * 1024 * 1024;

    /** @param array{folder_id?: int|null, folders: list<string>, files: list<array{path: string, size: int}>} $input
     * @return array{state: string, received: list<int>} */
    public function begin(TopicProposal $topic, User $user, string $key, array $input): array
    {
        $manifest = $this->manifest($input['folders'], $input['files']);
        $folderId = isset($input['folder_id']) ? (int) $input['folder_id'] : null;
        $serialized = json_encode($manifest, JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $folderId.'|'.$serialized);

        return DB::transaction(function () use ($topic, $user, $key, $folderId, $manifest, $serialized, $hash): array {
            $this->lockTopic($topic, $user);
            $existing = $this->uploads($topic, $key)->lockForUpdate()->first();
            if ($existing) {
                abort_unless((int) $existing->user_id === $user->id, 404);
                abort_unless(hash_equals($existing->manifest_hash, $hash), 409, 'This upload belongs to a different selection or destination.');
                if ($existing->state === 'completed') {
                    return ['state' => 'completed', 'received' => []];
                }
                $this->ensurePending($existing);
                $received = $this->decode($existing->received);
                $received = array_filter($received, fn (array $file, int $slot): bool => $this->storedMatches($this->path($existing, $slot, $file['extension']), $file), ARRAY_FILTER_USE_BOTH);

                return ['state' => 'pending', 'received' => array_keys($received)];
            }

            $this->checkDestination($topic, $folderId, $manifest);
            DB::table('project_library_uploads')->insert([
                'topic_id' => $topic->id, 'user_id' => $user->id, 'upload_key' => $key, 'folder_id' => $folderId,
                'manifest_hash' => $hash, 'manifest' => $serialized, 'received' => '[]',
                'state' => 'pending', 'expires_at' => now()->addDay(),
            ]);

            return ['state' => 'pending', 'received' => []];
        });
    }

    /** @param array<int, UploadedFile> $files */
    public function stage(TopicProposal $topic, User $user, string $key, array $files): void
    {
        abort_if(array_sum(array_map(fn (UploadedFile $file): int => $file->getSize(), $files)) > 32 * 1024 * 1024, 413, 'This transfer is too large.');

        DB::transaction(function () use ($topic, $user, $key, $files): void {
            $upload = $this->lockUpload($topic, $user, $key);
            if ($upload->state === 'completed') {
                return;
            }
            $this->ensurePending($upload);
            $expected = $this->decode($upload->manifest)['files'];
            $received = $this->decode($upload->received);
            $batch = [];
            foreach ($files as $slot => $file) {
                $entry = $expected[$slot] ?? null;
                if (! $entry || $entry['size'] !== $file->getSize()) {
                    $this->invalid('A selected file changed before transfer. Select it again.');
                }
                $extension = strtolower(pathinfo($entry['path'], PATHINFO_EXTENSION));
                $this->validateDocument($file, $extension, $entry['path']);
                $checksum = hash_file('sha256', $file->getPathname());
                abort_unless($checksum !== false, 503, 'The selected file could not be read.');

                $batch[$slot] = ['size' => $entry['size'], 'extension' => $extension, 'checksum' => $checksum];
                abort_if(isset($received[$slot]) && ! hash_equals($received[$slot]['checksum'], $checksum), 409, 'A different file was already transferred for this name.');
            }

            $disk = Storage::disk('local');
            foreach ($batch as $slot => $metadata) {
                $path = $this->path($upload, $slot, $metadata['extension']);
                if (! isset($received[$slot]) || ! $this->storedMatches($path, $metadata)) {
                    abort_unless($disk->putFileAs(dirname($path), $files[$slot], basename($path)) !== false
                        && $disk->size($path) === $metadata['size'], 503, 'File storage is unavailable. Try the upload again.');
                }
                $received[$slot] = $metadata;
            }

            $this->uploads($topic, $key)->update([
                'received' => json_encode($received, JSON_THROW_ON_ERROR), 'expires_at' => now()->addDay(),
            ]);
        });
    }

    public function complete(TopicProposal $topic, User $user, string $key): void
    {
        DB::transaction(function () use ($topic, $user, $key): void {
            $this->lockTopic($topic, $user);
            $upload = $this->lockUpload($topic, $user, $key);
            if ($upload->state === 'completed') {
                return;
            }
            $this->ensurePending($upload);
            $manifest = $this->decode($upload->manifest);
            $received = $this->decode($upload->received);
            $folderId = $upload->folder_id !== null ? (int) $upload->folder_id : null;
            $this->checkDestination($topic, $folderId, $manifest);

            foreach ($manifest['files'] as $slot => $entry) {
                $file = $received[$slot] ?? null;
                abort_unless($file && $this->storedMatches($this->path($upload, $slot, $file['extension']), $file), 409,
                    'A file is missing or incomplete in storage. Retry the transfer.');
            }

            $folderIds = ['' => $folderId];
            foreach ($manifest['folders'] as $path) {
                $folderIds[$path] = DB::table('project_document_folders')->insertGetId([
                    'topic_id' => $topic->id, 'parent_id' => $folderIds[$this->parent($path)],
                    'name' => $this->leaf($path), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            foreach (array_chunk($manifest['files'], 200, true) as $batch) {
                $records = [];
                foreach ($batch as $slot => $entry) {
                    $file = $received[$slot];
                    $name = $this->leaf($entry['path']);
                    $records[] = [
                        'topic_id' => $topic->id, 'uploaded_by' => $user->id, 'category' => ProjectDocument::CATEGORY_SUPPORTING_FILES,
                        'folder_id' => $folderIds[$this->parent($entry['path'])], 'title' => pathinfo($name, PATHINFO_FILENAME),
                        'original_filename' => $name, 'file_path' => $this->path($upload, $slot, $file['extension']),
                        'mime_type' => $file['extension'] === 'pdf' ? 'application/pdf' : ProjectDocument::MIME_DOCX,
                        'file_size' => $file['size'], 'checksum' => $file['checksum'], 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
                DB::table('project_documents')->insert($records);
            }

            $this->uploads($topic, $key)->update(['state' => 'completed', 'manifest' => null, 'received' => null, 'expires_at' => null]);
        });
    }

    public function cancel(TopicProposal $topic, User $user, string $key): void
    {
        DB::transaction(function () use ($topic, $user, $key): void {
            $upload = $this->lockUpload($topic, $user, $key);
            if ($upload->state === 'completed') {
                return;
            }

            $cleaned = Storage::disk('local')->deleteDirectory($this->directory($upload));
            $this->uploads($topic, $key)->update([
                'state' => 'cancelled', 'manifest' => null, 'received' => null,
                'expires_at' => $cleaned ? now()->addDay() : now(),
            ]);
        });
    }

    public function prune(): void
    {
        DB::table('project_library_uploads')->where('expires_at', '<=', now())->chunkById(100, function ($uploads): void {
            foreach ($uploads as $candidate) {
                DB::transaction(function () use ($candidate): void {
                    $row = DB::table('project_library_uploads')->where('id', $candidate->id)->where('expires_at', '<=', now());
                    $upload = $row->lockForUpdate()->first();
                    if ($upload && $upload->state !== 'completed' && Storage::disk('local')->deleteDirectory($this->directory($upload))) {
                        $row->delete();
                    }
                });
            }
        });
    }

    /** @param list<string> $folders
     * @param list<array{path: string, size: int}> $files
     * @return array{folders: list<string>, files: list<array{path: string, size: int}>} */
    private function manifest(array $folders, array $files): array
    {
        $directories = [];
        $explicit = [];
        $fileKeys = [];
        $size = 0;
        foreach ($folders as $folder) {
            $key = $this->pathKey($folder);
            if (isset($explicit[$key])) {
                $this->invalid('Two folders in the selection have the same name and parent.');
            }
            $explicit[$key] = true;
            $this->addDirectory($directories, $folder);
        }

        foreach ($files as &$file) {
            $key = $this->pathKey($file['path']);
            if (isset($fileKeys[$key])) {
                $this->invalid('Two documents in the selection have the same name and folder.');
            }
            if (! in_array(strtolower(pathinfo($file['path'], PATHINFO_EXTENSION)), ['pdf', 'docx'], true)) {
                $this->invalid($file['path'].' is not a PDF or DOCX document.');
            }
            $file['size'] = (int) $file['size'];
            $size += $file['size'];
            $fileKeys[$key] = true;
            $this->addDirectory($directories, $this->parent($file['path']));
        }

        if (array_intersect_key($directories, $fileKeys)) {
            $this->invalid('A file and folder in the selection have the same name and parent.');
        }
        $count = count($directories) + count($files);
        if ($count === 0 || $count > self::MAX_ENTRIES || $size > self::MAX_TOTAL_BYTES) {
            $this->invalid('Select up to 5,000 files and folders totaling no more than 2 GiB.');
        }
        uasort($directories, fn (string $a, string $b): int => substr_count($a, '/') <=> substr_count($b, '/'));

        return ['folders' => array_values($directories), 'files' => $files];
    }

    /** @param array<string, string> $directories */
    private function addDirectory(array &$directories, string $path): void
    {
        while ($path !== '') {
            $key = $this->pathKey($path);
            if (isset($directories[$key])) {
                if ($directories[$key] !== $path) {
                    $this->invalid('Two folders in the selection differ only by capitalization or Unicode spelling.');
                }

                return;
            }
            $directories[$key] = $path;
            $path = $this->parent($path);
        }
    }

    private function pathKey(string $path): string
    {
        $segments = explode('/', $path);
        if (count($segments) > self::MAX_DEPTH) {
            $this->invalid('The folder path exceeds the supported depth of 12 levels.');
        }

        foreach ($segments as $segment) {
            if ($segment === '' || mb_strlen($segment) > 255 || str_ends_with($segment, '.')
                || preg_match('/^[\s\p{Z}]|[\s\p{Z}]$|[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}<>:"|?*\\\\]/u', $segment)
                || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9¹²³]|LPT[1-9¹²³])(?:\.|$)/iu', $segment)) {
                $this->invalid('A name is invalid or reserved: '.$path);
            }
        }

        return implode('/', array_map($this->nameKey(...), $segments));
    }

    private function nameKey(string $name): string
    {
        $name = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}.]+$/u', '', $name) ?? $name;

        return mb_convert_case(Normalizer::normalize($name) ?: $name, MB_CASE_FOLD);
    }

    /** @param array{folders: list<string>, files: list<array{path: string, size: int}>} $manifest */
    private function checkDestination(TopicProposal $topic, ?int $folderId, array $manifest): void
    {
        $depth = 0;
        $parent = $folderId;
        while ($parent !== null) {
            $folder = DB::table('project_document_folders')->where('topic_id', $topic->id)->where('id', $parent)->first();
            abort_unless($folder, 404, 'The destination folder is no longer available.');
            $parent = $folder->parent_id;
            abort_if(++$depth >= self::MAX_DEPTH, 409, 'The destination is too deeply nested.');
        }
        $paths = array_merge($manifest['folders'], array_column($manifest['files'], 'path'));
        $roots = [];
        foreach ($paths as $path) {
            if ($depth + substr_count($path, '/') + 1 > self::MAX_DEPTH) {
                $this->invalid('The folder path exceeds the supported depth of 12 levels.');
            }
            if ($this->parent($path) === '') {
                $roots[] = $path;
            }
        }
        $this->assertAvailable($topic, $folderId, $roots);
    }

    /** @param list<string> $names */
    public function assertAvailable(TopicProposal $topic, ?int $folderId, array $names): void
    {
        $keys = array_map($this->nameKey(...), $names);
        if (count($keys) !== count(array_unique($keys))) {
            $this->invalid('Two documents in the selection have the same name.');
        }
        $existing = DB::table('project_document_folders')->where('topic_id', $topic->id)->where('parent_id', $folderId)->pluck('name')
            ->concat($topic->projectDocuments()->where('category', ProjectDocument::CATEGORY_SUPPORTING_FILES)
                ->where('folder_id', $folderId)->pluck('original_filename'))
            ->mapWithKeys(fn (string $name): array => [$this->nameKey($name) => true])->all();
        foreach ($names as $index => $name) {
            abort_if(isset($existing[$keys[$index]]), 409, '“'.$name.'” already exists in this folder.');
        }
    }

    private function validateDocument(UploadedFile $file, string $extension, string $name): void
    {
        $path = $file->getPathname();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($extension === 'pdf' && $mime === 'application/pdf') {
            $tail = file_get_contents($path, false, null, max(0, $file->getSize() - 4096));
            if ($tail !== false && preg_match('/startxref\s+([1-9]\d*)\s+%%EOF[\x00\t\n\f\r ]*$/D', $tail, $match)
                && (int) $match[1] < $file->getSize()) {
                $xref = file_get_contents($path, false, null, (int) $match[1], 4096);
                if ($xref !== false && preg_match('/^(?:xref\s|\d+\s+\d+\s+obj\b[\s\S]*?\/Type\s*\/XRef\b)/', $xref)) {
                    return;
                }
            }
        }
        if ($extension === 'docx' && in_array($mime, [ProjectDocument::MIME_DOCX, 'application/zip'], true)) {
            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true) {
                try {
                    $types = $archive->getFromName('[Content_Types].xml', 1048576);
                    $word = $archive->statName('word/document.xml');
                    if ($types && str_contains($types, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml')
                        && $word && $word['size'] > 0 && $word['size'] <= 32 * 1024 * 1024
                        && ! str_contains(strtolower($types), 'macroenabled') && $archive->locateName('word/vbaProject.bin', ZipArchive::FL_NOCASE) === false
                        && $this->readableWordXml($archive->getFromName('word/document.xml'))) {
                        return;
                    }
                } finally {
                    $archive->close();
                }
            }
        }

        $this->invalid('“'.$name.'” is damaged or does not match its document type.');
    }

    private function readableWordXml(string|false $contents): bool
    {
        if (! $contents || str_contains($contents, '<!DOCTYPE')) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $reader = \XMLReader::XML($contents, null, LIBXML_NONET | LIBXML_COMPACT);
            if (! $reader) {
                return false;
            }
            $root = false;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::ELEMENT && $reader->depth === 0) {
                    $root = $reader->localName === 'document' && in_array($reader->namespaceURI, [
                        'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                        'http://purl.oclc.org/ooxml/wordprocessingml/main',
                    ], true);
                }
            }
            $reader->close();

            return $root && ! libxml_get_last_error();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function uploads(TopicProposal $topic, string $key): Builder
    {
        return DB::table('project_library_uploads')->where('topic_id', $topic->id)->where('upload_key', $key);
    }

    private function lockUpload(TopicProposal $topic, User $user, string $key): object
    {
        $upload = $this->uploads($topic, $key)->lockForUpdate()->first();
        abort_unless($upload && (int) $upload->user_id === $user->id, 404);

        return $upload;
    }

    private function lockTopic(TopicProposal $topic, User $user): void
    {
        Gate::forUser($user)->authorize('uploadSupportingFiles', TopicProposal::query()->lockForUpdate()->findOrFail($topic->id));
    }

    private function ensurePending(object $upload): void
    {
        abort_unless($upload->state === 'pending' && $upload->expires_at > now()->toDateTimeString(), 409, 'This upload expired or was cancelled. Select the files again.');
    }

    private function directory(object $upload): string
    {
        return 'project-documents/'.$upload->topic_id.'/library/'.$upload->id;
    }

    private function path(object $upload, int $slot, string $extension): string
    {
        return $this->directory($upload).'/'.$slot.'.'.$extension;
    }

    /** @param array{size: int, checksum: string} $file */
    private function storedMatches(string $path, array $file): bool
    {
        $disk = Storage::disk('local');

        return $disk->exists($path) && $disk->size($path) === $file['size']
            && @hash_file('sha256', $disk->path($path)) === $file['checksum'];
    }

    private function parent(string $path): string
    {
        $separator = strrpos($path, '/');

        return $separator === false ? '' : substr($path, 0, $separator);
    }

    private function leaf(string $path): string
    {
        return substr($path, strrpos('/'.$path, '/'));
    }

    private function decode(string $json): array
    {
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['documents' => $message]);
    }
}
