<?php

namespace App\Http\Requests;

use App\Models\ProjectDocument;
use App\Models\User;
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
        $decision = $this->user()->isUsingWorkspace(User::WORKSPACE_RESEARCH_SECRETARY) ? 'forward' : ProjectDocument::REVIEW_ACCEPTED;

        return [
            'review_status' => ['required', Rule::in([$decision, ProjectDocument::REVIEW_CORRECTIONS])],
            'review_remarks' => ['exclude_unless:review_status,'.ProjectDocument::REVIEW_CORRECTIONS, 'required', 'string', 'max:2000'],
        ];
    }
}
