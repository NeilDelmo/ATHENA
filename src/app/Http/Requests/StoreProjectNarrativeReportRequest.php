<?php

namespace App\Http\Requests;

use App\Models\ProjectNarrativeReport;
use App\Models\TopicProposal;
use App\Services\MonitoringQuarterService;
use App\Services\ProgressReportEvidenceService;
use App\Services\ReportFigureDraftService;
use App\Support\ProgressReportData;
use App\Support\TerminalReportData;
use App\Support\TerminalReportRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProjectNarrativeReportRequest extends FormRequest
{
    protected $errorBag = 'narrativeProgress';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $topic = $this->route('topic');

        return $topic instanceof TopicProposal
            && $topic->isMonitoringAvailable()
            && ($this->routeIs('project-narrative-reports.preview') || ($this->input('report_type') === 'terminal'
                ? app(MonitoringQuarterService::class)->canSubmitTerminal($topic)
                : app(MonitoringQuarterService::class)->projectPeriods($topic)->contains(fn (array $period): bool => now()->greaterThanOrEqualTo($period['opens_at']))))
            && $this->user() !== null
            && $topic->isAccessibleTo($this->user());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['report_type' => $this->input('report_type', 'progress')]);
        $accomplishments = collect($this->input('accomplishments', []))
            ->filter(fn (mixed $row): bool => is_array($row) && collect($row)->contains(fn (mixed $value): bool => filled($value)))
            ->values()
            ->all();

        $this->merge(['accomplishments' => $accomplishments]);
        if ($this->input('report_type') === 'progress' && $this->route('topic') instanceof TopicProposal) {
            $this->merge(app(ProgressReportData::class)->normalize($this->route('topic'), $this->only(['accomplishments', 'objectives'])));
        }
        if ($this->route('topic') instanceof TopicProposal) {
            app(ProgressReportEvidenceService::class)->prepareRequest($this, $this->route('topic'));
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isPreview = $this->routeIs('project-narrative-reports.preview');
        $required = $isPreview ? 'nullable' : 'required';
        $rules = [
            'draft_version' => ['sometimes', 'integer', 'min:0'],
            'draft_id' => ['sometimes', 'integer', 'min:0'],
            ...app(ProgressReportEvidenceService::class)->rules($this),
            ...app(ReportFigureDraftService::class)->rules($this),
            'reporting_date' => [Rule::excludeIf($this->input('report_type') === 'terminal'), 'required', 'date_format:Y-m-d'],
            'submission_date' => [$required, 'date', 'before_or_equal:today'],
            'report_type' => ['required', Rule::in(['progress', 'terminal'])],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'researchers' => [$required, 'string', 'max:1000'],
            'implementation_start' => [$required, 'date'],
            'implementation_end' => [$required, 'date', ...(! $isPreview || $this->filled('implementation_start') ? ['after_or_equal:implementation_start'] : [])],
            'funding_agency' => [$required, 'string', 'max:255'],
            'accomplishments' => [$required, 'array', ...($isPreview ? [] : ['min:1']), 'max:1000'],
            'accomplishments.*.objective' => [$required, 'string', 'max:1000'],
            'accomplishments.*.target' => [$required, 'string', 'max:2000'],
            'accomplishments.*.actual' => [$required, 'string', 'max:'.ProgressReportData::MAXIMUM_ACCOMPLISHMENT_LENGTH],
            'introduction' => [$required, 'string', 'max:'.config('detailed_proposal.maximum_narrative_length')],
            'rationale' => [$required, 'string', 'max:'.config('detailed_proposal.maximum_narrative_length')],
            'objectives' => [$required, 'string', 'max:'.config('detailed_proposal.maximum_narrative_length')],
            'methodology' => [$required, 'string', 'max:'.config('detailed_proposal.maximum_narrative_length')],
            'results_discussion' => [$required, 'string', 'max:'.config('detailed_proposal.maximum_narrative_length')],
            'prepared_by_date_signed' => ['nullable', 'date', 'before_or_equal:today'],
        ];

        if ($this->input('report_type') !== 'terminal') {
            $rules['figures'] = ['nullable', 'array'];
            $rules['figures.*'] = ['array:image,image_id,caption,section,after_paragraph'];
            $rules['figures.*.image'] = ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:10240'];
            $rules['figures.*.caption'] = ['nullable', 'string', 'max:1000', 'required_with:figures.*.image,figures.*.image_id'];
            $rules['figures.*.section'] = ['nullable', Rule::in(['methodology', 'results_discussion']), 'required_with:figures.*.image,figures.*.image_id'];
            $rules['figures.*.after_paragraph'] = ['nullable', 'integer', 'min:0', 'max:100000'];
        }
        foreach (app(ProgressReportData::class)->legacyFigureIndexes($this->all()) as $index) {
            $rules['photo_'.$index] = ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:10240'];
            $rules['photo_caption_'.$index] = ['nullable', 'string', 'max:1000', 'required_with:photo_'.$index.',saved_photo_'.$index];
            $rules['photo_section_'.$index] = ['nullable', Rule::in(['methodology', 'results_discussion']), 'required_with:photo_'.$index.',saved_photo_'.$index];
            $rules['photo_after_paragraph_'.$index] = ['nullable', 'integer', 'min:0', 'max:100000'];
        }

        if ($this->input('report_type') === 'terminal') {
            $topic = $this->route('topic');
            $approvedBudget = $topic instanceof TopicProposal
                ? (float) ($topic->latestVersion?->estimated_budget ?? $topic->estimated_budget ?? 0)
                : null;
            $rules = array_merge($rules, TerminalReportRules::rules($isPreview, $approvedBudget));
            foreach (['introduction', 'rationale', 'methodology', 'results_discussion'] as $field) {
                $rules[$field] = [$required, 'string', 'max:100000'];
            }
            if ($isPreview) {
                $latestPreviewDate = app(MonitoringQuarterService::class)->reportingWindow($topic)['end']?->max(CarbonImmutable::today()) ?? CarbonImmutable::today();
                $rules['implementation_end'][] = 'before_or_equal:'.$latestPreviewDate->toDateString();
            } else {
                $rules['implementation_start'][] = 'before_or_equal:today';
                $rules['implementation_end'][] = 'before_or_equal:today';
                $rules['implementation_end'][] = 'before_or_equal:submission_date';
            }
            $rules['researchers'] = ['nullable', 'string', 'max:10000'];
            $rules['funding_agency'] = ['nullable', 'string', 'max:255'];
            $rules['objectives'] = ['nullable', 'string', 'max:10000'];
            $rules['accomplishments'] = [$required, 'array', 'max:30'];
            $evidenceKeys = array_keys(app(TerminalReportData::class)->evidence($this->route('topic')));
            $rules['cover_image'] = ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:10240'];
            $rules['reuse_cover_image'] = ['nullable', Rule::in($evidenceKeys)];
            $rules['cover_image_caption'] = ['nullable', 'string', 'max:200', 'required_with:cover_image,reuse_cover_image,saved_cover_image'];
            foreach (range(1, 30) as $index) {
                $rules['reuse_photo_'.$index] = ['nullable', Rule::in($evidenceKeys)];
                $rules['photo_after_paragraph_'.$index] = ['nullable', 'integer', 'min:0', 'max:1000'];
                $rules['photo_section_'.$index] = ['nullable', Rule::in(['methodology', 'results_discussion'])];
                $rules['photo_caption_'.$index] = ['nullable', 'string', 'max:200'];
                if (! false) {
                    $rules['photo_'.$index] = ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:10240'];
                    $rules['photo_caption_'.$index][] = 'required_with:photo_'.$index.',reuse_photo_'.$index.',saved_photo_'.$index;
                    $rules['photo_section_'.$index][] = 'required_with:photo_'.$index.',reuse_photo_'.$index.',saved_photo_'.$index;
                }
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'terminal_data.total_expenditure.max' => 'The final total expenditure may not exceed the approved project budget.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            app(ProgressReportEvidenceService::class)->validateEvidence($this, $validator);
            if ($this->input('report_type') === 'progress' && $validator->errors()->isEmpty()) {
                $topic = $this->route('topic');
                $schedule = app(MonitoringQuarterService::class);
                $isPreview = $this->routeIs('project-narrative-reports.preview');
                $validPeriod = $isPreview
                    ? $schedule->canDraftForDate($topic, $this->input('reporting_date'))
                    : $schedule->canSubmitForDate($topic, $this->input('reporting_date'));
                if (! $validPeriod) {
                    $validator->errors()->add('reporting_date', $isPreview
                        ? 'Choose a reporting quarter within the approved project schedule.'
                        : 'Choose a reporting quarter whose submission window is open.');

                    return;
                }
                $period = $schedule->forDate($this->input('reporting_date'), $topic);
                if (! $isPreview && CarbonImmutable::parse($this->input('submission_date'))->startOfDay()->lessThan($period['opens_at'])) {
                    $validator->errors()->add('submission_date', 'The submission date must be on or after the selected quarter opens for submission.');
                }
                $existing = $topic->narrativeReports()->where('report_type', 'progress')->forReportingPeriod($period)->reorder()->latest('id')->first();
                if ($existing !== null && $existing->review_status !== ProjectNarrativeReport::STATUS_REVISION_REQUESTED) {
                    $validator->errors()->add('reporting_date', 'This quarter already has a prepared or submitted Progress Report. Open that report instead.');
                }
            }
            if ($this->input('report_type') !== 'terminal' || $validator->errors()->isNotEmpty()) {
                return;
            }
            if (! $this->routeIs('project-narrative-reports.preview')) {
                $plain = app(TerminalReportData::class);
                foreach (['introduction', 'rationale', 'methodology', 'results_discussion', ...array_map(fn ($key) => 'terminal_data.'.$key, TerminalReportRules::NARRATIVES)] as $field) {
                    if ($plain->plain((string) $this->input($field)) === '') {
                        $validator->errors()->add($field, 'Please enter substantive text for this section.');
                    }
                }
                $authors = $this->input('terminal_data.authors', []);
                if (collect($authors)->where('role', 'Project Leader')->count() !== 1) {
                    $validator->errors()->add('terminal_data.authors', 'Identify exactly one project leader.');
                }
            }
            foreach ($this->input('terminal_data.tables', []) as $index => $table) {
                foreach ($table['rows'] ?? [] as $row) {
                    if (count($row) !== count($table['headers'] ?? [])) {
                        $validator->errors()->add('terminal_data.tables.'.$index, 'Every table row must have one cell per column.');
                        break;
                    }
                }
            }
        }];
    }
}
