@props(['project'])

<article aria-label="Project details" {{ $attributes->class(['min-w-0 rounded-xl border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900']) }}>
    <header @class(['flex items-start justify-between gap-2 border-b border-zinc-200 px-4 py-4 dark:border-zinc-700 sm:px-5', 'flex-wrap gap-4' => ! isset($controls)])>
        <div class="min-w-0 flex-1 basis-64">
            <h3 class="break-words text-lg font-semibold leading-snug text-zinc-950 dark:text-zinc-50" x-text="{{ $project }}.title"></h3>
            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
                <span class="break-words text-sm text-zinc-600 dark:text-zinc-300" x-text="{{ $project }}.researcher"></span>
                <span class="workspace-status" :data-status="{{ $project }}.status" x-text="{{ $project }}.status_label"></span>
            </div>
        </div>
        @isset($controls)
            {{ $controls }}
        @else
            <a class="workspace-primary" :href="{{ $project }}.url" :aria-label="{{ $project }}.action_label + ': ' + {{ $project }}.title" x-text="{{ $project }}.action_label"></a>
        @endisset
    </header>

    <dl class="project-library-facts rounded-b-xl bg-zinc-50 px-4 py-4 dark:bg-zinc-950/40 sm:px-5">
        <div>
            <dt>Reported progress</dt>
            <dd>
                <span x-text="{{ $project }}.progress == null ? 'No progress report yet' : {{ $project }}.progress + '%'"></span>
                <template x-if="{{ $project }}.progress != null">
                    <progress class="project-library-progress mt-2" max="100" :value="{{ $project }}.progress" aria-label="Reported progress"></progress>
                </template>
            </dd>
        </div>
        <div>
            <dt>Reports on file</dt>
            <dd class="tabular-nums" x-text="{{ $project }}.reports"></dd>
            <dd x-show="{{ $project }}.pending > 0" class="text-sm !font-medium !text-brand dark:!text-rose-300" x-text="{{ $project }}.pending + ' awaiting review'"></dd>
        </div>
        <div>
            <dt>Project secretary</dt>
            <dd x-text="{{ $project }}.secretary || 'Unassigned'"></dd>
        </div>
        <div>
            <dt>Latest report</dt>
            <dd x-text="{{ $project }}.latest_label"></dd>
        </div>
    </dl>

    @isset($actions)
        <div class="flex flex-wrap gap-2 border-t border-zinc-200 px-4 py-4 dark:border-zinc-700 sm:px-5">
            {{ $actions }}
            <a class="workspace-primary" :href="{{ $project }}.url" :aria-label="{{ $project }}.action_label + ': ' + {{ $project }}.title" x-text="{{ $project }}.action_label"></a>
        </div>
    @endisset
</article>
