@props(['symbol', 'selected', 'select'])

<button type="button" class="workspace-item" :data-project-upload-folder="folder.id"
    :class="{ 'workspace-selected': {{ $selected }} }" :aria-pressed="{{ $selected }}"
    :aria-label="'Select folder ' + folder.name" @click.stop="{{ $select }}" @dblclick.stop="openDocumentFolder(folder.id)"
    @keydown.enter.prevent="openDocumentFolder(folder.id)">
    <svg class="workspace-item-graphic" aria-hidden="true"><use href="#{{ $symbol }}" /></svg>
    <span class="workspace-item-name" x-text="folder.name"></span>
</button>
