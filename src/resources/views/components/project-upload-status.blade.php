<div x-cloak x-show="projectUploadStatus" data-project-upload-status
    class="flex flex-wrap items-center gap-3 border-b border-slate-200 px-4 py-2 text-sm dark:border-slate-700"
    :class="projectUploadStatus?.phase === 'error' ? 'text-red-700 dark:text-red-300' : 'text-slate-700 dark:text-slate-200'">
    <p role="status" x-text="projectUploadStatus?.message"></p>
    <progress x-show="projectUploadStatus?.percent !== undefined" :value="projectUploadStatus?.percent ?? 0" max="100" aria-label="Upload progress" class="w-24 accent-brand"></progress>
    <button x-show="projectUploadStatus?.retry" type="button" class="workspace-secondary" @click="transferLibraryUpload()">Retry</button>
    <button x-show="projectUploadStatus?.cancellable" type="button" class="workspace-secondary" @click="cancelLibraryUpload()">Cancel</button>
</div>
