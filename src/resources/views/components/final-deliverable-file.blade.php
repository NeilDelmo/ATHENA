@props(['label' => null, 'file' => null, 'selected' => false, 'score' => null])

<div class="flex min-w-0 items-center gap-3.5">
    @if ($file || $selected)
        <span @class(['relative grid shrink-0 place-items-center', 'h-14 w-11' => $selected, 'h-16 w-14 rounded-lg bg-slate-100 dark:bg-slate-800' => ! $selected]) aria-hidden="true"
            x-data="deliverableThumbnail({{ $selected ? 'selection.url' : \Illuminate\Support\Js::from($file['view_url'] ?? $file['download_url']) }})">
            <x-document-file-icon x-show="!rendered" class="!h-14 !w-11" />
            <canvas x-cloak x-show="rendered" x-ref="cover" class="max-h-14 w-11 rounded-sm border border-slate-200 bg-white shadow-sm dark:border-slate-600"></canvas>
        </span>
    @else
        <span aria-hidden="true" class="grid h-16 w-14 shrink-0 place-items-center rounded-lg border border-dashed border-slate-300 bg-slate-50 dark:border-slate-600 dark:bg-slate-800">
            <svg viewBox="0 0 24 24" class="h-6 w-6 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round">
                <path d="M5 3h9l5 5v13H5zM14 3v6h5M8 13h8m-8 4h6"/>
            </svg>
        </span>
    @endif
    <span class="grid min-w-0 gap-1 text-left [overflow-wrap:anywhere]">
        @if ($selected)
            <span class="text-sm font-medium text-slate-800 dark:text-slate-100" x-text="selection.filename"></span>
        @else
            <span class="text-base font-semibold">{{ $label }}</span>
            @if ($file)
                <span class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-0.5 text-sm font-normal text-slate-600 dark:text-slate-300">
                    <span data-final-filename class="min-w-0">{{ $file['filename'] }}</span>
                    @isset($score)
                        <span class="font-medium tabular-nums text-slate-800 dark:text-slate-100">{{ $score }}% similarity</span>
                    @endisset
                </span>
            @endif
        @endif
    </span>
</div>
