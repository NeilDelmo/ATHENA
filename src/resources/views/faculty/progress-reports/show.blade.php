<x-app-layout>
    @php
        $liveState = app(\App\Services\TopicLiveStatus::class)->forTopic($topic, Auth::user());
        $liveSnapshot = ['proposal' => $liveState['proposal']['scope'], 'reports' => array_map(fn ($record) => $record['scope'], $liveState['reports'])];
        $returnToTerminalQueue = $report->report_type === 'terminal' && Auth::user()->isUsingWorkspace(\App\Models\User::WORKSPACE_RESEARCH_SECRETARY);
    @endphp
    <x-slot name="header">
        <x-page-header :title="$topic->title" class="project-page-header report-page-header mx-auto max-w-6xl" />
    </x-slot>

    <div class="mx-auto max-w-6xl space-y-5" data-report-reader-page data-topic-live-status data-status-url="{{ route('topics.live-status', $topic) }}" data-workspace="{{ Auth::user()->activeWorkspace() }}" data-account-id="{{ Auth::id() }}" data-live-snapshot="{{ json_encode($liveSnapshot) }}">
        @include('topics.partials.live-status-notice')
        @if (session('success'))
            <p role="status" class="rounded-lg border border-slate-300 bg-gray-50 p-4 text-base text-brand dark:border-slate-600 dark:bg-slate-800 dark:text-red-200">{{ session('success') }}</p>
        @endif
        <x-narrative-report-history-item :report="$report" :can-review="$canReview" :can-secretary-review="$canSecretaryReview" :can-record-signed-copy="$canRecordSignedCopy" :final-deliverables-ready="$finalDeliverablesReady" />
        <x-back-link
            fixed
            x-show="!$store.researchAssistant.drawerOpen && !$store.researchAssistant.workspaceOpen"
            x-cloak
            :href="$returnToTerminalQueue ? route('research_secretary.reports.index', ['type' => 'terminal']) : route('topics.show', $topic).'#narrative-report-'.$report->id"
        >{{ $returnToTerminalQueue ? 'Back to report reviews' : 'Back to monitoring' }}</x-back-link>
    </div>
</x-app-layout>
