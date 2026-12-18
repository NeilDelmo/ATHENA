<?php

namespace Database\Seeders;

use App\Models\ProjectDocument;
use App\Models\TopicProposal;
use App\Services\ProjectReportReviewService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class FinalDeliverablesDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Sample deliverables are for local demonstrations only.');
        }

        $disk = Storage::disk('local');
        $created = [];
        try {
            DB::transaction(function () use ($disk, &$created): void {
                $project = TopicProposal::completedProject()->where('title', '[DEMO] Community Water Quality Toolkit')
                    ->lockForUpdate()->sole();
                $terminal = $project->narrativeReports()->where('report_type', 'terminal')->sole();
                $reviews = app(ProjectReportReviewService::class);
                if (($terminal->signedCopy()['original_filename'] ?? null) !== 'DEMO-simulated-signed-terminal.pdf'
                    || ! $reviews->hasAvailableSignedCopy($terminal) || ! $terminal->reviewed_by
                    || $terminal->reviewed_by === $project->user_id) {
                    throw new RuntimeException('Expected the signed monitoring demonstration.');
                }

                $secretary = $reviews->officeSecretaries($project)->whereNotIn('id', [$project->user_id, $terminal->reviewed_by])->firstOrFail();
                foreach (ProjectDocument::FINAL_DELIVERABLE_TYPES as $type => $label) {
                    if ($project->projectDocuments()->where('deliverable_type', $type)->exists()) {
                        continue;
                    }

                    $filename = "demo-water-{$type}.pdf";
                    $pdf = file_get_contents(database_path('seeders/fixtures/'.$filename));
                    $path = "monitoring-proposal-demo/{$project->id}/".Str::uuid().'.pdf';
                    $created[] = $path;
                    if (! $disk->put($path, $pdf) || $disk->get($path) !== $pdf) {
                        throw new RuntimeException('Could not store the sample PDF.');
                    }

                    $project->projectDocuments()->create([
                        'uploaded_by' => $project->user_id, 'category' => ProjectDocument::CATEGORY_FINAL_DELIVERABLES,
                        'title' => $label, 'deliverable_type' => $type,
                        'similarity_percentage' => $type === ProjectDocument::DELIVERABLE_TURNITIN ? 12 : null,
                        'original_filename' => $filename, 'file_path' => $path, 'mime_type' => 'application/pdf',
                        'file_size' => strlen($pdf), 'checksum' => hash('sha256', $pdf),
                        'secretary_reviewed_by' => $secretary->id, 'secretary_reviewed_at' => now(),
                        'secretary_remarks' => 'Demo only. Simulated document check.',
                        'reviewed_by' => $terminal->reviewed_by, 'reviewed_at' => now(),
                        'review_remarks' => 'Demo only. Simulated acceptance.',
                        'review_status' => ProjectDocument::REVIEW_ACCEPTED,
                    ]);
                }
            });
        } catch (Throwable $e) {
            $disk->delete($created);
            throw $e;
        }
    }
}
