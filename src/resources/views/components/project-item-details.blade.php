<aside {{ $attributes->class(['project-library-details-pane project-item-details-pane min-w-0']) }}
    x-cloak data-item-details-pane :data-item-details-open="itemDetailsOpen ? 'true' : null"
    aria-label="Item details">
    <header class="mb-3 flex items-center justify-between gap-3 border-b border-slate-200 pb-2 dark:border-slate-700">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">Details</h3>
        <button type="button" class="workspace-icon" data-item-details-close aria-label="Close item details" @click="dismissItemDetails($el)">
            <span aria-hidden="true" class="text-2xl leading-none">&times;</span>
        </button>
    </header>

    {{ $slot }}
</aside>
