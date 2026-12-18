<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StageProjectLibraryFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('uploadSupportingFiles', $this->route('topic')) ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'documents' => ['required', 'array', 'max:10'],
            'documents.*' => ['required', 'file', 'min:0.001', 'max:25600'],
        ];
    }
}
