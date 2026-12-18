<?php

namespace App\Http\Requests;

use App\Models\ProjectDocument;
use App\Services\TurnitinScoreExtractor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use RuntimeException;

class StoreFinalProjectDocumentRequest extends FormRequest
{
    protected $errorBag = 'finalDeliverables';

    private ?float $similarityPercentage = null;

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
        ];
    }

    /** @return array<\Closure(Validator): void> */
    public function after(TurnitinScoreExtractor $extractor): array
    {
        return [function (Validator $validator) use ($extractor): void {
            if ($validator->errors()->isNotEmpty() || $this->input('deliverable_type') !== ProjectDocument::DELIVERABLE_TURNITIN) {
                return;
            }

            try {
                $this->similarityPercentage = $extractor->extract($this->file('document'));
            } catch (RuntimeException $exception) {
                report($exception);
                $validator->errors()->add('document', 'The report reader is unavailable. Try again later or contact the Research Office.');

                return;
            }

            if ($this->similarityPercentage === null) {
                $validator->errors()->add('document', 'We couldn’t identify a single overall similarity score. Upload the original searchable PDF exported from Turnitin with its similarity summary.');
            }
        }];
    }

    public function similarityPercentage(): ?float
    {
        return $this->similarityPercentage;
    }
}
