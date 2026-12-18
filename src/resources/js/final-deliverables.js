import { loadPdfJs } from './pdf-annotation-workspace';

export function finalDeliverables(openForm = null) {
    return {
        openForm,
        previewFile: null,

        preview(file) {
            this.previewFile = file;
            this.$dispatch('open-modal', 'final-pdf-preview');
        },

        toggleForm(type) {
            this.openForm = this.openForm === type ? null : type;
        },

        closeForm() {
            const trigger = document.getElementById('final-toggle-' + this.openForm);
            this.openForm = null;
            trigger?.focus();
        },
    };
}

export function deliverableUpload() {
    return {
        selected: null,
        error: '',

        select(input) {
            this.destroy();
            this.error = '';
            const file = input.files[0];
            if (!file) return;

            if (!/\.pdf$/i.test(file.name) || (file.type && file.type !== 'application/pdf')) {
                this.error = 'Choose a PDF file.';
            } else if (file.size > 25 * 1024 * 1024) {
                this.error = 'Choose a PDF up to 25 MB.';
            }
            if (this.error) {
                input.value = '';
                return;
            }

            const url = URL.createObjectURL(file);
            this.selected = { filename: file.name, url, download: url };
        },

        clearSelection() {
            this.$refs.documentInput.value = '';
            this.destroy();
            this.$nextTick(() => this.$refs.documentInput.focus());
        },

        destroy() {
            if (this.selected) URL.revokeObjectURL(this.selected.url);
            this.selected = null;
        },
    };
}

export function deliverableThumbnail(url) {
    let observer;
    let task;
    let disposed = false;

    return {
        rendered: false,

        init() {
            observer = new IntersectionObserver(([entry]) => {
                if (!entry.isIntersecting || disposed) return;
                observer.disconnect();
                void this.renderPage();
            });
            observer.observe(this.$el);
        },

        async renderPage() {
            try {
                const pdfJs = await loadPdfJs();
                if (disposed) return;
                task = pdfJs.getDocument({ url, withCredentials: true });
                const pdf = await task.promise;
                const page = await pdf.getPage(1);
                if (disposed) return;
                const bounds = page.getViewport({ scale: 1 });
                const viewport = page.getViewport({ scale: Math.min(128 / bounds.width, 160 / bounds.height) });
                const canvas = this.$refs.cover;
                canvas.width = Math.ceil(viewport.width);
                canvas.height = Math.ceil(viewport.height);
                await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                if (!disposed) this.rendered = true;
            } catch {
                // Keep the file icon if the cover cannot be rendered. The full viewer handles retries.
            } finally {
                this.release();
            }
        },

        release() {
            task?.destroy().catch(() => {});
            task = null;
        },

        destroy() {
            disposed = true;
            observer?.disconnect();
            this.release();
        },
    };
}
