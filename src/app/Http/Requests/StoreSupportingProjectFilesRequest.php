<?php

namespace App\Http\Requests;

use App\Models\ProjectDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreSupportingProjectFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('uploadSupportingFiles', $this->route('topic')) ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'documents' => ['required', 'array', 'list', 'max:10'],
            'documents.*' => ['required', 'extensions:pdf,docx', File::types(['application/pdf', ProjectDocument::MIME_DOCX])->max('25mb')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'documents.required' => 'Choose at least one PDF or Word document.',
            'documents.max' => 'Upload up to 10 documents at a time.',
            'documents.*.extensions' => 'Choose PDF or DOCX documents.',
            'documents.*.mimetypes' => 'Choose valid PDF or DOCX documents.',
            'documents.*.max' => 'Each document may be up to 25 MB.',
        ];
    }
}
