import { reportLibrary } from './report-library.js';
import { libraryFolderPath, projectLibraryUpload } from './project-library-upload.js';

export function projectDocumentDrawer(config = {}) {
    const display = reportLibrary(config.displayStorageKey);

    return {
        ...display,
        ...projectLibraryUpload(),
        library: config.library || { documents: config.documents || [], categories: [], folders: [], total: 0 },
        documentFolderId: null,
        supportingPreview: null,
        inline: Boolean(config.inline),
        open: Boolean(config.inline),
        activeCategory: config.initialCategory || 'all',
        selectedItem: null,
        menuLabel: 'File actions',
        get supportingCategory() { return this.library.categories?.find(category => category.key === 'supporting_files'); },
        get documentFolderPath() { return libraryFolderPath(this.library.folders || [], this.documentFolderId); },
        get supportingFolders() { return (this.library.folders || []).filter(folder => folder.parent_id === this.documentFolderId); },
        get supportingFiles() {
            return this.library.documents.filter(file => file.category === 'supporting_files' && (file.folder_id ?? null) === this.documentFolderId);
        },
        get selectedSupportingFile() {
            return this.library.documents.find(file => file.category === 'supporting_files' && file.key === this.selectedItem);
        },
        get selectedSupportingFolder() {
            return this.supportingFolders.find(folder => this.selectedItem === 'upload-folder:' + folder.id);
        },
        applyLibraryUpload(topicId, library) {
            if (topicId !== config.topicId) return;
            this.library = library;
            this.$dispatch('project-library-updated', { topicId, count: library.categories.length });
        },
        openDocumentFolder(id) {
            if (id !== null && !this.library.folders?.some(folder => folder.id === id)) return;
            this.documentFolderId = id;
            this.clearSelection();
        },
        upCategory() {
            if (this.documentFolderId) this.openDocumentFolder(this.documentFolderPath.at(-1)?.parent_id ?? null);
            else this.openCategory();
        },
        previewSupportingFile(item) {
            if (!item.view_url) {
                window.location.assign(item.download_url);
                return;
            }
            this.supportingPreview = item;
            this.$dispatch('open-modal', 'project-supporting-preview-' + config.topicId);
        },
        get menuActions() {
            const item = this.library.documents.find(document => document.key === this.selectedItem);
            if (item) return [
                ...(item.view_url ? [{ id: 'preview', label: 'Preview', run: () => {
                    if (item.category === 'supporting_files') this.previewSupportingFile(item);
                    else this.$dispatch('open-modal', `project-${config.topicId}-${item.key}`);
                } }] : []),
                { id: 'download', label: 'Download', href: item.download_url, download: item.filename },
            ];
            if (this.selectedSupportingFolder) {
                return [{ id: 'open', label: 'Open folder', run: () => this.openDocumentFolder(this.selectedSupportingFolder.id) }];
            }
            return this.selectedItem?.startsWith('category:')
                ? [{ id: 'open', label: 'Open folder', run: () => this.openCategory(this.selectedItem.slice(9)) }]
                : [];
        },
        prepareContextMenu(event) {
            const item = event.target?.closest?.('[data-project-document-key]');
            const category = event.target?.closest?.('[data-project-file-category]');
            const folder = event.target?.closest?.('[data-project-upload-folder]');
            if (item) this.selectItem(item.dataset.projectDocumentKey);
            else if (folder) this.selectItem('upload-folder:' + folder.dataset.projectUploadFolder);
            else if (category) this.selectItem(`category:${category.dataset.projectFileCategory}`);
            else if (event.target?.closest?.('[data-library-view-surface]')) this.clearSelection();
        },
        init() {
            display.init.call(this);
            if (this.inline) return;
            this.$watch('open', (isOpen) => {
                document.body.classList.toggle('overflow-hidden', isOpen);

                this.$nextTick(() => {
                    if (isOpen) {
                        this.$refs.closeButton?.focus();
                    }
                });
            });

            if (this.open) {
                document.body.classList.add('overflow-hidden');
            }
        },
        destroy() {
            if (this.inline) return;
            document.body.classList.remove('overflow-hidden');
        },
        openDrawer(category = 'all') {
            this.openCategory(category);
            this.open = true;
        },
        closeDrawer() {
            if (this.inline) return;
            this.open = false;
            this.$nextTick(() => this.$refs.trigger?.focus());
        },
        selectItem(key) {
            this.selectedItem = key;
        },
        clearSelection() {
            this.selectedItem = null;
            this.itemDetailsOpen = false;
        },
        openCategory(category = 'all') {
            this.activeCategory = category;
            this.documentFolderId = null;
            this.clearSelection();
            this.$nextTick?.(() => this.$refs?.browserHeading?.focus());
        },
    };
}
