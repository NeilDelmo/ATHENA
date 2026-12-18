<?php

use App\Models\TopicProposal;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    Role::findOrCreate('faculty', 'web');
    $this->owner = User::factory()->create();
    $this->owner->assignRole('faculty');
    $this->topic = TopicProposal::create(['title' => 'Upload study', 'user_id' => $this->owner->id, 'status' => 'pending']);
    $this->actingAs($this->owner)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY]);
    $this->url = fn (): string => "/topics/{$this->topic->id}/library-uploads/".Str::uuid();
    $this->manifest = fn (array $paths, array $folders = [], ?int $parent = null): array => [
        'folder_id' => $parent,
        'folders' => $folders,
        'files' => array_map(fn (string $path): array => ['path' => $path, 'size' => strlen(libraryPdf())], $paths),
    ];
    $this->pdf = fn (): UploadedFile => UploadedFile::fake()->createWithContent('local.pdf', libraryPdf());
});

test('a mixed upload publishes folders, empty directories and the correct document bytes once', function () {
    $url = ($this->url)();
    $manifest = ($this->manifest)(['Survey/East/Notes.pdf', 'Survey/West/Notes.pdf', 'Reference.pdf'], ['Survey/Empty']);
    $this->putJson($url, $manifest)->assertOk();
    $this->postJson($url.'/files', ['documents' => [0 => ($this->pdf)(), 2 => ($this->pdf)()]])->assertNoContent();
    expect($this->topic->projectDocuments()->count())->toBe(0);
    expect(DB::table('project_document_folders')->count())->toBe(0);
    $this->postJson($url.'/complete')->assertConflict();

    $this->postJson($url.'/files', ['documents' => [1 => ($this->pdf)()]])->assertNoContent();
    $this->postJson($url.'/files', ['documents' => [1 => ($this->pdf)()]])->assertNoContent();
    $response = $this->postJson($url.'/complete')->assertOk()->assertJsonCount(3, 'documents')->assertJsonCount(4, 'folders');
    $this->putJson($url, $manifest)->assertOk()->assertJsonPath('state', 'completed');
    $this->postJson($url.'/complete')->assertOk()->assertJsonCount(3, 'documents');

    $folders = collect($response->json('folders'))->keyBy('name');
    expect($folders['East']['parent_id'])->toBe($folders['Survey']['id'])
        ->and($folders['West']['parent_id'])->toBe($folders['Survey']['id'])
        ->and($folders['Empty']['parent_id'])->toBe($folders['Survey']['id']);
    $files = $this->topic->projectDocuments()->orderBy('id')->get();
    expect($files->pluck('folder_id')->all())->toBe([$folders['East']['id'], $folders['West']['id'], null]);
    foreach ($files as $file) {
        expect(Storage::disk('local')->get($file->file_path))->toBe(libraryPdf())
            ->and($file->checksum)->toBe(hash('sha256', libraryPdf()));
        $this->get(route('topics.documents.download', [$this->topic, $file]))->assertDownload($file->original_filename);
    }
});

test('competing uploads recheck actual parent and normalized names at publication', function () {
    $earlier = ($this->url)();
    $later = ($this->url)();
    $similar = ($this->url)();
    $this->putJson($earlier, ($this->manifest)(['Hakdog/Notes.pdf']))->assertOk();
    $this->putJson($later, ($this->manifest)(['hakdog/New.pdf']))->assertOk();
    $this->postJson($earlier.'/files', ['documents' => [($this->pdf)()]])->assertNoContent();
    $this->postJson($later.'/files', ['documents' => [($this->pdf)()]])->assertNoContent();
    $this->postJson($earlier.'/complete')->assertOk();
    $previous = $this->topic->projectDocuments()->sole();
    $this->postJson($later.'/complete')->assertConflict();
    $this->putJson($similar, ($this->manifest)([], ['Hotdog']))->assertOk();
    $this->postJson($similar.'/complete')->assertOk();
    expect($this->topic->projectDocuments()->sole()->id)->toBe($previous->id)
        ->and(Storage::disk('local')->get($previous->file_path))->toBe(libraryPdf());

    $destination = DB::table('project_document_folders')->where('name', 'Hakdog')->value('id');
    $this->putJson(($this->url)(), ($this->manifest)([], ['NOTES.PDF'], $destination))->assertConflict();
    $this->putJson(($this->url)(), ($this->manifest)(['Notes.pdf'], [], $destination))->assertConflict();
    $this->putJson(($this->url)(), ($this->manifest)(['New.pdf'], [], $destination))->assertOk();
});

test('bad data and missing staged objects never publish and a retry can restore the slot', function () {
    $url = ($this->url)();
    $this->putJson($url, ($this->manifest)(['Nested/Good.pdf', 'Nested/Second.pdf']))->assertOk();
    $this->postJson($url.'/files', ['documents' => [
        ($this->pdf)(), UploadedFile::fake()->createWithContent('pretend.pdf', str_repeat('x', strlen(libraryPdf()))),
    ]])->assertUnprocessable();
    expect($this->topic->projectDocuments()->count())->toBe(0);
    $this->postJson($url.'/files', ['documents' => [($this->pdf)(), ($this->pdf)()]])->assertNoContent();
    $storedPaths = Storage::disk('local')->allFiles();
    Storage::disk('local')->delete($storedPaths[1]);
    $this->postJson($url.'/complete')->assertConflict();
    expect($this->topic->projectDocuments()->count())->toBe(0);
    $this->postJson($url.'/files', ['documents' => [($this->pdf)(), ($this->pdf)()]])->assertNoContent();
    $this->postJson($url.'/complete')->assertOk()->assertJsonCount(2, 'documents');
});

test('expiry and cancellation clean only unpublished bytes', function () {
    $published = ($this->url)();
    $this->putJson($published, ($this->manifest)(['Keep.pdf']))->assertOk();
    $this->postJson($published.'/files', ['documents' => [($this->pdf)()]])->assertNoContent();
    $this->postJson($published.'/complete')->assertOk();
    $keep = $this->topic->projectDocuments()->sole()->file_path;

    foreach ([false, true] as $cancel) {
        $url = ($this->url)();
        $this->putJson($url, ($this->manifest)(['Pending.pdf']))->assertOk();
        $this->postJson($url.'/files', ['documents' => [($this->pdf)()]])->assertNoContent();
        if ($cancel) {
            $this->deleteJson($url)->assertNoContent();
            $this->postJson($url.'/complete')->assertConflict();
        }
    }

    $this->travel(25)->hours();
    $this->artisan('project-library:prune-uploads')->assertSuccessful();
    expect(Storage::disk('local')->allFiles())->toBe([$keep]);
    $this->postJson($published.'/complete')->assertOk();
});

test('invalid path components and cross-project destinations fail before storage', function (string $path) {
    $this->putJson(($this->url)(), ($this->manifest)([$path]))->assertUnprocessable();
    $this->putJson(($this->url)(), ($this->manifest)(['Valid.pdf'], [], 99999999))->assertNotFound();
    Storage::disk('local')->assertDirectoryEmpty('');
})->with(['../Notes.pdf', 'Bad//Notes.pdf', 'C:/Notes.pdf', 'CON.pdf', ' leading.pdf', 'test.exe', "legal\u{202E}.pdf"]);

test('a large selection is staged in bounded chunks and every document has its folder', function () {
    $url = ($this->url)();
    $paths = array_map(fn (int $index): string => 'Batch/Set-'.intdiv($index, 100).'/Note-'.$index.'.pdf', range(0, 1000));
    $this->putJson($url, ($this->manifest)($paths))->assertOk();
    foreach (array_chunk(array_keys($paths), 10) as $slots) {
        $files = [];
        foreach ($slots as $slot) {
            $files[$slot] = ($this->pdf)();
        }
        $this->postJson($url.'/files', ['documents' => $files])->assertNoContent();
    }
    $this->postJson($url.'/complete')->assertOk()->assertJsonCount(1001, 'documents')->assertJsonCount(12, 'folders');
    expect($this->topic->projectDocuments()->whereNotNull('folder_id')->count())->toBe(1001)
        ->and(count(Storage::disk('local')->allFiles()))->toBe(1001);
});

test('database failure rolls back new folders and documents and keeps verified bytes for retry', function () {
    $url = ($this->url)();
    $this->putJson($url, ($this->manifest)(['Atomic/Reference.pdf']))->assertOk();
    $this->postJson($url.'/files', ['documents' => [($this->pdf)()]])->assertNoContent();

    $fail = true;
    DB::listen(function (QueryExecuted $query) use (&$fail): void {
        if ($fail && str_starts_with($query->sql, 'insert into '.DB::connection()->getQueryGrammar()->wrapTable('project_documents'))) {
            throw new RuntimeException('Simulated failure during document registration');
        }
    });
    $this->postJson($url.'/complete')->assertServerError();
    $fail = false;
    expect($this->topic->projectDocuments()->count())->toBe(0)
        ->and(DB::table('project_document_folders')->count())->toBe(0)
        ->and(count(Storage::disk('local')->allFiles()))->toBe(1);
    $this->postJson($url.'/complete')->assertOk()->assertJsonCount(1, 'documents')->assertJsonCount(1, 'folders');
});

test('Unicode spelling variants are conflicts within one parent but case folding does not remove accents', function () {
    $url = ($this->url)();
    $this->putJson($url, ($this->manifest)([], [' café', 'cafe']))->assertUnprocessable();
    $this->putJson($url, ($this->manifest)([], ['Café', "Cafe\u{0301}"]))->assertUnprocessable();
    $this->putJson($url, ($this->manifest)([], ['Café', 'Cafe']))->assertOk();
    $this->postJson($url.'/complete')->assertOk()->assertJsonCount(2, 'folders');
});

test('a changed destination keeps its identity and a deleted destination refuses publication', function () {
    $setup = ($this->url)();
    $this->putJson($setup, ($this->manifest)([], ['Move me', 'Parent', 'Remove me']))->assertOk();
    $folders = collect($this->postJson($setup.'/complete')->assertOk()->json('folders'))->keyBy('name');
    $move = ($this->url)();
    $delete = ($this->url)();
    $this->putJson($move, ($this->manifest)(['Move.pdf'], [], $folders['Move me']['id']))->assertOk();
    $this->putJson($delete, ($this->manifest)(['Stop.pdf'], [], $folders['Remove me']['id']))->assertOk();
    $this->postJson($move.'/files', ['documents' => [($this->pdf)()]])->assertNoContent();
    $this->postJson($delete.'/files', ['documents' => [($this->pdf)()]])->assertNoContent();

    DB::table('project_document_folders')->where('id', $folders['Move me']['id'])->update([
        'name' => 'Moved and renamed', 'parent_id' => $folders['Parent']['id'],
    ]);
    DB::table('project_document_folders')->where('id', $folders['Remove me']['id'])->delete();
    $this->postJson($move.'/complete')->assertOk();
    $this->postJson($delete.'/complete')->assertNotFound();
    expect($this->topic->projectDocuments()->sole()->folder_id)->toBe($folders['Move me']['id']);
    $this->deleteJson($delete)->assertNoContent();
    expect(Storage::disk('local')->allFiles())->toBe([$this->topic->projectDocuments()->sole()->file_path]);
});

test('an unrelated account cannot initialize, stage or publish an upload', function () {
    $url = ($this->url)();
    $manifest = ($this->manifest)(['Reference.pdf']);
    $this->putJson($url, $manifest)->assertOk();
    $outsider = User::factory()->create();
    $outsider->assignRole('faculty');
    $this->actingAs($outsider);
    $this->putJson($url, $manifest)->assertForbidden();
    $this->postJson($url.'/files', ['documents' => [($this->pdf)()]])->assertForbidden();
    $this->postJson($url.'/complete')->assertForbidden();
    Storage::disk('local')->assertDirectoryEmpty('');
});
