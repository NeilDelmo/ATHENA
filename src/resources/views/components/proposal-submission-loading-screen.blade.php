@props(['livewireTarget' => null])

<div
    data-proposal-submission-loading
    @if ($livewireTarget)
        wire:cloak
        wire:loading.flex
        wire:target="{{ $livewireTarget }}"
    @else
        hidden
    @endif
    role="status"
    aria-live="assertive"
    aria-atomic="true"
    aria-hidden="{{ $livewireTarget ? 'false' : 'true' }}"
    class="fixed inset-0 z-[110] items-center justify-center overflow-y-auto bg-gray-950/70 px-4 py-8 backdrop-blur-sm"
>
    <div class="flex min-h-full w-full items-center justify-center">
        <div class="w-full max-w-md overflow-hidden rounded-3xl border border-white/20 bg-white shadow-2xl">
            <div class="flex flex-col items-center px-6 py-8 text-center sm:px-8 sm:py-10">
                <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-gray-100 ring-1 ring-slate-300">
                    <svg aria-hidden="true" class="h-9 w-9 animate-spin text-red-600" viewBox="0 0 24 24" fill="none">
                        <circle class="opacity-25" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3"></circle>
                        <path class="opacity-90" fill="currentColor" d="M21 12a9 9 0 0 0-9-9v3a6 6 0 0 1 6 6h3Z"></path>
                    </svg>
                </span>

                <h2 class="mt-5 text-xl font-black tracking-tight text-gray-900">Turning in prepared proposal</h2>
                <p class="mt-2 text-sm font-semibold leading-6 text-gray-600">ATHENA is sending the seven PDFs you reviewed to the Research Head.</p>
                <p class="mt-3 text-xs font-bold text-red-700">Please keep this page open until the submission is confirmed.</p>

                <div class="mt-6 w-full overflow-hidden rounded-full bg-slate-200" aria-hidden="true">
                    <div class="h-2 w-2/3 animate-pulse rounded-full bg-red-600"></div>
                </div>
            </div>
        </div>
    </div>
</div>
