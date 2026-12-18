import { guardUploadNavigation, newUploadId, uploadRequest } from './file-upload.js';

const maxEntries = 5000;
const maxBatchBytes = 30 * 1024 * 1024;

async function readSelection(roots) {
    const folders = [];
    const files = [];
    function append(file, path) {
        if (!file) throw new Error('A selected item could not be read. Select the folder again.');
        files.push({ file, path });
    }
    async function visit(item, parent = '', depth = 1) {
        if (!item) throw new Error('A selected item could not be read. Select it again.');
        if (folders.length + files.length >= maxEntries || depth > 12) {
            throw new Error('Choose up to 5,000 items with a folder depth of 12 levels.');
        }
        const path = parent ? parent + '/' + item.name : item.name;
        if (item.kind === 'directory' || item.isDirectory) {
            folders.push(path);
            if (item.kind === 'directory') {
                for await (const child of item.values()) await visit(child, path, depth + 1);
            } else {
                const reader = item.createReader();
                for (;;) {
                    const children = await new Promise((resolve, reject) => reader.readEntries(resolve, reject));
                    if (!children.length) break;
                    for (const child of children) await visit(child, path, depth + 1);
                }
            }
        } else if (item.isFile) {
            append(await new Promise((resolve, reject) => item.file(resolve, reject)), path);
        } else if (item.kind === 'file') {
            append(await item.getFile(), path);
        } else {
            append(item, item.webkitRelativePath || path);
        }
    }
    for (const root of roots) await visit(root);
    return { folders, files };
}

export { readSelection };

export function libraryFolderPath(folders, folderId) {
    const byId = new Map(folders.map(folder => [folder.id, folder]));
    const path = [];
    const seen = new Set();
    while (byId.has(folderId) && !seen.has(folderId)) {
        const folder = byId.get(folderId);
        path.unshift(folder);
        seen.add(folderId);
        folderId = folder.parent_id;
    }
    return path;
}

function droppedItems(transfer) {
    const items = Array.from(transfer.items || []).filter(item => item.kind === 'file');
    if (!items.length) return Array.from(transfer.files);
    return items.map(item => item.getAsEntry?.() || item.webkitGetAsEntry?.() || item.getAsFile());
}

function batches(files, received) {
    const ready = new Set(received);
    const result = [];
    let batch = { files: [], bytes: 0 };
    for (const [slot, entry] of files.entries()) {
        if (ready.has(slot)) continue;
        if (batch.files.length === 10 || (batch.files.length && batch.bytes + entry.file.size > maxBatchBytes)) {
            result.push(batch);
            batch = { files: [], bytes: 0 };
        }
        batch.files.push([slot, entry.file]);
        batch.bytes += entry.file.size;
    }
    if (batch.files.length) result.push(batch);
    return result;
}

async function responseData(response) {
    if (response.status === 204) return null;
    const data = await response.json().catch(() => null);
    if (response.ok && data) return data;
    const message = Object.values(data?.errors || {}).flat()[0] || data?.message;
    const error = new Error(response.status === 419 || response.status === 401
        ? 'Your session expired. Sign in again before retrying.'
        : message || 'The upload could not be confirmed. Try again.');
    error.status = response.status;
    throw error;
}

async function uploadJson(operation, path, method, data, signal) {
    const deadline = AbortSignal.timeout?.(method === 'POST' ? 120000 : 30000);
    const requestSignal = signal && deadline && AbortSignal.any ? AbortSignal.any([signal, deadline]) : signal || deadline;
    const response = await fetch(operation.url + path, {
        method, credentials: 'same-origin', signal: requestSignal,
        headers: { ...operation.headers, 'Content-Type': 'application/json' },
        body: data ? JSON.stringify(data) : undefined,
    });
    return responseData(response);
}

export function projectLibraryUpload() {
    let operation = null;
    const isFileDrag = event => Array.from(event.dataTransfer?.types || []).includes('Files');
    const dropForm = event => event.target.closest('[data-project-file-surface]')?.querySelector('[data-project-file-upload]');

    return {
        projectFileDragActive: false,
        uploadBusy: false,
        projectUploadStatus: null,
        projectFileDragOver(event) {
            if (!isFileDrag(event)) return;
            event.preventDefault();
            event.stopPropagation();
            this.projectFileDragActive = Boolean(dropForm(event) && !this.uploadBusy);
            event.dataTransfer.dropEffect = this.projectFileDragActive ? 'copy' : 'none';
        },
        projectFileDrop(event) {
            if (!isFileDrag(event)) return;
            event.preventDefault();
            event.stopPropagation();
            this.projectFileDragActive = false;
            const form = dropForm(event);
            if (!form || this.uploadBusy) return;
            const roots = droppedItems(event.dataTransfer);
            return this.prepareLibraryUpload(form, () => readSelection(roots));
        },
        submitProjectFiles(input) {
            const files = Array.from(input.files);
            input.value = '';
            if (files.length) return this.prepareLibraryUpload(input.form, () => readSelection(files), input.webkitdirectory);
        },
        pickProjectFolder(input) {
            if (this.uploadBusy || !input) return;
            if (!globalThis.showDirectoryPicker) {
                if (!operation) this.projectUploadStatus = { message: 'Drop a folder to include empty subfolders with this browser.', phase: 'information' };
                input.click();
                return;
            }
            return this.prepareLibraryUpload(input.form, async () => readSelection([await globalThis.showDirectoryPicker()]));
        },
        async prepareLibraryUpload(form, read, limitedPicker = false) {
            if (this.uploadBusy) return;
            const key = newUploadId();
            const next = {
                key, topicId: Number(form.dataset.projectUploadTopic), folderId: Number(form.dataset.projectUploadFolder) || null,
                url: form.action.replace('__UPLOAD__', key),
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
            };
            const previous = operation;
            this.uploadBusy = true;
            this.projectUploadStatus = { message: 'Reading selection…', phase: 'reading' };
            try {
                const selection = await read();
                if (!selection.files.length && !selection.folders.length) {
                    throw new Error('Select a folder with the folder picker, or drop it directly into the file pane.');
                }
                if (previous) void uploadJson(previous, '', 'DELETE').catch(() => {});
                operation = { ...next, ...selection, limitedPicker };
            } catch (error) {
                this.uploadBusy = false;
                if (previous) {
                    this.projectUploadStatus = { message: previous.message, phase: 'error', retry: true };
                } else {
                    this.projectUploadStatus = error.name === 'AbortError' ? null
                        : { message: error.message || 'The selection could not be read.', phase: 'error' };
                }
                return;
            }
            return this.transferLibraryUpload();
        },
        async transferLibraryUpload() {
            const current = operation;
            if (!current) return;
            if (current.controller && this.uploadBusy) return;
            const controller = new AbortController();
            current.controller = controller;
            const releaseNavigation = guardUploadNavigation();
            this.uploadBusy = true;
            this.projectUploadStatus = { message: 'Starting upload…', phase: 'uploading', cancellable: true };
            try {
                const manifest = {
                    folder_id: current.folderId, folders: current.folders,
                    files: current.files.map(({ path, file }) => ({ path, size: file.size })),
                };
                const result = await uploadJson(current, '', 'PUT', manifest, controller.signal);
                if (!['pending', 'completed'].includes(result?.state) || !Array.isArray(result.received)) {
                    throw new Error('The upload could not be initialized. Try again.');
                }
                if (result.state !== 'completed') {
                    const remaining = batches(current.files, result.received);
                    const bytes = current.files.reduce((total, entry) => total + entry.file.size, 0);
                    let sent = bytes - remaining.reduce((total, batch) => total + batch.bytes, 0);
                    for (const batch of remaining) {
                        const body = new FormData();
                        for (const [slot, file] of batch.files) body.append('documents[' + slot + ']', file);
                        const response = await uploadRequest(current.url + '/files', {
                            method: 'POST', body, headers: current.headers, signal: controller.signal, timeout: 180000,
                        }, {
                            root: false,
                            onProgress: progress => {
                                if (operation !== current) return;
                                const transferred = progress.total ? Math.min(1, progress.loaded / progress.total) * batch.bytes : 0;
                                const percent = Math.min(99, Math.floor((sent + transferred) * 100 / bytes));
                                this.projectUploadStatus = {
                                    phase: 'uploading', percent, cancellable: true,
                                    message: progress.phase === 'retrying' ? 'Connection interrupted. Retrying…' : 'Uploading… ' + percent + '%',
                                };
                            },
                        });
                        await responseData(response);
                        sent += batch.bytes;
                    }
                }
                this.projectUploadStatus = { message: 'Verifying and saving files…', phase: 'saving' };
                const library = await uploadJson(current, '/complete', 'POST', null, controller.signal);
                if (operation !== current) return;
                if (!Array.isArray(library?.documents) || !Array.isArray(library.categories) || !Array.isArray(library.folders)) {
                    throw new Error('The save could not be confirmed. Retry to refresh the library.');
                }
                this.applyLibraryUpload(current.topicId, library);
                operation = null;
                const count = current.files.length;
                const message = count ? count + (count === 1 ? ' file uploaded.' : ' files uploaded.') : 'Folders uploaded.';
                this.projectUploadStatus = {
                    message: current.limitedPicker ? message + ' Drop folders to include empty subfolders in this browser.' : message,
                    phase: 'saved', key: current.key,
                };
                setTimeout(() => {
                    if (this.projectUploadStatus?.key === current.key) this.projectUploadStatus = null;
                }, 5000);
            } catch (error) {
                if (operation !== current) return;
                current.message = error.message || 'The upload could not be confirmed. Try again.';
                this.projectUploadStatus = {
                    message: current.message, phase: 'error',
                    retry: ![403, 404, 413, 422].includes(error.status),
                    cancellable: this.projectUploadStatus.phase !== 'saving' || [409, 422].includes(error.status),
                };
            } finally {
                releaseNavigation();
                if (operation === current || !operation) this.uploadBusy = false;
                current.controller = null;
            }
        },
        async cancelLibraryUpload() {
            const current = operation;
            if (!current || this.projectUploadStatus.phase === 'saving') return;
            operation = null;
            current.controller?.abort();
            this.uploadBusy = false;
            this.projectUploadStatus = null;
            await uploadJson(current, '', 'DELETE').catch(() => {});
        },
    };
}
