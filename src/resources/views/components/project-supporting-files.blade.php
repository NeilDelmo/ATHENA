@props(['topic'])

<section x-show="activeCategory === 'supporting_files'" aria-label="Supporting files">
    <h3 class="mb-3 text-lg font-semibold text-slate-950 dark:text-white" x-text="documentFolderPath.at(-1)?.name || 'Supporting files'"></h3>
    <div :class="view === 'grid' ? 'workspace-items-grid' : 'workspace-items-list'">
        <template x-for="folder in supportingFolders" :key="folder.id">
            <x-project-upload-folder :symbol="'project-files-folder-'.$topic->id" selected="selectedItem === 'upload-folder:' + folder.id" select="selectItem('upload-folder:' + folder.id)" />
        </template>
        <template x-for="file in supportingFiles" :key="file.key">
            <button type="button" class="workspace-item" :data-project-document-key="file.key"
                :aria-pressed="selectedItem === file.key" :class="{ 'workspace-selected': selectedItem === file.key }"
                :aria-label="'Select file ' + file.title" @click="selectItem(file.key)" @dblclick="previewSupportingFile(file)" @keydown.enter.prevent="previewSupportingFile(file)">
                <template x-if="file.preview_kind === 'image'">
                    <span class="workspace-image-graphic"><img :src="file.thumbnail_url || file.view_url" alt="" loading="lazy" draggable="false"></span>
                </template>
                <template x-if="file.preview_kind !== 'image'">
                    <span class="workspace-file-graphic">
                        <svg aria-hidden="true"><use href="#project-files-file-{{ $topic->id }}" /></svg>
                        <span class="workspace-file-type" :class="{ '!bg-blue-700': file.filename.toLowerCase().endsWith('.docx') }" x-text="file.filename.split('.').pop().toUpperCase()"></span>
                    </span>
                </template>
                <span class="workspace-item-name" x-text="file.filename"></span>
                <span x-show="file.title && file.title !== file.filename" class="workspace-item-meta" x-text="file.title"></span>
            </button>
        </template>
    </div>
    <p x-show="!supportingFolders.length && !supportingFiles.length" class="text-base text-slate-600 dark:text-slate-300">This folder is empty.</p>
</section>
