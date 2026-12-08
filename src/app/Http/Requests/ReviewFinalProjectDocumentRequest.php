<?php

namespace App\Http\Requests;

use App\Models\ProjectDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewFinalProjectDocumentRequest extends FormRequest
{
    protected $errorBag = 'finalDeliverables';

    public function authorize(): bool
    {
        return $this->user()?->can('reviewFinalDeliverables', $this->route('topic')) ?? false;
    }

    protected function getRedirectUrl(): string
    {
        return route('topics.show', $this->route('topic')).'#final-deliverables';
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'review_status' => ['required', Rule::in([ProjectDocument::REVIEW_ACCEPTED, ProjectDocument::REVIEW_CORRECTIONS])],
            'review_remarks' => ['required_if:review_status,'.ProjectDocument::REVIEW_CORRECTIONS, 'nullable', 'string', 'max:2000'],
        ];
    }
}
