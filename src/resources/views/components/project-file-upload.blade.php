<form {{ $attributes }} data-project-file-upload @click.stop @submit.prevent>
    @csrf
    <input x-ref="projectFileInput" type="file" accept=".pdf,.docx" multiple hidden @change="submitProjectFiles($el)" aria-label="Upload supporting documents">
    <input x-ref="projectFolderInput" type="file" webkitdirectory multiple hidden @change="submitProjectFiles($el)" aria-label="Upload a supporting folder">
    <p x-cloak x-show="projectFileDragActive" class="pointer-events-none absolute left-1/2 top-3 z-10 w-max max-w-[calc(100%_-_2rem)] -translate-x-1/2 rounded-lg bg-brand px-3 py-2 text-center text-sm font-semibold text-white shadow-sm" x-text="Number($el.form?.dataset.projectUploadFolder || $el.parentElement.dataset.projectUploadFolder) ? 'Drop to upload here' : 'Drop to upload to Supporting files'"></p>
</form>
