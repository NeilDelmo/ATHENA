<?php

namespace App\Http\Requests;

use App\Models\ProjectDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFinalProjectDocumentRequest extends FormRequest
{
    protected $errorBag = 'finalDeliverables';

    public function authorize(): bool
    {
        return $this->user()?->can('submitFinalDeliverables', $this->route('topic')) ?? false;
    }

    protected function getRedirectUrl(): string
    {
        return route('topics.show', $this->route('topic')).'#final-deliverables';
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'deliverable_type' => ['required', Rule::in(array_keys(ProjectDocument::FINAL_DELIVERABLE_TYPES))],
            'document' => ['required', 'file', 'extensions:pdf', 'mimes:pdf', 'mimetypes:application/pdf', 'max:25600'],
            'similarity_percentage' => [
                'exclude_unless:deliverable_type,'.ProjectDocument::DELIVERABLE_TURNITIN,
                'required', 'numeric', 'decimal:0,2', 'between:0,100',
            ],
        ];
    }
}
