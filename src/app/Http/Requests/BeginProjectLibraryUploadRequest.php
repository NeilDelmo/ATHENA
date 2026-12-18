<?php

namespace App\Http\Requests;

use App\Services\ProjectLibraryUploads;
use Illuminate\Foundation\Http\FormRequest;

class BeginProjectLibraryUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('uploadSupportingFiles', $this->route('topic')) ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'folder_id' => ['nullable', 'integer', 'min:1'],
            'folders' => ['present', 'array', 'list', 'max:'.ProjectLibraryUploads::MAX_ENTRIES],
            'folders.*' => ['required', 'string', 'max:1500'],
            'files' => ['present', 'array', 'list', 'max:'.ProjectLibraryUploads::MAX_ENTRIES],
            'files.*' => ['required', 'array:path,size'],
            'files.*.path' => ['required', 'string', 'max:1500'],
            'files.*.size' => ['required', 'integer', 'min:1', 'max:'.ProjectLibraryUploads::MAX_FILE_BYTES],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'files.*.size.min' => 'Empty documents cannot be uploaded.',
            'files.*.size.max' => 'Each document may be up to 25 MiB.',
            'files.*.path.max' => 'A document path is too long.',
            'folders.*.max' => 'A folder path is too long.',
        ];
    }
}
