@props(['uploadWhen' => 'true'])

<div data-project-new-menu x-data="{ newMenuOpen: false }" :data-menu-open="newMenuOpen ? 'true' : null" class="relative shrink-0"
    @click.outside="newMenuOpen = false" @focusout="if (!$el.contains($event.relatedTarget)) newMenuOpen = false"
    @keydown.escape="if (newMenuOpen) { $event.stopPropagation(); newMenuOpen = false; $refs.projectNewTrigger.focus() }">
    <button type="button" x-ref="projectNewTrigger" data-project-new-trigger class="workspace-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        :aria-expanded="newMenuOpen" @click="newMenuOpen = !newMenuOpen">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
        New
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
    </button>
    <div x-cloak x-show="newMenuOpen" class="absolute left-0 top-full z-30 mt-1.5 w-48 rounded-lg border border-slate-200 bg-white p-1.5 shadow-lg dark:border-slate-700 dark:bg-slate-900"
        @click="newMenuOpen = false; $refs.projectNewTrigger.focus()">
        {{ $slot }}
        <button type="button" class="project-new-action" x-show="{{ $uploadWhen }}" :disabled="uploadBusy" @click="$refs.projectFileInput?.click()">
            <x-report-library-icon name="upload" class="!size-5" />
            File upload
        </button>
        <button type="button" class="project-new-action" x-show="{{ $uploadWhen }}" :disabled="uploadBusy" @click="pickProjectFolder($refs.projectFolderInput)">
            <x-report-library-icon name="upload" class="!size-5" />
            Folder upload
        </button>
    </div>
</div>
