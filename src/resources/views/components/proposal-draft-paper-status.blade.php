@props(['draft', 'summary'])

@php
    ['remaining' => $remaining, 'total' => $total, 'completed' => $completed] = $summary;
    $complete = $total > 0 && $remaining === [];
@endphp

<details class="draft-papers group">
    <summary data-draft-readiness class="draft-readiness" aria-label="Papers, {{ $completed }} of {{ $total }} complete">
        Papers <span class="font-semibold tabular-nums">{{ $completed }}/{{ $total }}</span>
        <svg class="h-4 w-4 shrink-0 group-open:rotate-180" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path d="m5 7.5 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </summary>
    <div class="draft-paper-panel">
        @if ($complete)
            <a wire:navigate class="draft-paper-link" href="{{ route('faculty.proposal-drafts.review', $draft) }}">Review submission package</a>
        @else
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-bold text-slate-900 dark:text-white">Papers to finish</p>
                <a class="draft-paper-link" href="{{ route('faculty.proposal-drafts.show', $draft) }}#required-pdf-attachments">Open required papers</a>
            </div>
            <ul class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
                @foreach ($remaining as $item)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2">
                        <span>{{ $item['label'] }}</span>
                        <span @class([
                            'inline-flex items-center gap-2 font-medium',
                            'text-amber-800 dark:text-amber-300' => $item['status'] === 'Needs attention',
                            'text-slate-500 dark:text-slate-400' => $item['status'] === 'Not started',
                        ])>
                            <span class="h-2 w-2 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
                            {{ $item['status'] }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</details>
