
import { Alpine, Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';
import registerLazyAlpineComponent from './lazy-alpine-component';
import Swal from './proposal-dialog';
import { researchAssistantHistory } from './research-assistant-history';
import { researchAssistantContexts } from './research-assistant-contexts';
import { researchAssistantCitations, researchAssistantSourcePreview } from './research-assistant-citations';
import { researchAssistantReview } from './research-assistant-review';
import { normalizeAssistantLiterature, researchAssistantLiterature, serializeAssistantLiterature } from './research-assistant-literature';
import { disseminationAction, disseminationSearchRequest, disseminationSearchReply, researchAssistantDissemination } from './research-assistant-dissemination';
import { literatureInsertionHandoff, sameOriginPaperUrl } from './research-assistant-paper-insertion';
import { normalizeAssistantProposalChanges, proposalChangeHandoff, researchAssistantProposalChanges, serializeAssistantProposalChanges } from './research-assistant-proposal-changes';
import { proposalPaperAssistantChanges } from './proposal-paper-assistant-changes';
import { assistantReportEditor } from './assistant-report-editor';
import { currentPageReportContext, normalizeAssistantReportChanges, reportChangeHandoff, reportContext, researchAssistantReportChanges } from './research-assistant-report-changes';
import { createManilaClock } from './manila-clock';
import { initializeWorkspaceSwitching } from './workspace-switching';
import { journalFinder } from './journal-finder';
import { projectDissemination } from './project-dissemination';
import 'sweetalert2/dist/sweetalert2.min.css';
import { addCalendarMonths } from './proposal-draft-dates';
import { proposalPreviewWorkspace } from './proposal-preview-workspace';

import { proposalPaperPreviewWorkspace } from './proposal-paper-workspace';
import { documentWritingToolbar } from './document-writing-toolbar';
import { quarterlyReportForm } from './quarterly-report-form';
import { rmsQuarterlyReportForm } from './rms-quarterly-report-form';
import { reportLibrary } from './report-library';
import { collegeReportLibrary } from './college-report-library';
import { researchManualReader } from './research-manual-reader';
import { proposalAssessmentPreview } from './proposal-assessment-preview';
import { reportPaperPreview } from './report-paper-preview';
import { curriculumVitaePaperWorkspace } from './curriculum-vitae-workspace';
import { commentResponsePaperPreview } from './comment-response-paper-preview';
import '../css/proposal-paper-workspace.css';
import '../css/project-workspace.css';
import '../css/secretary-workspace.css';
import '../css/report-library.css';
import initializeAnnouncementImageUploads from './announcement-image-upload';
import { projectDocumentDrawer } from './project-document-drawer';
import { finalDeliverables, deliverableUpload, deliverableThumbnail } from './final-deliverables';
import { projectStatusManager } from './project-status-manager';
import { projectWorkspace, projectRecordsPage } from './project-workspace';
import { proposalSignedUploads } from './proposal-signed-uploads';
import { signatoryDefaultBoard } from './signatory-default-board';
import registerPdfAnnotationWorkspace, { synchronizePdfReadingAccount } from './pdf-annotation-workspace';
import { initializeFileUploads, submitFileUploadForm, uploadRequest } from './file-upload';
import initializeTopicLiveStatus from './topic-live-status';
import '../css/file-upload.css';
import initializeResearchCallCarousels from './research-call-carousel';
import initializeResearchCallPosterPreviews from './research-call-poster-preview';
import initializeRevisionTargetFocus from './revision-target-focus';
import initProposalSubmissionReadiness from './proposal-submission-readiness';
import initializeProposalPdfPreparation from './proposal-pdf-preparation';
import initializeResearchManualChecks from './research-manual-checks';
import { isEmbeddedRevisionEditor, embeddedRevisionFileSaved } from './revision-editor-context';
import {
    filterWorkspacePeople,
    formatPersonName,
    personInitials,
} from './proposal-people';
import { mirrorSemanticEditorHtml, notifySemanticEditorInput, proposalCitationField, proposalCitationSelection, proposalCitationLocator, synchronizeCitationMarkerLabels } from './proposal-semantic-editor';
import { buildLiteratureSearchPayload, fetchLiteratureSearch } from './proposal-literature-search';
import {
    escapeAssistantHtml,
    formatAssistantMarkdown,
    formatAssistantReview,
    safeAssistantSourceUrl,
    stripAssistantGroundingFooter,
} from './research-assistant-markdown';
import {
    assistantDocumentAction,
    assistantDocumentQuery,
    assistantWorkflowScope,
    defaultAssistantContextId,
    redactAssistantText,
} from './research-assistant-context';
import { activeBackgroundAutoSave, activeProposalPaperAutoSave, autoSaveHasPendingChanges, autoSaveHasStaleVersionError, autoSaveValidationMessage, finishProposalPaperAutoSave, formControlsAreComplete } from './proposal-paper-autosave';

window.Alpine = Alpine;
Alpine.data('documentWritingToolbar', (config = {}) => ({ ...documentWritingToolbar(), ...config }));
Alpine.data('quarterlyReportForm', quarterlyReportForm);
Alpine.data('rmsQuarterlyReportForm', rmsQuarterlyReportForm);
Alpine.data('reportLibrary', reportLibrary);
Alpine.data('collegeReportLibrary', collegeReportLibrary);
Alpine.data('researchManualReader', researchManualReader);
Alpine.data('researchAssistantCitations', researchAssistantCitations);
Alpine.data('assistantReportEditor', (config) => assistantReportEditor(config, {
    sanitizeHtml: sanitizedSemanticHtml, resolveChange: resolveAssistantReportChange, handoff: assistantReportChangeHandoff,
}));

const sidebarStorageKey = 'athena-sidebar-open';

function storedSidebarPreference() {
    try {
        const value = sessionStorage.getItem(sidebarStorageKey);

        return value === null ? null : value === 'true';
    } catch {
        return null;
    }
}

function storeSidebarPreference(isOpen) {
    try {
        sessionStorage.setItem(sidebarStorageKey, String(isOpen));
    } catch {
        // The sidebar remains usable when session storage is unavailable.
    }
}

Alpine.store('sidebar', {
    open: window.innerWidth >= 640 ? (storedSidebarPreference() ?? true) : false,
    currentPath: window.location.pathname,

    setOpen(isOpen) {
        this.open = Boolean(isOpen);
        document.documentElement.dataset.sidebarCollapsed = String(window.innerWidth >= 640 && !this.open);
        storeSidebarPreference(this.open);
    },

    syncLocation() {
        this.currentPath = window.location.pathname;
    },
});

Alpine.store('researchSupport', {
    active: null,
    page: null,
    defaultTool: 'rrl-finder',
    positions: {},

    mount(tablist, defaultTool) {
        this.page = location.pathname + location.search;
        this.defaultTool = defaultTool;
        this.active = null;
        this.positions = {};
        this.sync(tablist);
    },

    follow(event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;

        const link = event.currentTarget;
        event.preventDefault();
        if (link.pathname !== window.location.pathname) {
            Livewire.navigate(link.href);
            return;
        }

        // Keep the current project query and the mounted search and library views.
        this.select(link.hash.slice(1));
    },

    select(tool) {
        if (tool !== this.active) window.location.hash = tool;
    },

    handleHistory(event) {
        // Livewire's first history entry can otherwise replace the entire page on Back.
        const { history, url } = event.detail;
        if (history && url.pathname + url.search === this.page) {
            event.preventDefault();
        }
    },

    async sync(tablist) {
        if (location.pathname + location.search !== this.page) return;

        const tracker = location.hash === '#journal-submissions';
        const requested = tracker ? 'journal-finder' : location.hash.slice(1);
        const tabs = Array.from(tablist.querySelectorAll('[role="tab"]'));
        const tab = tabs.find(item => item.getAttribute('aria-controls') === requested)
            ?? tabs.find(item => item.getAttribute('aria-controls') === this.defaultTool);
        const tool = tab.getAttribute('aria-controls');
        if (tool === this.active) return;

        if (this.active) this.positions[this.active] = window.scrollY;
        this.active = tool;

        // x-show schedules its own frame. Restore after it has exposed the full panel height.
        await Alpine.nextTick();
        requestAnimationFrame(() => {
            if (this.active !== tool || !tab.isConnected) return;

            tablist.scrollLeft = tab.offsetLeft - (tablist.clientWidth - tab.offsetWidth) / 2;
            const target = tracker && document.getElementById('journal-submissions');
            if (target) {
                target.scrollIntoView({ block: 'start', behavior: 'instant' });
            } else {
                window.scrollTo({ top: this.positions[tool] ?? 0, behavior: 'instant' });
            }
        });
    },

    moveFocus(event) {
        if (event.altKey || event.ctrlKey || event.metaKey) return;

        const tabs = Array.from(event.currentTarget.querySelectorAll('[role="tab"]'));
        const index = tabs.indexOf(event.target);
        const target = {
            ArrowRight: (index + 1) % tabs.length,
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];
        if (target === undefined) return;

        event.preventDefault();
        tabs[target].click();
        tabs[target].focus({ preventScroll: true });
    },
});

Alpine.data('journalFinder', journalFinder);
Alpine.data('projectDissemination', projectDissemination);
Alpine.data('projectDocumentDrawer', projectDocumentDrawer);
Alpine.data('finalDeliverables', finalDeliverables);
Alpine.data('deliverableUpload', deliverableUpload);
Alpine.data('deliverableThumbnail', deliverableThumbnail);
Alpine.data('projectStatusManager', projectStatusManager);
Alpine.data('projectWorkspace', projectWorkspace);
Alpine.data('projectRecordsPage', projectRecordsPage);
Alpine.data('proposalSignedUploads', proposalSignedUploads);
Alpine.data('signatoryDefaultBoard', signatoryDefaultBoard);
Alpine.data('researchSecretaryPicker', (config = {}) => ({
    candidates: Array.isArray(config.candidates) ? config.candidates : [],
    selectedId: config.selectedId || '',
    query: '',
    open: false,
    filteredCandidates() {
        const query = String(this.query || '').trim().toLowerCase();

        return this.candidates.filter((candidate) => {
            if (!query) return true;

            return [candidate.name, candidate.email, candidate.college]
                .some((value) => String(value || '').toLowerCase().includes(query));
        });
    },
    initials(name) {
        return String(name || 'RS')
            .trim()
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('');
    },
    select(id) {
        this.selectedId = id;
        this.$nextTick(() => this.$refs.form.submit());
    },
    clearSelection() {
        this.selectedId = '';
        this.$nextTick(() => this.$refs.form.submit());
    },
}));
Alpine.data('budgetUtilizationForm', (config = {}) => ({
    ...documentWritingToolbar(),
    rows: Array.isArray(config.rows) ? config.rows : [],
    approvedBudget: Number(config.approvedBudget || 0),
    number(value) {
        const parsed = Number.parseFloat(value);

        return Number.isFinite(parsed) ? parsed : 0;
    },
    requestedTotal() {
        return this.rows.reduce((total, row) => total + this.number(row.amount_requested), 0);
    },
    spentTotal() {
        return this.rows.reduce((total, row) => total + this.number(row.actual_amount), 0);
    },
    remainingBudget() {
        return Math.max(0, this.approvedBudget - this.spentTotal());
    },
    utilizationPercentage() {
        return this.approvedBudget > 0 ? (this.spentTotal() / this.approvedBudget) * 100 : 0;
    },
    currency(value) {
        return new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(this.number(value));
    },
}));
window.Swal = Swal;

const themeStorageKey = 'athena-theme';
const legacyThemeKeys = ['athena-auth-theme', 'theme'];
const themeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

function storedThemePreference() {
    try {
        const theme = localStorage.getItem(themeStorageKey);
        return ['dark', 'light'].includes(theme) ? theme : null;
    } catch {
        return null;
    }
}

function clearLegacyThemePreferences() {
    try {
        legacyThemeKeys.forEach((key) => localStorage.removeItem(key));
    } catch {
        // Local storage may be blocked; theme still follows the system default.
    }
}

function resolvedTheme() {
    return storedThemePreference() ?? (themeMediaQuery.matches ? 'dark' : 'light');
}

function applyTheme(theme = resolvedTheme()) {
    document.documentElement.classList.toggle('dark', theme === 'dark');
    document.documentElement.style.colorScheme = theme;
}

function updateThemeToggleLabels() {
    const isDark = document.documentElement.classList.contains('dark');

    document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
        toggle.setAttribute('aria-pressed', String(isDark));
        toggle.setAttribute('title', isDark ? 'Use light theme' : 'Use dark theme');
    });
}

function initializeThemeToggles() {
    clearLegacyThemePreferences();
    applyTheme();

    document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
        if (toggle.dataset.themeToggleReady === 'true') return;

        toggle.dataset.themeToggleReady = 'true';
        toggle.addEventListener('click', () => {
            const nextTheme = document.documentElement.classList.contains('dark') ? 'light' : 'dark';

            try {
                localStorage.setItem(themeStorageKey, nextTheme);
            } catch {
                // The visible theme can still switch even when it cannot persist.
            }

            clearLegacyThemePreferences();
            applyTheme(nextTheme);
            updateThemeToggleLabels();
        });
    });

    updateThemeToggleLabels();
}

function focusNewFormEntry(form, selector) {
    const field = form?.querySelector(selector);

    if (!(field instanceof HTMLElement)) return;

    const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';

    field.closest('[data-repeatable-entry]')?.scrollIntoView({ behavior, block: 'nearest' });
    field.focus({ preventScroll: true });
}

themeMediaQuery.addEventListener('change', () => {
    if (storedThemePreference()) return;

    applyTheme();
    updateThemeToggleLabels();
});

initializeThemeToggles();
document.addEventListener('livewire:navigated', initializeThemeToggles);

function sanitizedSemanticHtml(value, allowTables = false) {
    const template = document.createElement('template');
    template.innerHTML = String(value || '');
    const escapeHtml = (text) => String(text)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');

    const sanitizeNode = (node) => {
        if (node.nodeType === Node.TEXT_NODE) return escapeHtml(node.textContent || '');
        if (!(node instanceof HTMLElement)) return '';
        if (['SCRIPT', 'STYLE'].includes(node.tagName)) return '';
        if (allowTables && node.tagName === 'TABLE') {
            const rows = [...node.rows].slice(0, 100).map((row) => [...row.cells].slice(0, 12).map((cell) => {
                const tag = cell.tagName.toLowerCase();
                return `<${tag}>${sanitizedSemanticHtml(cell.innerHTML)}</${tag}>`;
            })).filter((cells) => cells.length);
            const columns = Math.max(0, ...rows.map((cells) => cells.length));
            return rows.length ? `<table><tbody>${rows.map((cells) => `<tr>${cells.join('')}${'<td><p><br></p></td>'.repeat(columns - cells.length)}</tr>`).join('')}</tbody></table>` : '';
        }

        const content = [...node.childNodes].map(sanitizeNode).join('');
        const tag = ({
            b: 'strong',
            strong: 'strong',
            i: 'em',
            em: 'em',
            u: 'u',
            br: 'br',
            p: 'p',
            div: 'p',
            ol: 'ol',
            ul: 'ul',
            li: 'li',
            span: 'span',
            ...(allowTables ? { table: 'table', thead: 'thead', tbody: 'tbody', tfoot: 'tbody', tr: 'tr', th: 'th', td: 'td' } : {}),
        })[node.tagName.toLowerCase()];

        if (!tag || ['script', 'style'].includes(node.tagName.toLowerCase())) return content;
        if (tag === 'br') return '<br>';
        if (tag === 'span') {
            const citationSourceId = String(node.getAttribute('data-proposal-citation') || '').trim();
            const locator = String(node.getAttribute('data-proposal-locator') || '').trim().slice(0, 100);

            return /^\d+$/.test(citationSourceId)
                ? `<span data-proposal-citation="${citationSourceId}"${locator ? ` data-proposal-locator="${escapeHtml(locator)}"` : ''} contenteditable="false">${content}</span>`
                : content;
        }

        const managedReferenceId = String(node.getAttribute('data-proposal-managed-reference') || '');
        if (tag === 'p' && /^\d+$/.test(managedReferenceId) && Number(managedReferenceId) > 0) {
            return `<p data-proposal-managed-reference="${managedReferenceId}">${content}</p>`;
        }

        return `<${tag}>${content}</${tag}>`;
    };
    const html = [...template.content.childNodes].map(sanitizeNode).join('');

    if (html.trim()) return html;

    return String(value || '')
        .split(/\r?\n{2,}/)
        .map((paragraph) => `<p>${escapeHtml(paragraph).replace(/\r?\n/g, '<br>')}</p>`)
        .join('');
}

function initializeSemanticEditors() {
    document.querySelectorAll('[data-semantic-editor]').forEach((textarea) => {
        if (!(textarea instanceof HTMLTextAreaElement) || textarea.dataset.semanticEditorReady === 'true' || textarea.closest('[x-ignore]')) return;
        const detailedWorkspace = textarea.closest('[data-detailed-proposal-workspace][x-data^="proposalDraftDetailedProposal("]');
        if (detailedWorkspace && typeof Alpine.$data(detailedWorkspace).detailedProposalFingerprint !== 'function') return;

        textarea.dataset.semanticEditorReady = 'true';
        const largeEditor = textarea.dataset.semanticEditorSize === 'large';
        const sharedToolbar = Boolean(textarea.closest('[data-detailed-proposal-workspace]'));
        const usesSharedControls = sharedToolbar || Boolean(textarea.closest('[data-document-writing-workspace]'));
        const container = document.createElement('div');
        container.className = 'proposal-semantic-field mt-2 overflow-hidden rounded-xl border border-gray-300 bg-white shadow-sm focus-within:border-red-600 focus-within:ring-1 focus-within:ring-red-600';
        const toolbar = document.createElement('div');
        toolbar.className = 'flex flex-wrap gap-1 border-b border-gray-200 bg-gray-50 p-2';
        toolbar.setAttribute('aria-label', 'Text formatting');
        const formattingHint = document.createElement('p');
        formattingHint.className = largeEditor
            ? 'basis-full px-2 pb-2 text-sm font-medium leading-6 text-gray-600'
            : 'basis-full px-1 pb-1 text-[11px] font-medium text-gray-500';
        formattingHint.textContent = 'Select text, then choose a format. Changes appear here immediately. Shortcuts: Ctrl/Cmd+B, I, U.';
        toolbar.appendChild(formattingHint);
        const editor = document.createElement('div');
        editor.className = largeEditor
            ? 'semantic-rich-text-editor min-h-48 p-4 text-base leading-7 text-gray-900 outline-none'
            : 'semantic-rich-text-editor min-h-32 p-3 text-sm leading-6 text-gray-900 outline-none';
        if (textarea.closest('[data-detailed-proposal-autosave-form]')) {
            editor.style.setProperty('--proposal-editor-rows', String(Math.max(4, textarea.rows)));
        }
        editor.contentEditable = 'true';
        editor.setAttribute('role', 'textbox');
        editor.setAttribute('aria-multiline', 'true');
        editor.setAttribute('aria-label', textarea.getAttribute('aria-label') || textarea.labels?.[0]?.textContent?.trim() || textarea.name || 'Writing field');
        editor.innerHTML = sanitizedSemanticHtml(textarea.value, sharedToolbar);
        textarea._semanticEditor = editor;
        const actions = [
            ['bold', 'Bold', 'B'],
            ['italic', 'Italic', 'I'],
            ['underline', 'Underline', 'U'],
            ['insertOrderedList', 'Numbered list', '1.'],
            ['insertUnorderedList', 'Bulleted list', '•'],
        ];

        let syncingFromEditor = false;
        const decorateCitations = () => {
            editor.querySelectorAll('[data-proposal-citation]').forEach((marker) => {
                marker.contentEditable = 'false';
                if (sharedToolbar && proposalCitationField(textarea.id)) {
                    marker.setAttribute('role', 'button');
                    marker.setAttribute('tabindex', '0');
                    marker.setAttribute('aria-label', `Edit citation${marker.textContent}`);
                    marker.title = 'Edit citation source or page';
                }
            });
        };
        const sync = () => {
            syncingFromEditor = true;
            decorateCitations();
            mirrorSemanticEditorHtml(textarea, editor, sanitizedSemanticHtml(editor.innerHTML, sharedToolbar), { preserveEditorDom: true });
            notifySemanticEditorInput(textarea);
            syncingFromEditor = false;
        };
        const refreshFromTextarea = () => {
            if (syncingFromEditor) return false;

            const changed = mirrorSemanticEditorHtml(textarea, editor, sanitizedSemanticHtml(textarea.value, sharedToolbar));
            decorateCitations();
            return changed;
        };
        textarea._syncSemanticEditor = refreshFromTextarea;
        textarea.addEventListener('input', refreshFromTextarea);
        const normalize = () => {
            editor.innerHTML = sanitizedSemanticHtml(editor.innerHTML, sharedToolbar);
            sync();
        };
        let savedRange = null;
        const saveSelection = () => {
            const selection = window.getSelection();

            if (!selection?.rangeCount || !editor.contains(selection.getRangeAt(0).commonAncestorContainer)) return;

            savedRange = selection.getRangeAt(0).cloneRange();
        };
        const restoreSelection = () => {
            if (!savedRange || !editor.contains(savedRange.startContainer)) {
                savedRange = document.createRange();
                savedRange.selectNodeContents(editor);
                savedRange.collapse(false);
            }

            const selection = window.getSelection();
            selection?.removeAllRanges();
            selection?.addRange(savedRange);
        };
        const focusWithSelection = () => {
            const range = savedRange?.cloneRange();
            editor.focus();
            savedRange = range;
            restoreSelection();
        };
        const actionButtons = new Map();
        let citationButton = null;
        const inactiveButtonClasses = ['border-gray-300', 'bg-white', 'text-gray-700', 'hover:border-red-700', 'hover:bg-gray-100', 'hover:text-red-700'];
        const activeButtonClasses = ['border-red-600', 'bg-red-600', 'text-white', 'hover:border-red-700', 'hover:bg-red-700', 'hover:text-white'];
        const updateActionButtons = () => {
            actionButtons.forEach((button, command) => {
                const isActive = document.queryCommandState(command);

                button.classList.remove(...inactiveButtonClasses, ...activeButtonClasses);
                button.classList.add(...(isActive ? activeButtonClasses : inactiveButtonClasses));
                button.setAttribute('aria-pressed', String(isActive));
            });

            if (citationButton) {
                const canCite = Boolean(proposalCitationSelection(textarea.id, editor, savedRange));

                citationButton.hidden = false;
                citationButton.disabled = !canCite;
            }
        };

        actions.forEach(([command, label]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = largeEditor
                ? 'min-h-10 rounded-lg border px-3 py-2 text-sm font-semibold shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-1'
                : 'rounded-md border px-2.5 py-1.5 text-xs font-semibold shadow-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-1';
            button.title = label;
            button.setAttribute('aria-label', label);
            button.setAttribute('aria-pressed', 'false');
            button.textContent = label;
            button.classList.add(...inactiveButtonClasses);
            actionButtons.set(command, button);
            button.addEventListener('mousedown', (event) => {
                saveSelection();
                event.preventDefault();
            });
            button.addEventListener('click', () => {
                focusWithSelection();
                document.execCommand(command);
                sync();
                updateActionButtons();
            });
            toolbar.appendChild(button);
        });

        if (proposalCitationField(textarea.id)) {
            const editCitation = (event) => {
                const marker = event.target.closest?.('[data-proposal-citation]');
                if (!sharedToolbar || !marker || !editor.contains(marker)) return;
                if (event.type === 'keydown' && ['Backspace', 'Delete'].includes(event.key)) {
                    event.preventDefault();
                    const range = document.createRange();
                    range.selectNode(marker);
                    editor.focus();
                    const selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);
                    document.execCommand('delete');
                    saveSelection();
                    return;
                }
                if (event.type === 'keydown' && !['Enter', ' '].includes(event.key)) return;
                event.preventDefault();
                const range = document.createRange();
                range.selectNode(marker);
                textarea._semanticCitationRange = range;
                textarea._semanticCitationEditingMarker = marker;
                window.dispatchEvent(new CustomEvent('proposal-cite-selection', {
                    detail: { fieldId: textarea.id, editing: true, sourceId: Number(marker.dataset.proposalCitation), locator: marker.dataset.proposalLocator || '' },
                }));
            };
            editor.addEventListener('click', editCitation);
            editor.addEventListener('keydown', editCitation);
            citationButton = document.createElement('button');
            citationButton.type = 'button';
            citationButton.className = 'rounded-md border border-red-700 bg-white px-2.5 py-1.5 text-xs font-black text-red-800 dark:text-red-200 shadow-sm transition hover:border-red-700 hover:bg-gray-100 dark:border-red-500 dark:bg-slate-900 dark:hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-40';
            citationButton.title = 'Insert a citation at the cursor or after selected text';
            citationButton.setAttribute('aria-label', 'Insert citation');
            citationButton.textContent = 'Insert citation';
            citationButton.hidden = false;
            citationButton.disabled = true;
            citationButton.addEventListener('mousedown', (event) => {
                saveSelection();
                event.preventDefault();
            });
            citationButton.addEventListener('click', () => {
                const citationSelection = proposalCitationSelection(textarea.id, editor, savedRange);

                if (!citationSelection) return;

                textarea._semanticCitationRange = savedRange.cloneRange();
                textarea._semanticCitationEditingMarker = null;
                window.dispatchEvent(new CustomEvent('proposal-cite-selection', {
                    detail: citationSelection,
                }));
            });
            toolbar.appendChild(citationButton);
        }

        ['keyup', 'mouseup', 'focus'].forEach((eventName) => editor.addEventListener(eventName, () => {
            saveSelection();
            updateActionButtons();
        }));
        editor.addEventListener('input', () => {
            sync();
            updateActionButtons();
        });
        editor.addEventListener('blur', () => {
            if (!usesSharedControls) normalize();
        });
        editor.addEventListener('keydown', (event) => {
            if (!event.ctrlKey && !event.metaKey) return;

            const commands = {
                b: 'bold',
                i: 'italic',
                u: 'underline',
            };
            const command = commands[event.key.toLowerCase()];

            if (!command) return;

            event.preventDefault();
            saveSelection();
            document.execCommand(command);
            sync();
            updateActionButtons();
        });
        editor.addEventListener('paste', (event) => {
            event.preventDefault();
            const clipboard = event.clipboardData;
            const value = clipboard?.getData('text/html') || clipboard?.getData('text/plain') || '';
            document.execCommand('insertHTML', false, sanitizedSemanticHtml(value, sharedToolbar));
            sync();
        });

        textarea.classList.add('hidden');
        textarea.insertAdjacentElement('afterend', container);
        container.append(...(usesSharedControls ? [editor] : [toolbar, editor]));
        textarea._semanticApi = {
            saveSelection,
            restoreSelection,
            selection: () => savedRange && editor.contains(savedRange.startContainer) && editor.contains(savedRange.endContainer) ? savedRange : null,
            canCite: Boolean(citationButton),
            cite: () => { updateActionButtons(); citationButton?.click(); },
            execute(command, value = null) {
                focusWithSelection();
                document.execCommand(command, false, value);
                saveSelection();
                editor.dispatchEvent(new Event('input', { bubbles: true }));
                updateActionButtons();
            },
        };
        decorateCitations();
    });
}

window.insertProposalCitationMarker = (fieldId, sourceLinkId, referenceNumber, locator = '') => {
    const textarea = document.getElementById(fieldId);

    if (!Number.isInteger(Number(sourceLinkId)) || Number(sourceLinkId) < 1
        || !Number.isInteger(referenceNumber) || referenceNumber < 1
        || !(textarea instanceof HTMLTextAreaElement)
        || !(textarea._semanticEditor instanceof HTMLElement)
        || !(textarea._semanticCitationRange instanceof Range)) {
        return false;
    }

    const range = textarea._semanticCitationRange.cloneRange();

    if (!proposalCitationSelection(fieldId, textarea._semanticEditor, range)) return false;

    const marker = document.createElement('span');
    marker.dataset.proposalCitation = String(sourceLinkId);
    const normalizedLocator = proposalCitationLocator(locator);
    if (normalizedLocator) marker.dataset.proposalLocator = normalizedLocator;
    marker.textContent = ` [${referenceNumber}${normalizedLocator ? `, ${normalizedLocator}` : ''}]`;
    const editingMarker = textarea._semanticCitationEditingMarker;
    if (editingMarker && (!editingMarker.isConnected || !textarea._semanticEditor.contains(editingMarker))) return false;
    if (editingMarker) range.selectNode(editingMarker);
    else range.collapse(false);
    textarea._semanticEditor.focus();
    const selection = window.getSelection();
    selection?.removeAllRanges();
    selection?.addRange(range);
    if (!document.execCommand('insertHTML', false, `${marker.outerHTML}${editingMarker ? '' : '&nbsp;'}`)) return false;
    textarea._semanticCitationEditingMarker = null;
    textarea._semanticApi?.saveSelection();
    textarea._semanticCitationRange = selection.getRangeAt(0).cloneRange();
    textarea._semanticEditor.dispatchEvent(new Event('input', { bubbles: true }));

    return true;
};

window.syncProposalCitationMarkers = (fieldId, referenceNumbers) => {
    const textarea = document.getElementById(fieldId);

    if (!(textarea instanceof HTMLTextAreaElement) || !(textarea._semanticEditor instanceof HTMLElement)) return;

    const changed = synchronizeCitationMarkerLabels(
        textarea._semanticEditor.querySelectorAll('[data-proposal-citation]'),
        referenceNumbers,
    );

    if (changed) textarea._semanticEditor.dispatchEvent(new Event('input', { bubbles: true }));
};

window.removeProposalCitationMarkers = (fieldId, sourceLinkId) => {
    const textarea = document.getElementById(fieldId);

    if (!(textarea instanceof HTMLTextAreaElement) || !(textarea._semanticEditor instanceof HTMLElement)) return;

    textarea._semanticEditor.querySelectorAll('[data-proposal-citation]').forEach((marker) => {
        if (String(marker.getAttribute('data-proposal-citation')) === String(sourceLinkId)) marker.remove();
    });
    textarea._semanticEditor.dispatchEvent(new Event('input', { bubbles: true }));
};

const semanticEditorObserver = new MutationObserver((mutations) => {
    const addedSemanticEditor = mutations.some(({ addedNodes }) => [...addedNodes].some((node) => (
        node instanceof HTMLTextAreaElement
            ? node.matches('[data-semantic-editor]')
            : node instanceof HTMLElement && node.querySelector('[data-semantic-editor]')
    )));

    if (!addedSemanticEditor) return;

    initializeSemanticEditors();
});

semanticEditorObserver.observe(document.documentElement, { childList: true, subtree: true });

function currentPaperEditor() {
    return document.querySelector('[data-paper-editor]');
}

function paperEditorHasUnsavedChanges(editor) {
    if (!editor
        || editor.dataset.paperSubmitting === 'true'
        || editor.dataset.paperDiscarding === 'true') {
        return false;
    }

    if (editor.dataset.paperDirty === 'true') return true;
    if (editor.hasAttribute('x-ignore')) return false;

    const configuration = activeProposalPaperAutoSave(editor.dataset);
    const state = window.Alpine?.$data?.(editor);
    const form = editor?.querySelector('[data-paper-form]');

    return form instanceof HTMLFormElement
        && autoSaveHasPendingChanges(state, form, configuration);
}

function suppressPaperEditorAutoSaveWarnings(editor) {
    if (!editor) return;

    editor.dataset.paperDirty = 'false';
    editor.dataset.paperDiscarding = 'true';
}

function autoSaveMethodForPaperEditor(editor) {
    return activeProposalPaperAutoSave(editor?.dataset)?.saveMethod || null;
}

async function finishPaperEditorAutoSave(editor) {
    const configuration = activeProposalPaperAutoSave(editor?.dataset);
    const state = window.Alpine?.$data?.(editor);
    const form = editor?.querySelector('[data-paper-form]');

    if (!(form instanceof HTMLFormElement)) return false;

    const saved = await finishProposalPaperAutoSave({ state, form, configuration });

    if (saved) editor.dataset.paperDirty = 'false';

    return saved;
}

function backgroundAutoSaveContexts() {
    const roots = document.querySelectorAll([
        '[data-monitoring-tool-autosave]',
        '[data-narrative-progress-autosave]',
        '[data-notice-to-proceed-autosave]',
    ].join(', '));

    return [...roots].map((root) => {
        const configuration = activeBackgroundAutoSave(root.dataset);
        const state = window.Alpine?.$data?.(root);
        const form = configuration ? root.querySelector(configuration.formSelector) : null;

        return { configuration, state, form };
    }).filter(({ configuration, state, form }) => (
        configuration
        && state
        && form instanceof HTMLFormElement
    ));
}

function initializeProposalSubmissionReadiness() {
    initProposalSubmissionReadiness({
        beforeContinue: async ({ recheckCompletion = false } = {}) => {
            const editor = currentPaperEditor();
            if (!editor) return true;

            if (recheckCompletion) {
                const configuration = activeProposalPaperAutoSave(editor.dataset);
                const state = window.Alpine?.$data?.(editor);
                if (!configuration || !state) return false;
                state[configuration.lastSavedProperty] = null;
            }

            return !recheckCompletion && !paperEditorHasUnsavedChanges(editor)
                ? true
                : finishPaperEditorAutoSave(editor);
        },
        navigate: url => Livewire.navigate(url),
    });
}

function backgroundAutoSaveHasPendingChanges() {
    return backgroundAutoSaveContexts().some(({ configuration, state, form }) => (
        autoSaveHasPendingChanges(state, form, configuration)
    ));
}

async function finishBackgroundAutoSaves() {
    for (const { configuration, state, form } of backgroundAutoSaveContexts()) {
        if (state.submitting) continue;

        const saved = await finishProposalPaperAutoSave({ state, form, configuration });

        if (!saved) return false;
    }

    return true;
}

function suppressBackgroundAutoSaveWarnings() {
    backgroundAutoSaveContexts().forEach(({ state }) => {
        state.submitting = true;
    });
}

function autoSaveNavigationLink(event) {
    if (!(event instanceof MouseEvent)
        || event.defaultPrevented
        || event.button !== 0
        || event.metaKey
        || event.ctrlKey
        || event.shiftKey
        || event.altKey) {
        return null;
    }

    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

    if (!(link instanceof HTMLAnchorElement)
        || link.hasAttribute('download')
        || (link.target && link.target !== '_self')) {
        return null;
    }

    const destination = new URL(link.href, window.location.href);

    if (!['http:', 'https:'].includes(destination.protocol)) return null;

    const current = new URL(window.location.href);
    const changesOnlyHash = destination.origin === current.origin
        && destination.pathname === current.pathname
        && destination.search === current.search
        && destination.hash !== current.hash;

    return changesOnlyHash ? null : link;
}

function setPaperExitStatus(link, message = '') {
    const status = link.querySelector('[data-paper-exit-status]');
    if (!status) return;

    status.textContent = message;
    if (message) link.setAttribute('aria-disabled', 'true');
    else link.removeAttribute('aria-disabled');
}

function proposalDialogTheme() {
    const isDark = document.documentElement.classList.contains('dark');

    return {
        background: isDark ? '#0f172a' : '#ffffff',
        color: isDark ? '#f8fafc' : '#111827',
        cancelButtonColor: isDark ? '#475569' : '#6b7280',
    };
}

async function showProposalConfirmation({
    title,
    text,
    confirmButtonText = 'Continue',
    cancelButtonText = 'Cancel',
    icon = 'warning',
}) {
    const result = await Swal.fire({
        title,
        text,
        icon,
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText,
        confirmButtonColor: '#dc2626',
        reverseButtons: true,
        focusCancel: true,
        ...proposalDialogTheme(),
    });

    return result.isConfirmed;
}

function revisionGenerationConfig(config = {}) {
    if (!isEmbeddedRevisionEditor()) return config;
    if (!window.athenaRevisionEditor?.sourceFingerprint) throw new Error('The revision editor is still loading. Wait a moment, then try again.');

    return {
        ...config,
        revisionDocumentVersion: document.querySelector('[data-paper-form] [name="document_version"]')?.value,
        revisionSourceFingerprint: window.athenaRevisionEditor?.sourceFingerprint?.(),
    };
}

async function offerRevisionUpload(blob, filename, config = {}) {
    if (!config.revisionUploadUrl || !config.revisionDocumentType) return;

    const isConfirmed = isEmbeddedRevisionEditor() || await showProposalConfirmation({
        title: 'Automatically upload this file to the revision?',
        text: `Upload "${filename}" to Proposal revision → Submit revision → ${config.revisionAttachmentLabel || 'the matching attachment'}?`,
        confirmButtonText: 'Automatically upload',
        cancelButtonText: 'Only download',
        icon: 'question',
    });

    if (!isConfirmed) return;

    const formData = new FormData();
    const file = new File([blob], filename, { type: blob.type || 'application/octet-stream' });

    if (isEmbeddedRevisionEditor()) {
        const currentVersion = document.querySelector('[data-paper-form] [name="document_version"]')?.value;
        const currentFingerprint = window.athenaRevisionEditor?.sourceFingerprint?.();

        if (config.revisionDocumentVersion === undefined
            || config.revisionDocumentVersion !== currentVersion
            || config.revisionSourceFingerprint !== currentFingerprint) {
            throw new Error('The paper changed while its PDF was being prepared. Finish the paper again to include your latest edits.');
        }

        formData.append('document_version', config.revisionDocumentVersion);
    }
    formData.append('document_type', config.revisionDocumentType);
    formData.append('file', file);

    const response = await uploadRequest(config.revisionUploadUrl, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': config.csrfToken,
        },
        body: formData,
    });

    if (!response.ok) {
        let message = 'The downloaded file could not be added to the proposal revision.';

        try {
            const payload = await response.json();
            message = payload.message || Object.values(payload.errors || {}).flat().join(' ') || message;
        } catch {
            // Keep the generic upload error when the response is not JSON.
        }

        throw new Error(message);
    }

    const payload = await response.json();
    if (isEmbeddedRevisionEditor()) {
        embeddedRevisionFileSaved(payload);
        return { ...payload, blob };
    }
    const destination = payload.redirect_url || config.revisionReviewUrl;

    if (destination) window.location.assign(destination);
}

async function initializeProposalAlerts() {
    const alerts = Array.from(document.querySelectorAll('[data-proposal-alert]'))
        .filter((alert) => alert.dataset.proposalAlertReady !== 'true');

    alerts.forEach((alert) => {
        alert.dataset.proposalAlertReady = 'true';
        alert.hidden = true;
    });

    const alertTitles = {
        success: 'Success',
        warning: 'Please note',
        error: 'Something needs attention',
    };
    const alertIcons = {
        success: '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        warning: '<path d="m12 3 10 18H2L12 3Zm0 6v4m0 4h.01"/>',
        error: '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 11h1v5h1"/>',
    };

    for (const alert of alerts) {
        const icon = ['success', 'warning', 'error'].includes(alert.dataset.alertIcon)
            ? alert.dataset.alertIcon
            : 'info';

        await Swal.fire({
            title: alert.dataset.alertTitle || alertTitles[icon] || 'Notification',
            html: alert.innerHTML.trim(),
            icon,
            iconHtml: `<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${alertIcons[icon]}</svg>`,
            iconColor: '#ffffff',
            confirmButtonText: alert.dataset.alertButton || 'Close',
            buttonsStyling: false,
            width: '30rem',
            padding: 0,
            customClass: {
                popup: 'athena-alert-dialog',
                htmlContainer: alert.querySelector('ul') ? 'text-left' : '',
            },
            ...proposalDialogTheme(),
            background: document.documentElement.classList.contains('dark') ? '#1c1917' : '#ffffff',
            didOpen(popup) {
                const undo = popup.querySelector('[data-proposal-alert-undo]');
                const actions = popup.querySelector('.swal2-actions');
                if (undo && actions) actions.prepend(undo);
            },
        }).catch(() => {
            alert.hidden = false;
        });
    }
}

void initializeProposalAlerts();
document.addEventListener('livewire:navigated', () => void initializeProposalAlerts());

function formatProposalVersionTimestamp(value) {
    if (!value) return '';

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) return '';

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

function initializeProposalVersionMonitors() {
    document.querySelectorAll('[data-proposal-version-monitor]').forEach((monitor) => {
        if (monitor.dataset.proposalVersionMonitorReady === 'true') return;

        monitor.dataset.proposalVersionMonitorReady = 'true';
        const editor = monitor.closest('[data-paper-editor]');
        const saveInFlight = () => Boolean(editor && Alpine.$data(editor).autoSaveInFlight);
        const savedVersion = () => {
            const form = editor?.querySelector('[data-paper-form]');
            const version = form?.querySelector('[name="document_version"]')
                || form?.querySelector('[name="draft_version"]');

            return Number(version?.value ?? monitor.dataset.loadedVersion ?? 0);
        };
        const stateUrl = monitor.dataset.stateUrl;

        if (!stateUrl) return;

        let checking = false;

        const refresh = async () => {
            if (checking || document.hidden || !document.body.contains(monitor) || saveInFlight()) return;

            checking = true;

            try {
                const response = await fetch(stateUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    const monitorStatus = monitor.querySelector('[data-proposal-monitor-status]');

                    if (monitorStatus instanceof HTMLElement) {
                        monitorStatus.textContent = 'Check unavailable · save protection remains on';
                    }

                    return;
                }

                const state = await response.json();
                if (!document.body.contains(monitor) || saveInFlight()) return;

                const currentVersion = Number(state.version || 0);
                const warning = monitor.querySelector('[data-proposal-stale-warning]');
                const monitorStatus = monitor.querySelector('[data-proposal-monitor-status]');
                const checkedAt = new Intl.DateTimeFormat(undefined, {
                    hour: 'numeric',
                    minute: '2-digit',
                }).format(new Date());

                if (currentVersion <= savedVersion() && !state.is_removed) {
                    if (warning instanceof HTMLElement) warning.hidden = true;

                    if (monitorStatus instanceof HTMLElement) {
                        monitorStatus.textContent = `Up to date · checked ${checkedAt}`;
                    }

                    return;
                }

                const message = monitor.querySelector('[data-proposal-stale-message]');
                const actor = state.updated_by;
                const timestamp = formatProposalVersionTimestamp(state.updated_at);
                const documentLabel = monitor.dataset.documentLabel || 'paper';

                if (message instanceof HTMLElement) {
                    message.textContent = state.is_removed
                        ? `${actor ? `${actor} removed this ${documentLabel}` : `This ${documentLabel} was removed`}${timestamp ? ` on ${timestamp}` : ''}.`
                        : `${actor ? `${actor} saved version ${currentVersion}` : `Version ${currentVersion} was saved`}${timestamp ? ` on ${timestamp}` : ''}.`;
                }

                if (monitorStatus instanceof HTMLElement) monitorStatus.textContent = 'Newer version available';
                if (warning instanceof HTMLElement) warning.hidden = false;
            } catch {
                const monitorStatus = monitor.querySelector('[data-proposal-monitor-status]');

                if (monitorStatus instanceof HTMLElement) {
                    monitorStatus.textContent = 'Check unavailable · save protection remains on';
                }
            } finally {
                checking = false;
            }
        };

        void refresh();
        const timer = window.setInterval(() => {
            if (!document.body.contains(monitor)) {
                window.clearInterval(timer);

                return;
            }

            void refresh();
        }, 15000);
    });
}

initializeProposalVersionMonitors();
document.addEventListener('livewire:navigated', initializeProposalVersionMonitors);

async function confirmPaperEditorNavigation(editor, message) {
    if (!paperEditorHasUnsavedChanges(editor)) return true;

    return showProposalConfirmation({
        title: 'Discard unsaved changes?',
        text: message,
        confirmButtonText: 'Discard changes',
    });
}

async function navigateFromPaperEditor(editor, destination, message) {
    if (!destination || !await confirmPaperEditorNavigation(editor, message)) return;

    suppressPaperEditorAutoSaveWarnings(editor);
    window.location.assign(destination);
}

async function finishPendingNavigationChanges() {
    const reportNavigation = { allowed: true };
    window.dispatchEvent(new CustomEvent('athena-report-navigation', { detail: reportNavigation }));
    if (!reportNavigation.allowed) {
        window.Alpine?.store('researchAssistant')?.setError('Report edits not saved', 'Save your current report edits before opening another report.');
        return false;
    }
    const editor = currentPaperEditor();
    const hasPaperChanges = paperEditorHasUnsavedChanges(editor);
    const hasBackgroundChanges = backgroundAutoSaveHasPendingChanges();

    if (hasPaperChanges) {
        const saved = autoSaveMethodForPaperEditor(editor)
            ? await finishPaperEditorAutoSave(editor)
            : false;

        if (!saved) {
            const leaveWithoutSaving = await showProposalConfirmation({
                title: 'Changes were not saved',
                text: 'ATHENA could not finish saving your latest changes. Stay on this page to resolve the issue, or leave without saving them.',
                confirmButtonText: 'Leave without saving',
                cancelButtonText: 'Stay here',
            });

            if (!leaveWithoutSaving) return false;

            suppressPaperEditorAutoSaveWarnings(editor);
        }
    }

    if (hasBackgroundChanges && !await finishBackgroundAutoSaves()) {
        const leaveWithoutSaving = await showProposalConfirmation({
            title: 'Latest changes were not saved',
            text: 'ATHENA could not finish saving your latest changes. Stay on this page to try again, or leave without saving them.',
            confirmButtonText: 'Leave without saving',
            cancelButtonText: 'Stay here',
            icon: 'warning',
        });

        if (!leaveWithoutSaving) return false;

        suppressBackgroundAutoSaveWarnings();
    }

    return true;
}

async function acknowledgeSidebarAttention(link) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    try {
        const response = await fetch(link.dataset.sidebarAttentionUrl, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) return;

        const payload = await response.json();

        if (payload.clear_attention) {
            link.querySelectorAll('[data-sidebar-attention-badge]').forEach((badge) => badge.remove());
        }
    } catch {
        // Attention tracking must never interrupt Livewire navigation.
    }
}

function initializeSidebarAttentionLinks() {
    document.querySelectorAll('[data-sidebar-attention-url]').forEach((link) => {
        if (!(link instanceof HTMLAnchorElement) || link.dataset.sidebarAttentionReady === 'true') return;

        link.dataset.sidebarAttentionReady = 'true';
        link.addEventListener('click', (event) => {
            if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            void acknowledgeSidebarAttention(link);
        });
    });
}

initializeSidebarAttentionLinks();
document.addEventListener('livewire:navigated', () => {
    Alpine.store('sidebar').syncLocation();
    initializeSidebarAttentionLinks();
});

document.addEventListener('livewire:navigate', (event) => {
    const hasPendingChanges = paperEditorHasUnsavedChanges(currentPaperEditor())
        || backgroundAutoSaveHasPendingChanges();

    if (!hasPendingChanges) return;

    event.preventDefault();

    void (async () => {
        if (!await finishPendingNavigationChanges()) return;
        Livewire.navigate(event.detail.url.toString());
    })();
});

function showProposalSubmissionLoadingScreen(form) {
    const loadingScreen = form.querySelector('[data-proposal-submission-loading]');
    const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');

    form.dataset.proposalSubmitting = 'true';
    form.setAttribute('aria-busy', 'true');

    if (loadingScreen instanceof HTMLElement) {
        loadingScreen.hidden = false;
        loadingScreen.setAttribute('aria-hidden', 'false');
    }

    if (submitButton instanceof HTMLElement) {
        submitButton.setAttribute('aria-disabled', 'true');
        submitButton.classList.add('cursor-wait', 'opacity-70');

        if (submitButton instanceof HTMLButtonElement) {
            submitButton.textContent = 'Turning in\u2026';
        }
    }
}

function showProposalPdfPreparationLoadingScreen(form) {
    const loadingScreen = form.querySelector('[data-proposal-pdf-preparation-loading]');
    const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');

    form.dataset.proposalPreparing = 'true';
    form.setAttribute('aria-busy', 'true');

    if (loadingScreen instanceof HTMLElement) {
        loadingScreen.hidden = false;
        loadingScreen.setAttribute('aria-hidden', 'false');
    }

    if (submitButton instanceof HTMLElement) {
        submitButton.setAttribute('aria-disabled', 'true');
        submitButton.classList.add('cursor-wait', 'opacity-70');

        if (submitButton instanceof HTMLButtonElement) {
            submitButton.textContent = 'Generating PDFs…';
        }
    }
}

function proposalPackageLivewireComponent(form) {
    const componentRoot = form.closest('[wire\\:id]');
    const componentId = componentRoot?.getAttribute('wire:id');

    return componentId ? Livewire.find(componentId) : null;
}

async function submitProposalPackageWithLivewire(form) {
    const action = form.dataset.proposalLivewireAction;
    const component = action ? proposalPackageLivewireComponent(form) : null;

    if (!action || !component || typeof component.$call !== 'function') return false;

    const busyKey = action === 'prepare' ? 'proposalPreparing' : 'proposalSubmitting';

    form.dataset[busyKey] = 'true';
    form.setAttribute('aria-busy', 'true');

    try {
        await component.$call(action);
    } finally {
        if (document.contains(form)) {
            delete form.dataset[busyKey];
            form.removeAttribute('aria-busy');
        }
    }

    return true;
}

async function showProposalPackageRequestFailure(action) {
    await Swal.fire({
        title: action === 'prepare' ? 'PDF preparation was interrupted' : 'Turn in was interrupted',
        text: 'ATHENA could not complete the request. Your proposal remains available, so you can try again.',
        icon: 'error',
        confirmButtonText: 'OK',
        confirmButtonColor: '#dc2626',
        ...proposalDialogTheme(),
    });
}

document.addEventListener('submit', async (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target : null;

    if (!form?.matches('[data-proposal-package-prepare]')) return;

    event.preventDefault();

    if (form.dataset.proposalPreparing === 'true') return;

    try {
        if (await submitProposalPackageWithLivewire(form)) return;
    } catch {
        await showProposalPackageRequestFailure('prepare');

        return;
    }

    showProposalPdfPreparationLoadingScreen(form);
    window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => HTMLFormElement.prototype.submit.call(form));
    });
});

document.addEventListener('submit', async (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target : null;

    if (!form?.matches('[data-proposal-confirm]')) return;

    if (form.dataset.proposalSubmitting === 'true') {
        event.preventDefault();

        return;
    }

    if (form.dataset.proposalConfirmAccepted === 'true') {
        delete form.dataset.proposalConfirmAccepted;

        if (form.matches('[data-proposal-package-submit]')) {
            event.preventDefault();
            showProposalSubmissionLoadingScreen(form);
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => HTMLFormElement.prototype.submit.call(form));
            });
        }

        return;
    }

    event.preventDefault();

    const isConfirmed = await showProposalConfirmation({
        title: form.dataset.confirmTitle || 'Continue with this action?',
        text: form.dataset.confirmText || 'Please confirm that you want to continue.',
        confirmButtonText: form.dataset.confirmButton || 'Continue',
        cancelButtonText: form.dataset.cancelButton || 'Cancel',
        icon: form.dataset.confirmIcon || 'warning',
    });

    if (!isConfirmed) return;

    try {
        if (await submitProposalPackageWithLivewire(form)) return;
    } catch {
        await showProposalPackageRequestFailure('turnIn');

        return;
    }

    const confirmation = form.querySelector('[data-proposal-confirmation]');
    if (confirmation instanceof HTMLInputElement) {
        confirmation.value = '1';
    }

    form.dataset.proposalConfirmAccepted = 'true';

    if (event.submitter instanceof HTMLButtonElement || event.submitter instanceof HTMLInputElement) {
        form.requestSubmit(event.submitter);
    } else {
        form.requestSubmit();
    }
});

function submitPaperEditor(editor, submitterSelector) {
    if (editor.dataset.paperSubmitting === 'true') return;

    const form = editor.querySelector('[data-paper-form]');
    const submitter = editor.querySelector(submitterSelector);

    if (! (form instanceof HTMLFormElement)) return;

    if (submitter instanceof HTMLElement && !submitter.hasAttribute('disabled')) {
        form.requestSubmit(submitter);

        return;
    }

    if (submitterSelector === '[data-paper-save]') {
        const saveAndExit = editor.querySelector('[data-paper-save-exit]');

        if (!saveAndExit?.hasAttribute('disabled')) form.requestSubmit();
    }
}

function showPaperEditorSubmitStatus(editor, submitter) {
    const isSaveAndExit = submitter instanceof Element && submitter.matches('[data-paper-save-exit]');
    const message = isSaveAndExit
        ? 'Saving and returning to the project…'
        : 'Saving and keeping this editor open…';
    const submitStatus = editor.querySelector('[data-paper-submit-status]');
    const submitMessage = submitStatus?.querySelector('[data-paper-submit-message]');

    editor.dataset.paperSubmitting = 'true';
    editor.setAttribute('aria-busy', 'true');

    if (submitStatus instanceof HTMLElement) submitStatus.hidden = false;
    if (submitMessage instanceof HTMLElement) submitMessage.textContent = message;

    editor.querySelectorAll('[data-paper-save], [data-paper-save-exit]').forEach((button) => {
        if (! (button instanceof HTMLButtonElement)) return;

        if (button === submitter) {
            button.setAttribute('aria-disabled', 'true');
            button.classList.add('cursor-wait', 'opacity-70');
        } else {
            button.disabled = true;
        }
    });

    if (submitter instanceof HTMLButtonElement) {
        submitter.textContent = isSaveAndExit ? 'Saving and returning…' : 'Saving and staying…';
    }
}

function paperEditorIsComplete(editor) {
    if (editor?.dataset.paperProjectDetailsComplete === 'false') return false;

    const form = editor?.querySelector('[data-paper-form]');

    if (! (form instanceof HTMLFormElement)) return false;

    const state = window.Alpine?.$data?.(editor);

    if (typeof state?.isComplete === 'function') return state.isComplete();

    return form.checkValidity();
}

async function confirmPaperEditorSave(editor) {
    const complete = paperEditorIsComplete(editor);

    return showProposalConfirmation({
        title: complete ? 'Save completed attachment?' : 'Save attachment as draft?',
        text: complete
            ? 'All required fields are complete. Save this attachment and return to the proposal workspace?'
            : 'Some required fields are still blank. Save the information entered so far as a draft and continue later?',
        confirmButtonText: complete ? 'Save and exit' : 'Save draft',
        icon: complete ? 'success' : 'info',
    });
}

document.addEventListener('input', (event) => {
    const editor = event.target instanceof Element ? event.target.closest('[data-paper-editor]') : null;

    if (editor) editor.dataset.paperDirty = 'true';
});

document.addEventListener('change', (event) => {
    const editor = event.target instanceof Element ? event.target.closest('[data-paper-editor]') : null;

    if (editor) editor.dataset.paperDirty = 'true';
});

document.addEventListener('submit', async (event) => {
    const editor = event.target instanceof Element ? event.target.closest('[data-paper-editor]') : null;

    if (!editor) return;

    if (editor.dataset.detailedProposalAutosave === 'true') {
        event.preventDefault();
        window.Alpine?.$data?.(editor)?.saveDetailedProposalNow?.();

        return;
    }

    if (editor.dataset.workPlanAutosave === 'true') {
        event.preventDefault();
        window.Alpine?.$data?.(editor)?.saveWorkPlanNow?.();

        return;
    }

    if (editor.dataset.lineItemBudgetAutosave === 'true') {
        event.preventDefault();
        window.Alpine?.$data?.(editor)?.saveLineItemBudgetNow?.();

        return;
    }

    if (editor.dataset.expenseBreakdownAutosave === 'true') {
        event.preventDefault();
        window.Alpine?.$data?.(editor)?.saveExpenseBreakdownNow?.();

        return;
    }

    if (editor.dataset.curriculumVitaeAutosave === 'true') {
        event.preventDefault();
        window.Alpine?.$data?.(editor)?.saveCurriculumVitaeNow?.();

        return;
    }

    if (editor.dataset.projectDetailsAutosave === 'true') {
        event.preventDefault();
        window.Alpine?.$data?.(editor)?.saveProjectDetailsNow?.();

        return;
    }

    if (editor.dataset.paperSubmitting === 'true') {
        event.preventDefault();

        return;
    }

    if (event.defaultPrevented) return;

    const draftSaveEnabled = editor.dataset.paperDraftSave === 'true';
    const saveAndExitButton = editor.querySelector('[data-paper-save-exit]');
    const isSaveAndExit = (event.submitter instanceof Element
        && event.submitter.matches('[data-paper-save-exit]'))
        || (draftSaveEnabled && !event.submitter && saveAndExitButton instanceof HTMLButtonElement);

    if (isSaveAndExit && draftSaveEnabled && editor.dataset.paperSaveConfirmed !== 'true') {
        event.preventDefault();

        if (!await confirmPaperEditorSave(editor)) return;

        const saveMode = editor.querySelector('[data-paper-save-mode]');

        if (saveMode instanceof HTMLInputElement) {
            saveMode.value = paperEditorIsComplete(editor) ? '0' : '1';
        }

        editor.dataset.paperSaveConfirmed = 'true';
        const submitter = event.submitter instanceof HTMLButtonElement || event.submitter instanceof HTMLInputElement
            ? event.submitter
            : saveAndExitButton;

        editor.querySelector('[data-paper-form]')?.requestSubmit(submitter);

        return;
    }

    if (editor.dataset.paperSaveConfirmed === 'true') {
        delete editor.dataset.paperSaveConfirmed;
    }

    const uploadForm = event.target;
    if (uploadForm instanceof HTMLFormElement && uploadForm.enctype === 'multipart/form-data'
        && [...new FormData(uploadForm).values()].some(value => value instanceof File && value.size > 0)) return;

    editor.dataset.paperDirty = 'false';
    showPaperEditorSubmitStatus(editor, event.submitter);
});

document.addEventListener('submit', async (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target : null;

    if (!form || event.defaultPrevented) return;

    const submitsCurrentBackgroundForm = form.matches([
        '[data-monitoring-tool-autosave-form]',
        '[data-narrative-progress-autosave-form]',
        '[data-notice-to-proceed-autosave-form]',
    ].join(', '));

    if (submitsCurrentBackgroundForm || !backgroundAutoSaveHasPendingChanges()) return;

    event.preventDefault();

    if (await finishBackgroundAutoSaves()) {
        await submitFileUploadForm(form, event.submitter);

        return;
    }

    const leaveWithoutSaving = await showProposalConfirmation({
        title: 'Latest changes were not saved',
        text: 'ATHENA could not finish saving your latest changes. Stay on this page to try again, or leave without saving them.',
        confirmButtonText: 'Leave without saving',
        cancelButtonText: 'Stay here',
        icon: 'warning',
    });

    if (leaveWithoutSaving) {
        suppressBackgroundAutoSaveWarnings();
        HTMLFormElement.prototype.submit.call(form);
    }
});

document.addEventListener('click', async (event) => {
    const clickedElement = event.target instanceof Element ? event.target : null;
    const navigationLink = autoSaveNavigationLink(event);
    const action = clickedElement?.closest(
        '[data-paper-discard], [data-paper-cancel-exit], [data-proposal-load-latest]',
    ) ?? navigationLink;

    if (!action) return;

    if (action.matches('[data-paper-cancel-exit]')) {
        if (action !== navigationLink) return;
        if (action.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();

            return;
        }
    }

    const editor = action.closest('[data-paper-editor]') ?? currentPaperEditor();

    if (!editor && navigationLink && backgroundAutoSaveHasPendingChanges()) {
        event.preventDefault();

        if (await finishBackgroundAutoSaves()) {
            window.location.assign(navigationLink.href);

            return;
        }

        const leaveWithoutSaving = await showProposalConfirmation({
            title: 'Latest changes were not saved',
            text: 'ATHENA could not finish saving your latest changes. Stay on this page to try again, or leave without saving them.',
            confirmButtonText: 'Leave without saving',
            cancelButtonText: 'Stay here',
            icon: 'warning',
        });

        if (leaveWithoutSaving) {
            suppressBackgroundAutoSaveWarnings();
            window.location.assign(navigationLink.href);
        }

        return;
    }

    if (!paperEditorHasUnsavedChanges(editor)) {
        setPaperExitStatus(action, 'Returning to draft…');

        return;
    }

    const returnToDestination = () => {
        setPaperExitStatus(action, 'Returning to draft…');
        window.location.assign(action.href);
    };

    const shouldFinishAutoSave = action.matches('[data-paper-cancel-exit]')
        || (action === navigationLink
            && !action.matches('[data-paper-discard], [data-proposal-load-latest]'));

    if (shouldFinishAutoSave && autoSaveMethodForPaperEditor(editor)) {
        event.preventDefault();
        setPaperExitStatus(action, 'Saving draft…');

        if (await finishPaperEditorAutoSave(editor).catch(() => false)) {
            returnToDestination();

            return;
        }

        setPaperExitStatus(action);
        const leaveWithoutSaving = await showProposalConfirmation({
            title: 'Changes were not saved',
            text: 'ATHENA could not finish saving your latest changes. Stay on this page to resolve the issue, or leave without saving them.',
            confirmButtonText: 'Leave without saving',
            cancelButtonText: 'Stay here',
        });

        if (leaveWithoutSaving) {
            suppressPaperEditorAutoSaveWarnings(editor);
            returnToDestination();
        }

        return;
    }

    const message = action.matches('[data-paper-discard], [data-proposal-load-latest]')
        ? 'Your changes to this paper will be lost when the saved version is reloaded.'
        : 'Your changes to this paper will be lost when you leave this editor.';

    event.preventDefault();

    if (await confirmPaperEditorNavigation(editor, message)) {
        suppressPaperEditorAutoSaveWarnings(editor);
        returnToDestination();
    }
});

window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;

    document.querySelectorAll('[data-paper-cancel-exit][aria-disabled="true"]').forEach(link => setPaperExitStatus(link));
});

window.addEventListener('beforeunload', (event) => {
    const editor = currentPaperEditor();

    if (!paperEditorHasUnsavedChanges(editor) && !backgroundAutoSaveHasPendingChanges()) return;

    event.preventDefault();
    event.returnValue = '';
});

const assistantContexts = Array.isArray(window.athenaResearchAssistantContexts)
    ? window.athenaResearchAssistantContexts
    : [];
const activeAssistantContextId = window.athenaResearchAssistantActiveContextId ?? null;
const resolvedAssistantContextId = defaultAssistantContextId(assistantContexts, activeAssistantContextId);
const assistantHistory = Array.isArray(window.athenaResearchAssistantHistory)
    ? window.athenaResearchAssistantHistory
    : [];
const assistantPageActions = Array.isArray(window.athenaResearchAssistantPageActions)
    ? window.athenaResearchAssistantPageActions
    : [];
const assistantPaperContext = document.body?.dataset.researchAssistantPaperSlug
    ? {
        paperSlug: document.body.dataset.researchAssistantPaperSlug,
        paperLabel: document.body.dataset.researchAssistantPaperLabel || document.body.dataset.researchAssistantPaperSlug,
    }
    : null;
const assistantProposalDraftId = Number(document.body?.dataset.researchAssistantProposalDraftId || 0);
const assistantLiveFormContextEnabled = Boolean(assistantPaperContext || activeAssistantContextId);
const researchAssistantMessageLimit = 8000;

function compactAssistantText(value, maxLength = 280) {
    const normalized = String(value ?? '').replace(/\s+/g, ' ').trim();

    if (normalized.length <= maxLength) return normalized;

    return `${normalized.slice(0, Math.max(1, maxLength - 1)).trimEnd()}…`;
}

function assistantFieldLabel(control) {
    const associatedLabel = Array.from(control.labels || [])
        .map((label) => label.textContent)
        .find((label) => String(label || '').trim());
    const fieldIdentifier = String(control.getAttribute('name') || control.id || '').trim();
    const fallbackLabel = fieldIdentifier
        .replaceAll('][', ' ')
        .replace(/[\[\]_.-]+/g, ' ')
        .replace(/\b\d+\b/g, '');

    return compactAssistantText(
        String(
            associatedLabel
            || control.getAttribute('aria-label')
            || control.getAttribute('placeholder')
            || fallbackLabel
            || 'Selected field',
        )
            .replace(/\bRequired\b/gi, '')
            .replaceAll('*', '')
            .replace(/\s+/g, ' ')
            .trim(),
        100,
    );
}

function assistantIsSensitiveField(field, label) {
    return /(?:password|email|contact|phone|cell|landline|birthday|birth|street|barangay|municipality|province|address|name|leader|staff|person|author|prepared)/i
        .test(`${field} ${label}`);
}

function assistantSafeValue(field, label, rawValue, allowNoticeIdentity = false) {
    const allowedNoticeName = allowNoticeIdentity
        && /^(?:researcher_names\[\d+\]|issuing_officer_name|verifying_officer_name)$/.test(field);

    if (assistantIsSensitiveField(field, label) && !allowedNoticeName) {
        return '[redacted sensitive value]';
    }

    return compactAssistantText(redactAssistantText(rawValue), 400) || '(blank)';
}

function assistantControlValue(control) {
    if (control instanceof HTMLSelectElement) {
        const selectedOptions = Array.from(control.selectedOptions)
            .map((option) => String(option.textContent || option.value).trim())
            .filter(Boolean);

        return selectedOptions.join(', ');
    }

    if (control instanceof HTMLInputElement && ['checkbox', 'radio'].includes(control.type)) {
        return control.checked ? 'Selected' : 'Not selected';
    }

    return control.value;
}

function assistantRepeatedRowPrefix(fieldIdentifier) {
    const matches = Array.from(fieldIdentifier.matchAll(/\[\d+\]/g));
    const finalMatch = matches.at(-1);

    if (!finalMatch || finalMatch.index === undefined) return null;

    return fieldIdentifier.slice(0, finalMatch.index + finalMatch[0].length);
}

function assistantRepeatedRowLabel(rowPrefix) {
    const numberMatch = rowPrefix.match(/\[(\d+)\]$/);
    if (!numberMatch) return null;

    const groupPrefix = rowPrefix.slice(0, -numberMatch[0].length);
    const groupKey = groupPrefix.match(/(?:^|\[)([^\[\]]+)$/)?.[1] || 'entry';
    const groupLabel = groupKey
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (character) => character.toUpperCase());

    return `${groupLabel} row ${Number(numberMatch[1]) + 1}`;
}

function assistantSectionLabel(control) {
    const region = control.closest('[data-assistant-section], fieldset, section, article');
    if (!region) return null;

    const labelledBy = region.getAttribute('aria-labelledby');
    const labelledByText = labelledBy ? document.getElementById(labelledBy)?.textContent : null;
    const heading = region.querySelector(':scope > legend, :scope > h1, :scope > h2, :scope > h3, :scope > h4')
        || region.querySelector('legend, h1, h2, h3, h4');

    return compactAssistantText(
        region.getAttribute('data-assistant-section')
        || region.getAttribute('aria-label')
        || labelledByText
        || heading?.textContent
        || '',
        120,
    ) || null;
}

function assistantPageScope() {
    return assistantWorkflowScope(window.location.hash);
}

function escapeAssistantRegExp(value) {
    return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function highlightAssistantText(value, query) {
    const text = String(value ?? '');
    const terms = String(query ?? '')
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .map(escapeAssistantRegExp);

    if (!terms.length) return escapeAssistantHtml(text);

    const matcher = new RegExp(`(${terms.join('|')})`, 'gi');
    let highlighted = '';
    let lastIndex = 0;

    text.replace(matcher, (match, _group, offset) => {
        highlighted += escapeAssistantHtml(text.slice(lastIndex, offset));
        highlighted += `<strong class="font-black text-gray-950 dark:text-white">${escapeAssistantHtml(match)}</strong>`;
        lastIndex = offset + match.length;

        return match;
    });

    return highlighted + escapeAssistantHtml(text.slice(lastIndex));
}

function assistantLiteratureHandoff() {
    let storage = null;
    try {
        storage = window.sessionStorage;
    } catch {
        // The paper remains editable when browser storage is blocked.
    }
    return literatureInsertionHandoff(storage, Number(document.body.dataset.authUserId));
}

function assistantProposalChangeHandoff() {
    let storage = null;
    try {
        storage = window.sessionStorage;
    } catch {
        // The editor remains usable when browser storage is blocked.
    }
    return proposalChangeHandoff(storage, Number(document.body.dataset.authUserId));
}

function assistantReportChangeHandoff() {
    let storage = null;
    try { storage = window.sessionStorage; } catch { /* The report remains editable without browser storage. */ }
    return reportChangeHandoff(storage, Number(document.body.dataset.authUserId));
}

async function resolveAssistantReportChange(selection) {
    const url = sameOriginPaperUrl(document.body.dataset.researchAssistantReportChangesUrl, window.location.origin);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!url || !csrfToken) throw new Error('Refresh this page before applying a report change.');
    const response = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify({ token: selection.token, suggestion_id: String(selection.suggestion_id) }),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(Object.values(payload.errors || {}).flat()[0] || payload.message || 'This suggestion expired. Request new suggestions.');
        error.status = response.status;
        throw error;
    }
    const candidate = payload.report_change;
    const packet = normalizeAssistantReportChanges({ ...candidate, suggestions: [{ ...candidate, token: selection.token }] });
    const suggestion = packet?.suggestions[0];
    if (!suggestion || packet.report_key !== selection.report_key || suggestion.id !== String(selection.suggestion_id)
        || !(candidate.draft_version === null || (Number.isSafeInteger(candidate.draft_version) && candidate.draft_version >= 0))
        || typeof candidate.baseline_hash !== 'string' || !/^[a-f0-9]{64}$/.test(candidate.baseline_hash)) {
        throw new Error('Athena returned an invalid report change. Request a new suggestion.');
    }
    return { ...packet, ...suggestion, draft_version: candidate.draft_version, baseline_hash: candidate.baseline_hash };
}

async function resolveAssistantProposalChange(selection, endpoint, csrfToken) {
    const url = sameOriginPaperUrl(endpoint, window.location.origin);
    if (!url || !csrfToken) throw new Error('Refresh this page before applying a proposal change.');
    const response = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify({ proposal_draft_id: selection.proposal_draft_id, token: selection.token, suggestion_id: String(selection.suggestion_id) }),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const message = Object.values(payload.errors || {}).flat()[0] || payload.message;
        const error = new Error(message || (response.status === 409
            ? 'The proposal changed. Review the current text and request new suggestions.'
            : 'This suggestion is unavailable or expired. Request new suggestions.'));
        error.status = response.status;
        throw error;
    }
    const candidate = payload.proposal_change;
    const packet = normalizeAssistantProposalChanges({
        proposal_draft_id: candidate?.proposal_draft_id, editor_url: candidate?.editor_url,
        suggestions: [{ ...candidate, token: selection.token }],
    });
    const suggestion = packet?.suggestions[0];
    if (!suggestion || packet.proposal_draft_id !== Number(selection.proposal_draft_id)
        || String(suggestion.id) !== String(selection.suggestion_id)
        || !Number.isSafeInteger(candidate.document_version) || candidate.document_version < 0
        || !Number.isSafeInteger(candidate.draft_version) || candidate.draft_version < 0) {
        throw new Error('Athena returned an invalid proposal change. Request new suggestions.');
    }
    return { ...suggestion, proposal_draft_id: packet.proposal_draft_id, editor_url: packet.editor_url,
        document_version: candidate.document_version, draft_version: candidate.draft_version };
}

Alpine.store('researchAssistant', {
    drawerOpen: false,
    workspaceOpen: false,
    draft: '',
    isLoading: false,
    sendInProgress: false,
    error: '',
    errorTitle: '',
    retryAfter: 0,
    abortController: null,
    requestSequence: 0,
    returnFocusElement: null,
    copiedMessageId: null,
    copiedConversation: false,
    nextMessageId: 2,
    contextOptions: assistantContexts,
    contextEnabled: Boolean(activeAssistantContextId),
    selectedContextId: resolvedAssistantContextId,
    paperContext: assistantPaperContext,
    proposalDraftId: assistantProposalDraftId,
    liveFormContextEnabled: assistantLiveFormContextEnabled,
    activePaperField: null,
    pageActions: assistantPageActions,
    pageScope: assistantPageScope(),
    ...researchAssistantHistory(assistantHistory),
    ...researchAssistantContexts(),
    ...researchAssistantSourcePreview(),
    ...researchAssistantLiterature({
        finishNavigation: finishPendingNavigationChanges,
        savePaper: async (proposalDraftId) => {
            const editor = document.querySelector('[data-detailed-proposal-workspace]');
            return !editor || Number(editor.dataset.proposalDraftId) !== proposalDraftId || finishPaperEditorAutoSave(editor);
        },
    }),
    ...researchAssistantDissemination(),
    ...researchAssistantReview(),
    ...researchAssistantProposalChanges(),
    ...researchAssistantReportChanges({ resolveChange: resolveAssistantReportChange, handoff: assistantReportChangeHandoff,
        safeUrl: (url) => sameOriginPaperUrl(url, window.location.origin), finishNavigation: finishPendingNavigationChanges }),
    currentConversationId: null,
    conversationVersion: null,
    conversationContext: null,
    conversationContextLabel: '',
    historySearchOpen: false,
    historyRetryConversationId: null,
    historySearchQuery: '',
    historySearchResults: assistantHistory,
    historySearchLoading: false,
    historySearchTimer: null,
    historySearchSequence: 0,
    historySavePromise: null,
    historySaveState: null,
    documentPickerOpen: false,
    documentOptions: [],
    selectedDocumentToken: '',
    activeDocument: null,
    documentAnalysisPending: false,
    documentLoading: false,
    documentRequestSequence: 0,
    documentError: '',
    retryAction: null,
    retryContext: null,
    messages: [],

    init() {
        this.conversationPageScope = this.conversationScope();
        this.restoreConversationView();
        void this.restoreConversation().then(() => {
            if (this.drawerOpen || this.workspaceOpen) {
                void this.loadHistory();
                void this.loadContextOptions();
            }
            void this.restoreLiteratureRequest();
        });
        Alpine.effect(() => this.rememberConversation());
        window.addEventListener('pagehide', () => {
            this.rememberConversation();
            void this.saveConversation({ keepalive: true });
        }, { once: true });
        window.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && this.workspaceOpen) {
                event.preventDefault();
                this.openHistorySearch();
            }
        });
        document.addEventListener('focusin', (event) => {
            this.capturePaperField(event.target);
        });
        window.addEventListener('hashchange', () => {
            if (this.pageScope !== assistantPageScope()) this.clearActiveDocument();
            this.pageScope = assistantPageScope();
        });
        document.addEventListener('livewire:navigating', () => {
            this.rememberConversation();
            void this.saveConversation();
            this.clearActiveDocument();
            this.resetContextOptions();
        });
        document.addEventListener('livewire:navigated', async () => {
            const { drawerOpen, workspaceOpen } = this;
            if (!await this.syncWorkspaceContext()) return;
            this.drawerOpen = drawerOpen;
            this.workspaceOpen = workspaceOpen;
            this.syncPageScroll();
            if (drawerOpen || workspaceOpen) void this.loadContextOptions();
        });
    },

    syncPageScroll() {
        document.documentElement.classList.toggle(
            'overflow-hidden',
            this.workspaceOpen,
        );
    },

    async syncWorkspaceContext() {
        this.clearActiveDocument();
        const sequence = ++this.conversationSwitchSequence;
        const accountScope = this.conversationStoragePrefix();
        const accountChanged = this.conversationAccountScope && this.conversationAccountScope !== accountScope;
        let previousScope = null;
        if (accountChanged) {
            if (this.sourcePreviewOpen) window.dispatchEvent(new CustomEvent('close-modal', { detail: 'assistant-source-preview' }));
            this.sourcePreview = null;
            this.sourcePreviewOpen = false;
            this.pendingLiteratureRequest = null;
            this.clearConversation({ remember: false });
            this.conversationAccountScope = accountScope;
            this.conversationReady = false;
            this.history = [];
            this.historyLoaded = false;
            this.historyLoadSequence++;
            this.historyLoadPromise = null;
            this.historyLoading = false;
            this.historyLoadError = '';
            this.historySearchSequence++;
            this.historySearchResults = [];
            this.historySearchQuery = '';
            this.historySearchOpen = false;
            this.historySavePromise = null;
        } else {
            if (!await this.restoreConversation()) return false;
            this.rememberConversation();
            previousScope = this.conversationScope();
            this.stop();
            if (this.hasConversation() && !await this.saveConversation()) return false;
            if (sequence !== this.conversationSwitchSequence) return false;
        }
        this.resetContextOptions();
        this.contextOptions = Array.isArray(window.athenaResearchAssistantContexts) ? window.athenaResearchAssistantContexts : [];
        const activeContextId = window.athenaResearchAssistantActiveContextId ?? null;
        this.selectedContextId = defaultAssistantContextId(this.contextOptions, activeContextId);
        this.contextEnabled = Boolean(activeContextId);
        this.paperContext = document.body.dataset.researchAssistantPaperSlug ? {
            paperSlug: document.body.dataset.researchAssistantPaperSlug,
            paperLabel: document.body.dataset.researchAssistantPaperLabel || document.body.dataset.researchAssistantPaperSlug,
        } : null;
        this.proposalDraftId = Number(document.body.dataset.researchAssistantProposalDraftId || 0);
        this.liveFormContextEnabled = Boolean(this.paperContext || activeContextId);
        this.activePaperField = null;
        this.reportContext = null;
        this.pageActions = Array.isArray(window.athenaResearchAssistantPageActions) ? window.athenaResearchAssistantPageActions : [];
        this.pageScope = assistantPageScope();
        this.restoreReviewContext(null);
        this.documentRequestSequence++;
        this.documentPickerOpen = false;
        this.documentOptions = [];
        this.selectedDocumentToken = '';
        this.activeDocument = null;
        this.documentAnalysisPending = false;
        this.documentLoading = false;
        this.documentError = '';
        this.conversationPageScope = this.conversationScope();
        if (previousScope !== this.conversationScope()) {
            const context = this.contextPayload(false);
            this.clearConversation({ remember: false });
            this.applyConversationContext(context);
            this.conversationReady = false;
            this.restoreConversationView();
            return this.restoreConversation();
        }
        return true;
    },

    toggleDrawer(trigger = null) {
        if (this.drawerOpen) {
            this.closeDrawer();
            return;
        }

        this.openDrawer(trigger);
    },

    openDrawer(trigger = null) {
        void this.restoreConversation();
        void this.loadHistory();
        void this.loadContextOptions();
        this.returnFocusElement = trigger instanceof HTMLElement ? trigger : document.activeElement;
        this.workspaceOpen = false;
        this.drawerOpen = true;
        this.syncPageScroll();
        window.setTimeout(() => document.getElementById('research-assistant-drawer-message')?.focus(), 220);
    },

    openWorkspace() {
        void this.restoreConversation();
        void this.loadHistory();
        void this.loadContextOptions();
        this.workspaceOpen = true;
        this.drawerOpen = false;
        this.syncPageScroll();
        window.setTimeout(() => document.getElementById(this.historySearchOpen ? 'assistant-history-search' : 'research-assistant-message')?.focus(), 220);
    },

    closeDrawer() {
        void this.saveConversation();
        this.historySearchOpen = false;
        this.workspaceOpen = false;
        this.drawerOpen = false;
        this.syncPageScroll();
        window.setTimeout(() => this.returnFocusElement?.focus?.());
    },

    closeWorkspace() {
        this.closeDrawer();
    },

    collapseWorkspace() {
        void this.saveConversation();
        this.workspaceOpen = false;
        this.drawerOpen = true;
        this.syncPageScroll();
        window.setTimeout(() => document.getElementById('research-assistant-drawer-message')?.focus(), 220);
    },

    async openWithContext(contextId) {
        const normalizedId = Number(contextId);
        const sequence = this.requestSequence;
        this.openDrawer();
        if (!this.contextOptions.some(context => Number(context.id) === normalizedId)) {
            if (!await this.loadContextOptions() || sequence !== this.requestSequence) return;
        }

        if (this.contextOptions.some((context) => Number(context.id) === normalizedId)) {
            await this.selectProjectContext(normalizedId);
        }
    },

    starterPrompts() {
        const formContext = this.formContext();
        const focusedFieldAction = this.liveFormContextEnabled && this.activePaperField
            ? [{
                label: formContext?.validation?.length ? 'Fix focused field' : 'Review focused field',
                description: formContext?.validation?.length
                    ? `Explain the validation issue in ${this.activePaperField.label}.`
                    : `Review the current ${this.activePaperField.label} value without changing it.`,
                evidence: 'Includes a limited current form snapshot',
                prompt: formContext?.validation?.length
                    ? `Explain why the current ${this.activePaperField.label} field is failing validation and how to fix it using the current form snapshot. Do not change the value for me.`
                    : `Review the current ${this.activePaperField.label} field using the current form snapshot. Point out missing, inconsistent, or unclear values without changing them.`,
            }]
            : [];

        return [
            ...this.disseminationStarterPrompts(),
            ...this.reviewStarterPrompts(),
            ...(this.proposalDraftId && document.body.hasAttribute('data-faculty-shell') ? [{
                label: 'Suggest proposal changes',
                description: 'Check saved proposal requirements and review precise edits before applying them.',
                evidence: 'Uses the saved proposal and Research Manual',
                prompt: 'Read my saved proposal against the Research Manual requirements. Identify evidence gaps and suggest precise changes for my review.',
                action: { type: 'suggest_proposal_changes' },
            }, {
                label: 'Check my RRL',
                description: 'See which studies are discussed and which citations need a closer look.',
                evidence: 'Uses the saved Section XI and References',
                prompt: 'Check my saved RRL.',
                action: { type: 'check_rrl' },
            }] : []),
            ...focusedFieldAction,
            ...(document.body.hasAttribute('data-faculty-shell') && (this.proposalDraftId || (this.contextEnabled && this.selectedContextId)) ? [{
                label: 'Find related studies',
                description: 'Find studies for this proposal and review an RRL draft before adding it.',
                evidence: 'Uses this proposal and retrieved academic sources',
                prompt: 'Suggest three recent studies relevant to my proposal objectives and help me add them to my RRL.',
                action: { type: 'search_literature' },
            }] : []),
            ...this.pageActions.filter((action) => !action.scope || action.scope === this.currentPageScope()),
        ].slice(0, 6);
    },

    currentPageScope() {
        return this.pageScope;
    },

    hasStarterPrompts() {
        return this.starterPrompts().length > 0;
    },

    starterPromptHeading() {
        return this.hasStarterPrompts() ? 'What would you like to work on?' : 'How can I help with your research?';
    },

    starterPromptDescription() {
        return this.hasStarterPrompts()
            ? 'Choose a task or ask a question about your research.'
            : 'Select a question to edit it, or add a project to ask about its records.';
    },

    capturePaperField(target) {
        if (!this.liveFormContextEnabled || !(target instanceof HTMLElement)) return;
        if (!target.matches('input:not([type="hidden"]):not([type="file"]), select, textarea')) return;
        if (target.matches('[data-assistant-composer]') || target.closest('[data-assistant-workspace], #research-assistant-panel')) return;

        const fieldIdentifier = String(target.getAttribute('name') || target.id || '').trim();
        if (!fieldIdentifier) return;

        this.activePaperField = {
            field: fieldIdentifier.slice(0, 160),
            label: assistantFieldLabel(target),
        };
    },

    currentPaperFieldElement() {
        if (!this.activePaperField?.field) return null;

        return Array.from(document.querySelectorAll('input:not([type="hidden"]):not([type="file"]), select, textarea'))
            .find((control) => (
                control.getAttribute('name') === this.activePaperField.field
                || (!control.getAttribute('name') && control.id === this.activePaperField.field)
            ) && !control.matches('[data-assistant-composer]')
                && !control.closest('[data-assistant-workspace], #research-assistant-panel')) || null;
    },

    formContext() {
        const noticeForm = this.currentPageScope() === 'notice'
            ? document.querySelector('[data-notice-to-proceed-autosave-form]')
            : null;
        const currentControl = this.currentPaperFieldElement()
            || noticeForm?.querySelector('input:not([type="hidden"]):not([type="file"]), select, textarea');
        if (!this.liveFormContextEnabled || !currentControl) return null;

        const fieldIdentifier = String(currentControl.getAttribute('name') || currentControl.id || '');
        const rowPrefix = assistantRepeatedRowPrefix(fieldIdentifier);
        const formScope = noticeForm || currentControl.form || document;
        const sectionRegion = noticeForm
            || currentControl.closest('[data-assistant-section], fieldset, section, article');
        const allControls = Array.from(formScope.querySelectorAll('input:not([type="hidden"]):not([type="file"]):not([type="password"]), select, textarea'))
            .filter((control) => !control.matches('[data-assistant-composer]')
                && !control.closest('[role="dialog"]'));
        const scopedControls = noticeForm
            ? allControls
            : rowPrefix
            ? allControls.filter((control) => String(control.getAttribute('name') || '').startsWith(`${rowPrefix}[`))
            : sectionRegion
                ? allControls.filter((control) => sectionRegion.contains(control))
                : [currentControl];
        const relevantControls = [currentControl, ...scopedControls]
            .filter((control, index, controls) => controls.indexOf(control) === index)
            .slice(0, 16);
        const values = relevantControls.map((control) => {
            const field = String(control.getAttribute('name') || control.id || '').slice(0, 160);
            const label = assistantFieldLabel(control);

            return {
                field,
                label,
                value: assistantSafeValue(
                    field,
                    label,
                    assistantControlValue(control),
                    Boolean(noticeForm),
                ),
            };
        });
        const constraints = [];

        if (currentControl.required) constraints.push('A value is required by the current browser form.');
        if (currentControl.getAttribute('type')) constraints.push(`Input type: ${currentControl.getAttribute('type')}.`);
        if (currentControl.getAttribute('min')) constraints.push(`Minimum: ${currentControl.getAttribute('min')}.`);
        if (currentControl.getAttribute('max')) constraints.push(`Maximum: ${currentControl.getAttribute('max')}.`);
        if (currentControl.getAttribute('step')) constraints.push(`Allowed step: ${currentControl.getAttribute('step')}.`);
        if (currentControl.maxLength > 0) constraints.push(`Maximum length: ${currentControl.maxLength} characters.`);

        if (currentControl instanceof HTMLSelectElement) {
            const options = Array.from(currentControl.options)
                .map((option) => compactAssistantText(option.textContent, 60))
                .filter(Boolean)
                .slice(0, 12);

            if (options.length) constraints.push(compactAssistantText(`Options shown: ${options.join(', ')}.`, 190));
        }

        const validation = relevantControls
            .filter((control) => !control.checkValidity())
            .map((control) => `${assistantFieldLabel(control)}: ${compactAssistantText(control.validationMessage, 220)}`)
            .filter((message) => !message.endsWith(': '))
            .slice(0, 8);
        const visibleAlerts = Array.from(document.querySelectorAll('[role="alert"]'))
            .filter((alert) => !alert.closest('[data-assistant-workspace], #research-assistant-panel')
                && !alert.hasAttribute('x-cloak')
                && alert.getClientRects().length > 0)
            .map((alert) => compactAssistantText(alert.textContent, 260))
            .filter(Boolean);

        validation.push(...visibleAlerts);
        let section = assistantSectionLabel(currentControl);
        let row = rowPrefix ? assistantRepeatedRowLabel(rowPrefix) : null;
        const sectionValue = values.find((value) => (
            /(?:category|type|section)/i.test(`${value.field} ${value.label}`)
            && !['(blank)', 'Select an official account'].includes(value.value)
        ));
        const rowIdentity = values.find((value) => (
            /(?:particular|objective|activity|title|account)/i.test(`${value.field} ${value.label}`)
            && !['(blank)', '[redacted sensitive value]'].includes(value.value)
        ));

        if (sectionValue && !String(section || '').toLowerCase().includes(sectionValue.value.toLowerCase())) {
            section = compactAssistantText([section, sectionValue.value].filter(Boolean).join(' / '), 120);
        }

        if (row && rowIdentity) {
            row = compactAssistantText(`${row} — ${rowIdentity.label}: ${rowIdentity.value}`, 120);
        }

        return {
            ...(section ? { section } : {}),
            ...(row ? { row } : {}),
            values,
            constraints: constraints.slice(0, 8),
            validation: validation.slice(0, 8),
        };
    },

    hasLiveFormContext() {
        return Boolean(this.formContext());
    },

    hasPaperContext() {
        if (this.reviewContext) return false;
        return Boolean(this.paperContext);
    },

    paperContextLabel() {
        if (!this.paperContext) return '';

        return this.activePaperField
            ? `${this.paperContext.paperLabel} · ${this.activePaperField.label}`
            : this.paperContext.paperLabel;
    },

    hasConversation() {
        return this.messages.some((message) => message.role === 'user');
    },

    messageLengthNotice() {
        const remaining = researchAssistantMessageLimit - this.draft.length;
        if (remaining > 500) return '';
        if (remaining <= 0) {
            return 'You’ve reached the 8,000-character limit. Send this part first, then add the rest in a follow-up.';
        }
        return `You have ${remaining} character${remaining === 1 ? '' : 's'} left. Use a follow-up if you need more room.`;
    },

    renderMessage(message) {
        if (message?.review?.summary || message?.review?.findings?.length) {
            return formatAssistantReview(message.review);
        }

        const content = typeof message === 'object' ? message?.content : message;
        const hasSeparateSources = typeof message === 'object'
            && Array.isArray(message?.sources)
            && message.sources.length > 0;

        return formatAssistantMarkdown(
            hasSeparateSources ? stripAssistantGroundingFooter(content) : content,
            typeof message === 'object' && Array.isArray(message?.sources) ? message.sources : [],
        );
    },

    sourceUrl(source) {
        return safeAssistantSourceUrl(source?.url);
    },

    usePrompt(prompt) {
        this.draft = prompt;

        window.setTimeout(() => {
            const input = this.drawerOpen
                ? document.getElementById('research-assistant-drawer-message')
                : document.getElementById('research-assistant-message');
            if (input) {
                this.resizeComposer({ currentTarget: input });
                input.focus();
            }
        });
    },

    async sendPrompt(prompt, action = null, contextOverride = null) {
        if (!await this.ensureConversationContext(contextOverride)) return null;
        if (this.isLoading || this.sendInProgress || this.documentAnalysisPending || this.disseminationSaving
            || this.proposalChangesOperationPending || this.reportChangesOperationPending || this.retryAfter > 0) return null;
        if (this.draft.trim() && this.draft.trim() !== prompt.trim()) {
            this.setError('Finish your current message', 'Send or clear the message you are writing before starting another AI action.');
            return null;
        }
        if (contextOverride && contextOverride.workflow_scope !== 'review') this.restoreReviewContext(null);
        this.draft = prompt;
        return this.send(action, contextOverride);
    },

    hasContextOptions() {
        return this.contextOptions.length > 0 || Boolean(document.body.dataset.researchAssistantContextsUrl);
    },

    selectedContext() {
        return (this.contextEnabled ? this.contextOptions.find((context) => Number(context.id) === Number(this.selectedContextId)) : null)
            || (this.reviewContext?.topic_id ? { id: this.reviewContext.topic_id, label: this.reviewTargetLabel(), status: 'review' } : null)
            || (this.proposalDraftId || (this.contextEnabled && this.selectedContextId)
                ? { id: this.selectedContextId, label: this.conversationContextLabel || 'This proposal' } : null);
    },

    async selectProjectContext(contextId) {
        const context = this.contextOptions.find((option) => Number(option.id) === Number(contextId));
        const target = context ? { topic_id: Number(context.id) } : {};
        if (!await this.ensureConversationContext(target)) return false;
        this.applyConversationContext(target);
        return true;
    },

    applyConversationContext(context = {}) {
        context ||= {};
        this.selectedContextId = Number(context.topic_id || 0);
        this.contextEnabled = Boolean(this.selectedContextId);
        this.proposalDraftId = Number(context.proposal_draft_id || 0);
        const samePage = this.proposalDraftId
            ? this.proposalDraftId === Number(document.body.dataset.researchAssistantProposalDraftId || 0)
            : this.selectedContextId > 0 && this.selectedContextId === Number(window.athenaResearchAssistantActiveContextId || 0);
        this.paperContext = samePage && document.body.dataset.researchAssistantPaperSlug ? {
            paperSlug: document.body.dataset.researchAssistantPaperSlug,
            paperLabel: document.body.dataset.researchAssistantPaperLabel || document.body.dataset.researchAssistantPaperSlug,
        } : null;
        this.liveFormContextEnabled = samePage;
        this.activePaperField = null;
        this.pageActions = samePage && Array.isArray(window.athenaResearchAssistantPageActions) ? window.athenaResearchAssistantPageActions : [];
        this.restoreReviewContext(context);
        this.reportContext = reportContext(context) || false;
        this.documentRequestSequence++;
        this.closeDocumentPicker();
        this.documentOptions = [];
        this.selectedDocumentToken = '';
        this.activeDocument = null;
        this.documentAnalysisPending = false;
        this.documentLoading = false;
        this.documentError = '';
    },

    contextPayload(includeForm = true) {
        if (this.reviewContext) return { ...this.reviewContext };
        const report = this.reportContext === false ? null : this.reportContext || currentPageReportContext();
        if (report) return { ...report };
        const context = {};

        if (this.contextEnabled && this.selectedContextId) {
            context.topic_id = Number(this.selectedContextId);
        }

        if (this.paperContext?.paperSlug) {
            context.paper_slug = this.paperContext.paperSlug;
        }

        if (this.proposalDraftId) {
            context.proposal_draft_id = this.proposalDraftId;
        }

        if (this.activePaperField?.field) {
            context.field = this.activePaperField.field;
        }

        if (this.proposalDraftId || (this.contextEnabled && this.selectedContextId)) {
            context.workflow_scope = this.paperContext ? 'proposal' : this.currentPageScope();
        }

        if (includeForm) {
            const form = this.formContext();

            if (form) context.form = form;
        }

        return Object.keys(context).length ? context : null;
    },

    documentsUrl() {
        return document.body.dataset.researchAssistantDocumentsUrl || '';
    },

    canSelectDocuments() {
        return Object.keys(assistantDocumentQuery(this.contextPayload(false))).length > 0;
    },

    async toggleDocumentPicker() {
        if (this.documentPickerOpen) {
            this.closeDocumentPicker();
            return;
        }

        this.documentPickerOpen = true;
        await this.loadDocumentOptions();
    },

    closeDocumentPicker() {
        this.documentPickerOpen = false;
        this.documentError = '';
    },

    clearActiveDocument() {
        if (this.activeDocument || this.documentAnalysisPending) this.stop();
        this.activeDocument = null;
        this.documentAnalysisPending = false;
        this.documentRequestSequence++;
        if (this.retryAction?.type === 'analyze_document') {
            this.retryAction = null;
            this.retryContext = null;
        }
    },

    documentReadingMetadata(value) {
        if (!value || typeof value !== 'object'
            || !['saved_draft_projection', 'submitted_snapshot', 'uploaded_file'].includes(value.basis)
            || !['SAVED', 'PDF', 'DOCX'].includes(value.format)) return null;
        const count = (number) => Number.isInteger(number) && number >= 0 ? Math.min(number, 100000) : 0;
        return {
            label: String(value.label || value.filename || 'Selected document').slice(0, 300),
            filename: String(value.filename || '').slice(0, 255),
            format: value.format,
            basis: value.basis,
            version: Number.isInteger(value.version) && value.version >= 0 ? value.version : null,
            coverage: {
                selected_passages: count(value.coverage?.selected_passages),
                total_passages: count(value.coverage?.total_passages),
                omitted_passages: count(value.coverage?.omitted_passages),
                truncated: value.coverage?.truncated === true,
                limitations: (Array.isArray(value.coverage?.limitations) ? value.coverage.limitations : [])
                    .filter((item) => typeof item === 'string').slice(0, 6).map((item) => item.slice(0, 500)),
            },
        };
    },

    async loadDocumentOptions() {
        const requestSequence = ++this.documentRequestSequence;
        const baseUrl = this.documentsUrl();
        const query = assistantDocumentQuery(this.contextPayload(false));

        this.documentLoading = true;
        this.documentError = '';
        this.documentOptions = [];
        this.selectedDocumentToken = '';

        if (!baseUrl || Object.keys(query).length === 0) {
            this.documentError = 'Choose a proposal context before selecting a document.';
            this.documentLoading = false;
            return;
        }

        try {
            const url = new URL(baseUrl, window.location.origin);
            Object.entries(query).forEach(([key, value]) => url.searchParams.set(key, String(value)));
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json().catch(() => ({}));

            if (requestSequence !== this.documentRequestSequence) return;

            if (!response.ok) {
                throw new Error(payload.message || 'Documents could not be loaded.');
            }

            this.documentOptions = (Array.isArray(payload.documents) ? payload.documents : [])
                .filter((documentOption) => String(documentOption?.token || '').trim());
            this.selectedDocumentToken = String(this.documentOptions[0]?.token || '');

            if (this.documentOptions.length === 0) {
                this.documentError = 'No saved paper, PDF, or DOCX is available for this proposal.';
            }
        } catch (error) {
            if (requestSequence !== this.documentRequestSequence) return;
            this.documentError = error instanceof Error
                ? error.message
                : 'Documents could not be loaded.';
        } finally {
            if (requestSequence === this.documentRequestSequence) this.documentLoading = false;
        }
    },

    async analyzeSelectedDocument() {
        if (this.isLoading || this.sendInProgress || this.documentAnalysisPending || !this.selectedDocumentToken) return;

        const documentOption = this.documentOptions.find(
            (option) => option.token === this.selectedDocumentToken,
        );

        if (!documentOption) return;

        const selectionSequence = this.documentRequestSequence;
        const requestSequence = this.requestSequence;
        this.documentAnalysisPending = true;
        try {
            const editor = currentPaperEditor();
            if ((paperEditorHasUnsavedChanges(editor) && !await finishPaperEditorAutoSave(editor))
                || (backgroundAutoSaveHasPendingChanges() && !await finishBackgroundAutoSaves())) {
                this.documentError = 'Save your latest changes before asking Athena to read this paper.';
                return;
            }
            if (selectionSequence !== this.documentRequestSequence || requestSequence !== this.requestSequence) return;
            const filename = String(documentOption.filename || documentOption.label || 'selected document');
            const question = this.draft.trim() || `Analyze the selected document “${filename}”. Summarize its purpose and key points, then identify incomplete, inconsistent, or unclear parts that need attention. Base the answer only on readable content from this document.`;
            this.activeDocument = {
                token: documentOption.token,
                label: String(documentOption.label || filename).slice(0, 300),
                format: String(documentOption.format || '').slice(0, 10),
            };
            this.closeDocumentPicker();
            this.documentAnalysisPending = false;
            return await this.sendPrompt(question, assistantDocumentAction(documentOption.token));
        } finally {
            if (selectionSequence === this.documentRequestSequence) this.documentAnalysisPending = false;
        }
    },

    historyUrl() {
        return document.body.dataset.researchAssistantHistoryUrl || '';
    },

    historyConversationUrl(conversationId) {
        const baseUrl = this.historyUrl();

        return baseUrl ? `${baseUrl}/${encodeURIComponent(conversationId)}` : '';
    },

    formatHistoryDate(value) {
        if (!value) return '';

        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '';

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
            year: date.getFullYear() === new Date().getFullYear() ? undefined : 'numeric',
        }).format(date);
    },

    highlightHistoryText(value) {
        return highlightAssistantText(value, this.historySearchQuery);
    },

    upsertHistory(conversation) {
        if (!conversation?.id) return;

        this.history = [
            conversation,
            ...this.history.filter((item) => Number(item.id) !== Number(conversation.id)),
        ];
        this.historySearchResults = this.historySearchQuery.trim()
            ? this.historySearchResults.map((item) => Number(item.id) === Number(conversation.id) ? conversation : item)
            : this.history;
    },

    openHistorySearch() {
        void this.loadHistory();
        this.historySearchOpen = true;
        this.historySearchQuery = '';
        this.queueHistorySearch();

        window.setTimeout(() => document.getElementById('assistant-history-search')?.focus(), 50);
    },

    closeHistorySearch() {
        if (!this.historySearchOpen) return;

        this.historySearchSequence += 1;
        this.historySearchOpen = false;
        this.historySearchQuery = '';
        this.historySearchResults = this.history;
        this.historySearchLoading = false;
        window.clearTimeout(this.historySearchTimer);
        window.setTimeout(() => document.getElementById('research-assistant-message')?.focus());
    },

    queueHistorySearch() {
        window.clearTimeout(this.historySearchTimer);
        const sequence = ++this.historySearchSequence;
        const search = this.historySearchQuery.trim();

        if (!search) {
            this.historySearchResults = this.history;
            this.historySearchLoading = false;

            return;
        }

        this.historySearchLoading = true;

        this.historySearchTimer = window.setTimeout(async () => {
            const baseUrl = this.historyUrl();

            if (!baseUrl) {
                this.historySearchLoading = false;

                return;
            }

            try {
                const url = new URL(baseUrl, window.location.origin);
                url.searchParams.set('query', search);
                const response = await fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });

                if (!response.ok) throw new Error('History search failed.');

                const payload = await response.json();

                if (sequence === this.historySearchSequence) {
                    this.historySearchResults = Array.isArray(payload.conversations) ? payload.conversations : [];
                }
            } catch {
                if (sequence === this.historySearchSequence) {
                    this.historySearchResults = [];
                }
            } finally {
                if (sequence === this.historySearchSequence) {
                    this.historySearchLoading = false;
                }
            }
        }, 220);
    },

    async saveConversation(options = {}) {
        const accountScope = this.conversationStoragePrefix();
        if (this.conversationAccountScope && this.conversationAccountScope !== accountScope) return null;
        if (!this.hasConversation() || !this.historyUrl()) return null;

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        if (!csrfToken) return null;

        const messages = this.messages;
        const transcript = this.conversationTranscript();
        const snapshot = JSON.stringify(transcript);
        if (this.historySavePromise) {
            const pendingState = this.historySaveState;
            const savedConversation = await this.historySavePromise;
            if (!savedConversation || this.messages !== messages
                || (snapshot === pendingState?.snapshot && messages === pendingState.messages)) return savedConversation;
            return this.saveConversation(options);
        }
        this.historySaveState = { snapshot, messages };

        const request = fetch(this.historyUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: Boolean(options.keepalive),
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ id: this.currentConversationId, version: this.conversationVersion,
                account_id: Number(document.body?.dataset.authUserId) || null, workspace: document.body?.dataset.activeWorkspace || null, ...transcript }),
        }).then(async (response) => {
            const responsePayload = await response.json().catch(() => ({}));

            if (response.redirected || [401, 419].includes(response.status)) {
                throw new Error('Your session has expired. Copy or export this chat before signing in again.');
            }
            if (!response.ok || !responsePayload.conversation) {
                throw new Error(responsePayload.message || 'The chat could not be saved.');
            }

            if (accountScope !== this.conversationStoragePrefix()) return null;
            this.upsertHistory(responsePayload.conversation);
            if (this.messages === messages) {
                this.currentConversationId = responsePayload.conversation.id;
                if (!responsePayload.stale) this.conversationVersion = responsePayload.conversation.version || null;
                else if (!this.isLoading && !this.sendInProgress && JSON.stringify(this.conversationTranscript()) === snapshot) {
                    this.hydrateConversation(responsePayload.conversation, true);
                }
                if (responsePayload.forked_from) this.conversationNotice = 'This chat changed in another tab. Your changes were saved as a separate chat.';
                this.conversationFresh = false;
                this.rememberConversation();
                if (this.errorTitle === 'Chat not saved') {
                    this.error = '';
                    this.errorTitle = '';
                }
            }

            return responsePayload.conversation;
        }).catch((error) => {
            if (!options.keepalive && this.messages === messages) {
                const reason = error instanceof Error
                    ? error.message
                    : 'The chat could not be saved.';
                this.setError('Chat not saved', `${reason} Your messages are still on this page. Retry saving before refreshing.`);
            }

            return null;
        });

        this.historySavePromise = request;

        try {
            return await request;
        } finally {
            if (this.historySavePromise === request) this.historySavePromise = null;
        }
    },

    conversationTranscript() {
        return {
            messages: this.messages.map((message) => ({
                ...message,
                literature: serializeAssistantLiterature(message.literature),
                proposal_changes: serializeAssistantProposalChanges(message.proposal_changes),
                report_changes: normalizeAssistantReportChanges(message.report_changes),
                document_reading: message.document_reading ? this.documentReadingMetadata(message.document_reading) : null,
            })),
            context: this.conversationContext || this.contextPayload(false),
        };
    },

    hydrateConversation(conversation, preservePageContext = false) {
        this.messages = (Array.isArray(conversation.messages) ? conversation.messages : [])
            .filter((message) => ['user', 'assistant'].includes(message.role) && String(message.content || '').trim())
            .map((message) => ({
                id: this.nextMessageId++,
                role: message.role,
                content: String(message.content).trim(),
                ...(message.role === 'assistant' && message.reply_truncated === true ? { reply_truncated: true } : {}),
                sources: Array.isArray(message.sources) ? message.sources : [],
                review: message.review && typeof message.review === 'object' ? message.review : null,
                literature: normalizeAssistantLiterature(message.literature),
                proposal_changes: normalizeAssistantProposalChanges(message.proposal_changes),
                report_changes: normalizeAssistantReportChanges(message.report_changes),
                document_reading: message.document_reading ? this.documentReadingMetadata(message.document_reading) : null,
            }));
        this.currentConversationId = conversation.id;
        this.historyRetryConversationId = null;
        this.retryAction = null;
        this.retryContext = null;
        this.closeDocumentPicker();
        this.conversationVersion = conversation.version || null;
        const { workspace, ...context } = conversation.context || {};
        this.conversationContext = context;
        this.conversationContextLabel = conversation.context_label || '';
        this.conversationNotice = '';
        if (!preservePageContext) this.applyConversationContext(context);
        else this.restoreReviewContext(context);
        this.error = '';
        this.errorTitle = '';
    },

    async openConversation(conversationId) {
        await this.restoreConversation();
        this.rememberConversation();
        this.stop();
        const sequence = ++this.conversationRestoreSequence;
        const prefix = this.conversationStoragePrefix();
        const requestSequence = this.requestSequence;
        if (this.hasConversation() && !await this.saveConversation()) return false;
        if (sequence !== this.conversationRestoreSequence) return false;
        const conversationUrl = this.historyConversationUrl(conversationId);
        if (!conversationUrl) return false;
        this.historyRestoring = true;
        try {
            const response = await fetch(conversationUrl, {
                credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store',
            });
            const payload = await response.json().catch(() => ({}));
            if (sequence !== this.conversationRestoreSequence || requestSequence !== this.requestSequence || prefix !== this.conversationStoragePrefix()) return false;
            if (response.redirected || !response.ok || !payload.conversation) {
                throw new Error(payload.message || 'The chat could not be loaded.');
            }
            this.hydrateConversation(payload.conversation);
            this.conversationReady = true;
            this.conversationFresh = false;
            this.restoreConversationDraft();
            this.historySearchOpen = false;
            this.workspaceOpen = true;
            this.drawerOpen = false;
            void this.loadContextOptions();
            this.syncPageScroll();
            this.scrollToLatest();
            return true;
        } catch (error) {
            if (sequence === this.conversationRestoreSequence) {
                this.historyRetryConversationId = conversationId;
                this.setError('History unavailable', error instanceof Error ? error.message : 'The chat could not be loaded.');
            }
            return false;
        } finally {
            if (sequence === this.conversationRestoreSequence) {
                this.historyRestoring = false;
                this.rememberConversation();
            }
        }
    },

    setError(title, message) {
        this.errorTitle = title;
        this.error = message;
    },

    proposalChangesBusy() {
        return Boolean(this.historyRestoring || this.isLoading || this.sendInProgress || this.retryAfter > 0 || this.proposalChangesOperationPending
            || this.reportChangesOperationPending || this.literatureOperationPending || this.reviewLaunchPending || this.documentAnalysisPending || this.disseminationSaving);
    },

    proposalChangeBeforeText(suggestion) {
        const parsed = new DOMParser().parseFromString(String(suggestion?.before || ''), 'text/html');
        parsed.querySelectorAll('script, style').forEach((node) => node.remove());
        parsed.querySelectorAll('p, div, li, br').forEach((node) => node.appendChild(parsed.createTextNode('\n')));
        return parsed.body.textContent.trim();
    },

    proposalChangeReplacementText(suggestion) {
        return suggestion?.field === 'related_literature'
            ? this.proposalChangeBeforeText({ before: suggestion.value }) : suggestion?.value || '';
    },

    async keepCurrentProposalText(message, suggestion) {
        if (this.proposalChangesBusy() || !message?.proposal_changes || suggestion?.applied) return false;
        message.proposal_changes.suggestions = message.proposal_changes.suggestions.filter((item) => item.id !== suggestion.id);
        await this.saveConversation();
        return true;
    },

    proposalRrlAssessmentText(message) {
        const rrl = message?.proposal_changes?.assessment?.rrl;
        if (!rrl) return '';
        if (rrl.study_check?.summary) return rrl.study_check.summary;
        const minimum = rrl.minimum === null ? '' : `Form minimum: ${rrl.minimum} reviewed studies. `;
        if (rrl.count === null) {
            return minimum + (rrl.known_count > 0
                ? `${rrl.known_count} tracked sources; the total reviewed-study count cannot be verified from the saved text.`
                : 'The reviewed-study count cannot be verified from the saved text.');
        }
        return minimum + `${rrl.count} tracked ${rrl.count === 1 ? 'citation' : 'citations'}. Check Section XI for studies cited manually.`;
    },

    proposalRrlRequirementSource(message) {
        const rrl = message?.proposal_changes?.assessment?.rrl;
        return rrl?.requirement_reference ? rrl.sources.find((source) => source.reference === rrl.requirement_reference) || null : null;
    },

    async checkProposalRrl(message) {
        const packet = message?.proposal_changes;
        if (!packet || this.proposalChangesBusy() || this.draft.trim()) return false;
        return this.sendPrompt('Check my saved RRL.', { type: 'check_rrl' }, { proposal_draft_id: packet.proposal_draft_id });
    },

    async findProposalStudies(message) {
        const packet = message?.proposal_changes;
        if (!packet || this.proposalChangesBusy() || this.draft.trim()) return false;
        return this.sendPrompt('Find additional relevant studies for this saved proposal. Let me review their evidence and draft paragraphs before adding them.',
            { type: 'search_literature' }, { proposal_draft_id: packet.proposal_draft_id });
    },

    async refreshProposalChanges(message) {
        const packet = message?.proposal_changes;
        if (!packet || this.proposalChangesBusy() || this.draft.trim()) return false;
        const prompt = packet.suggestions.some((item) => item.field === 'related_literature')
            ? 'Revise and organize my saved RRL for clarity and paragraph flow. Preserve its claims and citations. Show the revision for my review.'
            : 'Read the current saved proposal and prepare updated, precise improvements for my review. Check the Research Manual requirements and preserve existing evidence.';
        return this.sendPrompt(prompt,
            { type: 'suggest_proposal_changes' }, { proposal_draft_id: packet.proposal_draft_id,
                paper_slug: packet.suggestions[0]?.paper_slug || 'detailed-proposal' });
    },

    async applyProposalChange(message, suggestion) {
        const packet = message?.proposal_changes;
        if (!packet || this.proposalChangesBusy() || suggestion?.applied || suggestion?.stale) return false;
        const selected = normalizeAssistantProposalChanges(packet)?.suggestions.find((item) => String(item.id) === String(suggestion?.id));
        if (!selected) return false;
        this.proposalChangesOperationPending = true;
        suggestion.is_working = true;
        suggestion.error = '';
        const sequence = this.requestSequence;
        try {
            const selector = { 'detailed-proposal': '[data-detailed-proposal-workspace]',
                'work-plan': '[data-work-plan-workspace]', 'expense-breakdown': '[data-expense-breakdown-workspace]' }[selected.paper_slug];
            const editor = document.querySelector(selector);
            const activeEditor = editor && Number(editor.dataset.proposalDraftId) === packet.proposal_draft_id ? editor : null;
            if (activeEditor && !await finishPaperEditorAutoSave(activeEditor)) {
                throw new Error('Finish saving your current edits before applying this suggestion.');
            }
            const selection = { proposal_draft_id: packet.proposal_draft_id, token: selected.token, suggestion_id: selected.id };
            const candidate = await resolveAssistantProposalChange(selection, document.body.dataset.researchAssistantProposalChangesUrl,
                document.querySelector('meta[name="csrf-token"]')?.content);
            if (sequence !== this.requestSequence || !this.messages.includes(message)) return false;
            if (activeEditor) {
                const detail = { ...candidate, handled: false, promise: null };
                window.dispatchEvent(new CustomEvent('athena-apply-proposal-change', { detail }));
                if (!detail.handled || !detail.promise) throw new Error('Open the matching proposal document to apply this suggestion.');
                const result = await detail.promise;
                suggestion.applied = result.applied === true;
                suggestion.saved = result.saved === true;
                suggestion.notice = result.notice;
                if (result.error) suggestion.error = result.error;
                if (suggestion.applied) {
                    packet.suggestions.filter((item) => item.id !== suggestion.id && !item.applied).forEach((item) => {
                        item.stale = true;
                        item.error = 'The proposal changed. Request updated suggestions before applying another change.';
                    });
                }
                await this.saveConversation();
                return suggestion.applied;
            }
            const url = sameOriginPaperUrl(candidate.editor_url, window.location.origin);
            if (!url) throw new Error('The proposal editor is unavailable. Refresh and request new suggestions.');
            if (!await finishPendingNavigationChanges()) return false;
            if (this.hasConversation() && !await this.saveConversation()) return false;
            if (sequence !== this.requestSequence) return false;
            if (!assistantProposalChangeHandoff().stage({ ...selection, paper_slug: candidate.paper_slug })) {
                throw new Error('Browser storage could not prepare this change. Open the matching proposal document and apply it there.');
            }
            const destination = new URL(url);
            destination.hash = selected.field.replaceAll('_', '-');
            window.location.assign(destination.href);
            return true;
        } catch (error) {
            suggestion.error = error instanceof Error ? error.message : 'The suggestion could not be applied. Try again.';
            if ([409, 422].includes(error?.status)) suggestion.stale = true;
            return false;
        } finally {
            suggestion.is_working = false;
            this.proposalChangesOperationPending = false;
        }
    },

    async applyLiteratureInsertion(message) {
        const packet = message.literature;
        const detail = { ...packet, handled: false };
        window.dispatchEvent(new CustomEvent('athena-insert-literature', { detail }));
        if (detail.handled) {
            packet.applied = true;
            packet.notice = detail.added
                ? 'Reviewed RRL paragraphs and matching references were added to the paper. Autosaving now.'
                : 'These reviewed paragraphs already appear in the paper.';
            return false;
        }

        if (!assistantLiteratureHandoff().stage(packet)) {
            packet.notice = 'The reviewed drafts are saved in the proposal literature library. Open the paper and add them from Saved sources.';
            this.setError('Open the paper to finish', 'Browser storage could not prepare the insertion. Your reviewed drafts remain saved in the proposal literature library.');
            return false;
        }
        packet.notice = 'Reviewed drafts are ready. Opening the paper will add their paragraphs and references.';
        return true;
    },

    async openLiteraturePaper(message) {
        const packet = message?.literature;
        if (packet?.kind !== 'insertion') return;
        if (packet.applied && Number(this.proposalDraftId) === Number(packet.proposal_draft_id)
            && document.querySelector('[data-detailed-proposal-workspace]')) {
            this.closeWorkspace();
            document.getElementById('related-literature')?.closest('section')?.scrollIntoView({ behavior: 'smooth' });
            return;
        }
        const url = sameOriginPaperUrl(packet.editor_url, window.location.origin);
        if (!url || !assistantLiteratureHandoff().stage(packet)) {
            this.setError('Open the paper to finish', 'Open this proposal’s detailed paper and add the reviewed drafts from Saved sources.');
            return;
        }
        if (!await finishPendingNavigationChanges()) return;
        const saved = await this.saveConversation();
        if (this.hasConversation() && !saved) return;
        window.location.assign(url);
    },

    async send(action = null, contextOverride = null) {
        if (!this.conversationReady || this.conversationAccountScope !== this.conversationStoragePrefix()) {
            if (!await this.restoreConversation()) return null;
        }
        const content = this.draft.trim().slice(0, researchAssistantMessageLimit);
        if (!content || this.isLoading || this.sendInProgress || this.documentAnalysisPending || this.disseminationSaving || this.proposalChangesOperationPending || this.reportChangesOperationPending || this.retryAfter > 0) return;
        if (this.reviewLaunchPending && !['review_proposal', 'suggest_proposal_changes'].includes(action?.type)) return;
        // shortcut: history holds 100 messages; use paged storage before allowing longer chats.
        if (this.messages.length >= 99) {
            this.setError('Chat is full', 'Start a new chat to continue. This conversation will stay in History, and your unfinished message will carry over.');
            return null;
        }


        if (!action && this.reviewContext) {
            this.reviewContext.assistance_mode = contextOverride?.assistance_mode || 'discussion';
        }
        this.proposalHelpOpen = false;
        this.sendInProgress = true;
        const sendSequence = this.requestSequence;
        try {
            const context = contextOverride || this.contextPayload();
            if (reportContext(context)) {
                contextOverride = await this.prepareReportContext(context, !action || action.type === 'review_report');
                if (this.draft.trim().slice(0, researchAssistantMessageLimit) !== content) {
                    throw new Error('Your message changed while the report was saving. Send it again when ready.');
                }
            }
            if (sendSequence !== this.requestSequence) {
                this.sendInProgress = false;
                return null;
            }
            const preparedReport = reportContext(contextOverride);
            if (preparedReport) this.reportContext = preparedReport;
        } catch (error) {
            this.sendInProgress = false;
            this.setError('Save report first', error.message);
            return null;
        }
        this.conversationContext = { ...(this.contextPayload(false) || {}) };
        delete this.conversationContext.form;
        this.retryAction = action;
        this.retryContext = contextOverride;
        this.messages.push({ id: this.nextMessageId++, role: 'user', content });
        if (this.pendingLiteratureRequest?.request === content) this.clearLiteratureRequest();
        this.draft = '';
        this.resetComposers();
        this.error = '';
        this.errorTitle = '';
        this.scrollToLatest();

        try {
            await this.saveConversation();
            if (sendSequence !== this.requestSequence) return null;
            return await this.requestReply(action, contextOverride);
        } finally {
            this.sendInProgress = false;
        }
    },

    replyContext(contextOverride, action) {
        const context = { ...(contextOverride || this.contextPayload() || {}) };
        if (context.workflow_scope === 'review') {
            if (!action) {
                delete context.review_focus;
                context.assistance_mode = contextOverride?.assistance_mode || 'discussion';
            }
            return context;
        }
        if (!contextOverride) return Object.keys(context).length ? context : null;
        if (this.liveFormContextEnabled && Number(context.proposal_draft_id) === Number(document.body.dataset.researchAssistantProposalDraftId || 0)) {
            const form = this.formContext();
            if (form) context.form = form;
            const rrl = document.getElementById('related-literature');
            if (['draft_literature', 'draft_rrl'].includes(action?.type) && rrl) {
                const value = redactAssistantText(rrl._semanticEditor?.innerText || rrl.value || '').slice(-400);
                const values = (context.form?.values || []).filter((item) => item.field !== 'related_literature').slice(0, 15);
                context.form = { ...(context.form || {}), values: [...values, { field: 'related_literature', label: 'Current end of RRL', value }] };
            }
        }
        return context;
    },

    async requestReply(action = this.retryAction, contextOverride = this.retryContext) {
        const chatUrl = document.body.dataset.researchAssistantUrl;
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        const effectiveAction = action || (this.activeDocument?.token
            ? { type: 'analyze_document', document_token: this.activeDocument.token } : null);
        const venueAction = document.body.dataset.conferenceSearchUrl
            ? disseminationAction(this.contextMessages().at(-1)?.content, effectiveAction)
            : null;
        const requestContext = this.replyContext(contextOverride, effectiveAction);
        const venueSearch = venueAction ? disseminationSearchRequest(venueAction,
            this.contextOptions.find((project) => Number(project.id) === Number(requestContext?.topic_id))) : null;

        if (this.isLoading) return;

        if (!chatUrl) {
            this.setError('Assistant unavailable', 'The chat endpoint is unavailable on this page. Refresh and try again.');
            return;
        }

        if (!csrfToken) {
            this.setError('Session unavailable', 'The security token is missing. Refresh the page before sending another message.');
            return;
        }

        const requestSequence = ++this.requestSequence;
        const abortController = new AbortController();
        let paperToOpen = null;
        this.isLoading = true;
        this.error = '';
        this.abortController = abortController;
        this.scrollToLatest();

        try {
            const response = venueAction && !venueSearch ? { ok: true } : await fetch(venueSearch?.url || chatUrl, {
                method: 'POST',
                credentials: 'same-origin',
                signal: abortController.signal,
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(venueSearch?.body || {
                    messages: this.contextMessages(),
                    account_id: Number(document.body?.dataset.authUserId) || null,
                    workspace: document.body?.dataset.activeWorkspace || null,
                    context: requestContext,
                    conversation_id: this.currentConversationId,
                    action: effectiveAction,
                }),
            });

            const searchPayload = venueAction && !venueSearch ? {
                reply: 'Choose an ongoing project with an issued Notice to Proceed, or a completed project, using Add project below. Then ask me to find journals or conferences. Only projects you can access support shortlist saving.',
                sources: [], dissemination: { needs_project: true, results: [] },
            } : await response.json().catch(() => ({}));
            const payload = response.ok && venueSearch ? disseminationSearchReply(searchPayload, venueSearch) : searchPayload;

            if (requestSequence !== this.requestSequence || abortController.signal.aborted) return null;

            if (!response.ok) {
                if (response.status === 419) {
                    this.setError('Session expired', 'Refresh the page, then send your message again.');
                    return;
                }

                if (response.status === 429) {
                    this.startRetryCountdown(Number(payload.retry_after) || 10);
                    this.setError('Too many requests', payload.message || 'Athena is receiving too many requests. Wait a moment, then retry.');
                    return;
                }

                if (response.status === 503) {
                    this.setError('Assistant unavailable', payload.message || 'Athena AI is not configured or cannot be reached right now.');
                    return;
                }

                if (response.status === 403) {
                    this.setError('Context unavailable', payload.message || 'That proposal context is not available for your account.');
                    return;
                }

                if (response.status === 422) {
                    this.setError('Request could not be completed', payload.message || 'Review the request details and try again.');
                    return;
                }

                this.setError('Athena could not respond', payload.message || 'Please try again.');
                return;
            }

            if (typeof payload.reply !== 'string' || !payload.reply.trim()) {
                this.setError('Invalid response', 'Athena returned an incomplete response. Please retry your message.');
                return;
            }

            const assistantMessage = {
                id: this.nextMessageId++,
                role: 'assistant',
                content: payload.reply.trim(),
                ...(payload.reply_truncated === true ? { reply_truncated: true } : {}),
                model: payload.model,
                sources: Array.isArray(payload.sources) ? payload.sources : [],
                review: payload.review && typeof payload.review === 'object' ? payload.review : null,
                literature: normalizeAssistantLiterature(payload.literature),
                proposal_changes: normalizeAssistantProposalChanges(payload.proposal_changes),
                report_changes: normalizeAssistantReportChanges(payload.report_changes),
                dissemination: payload.dissemination || null,
                document_reading: payload.document_reading ? this.documentReadingMetadata(payload.document_reading) : null,
            };
            this.messages.push(assistantMessage);
            if (action?.type === 'confirm_literature' && assistantMessage.literature?.kind === 'insertion') {
                const confirmedTokens = new Set((action.drafts || []).map((draft) => draft.draft_token));
                this.messages.forEach((message) => {
                    if (message.literature?.kind === 'draft' && message.literature.drafts.length
                        && message.literature.drafts.every((draft) => confirmedTokens.has(draft.draft_token))) {
                        message.literature.confirmed = true;
                    }
                });
                if (await this.applyLiteratureInsertion(assistantMessage)) paperToOpen = assistantMessage;
            }
            this.copiedConversation = false;
            this.retryAction = null;
            this.retryContext = null;
            return payload;
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.setError('Network interrupted', error instanceof Error && error.message
                    ? error.message
                    : 'A network error interrupted the request.');
            }
        } finally {
            if (requestSequence === this.requestSequence) {
                this.isLoading = false;
                this.abortController = null;
                this.scrollToLatest({ revealReply: true });
                await this.saveConversation();
                if (paperToOpen && requestSequence === this.requestSequence) await this.openLiteraturePaper(paperToOpen);
            }
        }
    },

    contextMessages() {
        return this.messages
            .filter((message) => ['user', 'assistant'].includes(message.role) && message.context !== false)
            .slice(-8)
            .map((message) => {
                const paragraphs = message.role === 'assistant' && message.literature?.kind === 'draft'
                    ? message.literature.drafts.slice(0, 3).map((draft) => String(draft.paragraph || '').slice(0, 2000)).filter(Boolean).join('\n\n')
                    : '';
                const content = paragraphs
                    ? `${String(message.content).slice(0, 1000)}\n\nEarlier editable RRL draft (conversation text, not source evidence):\n${paragraphs}`
                    : String(message.content);
                return { role: message.role, content: content.slice(0, researchAssistantMessageLimit) };
            });
    },

    async retry() {
        if (this.isLoading || this.retryAfter > 0) return;
        if (this.errorTitle === 'Chat is full') {
            const draft = this.draft;
            if (await this.newConversation()) { this.draft = draft; this.rememberConversation(); }
            return;
        }
        if (this.errorTitle === 'History unavailable' && this.historyRetryConversationId) return this.openConversation(this.historyRetryConversationId);
        if (['Saved chat unavailable', 'History unavailable'].includes(this.errorTitle)) return this.restoreConversation(true);
        if (this.errorTitle === 'Chat not saved') return this.saveConversation();
        if (!this.contextMessages().length) return;
        await this.requestReply(this.retryAction, this.retryContext);
    },

    stop() {
        this.requestSequence += 1;
        this.abortController?.abort();
        this.abortController = null;
        this.isLoading = false;
    },

    startRetryCountdown(seconds) {
        this.retryAfter = Math.max(1, seconds);

        const timer = window.setInterval(() => {
            this.retryAfter -= 1;
            if (this.retryAfter <= 0) window.clearInterval(timer);
        }, 1000);
    },

    async copyMessage(message) {
        try {
            const paragraphs = message.literature?.kind === 'draft' && Array.isArray(message.literature.drafts)
                ? message.literature.drafts.map(draft => draft.paragraph).filter(Boolean).join('\n\n') : '';
            await navigator.clipboard.writeText(paragraphs || message.content);
            this.copiedMessageId = message.id;
            window.setTimeout(() => {
                if (this.copiedMessageId === message.id) this.copiedMessageId = null;
            }, 1500);
        } catch {
            this.setError('Copy failed', 'The response could not be copied automatically.');
        }
    },

    transcriptText() {
        const selectedContext = this.contextEnabled ? this.selectedContext() : null;
        const lines = ['Athena Research Assistant transcript'];

        if (selectedContext) {
            lines.push(`Proposal context: ${selectedContext.label} (${selectedContext.status})`);
        }

        lines.push('');

        this.messages.forEach((message) => {
            const speaker = message.role === 'user' ? 'You' : 'Athena';
            lines.push(`${speaker}:`);
            lines.push(message.content);

            if (Array.isArray(message.sources) && message.sources.length) {
                lines.push(`Available sources: ${message.sources.map((source) => `${source.reference} - ${source.title}`).join('; ')}`);
            }

            lines.push('');
        });

        return lines.join('\n').trim();
    },

    async copyConversation() {
        try {
            await navigator.clipboard.writeText(this.transcriptText());
            this.copiedConversation = true;
            window.setTimeout(() => {
                this.copiedConversation = false;
            }, 1500);
        } catch {
            this.setError('Copy failed', 'The chat could not be copied automatically.');
        }
    },

    exportConversation() {
        try {
            const blob = new Blob([this.transcriptText()], { type: 'text/plain;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');

            link.href = url;
            link.download = `athena-research-assistant-${new Date().toISOString().slice(0, 10)}.txt`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);
        } catch {
            this.setError('Export failed', 'The chat transcript could not be exported.');
        }
    },

    async newConversation() {
        if (!await this.restoreConversation()) return false;
        this.conversationSwitchSequence++;
        this.rememberConversation();
        this.stop();
        const context = this.contextPayload(false);
        const contextLabel = this.conversationContextLabel;
        const hadConversation = this.hasConversation();
        const savedConversation = await this.saveConversation();

        if (hadConversation && !savedConversation) return;

        this.clearConversation({ remember: false });
        this.applyConversationContext(context);
        this.conversationContextLabel = contextLabel;
        if (this.pendingLiteratureRequest) this.clearLiteratureRequest();
        this.rememberConversation();
        return true;
    },

    clearConversation(options = {}) {
        this.stop();
        this.conversationRestoreSequence++;
        this.conversationRestorePromise = null;
        this.historyRestoring = false;
        this.conversationReady = true;
        this.conversationFresh = true;
        this.conversationVersion = null;
        this.conversationContext = null;
        this.conversationContextLabel = '';
        this.conversationNotice = '';
        this.historyRetryConversationId = null;
        this.reviewContext = null;
        this.reportContext = null;
        this.proposalHelpOpen = false;
        this.messages = [];
        this.currentConversationId = null;
        this.draft = '';
        this.resetComposers();
        this.error = '';
        this.errorTitle = '';
        this.retryAfter = 0;
        this.retryAction = null;
        this.retryContext = null;
        this.documentPickerOpen = false;
        this.documentOptions = [];
        this.selectedDocumentToken = '';
        this.activeDocument = null;
        this.documentAnalysisPending = false;
        this.documentRequestSequence++;
        this.documentLoading = false;
        this.documentError = '';
        this.copiedMessageId = null;
        this.copiedConversation = false;
        if (options.remember !== false) this.rememberConversation();
        this.scrollToLatest();
    },

    resizeComposer(event) {
        const composer = event?.currentTarget;
        if (!composer) return;

        composer.style.height = 'auto';
        composer.style.height = `${Math.min(composer.scrollHeight, 176)}px`;
    },

    handleComposerKeydown(event) {
        if (event.defaultPrevented) return;
        if (event.key !== 'Enter') return;
        if (event.shiftKey || event.ctrlKey || event.metaKey || event.altKey) return;
        if (event.isComposing) return;

        event.preventDefault();
        this.send();
    },

    resetComposers() {
        window.setTimeout(() => {
            document.querySelectorAll('[data-assistant-composer]').forEach((composer) => {
                composer.style.height = 'auto';
            });
        });
    },

    scrollToLatest({ revealReply = false } = {}) {
        window.setTimeout(() => {
            document.querySelectorAll('[data-assistant-messages]').forEach((container) => {
                if (!container.clientHeight) return;
                if (revealReply && container.hasAttribute('data-reading-earlier')) return;

                const reply = revealReply && container.querySelector('[data-assistant-thread] article:last-of-type[data-role="assistant"]');
                if (reply) {
                    const top = reply.getBoundingClientRect().top - container.getBoundingClientRect().top;
                    container.scrollTop += top - 20;
                } else {
                    container.scrollTop = container.scrollHeight;
                }
            });
        });
    },
});

Alpine.store('literatureSearch', {
    query: '',
    filters: {
        year_from: '',
        year_to: '',
        min_citations: '',
        open_access: false,
    },
    results: [],
    selectedIndex: null,
    failedSources: [],
    providerNotice: '',
    queryGuidance: null,
    searchRequestId: 0,
    isLoading: false,
    hasSearched: false,
    error: '',
    elapsedSeconds: 0,
    loadingTimer: null,
    selectedProposalId: '',
    selectedCollectionId: '',
    sharedSources: [],
    collections: [],
    libraryQuery: '',
    libraryCollectionFilter: '',
    collectionName: '',
    isCreatingCollection: false,
    collectionError: '',
    savingResultKeys: [],
    savedResultKeys: [],
    saveNotice: '',
    saveError: '',
    externalSource: {
        provider: 'Google Scholar',
        title: '',
        authors: '',
        year: '',
        venue: '',
        doi: '',
        url: '',
        citation: '',
        volume: '',
        issue: '',
        pages: '',
        publisher: '',
    },
    externalReference: '',
    isSavingExternalSource: false,
    synthesisReviewOpen: false,
    synthesisSource: null,
    synthesisSourceIsSaved: false,
    synthesisDraft: '',
    synthesisNotice: '',
    synthesisError: '',
    synthesisBasis: '',
    synthesisEvidenceText: '',
    synthesisWordCountFromServer: 0,
    isSynthesizing: false,
    synthesisRequestId: 0,
    fullTextPreview: '',
    fullTextSourceUrl: '',
    fullTextContentType: '',
    fullTextNotice: '',
    fullTextError: '',
    fullTextResultKey: '',
    fullTextRequestId: 0,
    isLoadingFullText: false,
    isSavingDraft: false,
    isDiscardingDraft: false,

    initializeLibrary(workspace) {
        if (!workspace) return;

        this.sharedSources = this.parseDatasetArray(workspace.dataset.librarySources);
        this.collections = this.parseDatasetArray(workspace.dataset.libraryCollections);
        this.savedResultKeys = this.sharedSources
            .map((source) => this.resultKey(source))
            .filter(Boolean);
    },

    parseDatasetArray(value) {
        try {
            const parsed = JSON.parse(value || '[]');

            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    },

    filteredLibrarySources() {
        const query = this.libraryQuery.trim().toLowerCase();
        const collectionId = Number(this.libraryCollectionFilter);

        return this.sharedSources.filter((source) => {
            const matchesQuery = !query || [source.title, source.authors, source.venue, source.doi]
                .some((value) => String(value || '').toLowerCase().includes(query));
            const matchesCollection = !collectionId || (source.collections || [])
                .some((collection) => Number(collection.id) === collectionId);

            return matchesQuery && matchesCollection;
        });
    },

    async createCollection() {
        const name = this.collectionName.trim();
        const workspace = document.querySelector('[data-rrl-workspace]');
        const url = workspace?.dataset.literatureCollectionSaveUrl || '';

        if (!name || !url || this.isCreatingCollection) return;

        this.collectionError = '';
        this.saveNotice = '';
        this.isCreatingCollection = true;

        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ name }),
            });
            const payload = await response.json().catch(() => ({}));

            if (!response.ok || !payload.collection?.id) {
                this.collectionError = Object.values(payload.errors || {}).flat()[0]
                    || payload.message
                    || 'The shared collection could not be created.';
                return;
            }

            const existingCollection = this.collections.find(
                (collection) => Number(collection.id) === Number(payload.collection.id),
            );

            if (!existingCollection) {
                this.collections = [...this.collections, payload.collection]
                    .sort((left, right) => String(left.name).localeCompare(String(right.name)));
            }

            this.selectedCollectionId = String(payload.collection.id);
            this.collectionName = '';
            this.saveNotice = payload.message || 'Shared collection created.';
        } catch (error) {
            this.collectionError = error.message || 'A network error interrupted collection creation.';
        } finally {
            this.isCreatingCollection = false;
        }
    },

    async search() {
        if (this.isLoading) return;

        const query = this.query.trim();
        this.hasSearched = true;
        this.error = '';
        this.failedSources = [];
        this.providerNotice = '';
        this.queryGuidance = null;
        this.saveNotice = '';
        this.saveError = '';
        this.resetFullTextPreview();

        if (query.length < 3) {
            this.results = [];
            this.selectedIndex = null;
            this.error = 'Enter at least 3 characters to search for related literature.';
            return;
        }

        const searchUrl = document.body.dataset.literatureSearchUrl;

        if (!searchUrl || this.isLoading) return;

        const requestId = ++this.searchRequestId;
        this.isLoading = true;
        this.startLoadingTimer();

        try {
            const payload = await fetchLiteratureSearch(
                searchUrl,
                document.querySelector('meta[name="csrf-token"]').content,
                this.searchPayload(query),
            );
            if (requestId !== this.searchRequestId) return;

            this.failedSources = Array.isArray(payload.failed_sources) ? payload.failed_sources : [];
            this.providerNotice = [payload.provider_notice, payload.search_notice].filter(Boolean).join(' ');
            this.queryGuidance = payload.query_guidance && typeof payload.query_guidance === 'object'
                ? payload.query_guidance
                : null;

            this.results = Array.isArray(payload.results) ? payload.results : [];
            this.selectedIndex = this.results.length > 0 ? 0 : null;
        } catch (error) {
            if (requestId !== this.searchRequestId) return;

            this.results = [];
            this.selectedIndex = null;
            this.error = error.message || 'A network error interrupted the literature search.';
        } finally {
            if (requestId === this.searchRequestId) {
                this.isLoading = false;
                this.stopLoadingTimer();
            }
        }
    },

    startLoadingTimer() {
        this.stopLoadingTimer();
        this.elapsedSeconds = 0;
        this.loadingTimer = window.setInterval(() => {
            this.elapsedSeconds += 1;
        }, 1000);
    },

    stopLoadingTimer() {
        if (this.loadingTimer) window.clearInterval(this.loadingTimer);
        this.loadingTimer = null;
    },

    loadingStage() {
        if (this.elapsedSeconds < 3) return 'Preparing your query and filters…';
        if (this.elapsedSeconds < 8) return 'Comparing metadata, abstracts, and identifiers…';

        return 'Removing duplicates and ranking the strongest matches…';
    },

    searchPayload(query) {
        return buildLiteratureSearchPayload(query, [], this.filters);
    },

    numberOrNull(value) {
        if (value === '' || value === null || value === undefined) return null;

        const number = Number(value);

        return Number.isFinite(number) ? number : null;
    },

    activeFilterCount() {
        const numericFilters = [
            this.filters.year_from,
            this.filters.year_to,
            this.filters.min_citations,
        ].filter((value) => value !== '' && value !== null && value !== undefined).length;

        return numericFilters + (this.filters.open_access ? 1 : 0);
    },

    selectResult(index) {
        if (!Number.isInteger(index) || !this.results[index]) return;

        this.selectedIndex = index;
        this.resetFullTextPreview();
    },

    selectedResult() {
        return Number.isInteger(this.selectedIndex)
            ? this.results[this.selectedIndex] || null
            : null;
    },

    resultKey(result) {
        if (!result) return '';

        return String(result.doi || result.url || result.title || '')
            .trim()
            .toLowerCase();
    },

    proposalResultKey(result) {
        return `proposal:${this.selectedProposalId}:${result?.id || this.resultKey(result)}`;
    },

    isSavingResult(result) {
        return this.savingResultKeys.includes(`library:${this.resultKey(result)}`)
            || this.savingResultKeys.includes(this.proposalResultKey(result));
    },

    isSavingLibrarySource(source) {
        return this.savingResultKeys.includes(this.proposalResultKey(source));
    },

    isSavedResult(result) {
        return this.savedResultKeys.includes(this.resultKey(result));
    },

    parseExternalCitation() {
        const citation = String(this.externalSource.citation || '').trim();

        if (!citation) return;

        const bibtex = (key) => citation.match(new RegExp(`${key}\\s*=\\s*[{"]([^}"]+)`, 'i'))?.[1]?.trim();
        const ris = (key) => citation.match(new RegExp(`^${key}\\s{2}-\\s(.+)$`, 'im'))?.[1]?.trim();
        const doi = citation.match(/10\.\d{4,9}\/[\w.()/:;-]+/i)?.[0];
        const url = citation.match(/https?:\/\/[^\s)>]+/i)?.[0];
        const year = citation.match(/\b(19|20)\d{2}\b/)?.[0];

        this.externalSource.title ||= bibtex('title') || ris('TI') || ris('T1') || '';
        this.externalSource.authors ||= bibtex('author')?.replaceAll(' and ', ', ') || ris('AU') || ris('A1') || '';
        this.externalSource.year ||= bibtex('year') || ris('PY')?.match(/\d{4}/)?.[0] || year || '';
        this.externalSource.venue ||= bibtex('journal') || bibtex('booktitle') || ris('JO') || ris('JF') || '';
        this.externalSource.volume ||= bibtex('volume') || ris('VL') || '';
        this.externalSource.issue ||= bibtex('number') || ris('IS') || '';
        this.externalSource.pages ||= bibtex('pages')?.replaceAll('--', '-') || [ris('SP'), ris('EP')].filter(Boolean).join('-');
        this.externalSource.publisher ||= bibtex('publisher') || ris('PB') || '';
        this.externalSource.doi ||= bibtex('doi') || ris('DO') || doi || '';
        this.externalSource.url ||= bibtex('url') || ris('UR') || url || '';
    },

    async saveExternalSource() {
        this.parseExternalCitation();
        const title = String(this.externalSource.title || '').trim();

        if (!title) {
            this.saveError = 'Add a paper title or paste a citation with a readable title.';
            return;
        }

        if (!String(this.externalSource.doi || '').trim() && !String(this.externalSource.url || '').trim()) {
            this.saveError = 'Add the DOI or a public source URL so the record can be verified.';
            return;
        }

        if (this.isSavingExternalSource) return;

        this.isSavingExternalSource = true;
        this.saveError = '';
        this.saveNotice = '';

        try {
            const result = {
                title,
                description: null,
                authors: String(this.externalSource.authors || '').trim() || null,
                year: this.numberOrNull(this.externalSource.year),
                venue: String(this.externalSource.venue || '').trim() || null,
                volume: String(this.externalSource.volume || '').trim() || null,
                issue: String(this.externalSource.issue || '').trim() || null,
                pages: String(this.externalSource.pages || '').trim() || null,
                publisher: String(this.externalSource.publisher || '').trim() || null,
                doi: String(this.externalSource.doi || '').trim() || null,
                url: String(this.externalSource.url || '').trim() || null,
                source: `External: ${String(this.externalSource.provider || 'Other').trim() || 'Other'}`,
                citation_count: null,
                is_open_access: false,
                access_status: 'unknown',
                type: 'external record',
            };
            const saved = await this.saveResult(result);

            if (!saved?.id) return;

            this.externalReference = saved.reference || '';

            this.externalSource = {
                provider: this.externalSource.provider || 'Google Scholar',
                title: '',
                authors: '',
                year: '',
                venue: '',
                doi: '',
                url: '',
                citation: '',
                volume: '',
                issue: '',
                pages: '',
                publisher: '',
            };
            this.saveNotice = 'External source saved to the shared library. Choose Add to proposal from the library when you are ready.';
        } finally {
            this.isSavingExternalSource = false;
        }
    },

    hasSynthesisEvidence(source = this.synthesisSource) {
        return Boolean(Number(source?.id) > 0 && Number(this.selectedProposalId) > 0)
            || this.synthesisEvidenceText.length >= 500;
    },

    resetFullTextPreview() {
        this.fullTextRequestId += 1;
        this.fullTextPreview = '';
        this.fullTextSourceUrl = '';
        this.fullTextContentType = '';
        this.fullTextNotice = '';
        this.fullTextError = '';
        this.fullTextResultKey = '';
        this.isLoadingFullText = false;
    },

    accessLabel(source) {
        return source?.access_label || ({
            open_access: 'Open-access full text available',
            abstract_only: 'Abstract available; full text not accessed',
            restricted: 'Paywalled or restricted',
            unknown: 'Full-text access unknown',
        }[source?.access_status] || 'Full-text access unknown');
    },

    accessExplanation(source) {
        return ({
            open_access: 'This index supplied a public full-text location. ATHENA will retrieve it only when you choose Load available full text.',
            abstract_only: 'The index supplied an abstract, but ATHENA has not been given a public full-text source.',
            restricted: 'The provider reports restricted access. ATHENA will not bypass a paywall, sign-in, or institutional access control.',
            unknown: 'The provider did not give enough information to verify full-text availability. This is not treated as proof of a paywall.',
        }[source?.access_status] || 'Full-text availability has not been verified.');
    },

    async loadFullText(source = this.selectedResult()) {
        const workspace = document.querySelector('[data-rrl-workspace]');
        const url = workspace?.dataset.literatureFullTextPreviewUrl || '';

        if (!source?.full_text_token || !url || this.isLoadingFullText) return;

        const requestId = ++this.fullTextRequestId;
        this.fullTextError = '';
        this.fullTextNotice = '';
        this.isLoadingFullText = true;

        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ source_token: source.full_text_token }),
            });
            const payload = await response.json().catch(() => ({}));

            if (requestId !== this.fullTextRequestId) return;

            if (!response.ok) {
                this.fullTextError = payload.message || payload.failure_reason || 'The complete paper could not be read. Attach a complete readable PDF in Sources before drafting.';
                return;
            }

            this.fullTextPreview = String(payload.preview_text || '');
            this.fullTextSourceUrl = String(payload.source_url || '');
            this.fullTextContentType = String(payload.content_type || '');
            this.fullTextNotice = String(payload.notice || 'Open-access text loaded transiently.');
            this.fullTextResultKey = this.resultKey(source);
        } catch (error) {
            if (requestId === this.fullTextRequestId) {
                this.fullTextError = error.message || 'A network error interrupted paper extraction. Try again or attach a complete readable PDF in Sources.';
            }
        } finally {
            if (requestId === this.fullTextRequestId) this.isLoadingFullText = false;
        }
    },

    async prepareSynthesis(source, sourceIsSaved = false) {
        if (!source) return;

        if (!Number(this.selectedProposalId)) {
            this.saveError = 'Choose an editable proposal before saving research notes.';
            return;
        }

        this.saveNotice = '';
        this.saveError = '';
        const librarySource = sourceIsSaved ? source : await this.saveResult(source);

        if (!librarySource?.id) return;

        const linkedSource = await this.attachSourceToProposal(librarySource, null, null, false);

        if (!linkedSource?.id) return;

        this.synthesisSource = linkedSource;
        this.synthesisSourceIsSaved = true;
        this.synthesisDraft = String(linkedSource.rrl_note || '').trim();
        this.synthesisNotice = '';
        this.synthesisError = '';
        const hasCurrentFullText = this.fullTextPreview.length >= 500 && this.fullTextResultKey === this.resultKey(source);
        this.synthesisBasis = this.synthesisDraft ? (linkedSource.rrl_evidence_basis || 'unavailable') : 'full_text';
        this.synthesisEvidenceText = hasCurrentFullText ? this.fullTextPreview : '';
        this.synthesisWordCountFromServer = 0;
        this.synthesisReviewOpen = true;
        document.body.classList.add('overflow-y-hidden');

        if (this.synthesisDraft && this.synthesisBasis !== 'full_text') {
            this.synthesisError = 'This saved paragraph was based on an abstract or unverified evidence. Generate a new draft from the complete paper before inserting it.';
            return;
        }

        if (!this.hasSynthesisEvidence(linkedSource)) {
            this.synthesisError = 'Attach a complete readable PDF in Sources before generating a draft.';
            return;
        }

        if (this.synthesisDraft) {
            this.synthesisNotice = 'Loaded the proposal-specific saved draft. Edit it, generate again, discard it, or confirm it for insertion.';
            return;
        }

        await this.generateSynthesis();
    },

    closeSynthesisReview() {
        this.synthesisRequestId += 1;
        this.synthesisReviewOpen = false;
        this.isSynthesizing = false;
        document.body.classList.remove('overflow-y-hidden');
    },

    async generateSynthesis(basis = 'full_text') {
        const source = this.synthesisSource;
        const workspace = document.querySelector('[data-rrl-workspace]');
        const synthesisUrl = workspace?.dataset.literatureSynthesisUrl || '';

        if (!source || !synthesisUrl || basis !== 'full_text' || this.isSynthesizing) return;

        this.synthesisError = '';
        this.synthesisNotice = '';
        this.isSynthesizing = true;
        const requestId = ++this.synthesisRequestId;

        try {
            const response = await fetch(synthesisUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({
                    proposal_draft_id: Number(this.selectedProposalId),
                    source_link_id: Number(source.id),
                    evidence_basis: basis,
                }),
            });
            const payload = await response.json().catch(() => ({}));

            if (requestId !== this.synthesisRequestId) return;

            if (!response.ok) {
                this.synthesisError = response.status === 419
                    ? 'Refresh the page, then generate the synthesis again.'
                    : Object.values(payload.errors || {}).flat()[0]
                        || payload.message
                        || 'The paper-based synthesis could not be prepared. Attach a complete readable PDF in Sources.';
                return;
            }

            if (payload.basis !== 'full_text') throw new Error('A draft based on the complete source paper is required.');
            this.synthesisDraft = String(payload.synthesis || '').trim();
            this.synthesisBasis = 'full_text';
            this.synthesisEvidenceText = this.fullTextResultKey === this.resultKey(source) ? this.fullTextPreview : '';
            this.synthesisWordCountFromServer = Number(payload.word_count) || this.synthesisWordCount();
            this.synthesisNotice = String(payload.notice || 'Drafted from source-paper text. Review it against the original paper.');
            await this.persistSynthesisDraft('draft');

            window.setTimeout(() => {
                document.getElementById('literature-synthesis-draft')?.focus();
            }, 100);
        } catch (error) {
            if (requestId === this.synthesisRequestId) {
                this.synthesisError = error.message || 'A network error interrupted synthesis generation.';
            }
        } finally {
            if (requestId === this.synthesisRequestId) this.isSynthesizing = false;
        }
    },

    synthesisWordCount() {
        const words = this.synthesisDraft.trim().match(/\S+/g);

        return words ? words.length : 0;
    },

    async confirmSynthesis() {
        const draft = this.synthesisDraft.trim();
        const source = this.synthesisSource;
        if (!source || draft.length < 40 || this.isSynthesizing) {
            this.synthesisError = 'Review or write a complete RRL paragraph before inserting it.';
            return;
        }

        const saved = await this.persistSynthesisDraft('confirmed');

        if (!saved) return;

        this.redirectToDetailedProposal(source, 'both');
    },

    async saveResult(result, applyTo = null, rrlNote = null) {
        const proposalId = Number(this.selectedProposalId);
        const workspace = document.querySelector('[data-rrl-workspace]');
        const librarySaveUrl = workspace?.dataset.literatureLibrarySaveUrl || '';
        const saveKey = `library:${this.resultKey(result)}`;

        if (!result || !librarySaveUrl || this.savingResultKeys.includes(saveKey)) return null;

        if (['rrl', 'reference', 'both'].includes(applyTo) && !proposalId) {
            this.saveError = 'Choose an editable proposal before using this paper in a draft.';
            return null;
        }

        this.saveNotice = '';
        this.saveError = '';
        this.savingResultKeys = [...this.savingResultKeys, saveKey];

        try {
            const response = await fetch(librarySaveUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({
                    title: result.title,
                    description: result.description || null,
                    authors: result.authors || null,
                    year: result.year || null,
                    venue: result.venue || null,
                    doi: result.doi || null,
                    url: result.url || null,
                    source: result.source,
                    citation_count: Number.isInteger(result.citation_count) ? result.citation_count : null,
                    is_open_access: Boolean(result.is_open_access),
                    access_status: result.access_status || 'unknown',
                    full_text_url: result.full_text_url || null,
                    full_text_token: result.full_text_token || null,
                    provider_identifier: result.provider_identifier || null,
                    volume: result.volume || null,
                    issue: result.issue || null,
                    pages: result.pages || null,
                    publisher: result.publisher || null,
                    publication_date: result.publication_date || null,
                    type: result.type || null,
                    collection_id: Number(this.selectedCollectionId) || null,
                }),
            });
            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                if (response.status === 419) {
                    this.saveError = 'Refresh the page, then save the source again.';
                } else if (response.status === 422) {
                    this.saveError = Object.values(payload.errors || {}).flat()[0]
                        || payload.message
                        || 'This source is missing metadata required for the shared library.';
                } else if (response.status === 429) {
                    this.saveError = 'Too many save requests were sent. Please wait a moment.';
                } else {
                    this.saveError = payload.message || 'The source could not be saved to the shared library.';
                }

                return null;
            }

            const resultKey = this.resultKey(result);

            if (!this.savedResultKeys.includes(resultKey)) {
                this.savedResultKeys = [...this.savedResultKeys, resultKey];
            }

            if (payload.source?.id) {
                this.upsertSharedSource(payload.source);
            }

            if (['rrl', 'reference', 'both'].includes(applyTo) && payload.source?.id) {
                await this.attachSourceToProposal(payload.source, applyTo, rrlNote);
                return payload.source;
            }

            this.saveNotice = payload.message || 'Paper saved to the shared literature library.';
            return payload.source || null;
        } catch (error) {
            this.saveError = error.message || 'A network error interrupted the save.';
            return null;
        } finally {
            this.savingResultKeys = this.savingResultKeys.filter((key) => key !== saveKey);
        }
    },

    upsertSharedSource(source) {
        this.sharedSources = [
            source,
            ...this.sharedSources.filter((item) => Number(item.id) !== Number(source.id)),
        ];
    },

    async useLibrarySource(source, applyTo) {
        this.saveNotice = '';
        this.saveError = '';

        if (!Number(this.selectedProposalId)) {
            this.saveError = 'Choose an editable proposal before using a shared paper.';
            return;
        }

        if (['rrl', 'both'].includes(applyTo)) {
            await this.prepareSynthesis(source, true);
            return;
        }

        await this.attachSourceToProposal(source, applyTo);
    },

    async attachSourceToProposal(source, applyTo, rrlNote = null, redirect = true) {
        const proposalId = Number(this.selectedProposalId);
        const sourceId = Number(source?.id);
        const workspace = document.querySelector('[data-rrl-workspace]');
        const attachUrlTemplate = workspace?.dataset.literatureAttachUrlTemplate || '';
        const detailedProposalUrlTemplate = workspace?.dataset.detailedProposalUrlTemplate || '';
        const saveKey = this.proposalResultKey(source);

        if (!proposalId || !sourceId || !attachUrlTemplate || this.savingResultKeys.includes(saveKey)) return null;

        this.savingResultKeys = [...this.savingResultKeys, saveKey];

        try {
            const attachUrl = attachUrlTemplate
                .replace('__proposal__', encodeURIComponent(proposalId))
                .replace('__source__', encodeURIComponent(sourceId));
            const response = await fetch(attachUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify(rrlNote ? { rrl_note: rrlNote } : {}),
            });
            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                if (response.status === 403) {
                    this.saveError = 'You no longer have permission to edit that proposal.';
                } else if (response.status === 419) {
                    this.saveError = 'Refresh the page, then link the paper again.';
                } else {
                    this.saveError = payload.message || 'The shared paper could not be linked to the proposal.';
                }
                return null;
            }

            if (redirect && ['rrl', 'reference', 'both'].includes(applyTo) && payload.source?.id && detailedProposalUrlTemplate) {
                this.redirectToDetailedProposal(payload.source, applyTo);
                return payload.source;
            }

            this.saveNotice = payload.message || 'Shared paper linked to the proposal.';
            return payload.source || null;
        } catch (error) {
            this.saveError = error.message || 'A network error interrupted the proposal link.';
            return null;
        } finally {
            this.savingResultKeys = this.savingResultKeys.filter((key) => key !== saveKey);
        }
    },

    draftUrl(action, source = this.synthesisSource) {
        const workspace = document.querySelector('[data-rrl-workspace]');
        const key = action === 'discard' ? 'literatureDraftDiscardUrlTemplate' : 'literatureDraftUpdateUrlTemplate';
        const template = workspace?.dataset[key] || '';

        return template
            .replace('__proposal__', encodeURIComponent(Number(this.selectedProposalId)))
            .replace('__link__', encodeURIComponent(Number(source?.id)));
    },

    async persistSynthesisDraft(status = 'draft') {
        const draft = this.synthesisDraft.trim();
        const url = this.draftUrl('update');

        if (!draft || !url || this.isSavingDraft) return false;
        if (this.synthesisBasis !== 'full_text') {
            this.synthesisError = 'Regenerate this paragraph from the complete source paper before saving or inserting it.';
            return false;
        }

        this.isSavingDraft = true;
        this.synthesisError = '';

        try {
            const response = await fetch(url, {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({
                    rrl_note: draft,
                    rrl_evidence_basis: this.synthesisBasis,
                    rrl_draft_status: status,
                }),
            });
            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                this.synthesisError = Object.values(payload.errors || {}).flat()[0] || payload.message || 'The RRL draft could not be saved.';
                return false;
            }

            this.synthesisSource = payload.source || this.synthesisSource;
            this.synthesisNotice = payload.message || this.synthesisNotice;
            return true;
        } catch (error) {
            this.synthesisError = error.message || 'A network error interrupted draft saving.';
            return false;
        } finally {
            this.isSavingDraft = false;
        }
    },

    async discardSynthesisDraft() {
        const url = this.draftUrl('discard');

        if (!url || this.isDiscardingDraft) return;

        this.isDiscardingDraft = true;
        this.synthesisError = '';

        try {
            const response = await fetch(url, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
            });
            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                this.synthesisError = payload.message || 'The RRL draft could not be discarded.';
                return;
            }

            this.synthesisDraft = '';
            this.synthesisNotice = payload.message || 'Draft discarded.';
        } catch (error) {
            this.synthesisError = error.message || 'A network error interrupted draft discard.';
        } finally {
            this.isDiscardingDraft = false;
        }
    },

    redirectToDetailedProposal(source, applyTo) {
        const workspace = document.querySelector('[data-rrl-workspace]');
        const template = workspace?.dataset.detailedProposalUrlTemplate || '';

        if (!template || !source?.id) return;

        const url = new URL(template.replace('__proposal__', encodeURIComponent(Number(this.selectedProposalId))), window.location.origin);
        url.searchParams.set('literature_source', String(source.id));
        url.searchParams.set('apply_to', applyTo);
        url.hash = applyTo === 'reference' ? 'references' : 'related-literature';
        window.location.assign(url.toString());
    },

    filterSummary() {
        const yearFrom = this.numberOrNull(this.filters.year_from);
        const yearTo = this.numberOrNull(this.filters.year_to);
        const minCitations = this.numberOrNull(this.filters.min_citations);
        const parts = [];

        if (yearFrom !== null || yearTo !== null) {
            parts.push(`years ${yearFrom ?? 'any'}-${yearTo ?? 'present'}`);
        }

        if (minCitations !== null) {
            parts.push(`at least ${minCitations} citations`);
        }

        if (this.filters.open_access) {
            parts.push('open access only');
        }

        return parts.length ? parts.join(', ') : 'no filters';
    },

    askAthena() {
        if (!this.results.length) return;

        const assistant = Alpine.store('researchAssistant');

        if (!assistant || assistant.proposalChangesBusy()) return;

        assistant.openDrawer();
        return assistant.sendPrompt(this.athenaPrompt());
    },

    athenaPrompt() {
        const resultLines = this.results.slice(0, 6).map((result, index) => {
            const year = result.year ? ` (${result.year})` : '';
            const citations = Number.isInteger(result.citation_count) ? `; citations: ${result.citation_count}` : '';
            const doi = result.doi ? `; DOI: ${compactAssistantText(result.doi, 100)}` : '';

            return [
                `${index + 1}. ${compactAssistantText(result.title, 180)}${year}`,
                `Authors: ${compactAssistantText(result.authors || 'Authors not listed', 180)}`,
                `Source: ${compactAssistantText(result.source, 80)}${result.venue ? `, ${compactAssistantText(result.venue, 120)}` : ''}${citations}${doi}`,
                `Description: ${compactAssistantText(result.description, 320)}`,
            ].join('\n');
        }).join('\n\n');

        return [
            'Help me organize these real RRL search results.',
            `Search topic/title: ${this.query.trim()}`,
            `Filters: ${this.filterSummary()}`,
            '',
            resultLines,
            '',
            'Please identify common themes, possible gaps, and a practical RRL outline. Do not invent additional citations.',
        ].join('\n');
    },

    clear() {
        this.searchRequestId += 1;
        this.isLoading = false;
        this.query = '';
        this.filters = {
            year_from: '',
            year_to: '',
            min_citations: '',
            open_access: false,
        };
        this.results = [];
        this.selectedIndex = null;
        this.failedSources = [];
        this.providerNotice = '';
        this.queryGuidance = null;
        this.error = '';
        this.hasSearched = false;
        this.saveNotice = '';
        this.saveError = '';
        this.resetFullTextPreview();
        this.stopLoadingTimer();
    },
});

Alpine.store('conferenceSearch', {
    query: '',
    activeQuery: '',
    lastSearchQuery: '',
    results: [],
    failedSources: [],
    searchRequestId: 0,
    isLoading: false,
    hasSearched: false,
    elapsedSeconds: 0,
    loadingTimer: null,
    error: '',

    async search() {
        const query = this.query.trim();
        this.hasSearched = true;
        this.error = '';
        this.failedSources = [];

        if (query.length < 3) {
            this.results = [];
            this.error = 'Enter at least 3 characters to scrape conference listings.';
            return;
        }

        const searchUrl = document.body.dataset.conferenceSearchUrl;

        if (!searchUrl || this.isLoading) return;

        const requestId = ++this.searchRequestId;
        this.results = [];
        this.activeQuery = query;
        this.lastSearchQuery = query;
        this.startLoadingTimer();

        try {
            const response = await fetch(searchUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ query }),
            });

            const payload = await response.json().catch(() => ({}));
            if (requestId !== this.searchRequestId) return;

            this.failedSources = Array.isArray(payload.failed_sources) ? payload.failed_sources : [];

            if (!response.ok) {
                this.results = [];

                if (response.status === 419) {
                    this.error = 'Refresh the page, then try the conference search again.';
                    return;
                }

                if (response.status === 422) {
                    this.error = payload.errors?.query?.[0] || payload.message || 'Enter a valid conference topic or title.';
                    return;
                }

                if (response.status === 429) {
                    this.error = 'Too many conference searches were sent. Please wait a moment, then retry.';
                    return;
                }

                this.error = payload.message || 'The conference scraper could not be completed right now.';
                return;
            }

            this.results = Array.isArray(payload.results) ? payload.results : [];
        } catch (error) {
            if (requestId !== this.searchRequestId) return;

            this.results = [];
            this.error = error.message || 'A network error interrupted the conference scraper.';
        } finally {
            if (requestId === this.searchRequestId) {
                this.isLoading = false;
                this.stopLoadingTimer();
            }
        }
    },

    startLoadingTimer() {
        this.stopLoadingTimer();
        this.elapsedSeconds = 0;
        this.isLoading = true;
        this.loadingTimer = window.setInterval(() => {
            this.elapsedSeconds += 1;
        }, 1000);
    },

    stopLoadingTimer() {
        if (this.loadingTimer !== null) {
            window.clearInterval(this.loadingTimer);
            this.loadingTimer = null;
        }
    },

    loadingMessage() {
        if (this.elapsedSeconds >= 8) {
            return 'Still searching \u2014 the source is taking a little longer';
        }

        if (this.elapsedSeconds >= 2) {
            return 'Scanning public conference listings';
        }

        return 'Connecting to the conference source';
    },

    askAthena() {
        if (!this.results.length) return;

        const assistant = Alpine.store('researchAssistant');

        if (!assistant || assistant.proposalChangesBusy()) return;

        assistant.openDrawer();
        return assistant.sendPrompt(this.athenaPrompt());
    },

    athenaPrompt() {
        const resultLines = this.results.slice(0, 6).map((result, index) => {
            const relevance = Number.isInteger(result.relevance_score) ? `; relevance: ${result.relevance_score}%` : '';
            const scope = result.scope_label ? `; scope: ${compactAssistantText(result.scope_label, 80)}` : '';
            const matchedTerms = Array.isArray(result.matched_keywords) && result.matched_keywords.length
                ? `; matched terms: ${compactAssistantText(result.matched_keywords.join(', '), 160)}`
                : '';

            return [
                `${index + 1}. ${compactAssistantText(result.title, 180)}`,
                `Source: ${compactAssistantText(result.source, 80)}${scope}${relevance}${matchedTerms}${result.location ? `; location: ${compactAssistantText(result.location, 100)}` : ''}${result.deadline ? `; deadline: ${compactAssistantText(result.deadline, 80)}` : ''}${result.event_date ? `; event date: ${compactAssistantText(result.event_date, 80)}` : ''}`,
                `Description: ${compactAssistantText(result.description, 320)}`,
                result.url ? `Link: ${compactAssistantText(result.url, 240)}` : '',
            ].filter(Boolean).join('\n');
        }).join('\n\n');

        return [
            'Help me compare these scraped conference publishing opportunities.',
            `Research topic/title: ${this.lastSearchQuery || this.query.trim()}`,
            '',
            resultLines,
            '',
            'Please suggest which venues look most relevant, what deadline risks to check, and what details I should verify on the official CFP pages. Do not invent conference details.',
        ].join('\n');
    },

    clear() {
        this.searchRequestId += 1;
        this.stopLoadingTimer();
        this.query = '';
        this.activeQuery = '';
        this.lastSearchQuery = '';
        this.results = [];
        this.failedSources = [];
        this.error = '';
        this.hasSearched = false;
        this.elapsedSeconds = 0;
        this.isLoading = false;
    },
});

Alpine.data('proposalDraftProjectDetails', (config = {}) => ({
    durationMonths: config.initialDuration ?? '',
    plannedStart: normalizeIsoDate(config.initialStart),
    plannedEnd: normalizeIsoDate(config.initialEnd),
    projectDetailsComplete: Boolean(config.initialComplete),
    lastSavedProjectDetailsComplete: Boolean(config.initialComplete),
    autoSave: Boolean(config.autoSave),
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    lastSavedProjectDetails: '',

    init() {
        this.$watch('durationMonths', () => {
            this.syncPlannedEnd();
            this.scheduleProjectDetailsAutoSave();
        });
        this.$watch('plannedStart', () => {
            this.syncPlannedEnd();
            this.scheduleProjectDetailsAutoSave();
        });
        this.$watch('plannedEnd', () => this.scheduleProjectDetailsAutoSave());

        if (!this.plannedEnd) this.syncPlannedEnd();

        if (this.autoSave) {
            this.$nextTick(() => this.startProjectDetailsAutoSave());
        }
    },

    syncPlannedEnd() {
        this.plannedEnd = addCalendarMonths(this.plannedStart, this.durationMonths);
    },

    startProjectDetailsAutoSave() {
        const form = this.projectDetailsForm();

        if (!(form instanceof HTMLFormElement)) return;

        this.lastSavedProjectDetails = this.projectDetailsFingerprint(form);

        form.addEventListener('input', () => this.scheduleProjectDetailsAutoSave());
        form.addEventListener('change', () => this.scheduleProjectDetailsAutoSave());
    },

    projectDetailsForm() {
        return this.$el.querySelector('[data-project-details-autosave-form]');
    },

    projectDetailsFingerprint(form) {
        return JSON.stringify([...new FormData(form).entries()]
            .filter(([name]) => !['_token', '_method', 'draft_version'].includes(name)));
    },

    projectDetailsStatus(message, state = 'idle') {
        const status = this.$el.querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    scheduleProjectDetailsAutoSave() {
        if (!this.autoSave || this.autoSaveBlocked) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.projectDetailsForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (!form.checkValidity()) {
            this.projectDetailsComplete = false;
            this.projectDetailsStatus('Finish the required fields to save automatically.');

            return;
        }

        if (this.projectDetailsFingerprint(form) === this.lastSavedProjectDetails) {
            this.projectDetailsComplete = this.lastSavedProjectDetailsComplete;
            if (this.projectDetailsComplete) {
                this.projectDetailsStatus('All changes saved.', 'saved');
            }

            return;
        }

        this.projectDetailsStatus('Saving changes soon…');
        this.autoSaveTimer = window.setTimeout(() => this.saveProjectDetails(), 1200);
    },

    saveProjectDetailsNow() {
        window.clearTimeout(this.autoSaveTimer);

        return this.saveProjectDetails();
    },

    async saveProjectDetails() {
        const form = this.projectDetailsForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked) return;

        if (!form.checkValidity()) {
            this.projectDetailsComplete = false;
            this.projectDetailsStatus('Finish the required fields to save automatically.');

            return;
        }

        const fingerprint = this.projectDetailsFingerprint(form);

        if (fingerprint === this.lastSavedProjectDetails) return;

        this.autoSaveInFlight = true;
        this.projectDetailsStatus('Saving changes…', 'saving');

        try {
            const response = await fetch(form.action, {
                method: form.method,
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (response.status === 422 && autoSaveHasStaleVersionError(payload)) {
                this.autoSaveBlocked = true;
                this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                this.projectDetailsStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                return;
            }

            if (!response.ok) {
                throw new Error(autoSaveValidationMessage(payload, 'Project details could not be saved.'));
            }

            const version = form.querySelector('[name="draft_version"]');

            if (version instanceof HTMLInputElement) version.value = String(payload.draft_version);

            this.lastSavedProjectDetails = fingerprint;
            this.lastSavedProjectDetailsComplete = Boolean(payload.project_details_complete);

            if (this.projectDetailsFingerprint(form) !== fingerprint) {
                this.scheduleProjectDetailsAutoSave();

                return;
            }

            this.$el.dataset.paperDirty = 'false';
            this.projectDetailsComplete = this.lastSavedProjectDetailsComplete;
            this.projectDetailsStatus('Saved just now.', 'saved');
        } catch (error) {
            this.$el.dataset.paperDirty = 'true';

            if (error instanceof Error && error.message.includes('A teammate saved newer project details')) {
                this.autoSaveBlocked = true;
                this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                this.projectDetailsStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                return;
            }

            this.projectDetailsStatus('Could not save. Check your connection, then continue editing.', 'error');
        } finally {
            this.autoSaveInFlight = false;
        }
    },
}));

Alpine.data('proposalDateGuidance', (config = {}) => ({
    implementationStart: normalizeIsoDate(config.start),
    implementationEnd: normalizeIsoDate(config.end),
    dateLabel: config.label,

    dateWarning(value) {
        const date = normalizeIsoDate(value);
        if (!date) return '';

        const beforeStart = this.implementationStart && date < this.implementationStart;
        const afterEnd = this.implementationEnd && date > this.implementationEnd;
        if (!beforeStart && !afterEnd) return '';

        const boundary = beforeStart ? this.implementationStart : this.implementationEnd;
        const formatted = new Intl.DateTimeFormat(undefined, { month: 'long', day: 'numeric', year: 'numeric' }).format(localDateFromIso(boundary));
        return `Your ${this.dateLabel} is ${beforeStart ? 'before the scheduled implementation start' : 'after the scheduled implementation end'} on ${formatted}. You can keep this date.`;
    },
}));

Alpine.data('datePicker', (config = {}) => ({
    value: normalizeIsoDate(config.initialValue),
    min: normalizeIsoDate(config.min) || '1900-01-01',
    max: normalizeIsoDate(config.max) || '2100-12-31',
    required: Boolean(config.required),
    referenceDates: config.referenceDates || [],
    isOpen: false,
    suppressFocusOpen: false,
    viewMonth: new Date().getMonth(),
    viewYear: new Date().getFullYear(),
    panelId: `athena-date-picker-${Math.random().toString(36).slice(2, 10)}`,
    monthSelectId: `athena-date-picker-month-${Math.random().toString(36).slice(2, 10)}`,
    yearInputId: `athena-date-picker-year-${Math.random().toString(36).slice(2, 10)}`,
    weekdays: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],

    get formattedValue() {
        const date = localDateFromIso(this.value);

        if (!date) return '';

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        }).format(date);
    },

    get minYear() {
        return this.min ? Number(this.min.slice(0, 4)) : 1900;
    },

    get maxYear() {
        return this.max ? Number(this.max.slice(0, 4)) : 2100;
    },

    get todaySelectable() {
        return this.isSelectable(isoDateFromLocal(new Date()));
    },

    get calendarDays() {
        const safeYear = this.boundedViewYear();
        const safeMonth = Number.isInteger(Number(this.viewMonth)) ? Number(this.viewMonth) : new Date().getMonth();
        const firstDay = new Date(safeYear, safeMonth, 1);
        const calendarStart = new Date(safeYear, safeMonth, 1 - firstDay.getDay());
        const today = isoDateFromLocal(new Date());

        return Array.from({ length: 42 }, (_, index) => {
            const date = new Date(calendarStart);
            date.setDate(calendarStart.getDate() + index);
            const iso = isoDateFromLocal(date);
            const referenceLabel = this.referenceDates.filter(reference => reference.date === iso).map(reference => reference.label).join(' · ');

            return {
                iso,
                dayNumber: date.getDate(),
                label: new Intl.DateTimeFormat(undefined, {
                    weekday: 'long',
                    month: 'long',
                    day: 'numeric',
                    year: 'numeric',
                }).format(date) + (referenceLabel ? ` · ${referenceLabel}` : ''),
                referenceLabel,
                isCurrentMonth: date.getMonth() === safeMonth,
                isToday: iso === today,
                isSelected: iso === this.value,
                selectable: this.isSelectable(iso),
            };
        });
    },

    open() {
        const preferredDate = localDateFromIso(this.value) ?? new Date();
        const visibleDate = this.clampDate(preferredDate);

        this.viewMonth = visibleDate.getMonth();
        this.viewYear = visibleDate.getFullYear();
        this.isOpen = true;
    },

    handleFocus() {
        if (this.suppressFocusOpen) {
            this.suppressFocusOpen = false;
            return;
        }

        this.open();
    },

    close() {
        this.isOpen = false;
    },

    closeAndFocus() {
        this.close();
        this.suppressFocusOpen = true;
        this.$nextTick(() => {
            this.$refs.display?.focus({ preventScroll: true });
            this.$nextTick(() => {
                this.suppressFocusOpen = false;
            });
        });
    },

    toggle() {
        if (this.isOpen) {
            this.closeAndFocus();
            return;
        }

        this.open();
    },

    selectDate(iso) {
        if (!this.isSelectable(iso)) return;

        this.value = iso;
        this.closeAndFocus();
    },

    selectToday() {
        this.selectDate(isoDateFromLocal(new Date()));
    },

    clear() {
        if (this.required) return;

        this.value = '';
        this.closeAndFocus();
    },

    changeMonth(offset) {
        if (!this.canChangeMonth(offset)) return;

        const nextMonth = new Date(this.boundedViewYear(), Number(this.viewMonth) + offset, 1);
        this.viewMonth = nextMonth.getMonth();
        this.viewYear = nextMonth.getFullYear();
    },

    canChangeMonth(offset) {
        const target = new Date(this.boundedViewYear(), Number(this.viewMonth) + offset, 1);
        const monthStart = isoDateFromLocal(target);
        const monthEnd = isoDateFromLocal(new Date(target.getFullYear(), target.getMonth() + 1, 0));

        return (!this.min || monthEnd >= this.min) && (!this.max || monthStart <= this.max);
    },

    clampViewYear() {
        const fallbackYear = localDateFromIso(this.value)?.getFullYear() ?? new Date().getFullYear();
        const hasRequestedYear = String(this.viewYear).trim() !== '' && Number.isInteger(Number(this.viewYear));
        const requestedYear = hasRequestedYear ? Number(this.viewYear) : fallbackYear;

        this.viewYear = Math.min(this.maxYear, Math.max(this.minYear, requestedYear));
    },

    boundedViewYear() {
        const requestedYear = Number(this.viewYear);
        const fallbackYear = localDateFromIso(this.value)?.getFullYear() ?? new Date().getFullYear();
        const safeYear = Number.isInteger(requestedYear) ? requestedYear : fallbackYear;

        return Math.min(this.maxYear, Math.max(this.minYear, safeYear));
    },

    clampDate(date) {
        const iso = isoDateFromLocal(date);

        if (this.min && iso < this.min) return localDateFromIso(this.min);
        if (this.max && iso > this.max) return localDateFromIso(this.max);

        return date;
    },

    isSelectable(iso) {
        return Boolean(iso) && (!this.min || iso >= this.min) && (!this.max || iso <= this.max);
    },
}));

Alpine.data('dateTimePicker', (config = {}) => ({
    value: normalizeIsoDateTime(config.initialValue),
    required: Boolean(config.required),
    isOpen: false,
    suppressFocusOpen: false,
    viewMonth: new Date().getMonth(),
    viewYear: new Date().getFullYear(),
    hour: '09',
    minute: '00',
    panelId: `athena-date-time-picker-${Math.random().toString(36).slice(2, 10)}`,
    weekdays: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
    hourOptions: Array.from({ length: 24 }, (_, hour) => ({
        value: String(hour).padStart(2, '0'),
        label: new Intl.DateTimeFormat(undefined, { hour: 'numeric' }).format(new Date(2026, 0, 1, hour)),
    })),

    init() {
        this.syncTimeFromValue();
    },

    get selectedDate() {
        return this.value.slice(0, 10);
    },

    get formattedValue() {
        const date = localDateFromIso(this.selectedDate);

        if (!date) return '';

        const [hour, minute] = this.value.slice(11).split(':').map(Number);
        date.setHours(hour, minute, 0, 0);

        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
        }).format(date);
    },

    get calendarDays() {
        const safeYear = this.boundedViewYear();
        const safeMonth = Number.isInteger(Number(this.viewMonth)) ? Number(this.viewMonth) : new Date().getMonth();
        const firstDay = new Date(safeYear, safeMonth, 1);
        const calendarStart = new Date(safeYear, safeMonth, 1 - firstDay.getDay());
        const today = isoDateFromLocal(new Date());

        return Array.from({ length: 42 }, (_, index) => {
            const date = new Date(calendarStart);
            date.setDate(calendarStart.getDate() + index);
            const iso = isoDateFromLocal(date);

            return {
                iso,
                dayNumber: date.getDate(),
                label: new Intl.DateTimeFormat(undefined, {
                    weekday: 'long',
                    month: 'long',
                    day: 'numeric',
                    year: 'numeric',
                }).format(date),
                isCurrentMonth: date.getMonth() === safeMonth,
                isToday: iso === today,
                isSelected: iso === this.selectedDate,
            };
        });
    },

    open() {
        const preferredDate = localDateFromIso(this.selectedDate) ?? new Date();

        this.viewMonth = preferredDate.getMonth();
        this.viewYear = preferredDate.getFullYear();
        this.syncTimeFromValue();
        this.isOpen = true;
    },

    handleFocus() {
        if (this.suppressFocusOpen) {
            this.suppressFocusOpen = false;
            return;
        }

        this.open();
    },

    close() {
        this.isOpen = false;
    },

    closeAndFocus() {
        this.close();
        this.suppressFocusOpen = true;
        this.$nextTick(() => {
            this.$refs.display?.focus({ preventScroll: true });
            this.$nextTick(() => {
                this.suppressFocusOpen = false;
            });
        });
    },

    toggle() {
        if (this.isOpen) {
            this.closeAndFocus();
            return;
        }

        this.open();
    },

    selectDate(iso) {
        this.value = `${iso}T${this.hour}:${this.minute}`;
    },

    setTime() {
        const date = this.selectedDate || isoDateFromLocal(new Date());
        this.value = `${date}T${this.hour}:${this.minute}`;
    },

    selectNow() {
        const now = new Date();
        this.hour = String(now.getHours()).padStart(2, '0');
        this.minute = String(Math.floor(now.getMinutes() / 15) * 15).padStart(2, '0');
        this.value = `${isoDateFromLocal(now)}T${this.hour}:${this.minute}`;
        this.closeAndFocus();
    },

    clear() {
        if (this.required) return;

        this.value = '';
        this.closeAndFocus();
    },

    changeMonth(offset) {
        const nextMonth = new Date(this.boundedViewYear(), Number(this.viewMonth) + offset, 1);
        this.viewMonth = nextMonth.getMonth();
        this.viewYear = nextMonth.getFullYear();
    },

    clampViewYear() {
        const fallbackYear = localDateFromIso(this.selectedDate)?.getFullYear() ?? new Date().getFullYear();
        const requestedYear = Number(this.viewYear);

        this.viewYear = Number.isInteger(requestedYear) ? Math.min(2100, Math.max(1900, requestedYear)) : fallbackYear;
    },

    boundedViewYear() {
        const requestedYear = Number(this.viewYear);

        return Number.isInteger(requestedYear) ? Math.min(2100, Math.max(1900, requestedYear)) : new Date().getFullYear();
    },

    syncTimeFromValue() {
        if (!this.value) return;

        [this.hour, this.minute] = this.value.slice(11).split(':');
    },
}));

function normalizeIsoDate(value) {
    if (typeof value !== 'string') return '';

    return localDateFromIso(value) ? value : '';
}

function normalizeIsoDateTime(value) {
    if (typeof value !== 'string') return '';

    const match = value.match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})/);

    if (!match || !localDateFromIso(match[1])) return '';

    const [, date, hour, minute] = match;

    if (Number(hour) > 23 || Number(minute) > 59) return '';

    return `${date}T${hour}:${minute}`;
}

function localDateFromIso(value) {
    if (typeof value !== 'string') return null;

    const match = value.match(/^(\d{4})-(\d{2})-(\d{2})$/);

    if (!match) return null;

    const [, year, month, day] = match.map(Number);
    const date = new Date(year, month - 1, day);

    if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) return null;

    return date;
}

function isoDateFromLocal(date) {
    const year = String(date.getFullYear()).padStart(4, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

Alpine.data('notificationMenu', (config) => ({
    open: false,
    notifications: config.notifications,
    unreadCount: config.unreadCount,
    workspace: config.workspace,
    poller: null,
    notificationHandler: null,
    visibilityHandler: null,
    refreshVersion: 0,
    activeRefreshVersion: 0,
    refreshPromise: null,
    refreshQueued: false,
    destroyed: false,
    pendingWrites: 0,

    init() {
        this.notificationHandler = (event) => this.receive(event.detail);
        window.addEventListener('athena-notification', this.notificationHandler);
        this.visibilityHandler = () => {
            if (!document.hidden) this.refresh();
        };
        document.addEventListener('visibilitychange', this.visibilityHandler);
        this.poller = window.setInterval(this.visibilityHandler, 30000);
    },

    destroy() {
        this.destroyed = true;
        this.refreshVersion += 1;
        this.refreshQueued = false;
        window.removeEventListener('athena-notification', this.notificationHandler);
        document.removeEventListener('visibilitychange', this.visibilityHandler);
        window.clearInterval(this.poller);
    },

    async refresh(queue = false) {
        if (this.destroyed || this.pendingWrites > 0) return;
        if (this.refreshPromise) {
            this.refreshQueued ||= queue || this.activeRefreshVersion !== this.refreshVersion;
            return this.refreshPromise;
        }
        const version = this.activeRefreshVersion = ++this.refreshVersion;
        this.refreshPromise = (async () => {
            try {
                const response = await fetch(config.indexUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (!response.ok) return;

                const payload = await response.json();
                if (version !== this.refreshVersion || this.pendingWrites > 0) return;
                if (payload.workspace && payload.workspace !== this.workspace) return;
                this.notifications = payload.notifications;
                this.unreadCount = payload.unread_count;
                if (Array.isArray(payload.pending_actions)) {
                    window.dispatchEvent(new CustomEvent('athena-workspace-actions', { detail: { workspace: payload.workspace, actions: payload.pending_actions } }));
                }
            } catch {
                // Reverb or a temporary network failure should never break the app shell.
            } finally {
                this.refreshPromise = null;
                if (this.refreshQueued) {
                    this.refreshQueued = false;
                    await this.refresh();
                }
            }
        })();
        return this.refreshPromise;
    },

    receive(notification) {
        if (!this.isVisible({ data: notification.data || notification })) return;

        this.refresh(true);
    },

    isVisible(item) {
        const targetWorkspace = item.data?.workspace;

        return !targetWorkspace
            || targetWorkspace === this.workspace
            || (Array.isArray(targetWorkspace) && targetWorkspace.includes(this.workspace));
    },

    notificationOpenUrl(item) {
        return config.openUrl.replace('__ID__', encodeURIComponent(item.id));
    },

    async request(url, method = 'PATCH', body = null) {
        const headers = {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        };

        if (body !== null) headers['Content-Type'] = 'application/json';

        return fetch(url, {
            method,
            credentials: 'same-origin',
            headers,
            body: body === null ? undefined : JSON.stringify(body),
        });
    },

    async markNotificationRead(item) {
        if (item.read_at) return true;

        this.pendingWrites += 1;
        this.refreshVersion += 1;
        try {
            const body = item.notification_ids ? { notification_ids: item.notification_ids } : null;
            const response = await this.request(config.readUrl.replace('__ID__', item.id), 'PATCH', body);
            const payload = await response.json().catch(() => ({}));
            if (!response.ok || payload.read === false) return false;

            item.read_at = new Date().toISOString();
            this.unreadCount = payload.unread_count ?? Math.max(0, this.unreadCount - (item.unread_count || 1));
            item.unread_count = 0;

            return true;
        } finally {
            this.pendingWrites -= 1;
            this.refreshVersion += 1;
        }
    },

    async markAllRead() {
        this.pendingWrites += 1;
        this.refreshVersion += 1;
        try {
            const response = await this.request(config.readAllUrl);
            if (!response.ok) return;

            const payload = await response.json().catch(() => ({}));
            const preservedIds = new Set(payload.preserved_ids || []);

            this.notifications = this.notifications.map((item) => preservedIds.has(item.id)
                ? item
                : { ...item, read_at: item.read_at || new Date().toISOString(), unread_count: 0 });
            this.unreadCount = payload.unread_count ?? 0;
        } finally {
            this.pendingWrites -= 1;
            this.refreshVersion += 1;
        }
    },

    async acceptProposalInvitation(item) {
        const actionData = item.data.action_data || {};
        const proposalTitle = actionData.proposal_title || 'this research proposal';
        const inviterName = actionData.inviter_name || 'The project leader';
        const confirmed = await showProposalConfirmation({
            title: 'Project staff invitation',
            text: `${inviterName} invited you to serve as project staff for “${proposalTitle}”. Do you want to accept?`,
            confirmButtonText: 'Accept invitation',
            cancelButtonText: 'Not now',
            icon: 'question',
        });

        if (!confirmed) return;

        const response = await this.request(item.data.action_url, 'POST', { notification_id: item.id });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            await Swal.fire({
                title: 'Invitation unavailable',
                text: payload.message || 'This proposal invitation could not be accepted. It may have already been handled or removed.',
                icon: 'error',
                confirmButtonText: 'OK',
                confirmButtonColor: '#dc2626',
                ...proposalDialogTheme(),
            });

            return;
        }

        item.data.action_completed = true;
        delete item.data.action_url;
        delete item.data.action_data;
        await this.markNotificationRead(item);

        await Swal.fire({
            title: payload.workload_warning ? 'Invitation accepted with workload warning' : 'Project staff membership confirmed',
            text: [payload.workload_warning, payload.message || `You can now access the current draft “${proposalTitle}”.`].filter(Boolean).join('\n\n'),
            icon: payload.workload_warning ? 'warning' : 'success',
            confirmButtonText: 'Continue',
            confirmButtonColor: '#dc2626',
            ...proposalDialogTheme(),
        });

        window.location.assign(payload.url || item.data.url);
    },

    async openNotification(event, item) {
        if (!item.data.action_url || item.data.action_completed) return;

        event.preventDefault();
        await this.markNotificationRead(item);
        await this.acceptProposalInvitation(item);
    },
}));

Alpine.data('fileDropzone', (config = {}) => ({
    dragging: false,
    dragDepth: 0,
    files: [],
    message: '',

    init() {
        this.$nextTick(() => this.syncFiles());
    },

    browse() {
        this.$refs.input.click();
    },

    syncFiles(validate = false) {
        const selected = Array.from(this.$refs.input.files || []);

        if (!validate) {
            this.files = selected;
            return;
        }

        const candidates = config.multiple
            ? this.uniqueFiles([...this.files, ...selected])
            : selected;
        const accepted = candidates.filter((file) => this.accepts(file) && file.size <= config.maxBytes);
        const rejectedCount = candidates.length - accepted.length;

        if (rejectedCount > 0) {
            this.setFiles(accepted);
            this.message = `${rejectedCount} ${rejectedCount === 1 ? 'file was' : 'files were'} not added. Use ${this.acceptedTypes()} files under ${this.formatSize(config.maxBytes)}.`;
            return;
        }

        this.files = selected;
        this.message = '';
    },

    dragEnter() {
        this.dragDepth += 1;
        this.dragging = true;
    },

    dragLeave() {
        this.dragDepth = Math.max(0, this.dragDepth - 1);

        if (this.dragDepth === 0) this.dragging = false;
    },

    addFiles(incoming) {
        const accepted = incoming.filter((file) => this.accepts(file) && file.size <= config.maxBytes);
        const rejectedCount = incoming.length - accepted.length;
        const rejectionMessage = rejectedCount > 0
            ? `${rejectedCount} ${rejectedCount === 1 ? 'file was' : 'files were'} not added. Use ${this.acceptedTypes()} files under ${this.formatSize(config.maxBytes)}.`
            : '';

        if (accepted.length === 0) {
            this.message = rejectionMessage;
            return;
        }

        const nextFiles = config.multiple
            ? this.uniqueFiles([...this.files, ...accepted])
            : [accepted[0]];

        this.setFiles(nextFiles);
        this.message = rejectionMessage;
    },

    drop(event) {
        this.dragDepth = 0;
        this.dragging = false;
        this.addFiles(Array.from(event.dataTransfer?.files || []));
    },

    paste(event) {
        const clipboardFiles = [
            ...Array.from(event.clipboardData?.files || []),
            ...Array.from(event.clipboardData?.items || [])
                .filter((item) => item.kind === 'file')
                .map((item) => item.getAsFile())
                .filter(Boolean),
        ];

        if (clipboardFiles.length === 0) return;

        event.preventDefault();
        this.addFiles(this.uniqueFiles(clipboardFiles));
    },

    remove(index) {
        this.setFiles(this.files.filter((_, fileIndex) => fileIndex !== index));
        this.message = '';
    },

    setFiles(files) {
        const transfer = new DataTransfer();

        files.forEach((file) => transfer.items.add(file));
        this.$refs.input.files = transfer.files;
        this.files = Array.from(transfer.files);
    },

    uniqueFiles(files) {
        return files.filter((file, index, allFiles) => (
            allFiles.findIndex((candidate) => (
                candidate.name === file.name
                && candidate.size === file.size
                && candidate.lastModified === file.lastModified
            )) === index
        ));
    },

    accepts(file) {
        if (!config.accept) return true;

        const fileName = file.name.toLowerCase();

        return config.accept
            .split(',')
            .map((type) => type.trim().toLowerCase())
            .some((type) => type.startsWith('.') ? fileName.endsWith(type) : file.type === type);
    },

    acceptedTypes() {
        return config.accept
            .split(',')
            .map((type) => type.trim().replace(/^\./, '').toUpperCase())
            .join(', ');
    },

    extension(fileName) {
        const parts = fileName.split('.');

        return parts.length > 1 ? parts.pop().toUpperCase() : 'FILE';
    },

    formatSize(bytes) {
        if (bytes === 0) return '0 B';

        const units = ['B', 'KB', 'MB', 'GB'];
        const unitIndex = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
        const size = bytes / (1024 ** unitIndex);

        return `${size >= 10 || unitIndex === 0 ? size.toFixed(0) : size.toFixed(1)} ${units[unitIndex]}`;
    },
}));

const documentPreviewForm = (config = {}) => {
    const paperPreview = proposalPaperPreviewWorkspace({ initiallyOpen: true, workspaceSelector: '[data-monitoring-paper-workspace]' });
    return {
        ...(config.writingTools ? documentWritingToolbar() : {}),
        ...paperPreview,
        previewFullscreenReturnLabel: 'Back to editor',
        previewTitle: config.previewTitle || 'Report preview',
        submitting: false,
        previewHtml: '',
        previewError: '',
        previewLoading: false,
        previewReady: false,
        previewObjectUrls: [],
        validationMessage: '',
        switchingPeriod: false,

        async selectReportingPeriod(event) {
            const option = event.target.selectedOptions[0];
            const destination = option?.dataset.editorUrl;
            event.target.value = config.initialReportingDate || '';
            if (!destination || option.value === config.initialReportingDate || this.switchingPeriod) return;

            this.switchingPeriod = true;
            try {
                if (this.$refs.form.querySelector('[name="attachment"]')?.files.length && !await showProposalConfirmation({
                    title: 'Supporting attachment is not saved',
                    text: 'This attachment is included only when you prepare the report. Changing quarters clears the selected file; your draft text and activity evidence will be saved first.',
                    confirmButtonText: 'Change quarter',
                    cancelButtonText: 'Keep editing',
                    icon: 'warning',
                })) return;

                const saved = typeof this.finishMonitoringDraftAutoSave === 'function'
                    ? await this.finishMonitoringDraftAutoSave()
                    : await this.finishNarrativeDraftAutoSave();
                if (saved) window.location.assign(destination);
            } finally {
                this.switchingPeriod = false;
            }
        },

        showProposalPreview() {
            if (!config.allowIncompletePreview && !this.$refs.form.reportValidity()) return;
            paperPreview.showProposalPreview.call(this);
        },

        clearPreviewObjectUrls() {
            this.previewObjectUrls.forEach((url) => URL.revokeObjectURL(url));
            this.previewObjectUrls = [];
        },

        async hydratePreview() {
            this.previewReady = false;
            this.clearPreviewObjectUrls();

            const previewDocument = this.$refs.previewFrame?.contentDocument;
            const form = this.$refs.form;

            if (!previewDocument || !form) {
                this.previewReady = true;

                return;
            }

            const inputs = new Map(
                Array.from(form.querySelectorAll('input[type="file"][name]'))
                    .map((input) => [input.name, input]),
            );
            const imageLoads = Array.from(previewDocument.querySelectorAll('[data-preview-file-input]'))
                .map((image) => {
                    const input = inputs.get(image.dataset.previewFileInput);
                    const file = input instanceof HTMLInputElement ? input.files?.[0] : null;

                    if (!file || !(image instanceof previewDocument.defaultView.HTMLImageElement)) {
                        image.closest('figure')?.remove();

                        return null;
                    }

                    const url = URL.createObjectURL(file);
                    this.previewObjectUrls.push(url);
                    image.closest('figure')?.removeAttribute('hidden');

                    return new Promise((resolve) => {
                        image.addEventListener('load', resolve, { once: true });
                        image.addEventListener('error', resolve, { once: true });
                        image.src = url;
                    });
                })
                .filter(Boolean);

            await Promise.all(imageLoads);
            paperPreview.proposalPreviewLoaded.call(this);
        },

        async proposalPreviewLoaded() {
            await this.hydratePreview();
        },

        previewFormData(form) {
            return new FormData(form);
        },

        async generatePreview() {
            if (this.previewLoading || this.submitting || (!config.allowIncompletePreview && !this.$refs.form.checkValidity())) return;

            this.previewError = '';
            this.previewLoading = true;
            this.previewReady = false;
            const previewRevision = this.previewRevision;

            try {
                const formData = this.previewFormData(this.$refs.form);
                (config.omitPreviewFields || []).forEach((field) => formData.delete(field));

                const response = await fetch(config.previewUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': config.csrfToken,
                    },
                    body: formData,
                });

                if (response.status === 422) {
                    const payload = await response.json();
                    this.previewError = Object.values(payload.errors || {}).flat().join(' ')
                        || config.validationMessage
                        || 'Please review the form information.';

                    return;
                }

                if (!response.ok) {
                    throw new Error(config.failureMessage || 'The document preview could not be generated. Please try again.');
                }

                this.previewHtml = await response.text();
                this.previewStale = this.previewRevision !== previewRevision;
                if (this.previewStale) this.scheduleProposalPaperPreview();
            } catch (error) {
                this.previewError = error instanceof Error
                    ? error.message
                    : (config.failureMessage || 'The document preview could not be generated. Please try again.');
            } finally {
                this.previewLoading = false;
            }
        },

        destroy() {
            this.clearPreviewObjectUrls();
            this.destroyProposalPaperPreview();
            window.clearTimeout(this.autoSaveTimer);
        },
    };
};

Alpine.data('monitoringToolForm', (config = {}) => ({
    ...documentPreviewForm({
        ...config,
        allowIncompletePreview: true,
        omitPreviewFields: ['attachment'],
        validationMessage: 'Please review the monitoring information.',
        failureMessage: 'The monitoring preview could not be generated. Please try again.',
    }),
    submissionOpen: config.submissionOpen ?? true,
    submissionOpensAt: config.submissionOpensAt || '',
    scheduleCheckedOn: config.scheduleCheckedOn || '',
    entries: Array.isArray(config.entries) && config.entries.length > 0
        ? config.entries.map(entry => ({ ...entry, completion: Number(entry.percent_weight) > 0 ? Number((Number(entry.accomplished_percentage || 0) / Number(entry.percent_weight) * 100).toFixed(2)) : 0 }))
        : [{
            activity: '',
            percent_weight: '',
            physical_target: '',
            target_completion_date: '',
            actual_accomplishment: '',
            accomplished_percentage: '',
            findings: '',
        }],
    approvedWorkPlanAvailable: Boolean(config.approvedWorkPlanAvailable),
    currentPeriodKey: config.initialPeriodKey || '',
    reportCount: Number(config.reportCount || 0),
    previousProgressByPeriod: config.previousProgressByPeriod || {},
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    autoSaveRevision: 0,
    lastSavedMonitoringDraft: '',

    init() {
        for (const entry of this.entries) {
            if (!this.isApprovedEntry(entry)) entry.activity_id ||= this.newActivityId();
            this.updateEntryProgress(entry, false);
        }
        this.initializeProposalPaperPreview();
        this.$nextTick(() => this.startMonitoringDraftAutoSave());
    },

    updateEntryProgress(entry, save = true) {
        entry.completed_units ??= 0;
        const hasEvidence = (entry.evidence?.length || 0) + (entry.pendingEvidenceCount || 0) > 0;
        const target = Math.max(1, Number(entry.target_units || 1));
        if (target === 1) entry.completed_units = hasEvidence ? 1 : 0;
        const quantity = Math.min(target, Math.max(0, Number(entry.completed_units || 0)));
        entry.completion = hasEvidence && Number.isFinite(quantity) ? Number((quantity / target * 100).toFixed(2)) : 0;
        const weightInHundredths = Math.round(Number(entry.percent_weight || 0) * 100);
        entry.accomplished_percentage = hasEvidence && Number.isFinite(quantity) ? Math.round(weightInHundredths * quantity / target) / 100 : 0;
        if (save) this.$nextTick(() => this.triggerMonitoringDraftAutoSave());
    },

    updateActivityTarget(entry) {
        const matches = [...String(entry.physical_target || '').matchAll(/(?<![\d.,])([1-9]\d{0,5})\s+(interviews?|responses?|respondents?|participants?|sessions?|workshops?|surveys?|reports?|datasets?|prototypes?|modules?|samples?|records?|outputs?)\b/gi)];
        entry.target_units = matches.length === 1 ? Number(matches[0][1]) : 1;
        entry.progress_unit = matches.length === 1 ? matches[0][2].toLowerCase() : 'completed output';
        this.updateEntryProgress(entry);
    },

    evidenceKey(entry, index) {
        return this.isApprovedEntry(entry) ? `plan-${entry.source_work_plan_index}` : `row-${entry.activity_id || index}`;
    },

    newActivityId() {
        return window.crypto?.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, letter => {
            const number = Math.floor(Math.random() * 16);
            return (letter === 'x' ? number : (number & 3) | 8).toString(16);
        });
    },

    evidenceUrl(id) {
        return (config.evidenceUrlTemplate || '').replace('__EVIDENCE__', encodeURIComponent(id));
    },

    setEvidenceFiles(entry, event) {
        const files = [...event.target.files];
        entry.evidenceError = '';
        if (files.length + (entry.evidence?.length || 0) > 5 || files.some(file => file.size > 10 * 1024 * 1024 || !/\.(pdf|docx?|xlsx?|jpe?g|png)$/i.test(file.name))) {
            entry.evidenceError = 'Choose up to five PDF, Word, Excel or image files, each no larger than 10 MB.';
            event.target.value = '';
            entry.pendingEvidenceCount = 0;
        } else {
            entry.pendingEvidenceCount = files.length;
        }
        this.updateEntryProgress(entry);
    },

    removeEvidence(entry, id) {
        entry.evidence = (entry.evidence || []).filter(file => file.id !== id);
        this.updateEntryProgress(entry);
    },

    acceptSavedEvidence(rows, snapshot, form) {
        for (const [index, entry] of this.entries.entries()) {
            const key = this.evidenceKey(entry, index);
            const saved = rows.find((row, rowIndex) => this.evidenceKey(row, rowIndex) === key);
            if (!saved || !snapshot[key]) continue;
            const retained = new Set((entry.evidence || []).map(file => file.id));
            entry.evidence = (saved.evidence || []).filter(file => !snapshot[key].ids.includes(file.id) || retained.has(file.id));
            const field = [...form.querySelectorAll('input[type="file"]')].find(input => input.name === `activity_evidence[${key}][]`);
            if (field && this.evidenceFileFingerprint([...field.files]) === snapshot[key].files) {
                field.value = '';
                entry.pendingEvidenceCount = 0;
            }
            this.updateEntryProgress(entry, false);
        }
    },

    evidenceFileFingerprint(files) {
        return JSON.stringify(files.map(file => [file.name, file.size, file.lastModified]));
    },

    rejectEvidenceFiles(errors, snapshot, form) {
        for (const [index, entry] of this.entries.entries()) {
            const key = this.evidenceKey(entry, index);
            const messages = Object.entries(errors).filter(([name]) => name === `activity_evidence.${key}` || name.startsWith(`activity_evidence.${key}.`)).flatMap(([,value]) => value);
            const field = [...form.querySelectorAll('input[type="file"]')].find(input => input.name === `activity_evidence[${key}][]`);
            if (messages.length && field && this.evidenceFileFingerprint([...field.files]) === snapshot[key]?.files) {
                field.value = '';
                entry.pendingEvidenceCount = 0;
                entry.evidenceError = messages.join(' ');
                this.updateEntryProgress(entry, false);
            }
        }
    },

    async prepareMonitoringPdf(event) {
        event.preventDefault();
        if (!this.submissionOpen || this.submitting || !this.$refs.form.reportValidity()) return;
        this.submitting = true;
        if (!await this.finishMonitoringDraftAutoSave()) {
            this.submitting = false;
            return;
        }
        this.autoSaveBlocked = true;
        window.clearTimeout(this.autoSaveTimer);
        HTMLFormElement.prototype.submit.call(this.$refs.form);
    },

    isApprovedEntry(entry) {
        return Number.isInteger(Number(entry?.source_work_plan_index))
            && entry?.source_work_plan_index !== ''
            && entry?.source_work_plan_index !== null;
    },

    hasApprovedEntries() {
        return this.entries.some(entry => this.isApprovedEntry(entry));
    },

    isEntryOverdue(entry) {
        return this.isApprovedEntry(entry)
            && Boolean(this.scheduleCheckedOn && entry.target_completion_date)
            && entry.target_completion_date < this.scheduleCheckedOn
            && Number(entry.completion || 0) < 100;
    },

    currentReportNumber() {
        const parts = String(this.currentPeriodKey).split('-');
        const number = Number(parts.at(-1));

        return Number.isFinite(number) && number > 0 ? number : '—';
    },

    totalProjectProgress() {
        const progress = { ...(this.previousProgressByPeriod[this.currentPeriodKey] || {}) };
        this.entries.forEach((entry, index) => { progress[this.evidenceKey(entry, index)] = entry; });
        return Math.min(100, Object.values(progress).reduce((total, entry) => total + Number(entry.accomplished_percentage || 0), 0));
    },

    monthLabel(months) {
        if (!Array.isArray(months) || months.length === 0) return '';

        const ordered = [...months].map(Number).filter(Number.isFinite).sort((a, b) => a - b);

        if (ordered.length === 0) return '';
        if (ordered.length === 1) return `Month ${ordered[0]}`;

        return `Months ${ordered[0]}–${ordered.at(-1)}`;
    },

    formatPlanDate(value) {
        if (!value) return '—';

        const date = new Date(`${value}T00:00:00`);

        return Number.isNaN(date.getTime())
            ? value
            : new Intl.DateTimeFormat(undefined, {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
            }).format(date);
    },

    addEntry() {
        if (this.entries.length >= 11) return;

        this.entries.push({
            activity_id: this.newActivityId(),
            activity: '',
            completion: 0,
            percent_weight: '',
            physical_target: '',
            target_completion_date: '',
            actual_accomplishment: '',
            accomplished_percentage: '',
            findings: '',
        });
        this.$nextTick(() => {
            this.triggerMonitoringDraftAutoSave();
            const activity = this.$refs.activityList?.querySelector('[data-monitoring-activity]:last-child');
            activity?.querySelector('textarea')?.focus({ preventScroll: true });
            activity?.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
                block: 'start',
            });
        });
    },

    removeEntry(index) {
        if (this.entries.length > 1) {
            this.entries.splice(index, 1);
            this.$nextTick(() => this.triggerMonitoringDraftAutoSave());
        }
    },

    startMonitoringDraftAutoSave() {
        const form = this.monitoringDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        this.lastSavedMonitoringDraft = this.monitoringDraftFingerprint(form);
        form.addEventListener('input', () => this.triggerMonitoringDraftAutoSave());
        form.addEventListener('change', () => this.triggerMonitoringDraftAutoSave());
    },

    monitoringDraftAutoSaveForm() {
        return this.$refs.form;
    },

    monitoringDraftFormData(form) {
        const formData = new FormData(form);
        formData.delete('attachment');
        for (const [name, value] of formData.entries()) {
            if (value instanceof File && value.size === 0) formData.delete(name);
        }

        return formData;
    },

    monitoringDraftFingerprint(form) {
        return JSON.stringify([...this.monitoringDraftFormData(form).entries()]
            .filter(([name]) => !['_token', 'draft_version', 'draft_id'].includes(name))
            .map(([name, value]) => [name, value instanceof File ? [value.name, value.size, value.lastModified] : value]));
    },

    monitoringDraftAutoSaveStatus(message, state = 'idle') {
        const status = (this.$root || this.$el).querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    triggerMonitoringDraftAutoSave() {
        (this.$root || this.$el).dataset.paperDirty = 'true';
        this.markProposalPreviewStale();
        this.autoSaveRevision += 1;
        this.scheduleMonitoringDraftAutoSave();
    },

    scheduleMonitoringDraftAutoSave() {
        if (this.autoSaveBlocked) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.monitoringDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (this.monitoringDraftFingerprint(form) === this.lastSavedMonitoringDraft) return;

        this.monitoringDraftAutoSaveStatus('Saving draft soon...');
        this.autoSaveTimer = window.setTimeout(() => this.saveMonitoringDraft(), 1200);
    },

    async finishMonitoringDraftAutoSave() {
        window.clearTimeout(this.autoSaveTimer);

        const form = this.monitoringDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return true;

        const deadline = Date.now() + 15000;
        let lastAttemptedFingerprint = null;

        while (Date.now() < deadline) {
            if (this.autoSaveBlocked) return false;

            if (this.autoSaveInFlight) {
                await new Promise((resolve) => window.setTimeout(resolve, 50));

                continue;
            }

            const fingerprint = this.monitoringDraftFingerprint(form);

            if (fingerprint === this.lastSavedMonitoringDraft) return true;

            if (fingerprint === lastAttemptedFingerprint) {
                return false;
            }

            lastAttemptedFingerprint = fingerprint;
            await this.saveMonitoringDraft();
        }

        return !this.autoSaveInFlight
            && this.monitoringDraftFingerprint(form) === this.lastSavedMonitoringDraft;
    },

    async saveMonitoringDraft() {
        const form = this.monitoringDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked) return;

        const fingerprint = this.monitoringDraftFingerprint(form);

        if (fingerprint === this.lastSavedMonitoringDraft) return;

        const savedRevision = this.autoSaveRevision;
        const evidenceSnapshot = {};
        this.entries.forEach((entry, index) => {
            const key = this.evidenceKey(entry, index);
            const field = [...form.querySelectorAll('input[type="file"]')].find(input => input.name === `activity_evidence[${key}][]`);
            evidenceSnapshot[key] = { ids: (entry.evidence || []).map(file => file.id), files: this.evidenceFileFingerprint(field ? [...field.files] : []) };
        });
        this.autoSaveInFlight = true;
        this.monitoringDraftAutoSaveStatus('Saving draft...', 'saving');

        try {
            const response = await uploadRequest(config.draftSaveUrl, {
                method: 'POST',
                body: this.monitoringDraftFormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            }, { root: form });
            const payload = await response.json();

            if (response.status === 422) {
                this.rejectEvidenceFiles(payload.errors || {}, evidenceSnapshot, form);
                const message = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the monitoring information.';

                if (autoSaveHasStaleVersionError(payload)) {
                    this.autoSaveBlocked = true;
                    (this.$root || this.$el).querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                    this.monitoringDraftAutoSaveStatus('A newer draft is available. Reload the page before saving again.', 'error');

                    return;
                }

                this.monitoringDraftAutoSaveStatus(message, 'error');

                return;
            }

            if (!response.ok) {
                throw new Error(payload.message || 'The monitoring draft could not be saved.');
            }

            const draftVersion = form.querySelector('[name="draft_version"]');

            if (draftVersion instanceof HTMLInputElement) draftVersion.value = String(payload.draft_version);
            const draftId = form.querySelector('[name="draft_id"]');
            if (draftId instanceof HTMLInputElement) draftId.value = String(payload.draft_id);

            this.acceptSavedEvidence(payload.work_plan || [], evidenceSnapshot, form);
            await this.$nextTick();

            this.lastSavedMonitoringDraft = fingerprint;

            if (this.autoSaveRevision !== savedRevision) {
                this.scheduleMonitoringDraftAutoSave();

                return;
            }

            this.lastSavedMonitoringDraft = this.monitoringDraftFingerprint(form);
            (this.$root || this.$el).dataset.paperDirty = 'false';
            this.monitoringDraftAutoSaveStatus('Draft saved just now.', 'saved');
        } catch (error) {
            this.monitoringDraftAutoSaveStatus('Could not save the draft. Check your connection, then continue editing.', 'error');
        } finally {
            this.autoSaveInFlight = false;
            if (this.autoSaveRevision !== savedRevision) this.scheduleMonitoringDraftAutoSave();
        }
    },
}));

Alpine.data('narrativeProgressReportForm', (config = {}) => ({
    ...documentPreviewForm({
        ...config,
        allowIncompletePreview: true,
        validationMessage: 'Please review the progress-report information.',
        failureMessage: 'The progress-report preview could not be generated. Please try again.',
    }),
    submissionOpen: config.submissionOpen ?? true,
    submissionOpensAt: config.submissionOpensAt || '',
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    autoSaveRevision: 0,
    lastSavedNarrativeDraft: '',

    accomplishmentRows: (config.initialAccomplishments || []).map((row, id) => ({
        ...row, id, evidence: row.evidence || [], pendingEvidenceFiles: [], evidenceError: '',
        evidence_key: row.evidence_key || `row-00000000-0000-4000-8000-${String(id).padStart(12, '0')}`,
    })),
    figureRows: (config.initialFigures || []).map((row, id) => ({ caption: '', section: 'results_discussion', after_paragraph: 0, previewUrl: '', image_id: '', imageName: '', ...row, id })),
    nextRowId: Math.max((config.initialAccomplishments || []).length, (config.initialFigures || []).length),

    addAccomplishment() {
        const id = this.nextRowId++;
        this.accomplishmentRows.push({
            id, objective: '', target: '', actual: '', activities: '', evidence: [], pendingEvidenceFiles: [], evidenceError: '',
            evidence_key: `row-${window.crypto?.randomUUID?.() || 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, character => {
                const value = Math.floor(Math.random() * 16);
                return (character === 'x' ? value : (value & 3) | 8).toString(16);
            })}`,
        });
        this.rowsChanged();
    },
    removeAccomplishment(index) {
        if (this.accomplishmentRows.length <= 1) return;
        this.accomplishmentRows.splice(index, 1);
        this.rowsChanged();
    },
    evidenceUrl(id) {
        return (config.evidenceUrlTemplate || '').replace('__EVIDENCE__', encodeURIComponent(id));
    },
    accomplishmentEvidenceInput(row, form = this.$refs.form) {
        return [...form.querySelectorAll('input[type="file"]')]
            .find(input => input.name === `accomplishment_evidence[${row.evidence_key}][]`);
    },
    accomplishmentEvidenceFileFingerprint(files) {
        return JSON.stringify(files.map(file => [file.name, file.size, file.lastModified, file.type]));
    },
    selectAccomplishmentEvidence(row, event) {
        const files = [...(event.target.files || [])];
        row.evidenceError = '';
        if (files.length + row.evidence.length > 5 || files.some(file => file.size > 10 * 1024 * 1024 || !/\.(pdf|docx?|xlsx?|jpe?g|png)$/i.test(file.name))) {
            event.target.value = '';
            row.pendingEvidenceFiles = [];
            row.evidenceError = 'Choose up to five PDF, Word, Excel or image files, each no larger than 10 MB.';
        } else {
            row.pendingEvidenceFiles = files;
        }
        this.triggerNarrativeDraftAutoSave();
    },
    clearPendingAccomplishmentEvidence(row) {
        const field = this.accomplishmentEvidenceInput(row);
        if (field) field.value = '';
        row.pendingEvidenceFiles = [];
        row.evidenceError = '';
        this.triggerNarrativeDraftAutoSave();
    },
    removeAccomplishmentEvidence(row, id) {
        row.evidence = row.evidence.filter(file => file.id !== id);
        row.evidenceError = '';
        this.$nextTick(() => this.triggerNarrativeDraftAutoSave());
    },
    acceptSavedAccomplishmentEvidence(rows, snapshot, form) {
        for (const row of this.accomplishmentRows) {
            const saved = rows.find(savedRow => savedRow.evidence_key === row.evidence_key);
            const sent = snapshot[row.evidence_key];
            if (!saved || !sent) continue;
            const retained = new Set(row.evidence.map(file => file.id));
            row.evidence = (saved.evidence || []).filter(file => !sent.ids.includes(file.id) || retained.has(file.id));
            const field = this.accomplishmentEvidenceInput(row, form);
            if (field && this.accomplishmentEvidenceFileFingerprint([...field.files]) === sent.files) {
                field.value = '';
                row.pendingEvidenceFiles = [];
            }
        }
    },
    rejectAccomplishmentEvidence(errors, snapshot, form) {
        for (const row of this.accomplishmentRows) {
            const key = row.evidence_key;
            const messages = Object.entries(errors)
                .filter(([name]) => name === `accomplishment_evidence.${key}` || name.startsWith(`accomplishment_evidence.${key}.`))
                .flatMap(([, values]) => values);
            const field = this.accomplishmentEvidenceInput(row, form);
            if (messages.length && field && this.accomplishmentEvidenceFileFingerprint([...field.files]) === snapshot[key]?.files) {
                field.value = '';
                row.pendingEvidenceFiles = [];
                row.evidenceError = messages.join(' ');
            }
        }
    },
    previewFormData(form) {
        const data = new FormData(form);
        [...data.keys()].filter(name => name.startsWith('accomplishment_evidence[')
            || /^accomplishments\[\d+\]\[evidence(?:_key|_ids)?\]/.test(name))
            .forEach(name => data.delete(name));
        return data;
    },
    async submitNarrativeReport(event) {
        event.preventDefault();
        if (!this.submissionOpen || this.submitting) return;
        this.submitting = true;
        if (!await this.finishNarrativeDraftAutoSave()) {
            this.submitting = false;
            this.narrativeDraftAutoSaveStatus('Save your draft and evidence before preparing the PDF.', 'error');
            return;
        }
        if (!await submitFileUploadForm(this.$refs.form)) this.submitting = false;
    },
    addFigure() {
        this.figureRows.push({ id: this.nextRowId++, caption: '', section: 'results_discussion', after_paragraph: 0, previewUrl: '', image_id: '', imageName: '' });
        this.rowsChanged();
    },
    removeFigure(index) {
        const figure = this.figureRows[index];
        if (figure?.previewUrl) URL.revokeObjectURL(figure.previewUrl);
        this.figureRows.splice(index, 1);
        this.rowsChanged();
    },
    moveFigure(index, offset) {
        const target = index + offset;
        if (target < 0 || target >= this.figureRows.length) return;
        const [figure] = this.figureRows.splice(index, 1);
        this.figureRows.splice(target, 0, figure);
        this.rowsChanged();
    },
    selectFigureFile(figure, event) {
        if (figure.previewUrl) URL.revokeObjectURL(figure.previewUrl);
        const file = event.target.files?.[0];
        figure.previewUrl = file ? URL.createObjectURL(file) : '';
        figure.image_id = '';
        figure.imageName = '';
        this.invalidateNarrativePreview();
    },
    invalidateNarrativePreview() {
        this.markProposalPreviewStale();
    },
    rowsChanged() {
        this.invalidateNarrativePreview();
        this.$nextTick(() => this.triggerNarrativeDraftAutoSave());
    },
    destroy() {
        this.figureRows.forEach((figure) => { if (figure.previewUrl) URL.revokeObjectURL(figure.previewUrl); });
        this.clearPreviewObjectUrls();
        this.destroyProposalPaperPreview();
        window.clearTimeout(this.autoSaveTimer);
    },

    init() {
        this.initializeProposalPaperPreview();
        this.$nextTick(() => this.startNarrativeDraftAutoSave());
    },

    startNarrativeDraftAutoSave() {
        const form = this.narrativeDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        this.lastSavedNarrativeDraft = this.narrativeDraftFingerprint(form);
        form.addEventListener('input', (event) => {
            if (!this.isAccomplishmentEvidenceField(event.target?.name)) this.invalidateNarrativePreview();
            this.triggerNarrativeDraftAutoSave();
        });
        form.addEventListener('change', (event) => {
            if (!this.isAccomplishmentEvidenceField(event.target?.name)) this.invalidateNarrativePreview();
            this.triggerNarrativeDraftAutoSave();
        });
    },

    isAccomplishmentEvidenceField(name = '') {
        return name.startsWith('accomplishment_evidence[') || /^accomplishments\[\d+\]\[evidence(?:_key|_ids)?\]/.test(name);
    },

    narrativeDraftAutoSaveForm() {
        return this.$refs.form;
    },

    narrativeDraftFormData(form) {
        return new FormData(form);
    },

    reportImageSnapshot(form) {
        return [...form.querySelectorAll('[data-report-image] input[type="file"]')].filter(field => field.files.length).map(field => ({
            field, key: field.name.replace(/\[([^\]]+)\]/g, '.$1'),
            files: this.accomplishmentEvidenceFileFingerprint([...field.files]),
        }));
    },

    acceptSavedReportImages(images, snapshot) {
        for (const { field, key, files } of snapshot) {
            if (!field.isConnected || files !== this.accomplishmentEvidenceFileFingerprint([...field.files])) continue;
            const saved = key.split('.').reduce((value, part) => value?.[part], images);
            if (!saved) continue;
            field.value = '';
            field.closest('[data-report-image]')?.dispatchEvent(new CustomEvent('report-image-saved', { detail: saved }));
        }
    },

    narrativeDraftFingerprint(form) {
        return JSON.stringify([...this.narrativeDraftFormData(form).entries()]
            .filter(([name, value]) => !['_token', 'draft_version', 'draft_id'].includes(name) && (typeof value === 'string' || value.size > 0))
            .map(([name, value]) => [name, typeof value === 'string' ? value : [value.name, value.size, value.lastModified, value.type]]));
    },

    narrativeDraftAutoSaveStatus(message, state = 'idle') {
        const status = (this.$root || this.$el).querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    triggerNarrativeDraftAutoSave() {
        (this.$root || this.$el).dataset.paperDirty = 'true';
        this.autoSaveRevision += 1;
        this.scheduleNarrativeDraftAutoSave();
    },

    scheduleNarrativeDraftAutoSave() {
        if (this.autoSaveBlocked) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.narrativeDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (this.narrativeDraftFingerprint(form) === this.lastSavedNarrativeDraft) return;

        this.narrativeDraftAutoSaveStatus('Saving draft soon...');
        this.autoSaveTimer = window.setTimeout(() => this.saveNarrativeDraft(), 1200);
    },

    async finishNarrativeDraftAutoSave() {
        window.clearTimeout(this.autoSaveTimer);

        const form = this.narrativeDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return true;

        const deadline = Date.now() + 15000;
        let lastAttemptedFingerprint = null;

        while (Date.now() < deadline) {
            if (this.autoSaveBlocked) return false;

            if (this.autoSaveInFlight) {
                await new Promise((resolve) => window.setTimeout(resolve, 50));

                continue;
            }

            const fingerprint = this.narrativeDraftFingerprint(form);

            if (fingerprint === this.lastSavedNarrativeDraft) return true;

            if (fingerprint === lastAttemptedFingerprint) {
                return false;
            }

            lastAttemptedFingerprint = fingerprint;
            await this.saveNarrativeDraft();
        }

        return !this.autoSaveInFlight
            && this.narrativeDraftFingerprint(form) === this.lastSavedNarrativeDraft;
    },

    async saveNarrativeDraft() {
        const form = this.narrativeDraftAutoSaveForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked) return;

        const fingerprint = this.narrativeDraftFingerprint(form);

        if (fingerprint === this.lastSavedNarrativeDraft) return;

        const savedRevision = this.autoSaveRevision;
        const imageSnapshot = this.reportImageSnapshot(form);
        const evidenceSnapshot = {};
        for (const row of this.accomplishmentRows) {
            const field = this.accomplishmentEvidenceInput(row, form);
            evidenceSnapshot[row.evidence_key] = {
                ids: row.evidence.map(file => file.id),
                files: this.accomplishmentEvidenceFileFingerprint(field ? [...field.files] : []),
            };
        }
        this.autoSaveInFlight = true;
        this.narrativeDraftAutoSaveStatus('Saving draft...', 'saving');

        try {
            const response = await uploadRequest(config.draftSaveUrl, {
                method: 'POST',
                body: this.narrativeDraftFormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            }, { root: form });
            const payload = await response.json();

            if (response.status === 422) {
                this.rejectAccomplishmentEvidence(payload.errors || {}, evidenceSnapshot, form);
                const message = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the progress-report information.';

                if (autoSaveHasStaleVersionError(payload)) {
                    this.autoSaveBlocked = true;
                    (this.$root || this.$el).querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                    this.narrativeDraftAutoSaveStatus('A newer draft is available. Reload the page before saving again.', 'error');

                    return;
                }

                this.narrativeDraftAutoSaveStatus(message, 'error');

                return;
            }

            if (!response.ok) {
                throw new Error(payload.message || 'The progress-report draft could not be saved.');
            }

            const draftVersion = form.querySelector('[name="draft_version"]');

            if (draftVersion instanceof HTMLInputElement) draftVersion.value = String(payload.draft_version);

            const draftId = form.querySelector('[name="draft_id"]');
            if (draftId instanceof HTMLInputElement) draftId.value = String(payload.draft_id);

            this.acceptSavedAccomplishmentEvidence(payload.accomplishments || [], evidenceSnapshot, form);
            this.acceptSavedReportImages(payload.images || {}, imageSnapshot);
            await this.$nextTick();
            this.lastSavedNarrativeDraft = fingerprint;

            if (this.autoSaveRevision !== savedRevision) {
                this.scheduleNarrativeDraftAutoSave();

                return;
            }

            this.lastSavedNarrativeDraft = this.narrativeDraftFingerprint(form);
            (this.$root || this.$el).dataset.paperDirty = 'false';
            this.narrativeDraftAutoSaveStatus('Draft saved just now.', 'saved');
        } catch (error) {
            this.narrativeDraftAutoSaveStatus('Could not save the draft. Check your connection, then continue editing.', 'error');
        } finally {
            this.autoSaveInFlight = false;
            if (this.autoSaveRevision !== savedRevision) this.scheduleNarrativeDraftAutoSave();
        }
    },
}));

Alpine.data('noticeToProceedForm', (config = {}) => ({
    ...documentWritingToolbar(),
    ...proposalPreviewWorkspace(),
    submitting: false,
    previewHtml: '',
    previewReady: false,
    previewError: '',
    previewLoading: false,
    validationMessage: '',
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    autoSaveRevision: 0,
    lastSavedNoticeDetails: '',

    init() {
        this.$nextTick(() => this.startNoticeDetailsAutoSave());
    },

    startNoticeDetailsAutoSave() {
        const form = this.noticeDetailsAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        this.lastSavedNoticeDetails = this.noticeDetailsFingerprint(form);

        form.addEventListener('input', () => {
            this.markProposalPreviewStale();
            this.triggerNoticeDetailsAutoSave();
        });
        form.addEventListener('change', () => {
            this.markProposalPreviewStale();
            this.triggerNoticeDetailsAutoSave(true);
        });
    },

    noticeDetailsAutoSaveForm() {
        return this.$el.querySelector('[data-notice-to-proceed-autosave-form]');
    },

    noticeDetailsFingerprint(form) {
        return JSON.stringify([...new FormData(form).entries()]
            .filter(([name]) => name !== '_token'));
    },

    noticeDetailsAutoSaveStatus(message, state = 'idle') {
        const status = this.$el.querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    triggerNoticeDetailsAutoSave(saveImmediately = false) {
        this.autoSaveRevision += 1;
        this.scheduleNoticeDetailsAutoSave(saveImmediately ? 0 : 1200);
    },

    scheduleNoticeDetailsAutoSave(delay = 1200) {
        if (this.autoSaveBlocked || this.submitting) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.noticeDetailsAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (!form.checkValidity()) {
            this.noticeDetailsAutoSaveStatus('Finish the required fields to save automatically.');

            return;
        }

        if (this.noticeDetailsFingerprint(form) === this.lastSavedNoticeDetails) return;

        this.noticeDetailsAutoSaveStatus(delay === 0 ? 'Saving changes…' : 'Saving changes soon…');
        this.autoSaveTimer = window.setTimeout(() => this.saveNoticeDetails(), delay);
    },

    async saveNoticeDetails() {
        const form = this.noticeDetailsAutoSaveForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked || this.submitting) return;

        if (!form.checkValidity()) {
            this.noticeDetailsAutoSaveStatus('Finish the required fields to save automatically.');

            return;
        }

        const fingerprint = this.noticeDetailsFingerprint(form);

        if (fingerprint === this.lastSavedNoticeDetails) return;

        const savedRevision = this.autoSaveRevision;
        this.autoSaveInFlight = true;
        this.noticeDetailsAutoSaveStatus('Saving changes…', 'saving');

        try {
            const response = await fetch(form.action, {
                method: form.method,
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                keepalive: true,
            });
            const payload = await response.json();

            if (!response.ok) {
                const message = Object.values(payload.errors || {}).flat().join(' ')
                    || payload.message
                    || 'The Notice to Proceed details could not be saved.';

                throw new Error(message);
            }

            this.lastSavedNoticeDetails = fingerprint;

            if (this.autoSaveRevision !== savedRevision || this.noticeDetailsFingerprint(form) !== fingerprint) {
                this.scheduleNoticeDetailsAutoSave(0);

                return;
            }

            this.noticeDetailsAutoSaveStatus(payload.message || 'Notice details saved just now.', 'saved');
        } catch (error) {
            this.noticeDetailsAutoSaveStatus(
                error instanceof Error ? error.message : 'Could not save. Check your connection, then continue editing.',
                'error',
            );
        } finally {
            this.autoSaveInFlight = false;
        }
    },

    submitNoticeDetails() {
        window.clearTimeout(this.autoSaveTimer);
        this.submitting = true;
    },

    clearPreview() {
        this.previewHtml = '';
        this.previewReady = false;
    },

    async generatePreview() {
        if (this.previewLoading || !this.$refs.form.reportValidity()) return;

        this.previewError = '';
        this.previewLoading = true;
        this.previewStale = false;
        this.clearPreview();
        const previewRevision = this.previewRevision;

        try {
            const response = await fetch(config.previewUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: new FormData(this.$refs.form),
            });

            if (response.status === 422) {
                const payload = await response.json();
                this.previewError = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Notice to Proceed details.';

                return;
            }

            if (!response.ok) {
                throw new Error('The Notice to Proceed preview could not be generated. Please try again.');
            }

            const previewHtml = await response.text();

            if (!response.headers.get('content-type')?.includes('text/html') || !previewHtml.trim()) {
                throw new Error('The Notice to Proceed preview could not be generated. Please try again.');
            }

            this.previewHtml = previewHtml;
            this.previewStale = this.previewRevision !== previewRevision;
            this.$nextTick(() => this.applyProposalPreviewZoom());
        } catch (error) {
            this.clearPreview();
            this.previewError = error instanceof Error
                ? error.message
                : 'The Notice to Proceed preview could not be generated. Please try again.';
        } finally {
            this.previewLoading = false;
        }
    },

    printPreview() {
        if (!this.previewReady || !this.$refs.previewFrame?.contentWindow) return;

        this.$refs.previewFrame.contentWindow.focus();
        this.$refs.previewFrame.contentWindow.print();
    },

    destroy() {
        window.clearTimeout(this.autoSaveTimer);
        this.stopProposalPreviewDrag();
        this.unbindProposalPreviewWheel();
        this.clearPreview();
    },
}));

Alpine.data('workPlanWizard', (config = {}) => ({
    ...proposalPreviewWorkspace(),
    step: 1,
    nextEntryId: 0,
    entries: [],
    maxEntries: Number(config.maxEntries || 20),
    months: Array.from({ length: 12 }, (_, index) => index + 1),
    durationMonths: Number(config.initialDuration) || '',
    monthErrorIndexes: [],
    validationMessage: '',
    previewHtml: '',
    previewError: '',
    previewLoading: false,
    previewReady: false,
    downloadError: '',
    downloadLoading: false,

    init() {
        const initialEntries = Array.isArray(config.initialEntries) ? config.initialEntries : [];

        if (initialEntries.length === 0) {
            this.addEntry();

            return;
        }

        this.entries = initialEntries
            .slice(0, this.maxEntries)
            .map((entry) => this.newEntry(entry));
        this.limitMonthsToDuration();
    },

    newEntry(values = {}) {
        this.nextEntryId += 1;

        return {
            id: this.nextEntryId,
            objective: String(values.objective || ''),
            expectedOutput: String(values.expected_output || ''),
            activity: String(values.activity || ''),
            months: Array.isArray(values.months)
                ? values.months.map((month) => Number(month))
                : [],
        };
    },

    addEntry() {
        if (this.entries.length >= this.maxEntries) return;

        this.entries.push(this.newEntry());
        this.monthErrorIndexes = [];
    },

    removeEntry(index) {
        if (this.entries.length === 1) return;

        this.entries.splice(index, 1);
        this.monthErrorIndexes = [];
    },

    clearMonthError(index) {
        if (this.entries[index]?.months.length === 0) return;

        this.monthErrorIndexes = this.monthErrorIndexes.filter((entryIndex) => entryIndex !== index);
    },

    isMonthWithinDuration(month) {
        const duration = Number(this.durationMonths);

        return Number.isInteger(duration) && duration >= 1 && month <= duration;
    },

    limitMonthsToDuration() {
        const duration = Number(this.durationMonths);

        if (!Number.isInteger(duration) || duration < 1) return;

        this.entries.forEach((entry) => {
            entry.months = entry.months.filter((month) => month <= duration);
        });
        this.monthErrorIndexes = [];
    },

    stepTitle() {
        return {
            1: 'Project details',
            2: 'Work Plan and signatories',
            3: 'Required documents',
            4: 'Review and submit',
        }[this.step];
    },

    shortStepTitle(stepNumber) {
        return {
            1: 'Details',
            2: 'Work Plan',
            3: 'Documents',
            4: 'Review',
        }[stepNumber];
    },

    goToStep(stepNumber) {
        if (stepNumber >= this.step) return;

        this.step = stepNumber;
        this.validationMessage = '';
        this.scrollToWizard();
    },

    nextStep() {
        if (!this.validateStep(this.step)) return;

        this.step = Math.min(3, this.step + 1);
        this.validationMessage = '';
        this.scrollToWizard();
    },

    previousStep() {
        this.step = Math.max(1, this.step - 1);
        this.validationMessage = '';
        this.scrollToWizard();
    },

    validateStep(stepNumber) {
        const panel = this.$refs.form.querySelector(`[data-work-plan-step="${stepNumber}"]`);
        const fields = Array.from(panel?.querySelectorAll('input, textarea, select') || []);
        const invalidField = fields.find((field) => !field.checkValidity());

        if (invalidField) {
            invalidField.reportValidity();
            invalidField.focus();

            return false;
        }

        if (stepNumber !== 2) return true;

        const invalidEntryIndex = this.entries.findIndex((entry) => entry.months.length === 0);

        if (invalidEntryIndex === -1) {
            this.monthErrorIndexes = [];

            return true;
        }

        this.monthErrorIndexes = [invalidEntryIndex];
        this.$nextTick(() => {
            this.$refs.form
                .querySelector(`[name="entries[${invalidEntryIndex}][months][]"]`)
                ?.focus();
        });

        return false;
    },

    async generatePreview() {
        if (this.step < 4 && !this.validateStep(this.step)) return;

        this.step = 4;
        this.validationMessage = '';
        this.previewError = '';
        this.downloadError = '';
        this.previewLoading = true;
        this.previewReady = false;
        this.scrollToWizard();

        try {
            const response = await fetch(config.previewUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: this.workPlanFormData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                const firstField = Object.keys(payload.errors || {})[0] || '';

                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the information you entered.';
                this.previewHtml = '';
                this.step = this.stepForField(firstField);
                this.scrollToWizard();

                return;
            }

            if (!response.ok) throw new Error('The preview service is unavailable. Please try again.');

            this.previewHtml = await response.text();
        } catch (error) {
            this.previewHtml = '';
            this.previewError = error instanceof Error
                ? error.message
                : 'The preview service is unavailable. Please try again.';
        } finally {
            this.previewLoading = false;
        }
    },

    stepForField(field) {
        if (field.startsWith('entries.')) return 2;
        if (field.startsWith('prepared_') || field.startsWith('verified_')) return 2;

        return 1;
    },

    workPlanFormData() {
        const formData = new FormData(this.$refs.form);

        [
            'research_call_id',
            'detailed_proposal',
            'document',
            'work_plan',
            'line_item_budget',
            'expense_breakdown',
            'curricula_vitae[]',
            'gad_checklist',
        ].forEach((field) => formData.delete(field));

        return formData;
    },

    async downloadDocument() {
        this.downloadError = '';
        this.downloadLoading = true;

        try {
            const generationConfig = isEmbeddedRevisionEditor() ? revisionGenerationConfig(config) : config;
            const response = await fetch(config.downloadUrl, {
                method: 'POST',
                headers: {
                    Accept: isEmbeddedRevisionEditor() ? 'application/json' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'X-Revision-PDF': isEmbeddedRevisionEditor() ? '1' : '0',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: this.workPlanFormData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                const firstField = Object.keys(payload.errors || {})[0] || '';

                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Work Plan information.';
                this.step = this.stepForField(firstField);
                this.scrollToWizard();

                return;
            }

            if (!response.ok) throw new Error('The Word file could not be generated. Please try again.');

            const disposition = response.headers.get('Content-Disposition') || '';
            const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
            const filename = filenameMatch?.[1] || (isEmbeddedRevisionEditor()
                ? 'attachment-a-work-plan.pdf'
                : 'attachment-a-work-plan.docx');
            const blob = await response.blob();
            if (isEmbeddedRevisionEditor()) return await offerRevisionUpload(blob, filename, generationConfig);
            const downloadUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');

            link.href = downloadUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            await offerRevisionUpload(blob, filename, generationConfig);
            URL.revokeObjectURL(downloadUrl);
        } catch (error) {
            this.downloadError = error instanceof Error
                ? error.message
                : 'The Word file could not be generated. Please try again.';
        } finally {
            this.downloadLoading = false;
        }
    },

    scrollToWizard() {
        const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';

        this.$root.scrollIntoView({ behavior, block: 'start' });
    },

    proposalPreviewLoaded() {
        this.previewReady = Boolean(this.previewHtml);
        this.bindProposalPreviewWheel(this.$refs.previewFrame, () => this.step === 4);
        this.applyProposalPreviewZoom();
    },

    destroy() {
        this.unbindProposalPreviewWheel();
    },
}));

Alpine.data('proposalAssessmentPreview', proposalAssessmentPreview);
Alpine.data('reportPaperPreview', reportPaperPreview);
Alpine.data('commentResponsePaperPreview', commentResponsePaperPreview);

Alpine.data('proposalDraftWorkPlan', (config = {}) => ({
    ...proposalPaperPreviewWorkspace({ initiallyOpen: true }),
    ...(config.proposalDraftId ? proposalPaperAssistantChanges({ paperSlug: 'work-plan', proposalDraftId: config.proposalDraftId, draftVersion: config.draftVersion,
        resolveChange: (selection) => resolveAssistantProposalChange(selection, document.body.dataset.researchAssistantProposalChangesUrl, config.csrfToken),
        changeHandoff: assistantProposalChangeHandoff(), finishSave: finishPaperEditorAutoSave }) : {}),
    objectivesLinked: Boolean(config.objectivesLinked),
    nextEntryId: 0,
    entries: [],
    expandedEntryId: null,
    activeEntryId: null,
    maxEntries: Number(config.maxEntries || 20),
    durationMonths: Number(config.durationMonths || 12),
    months: Array.from(
        { length: Math.max(1, Number(config.durationMonths || 12)) },
        (_, index) => index + 1,
    ),
    monthErrorIndexes: [],
    validationMessage: '',
    previewHtml: '',
    previewError: '',
    previewLoading: false,
    previewReady: false,
    downloadError: '',
    downloadLoading: false,
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    autoSaveRevision: 0,
    lastSavedWorkPlan: '',

    init() {
        const initialEntries = Array.isArray(config.initialEntries) ? config.initialEntries : [];

        this.entries = initialEntries.length > 0
            ? initialEntries.slice(0, this.maxEntries).map((entry) => this.newEntry(entry))
            : (this.objectivesLinked ? [] : [this.newEntry()]);
        const revisionEntryId = Number(String(config.revisionTarget || '').match(/^(?:objective|output|activity|work-plan-editor)-(\d+)$/)?.[1]);
        this.expandedEntryId = this.entries.some((entry) => entry.id === revisionEntryId)
            ? revisionEntryId
            : (this.entries.at(-1)?.id ?? null);
        this.limitMonthsToDuration();
        this.activeEntryId = this.expandedEntryId;

        this.$nextTick(() => {
            this.startWorkPlanAutoSave();
            this.initializeProposalPaperPreview();
            void this.applyPendingAssistantPaperChange?.();
        });
    },

    destroy() {
        this.destroyProposalPaperPreview();
        window.clearTimeout(this.autoSaveTimer);
    },

    get activeWorkPlanEntry() {
        return this.entries.find((entry) => entry.id === this.activeEntryId) || this.entries.at(-1) || null;
    },

    focusWorkPlanEntry(event) {
        const entryElement = event.target.closest('[data-work-plan-entry-id]');
        if (entryElement) this.activeEntryId = Number(entryElement.dataset.workPlanEntryId);
    },

    newEntry(values = {}) {
        this.nextEntryId += 1;
        const proposalActivities = config.proposalActivities || {};

        return {
            id: this.nextEntryId,
            objective: String(values.objective || ''),
            expectedOutput: String(values.expected_output || ''),
            activity: String(values.activity || ''),
            proposalActivity: Object.hasOwn(proposalActivities, values.objective) ? proposalActivities[values.objective] : '',
            months: Array.isArray(values.months)
                ? values.months.map((month) => Number(month))
                : [],
            rangeStart: '',
            rangeEnd: '',
        };
    },

    useProposalMethods(entry) {
        if (!entry.proposalActivity) return;

        entry.activity = entry.proposalActivity;
        this.$nextTick(() => this.triggerWorkPlanAutoSave());
    },

    addEntry() {
        if (!this.canAddEntry()) return;

        const entry = this.newEntry();
        this.entries.push(entry);
        this.expandedEntryId = entry.id;
        this.monthErrorIndexes = [];
        this.$nextTick(() => {
            focusNewFormEntry(this.$refs.form, `[data-work-plan-objective-input="${entry.id}"]`);
            this.triggerWorkPlanAutoSave();
        });
    },

    removeEntry(index) {
        if (this.objectivesLinked || this.entries.length === 1) return;

        const [removedEntry] = this.entries.splice(index, 1);
        if (this.expandedEntryId === removedEntry?.id) {
            this.expandedEntryId = this.entries.at(-1)?.id ?? null;
        }
        this.monthErrorIndexes = [];
        this.$nextTick(() => this.triggerWorkPlanAutoSave());
    },

    clearMonthError(index) {
        const entry = this.entries[index];
        if (!entry?.months.length) return;

        this.monthErrorIndexes = this.monthErrorIndexes.filter((entryIndex) => entryIndex !== index);
        this.validationMessage = '';
        this.$refs.form?.querySelector(`[data-work-plan-schedule="${entry.id}"]`)
            ?.removeAttribute('data-work-plan-invalid');
    },

    scheduleHasGaps(entry) {
        return entry.months.length > 0 && entry.months.at(-1) - entry.months[0] + 1 !== entry.months.length;
    },

    missingWorkPlanEntryDetails(entry) {
        const missing = [];
        if (!entry.expectedOutput.trim()) missing.push('expected outputs');
        if (!entry.activity.trim()) missing.push('activities');
        if (!entry.months.length || this.scheduleHasGaps(entry)) missing.push('a continuous schedule');

        return missing;
    },

    get workPlanCompletionHint() {
        if (this.$root.dataset.paperProjectDetailsComplete !== 'true') return '';

        for (const [index, entry] of this.entries.entries()) {
            const missing = this.missingWorkPlanEntryDetails(entry);
            if (missing.length) {
                return `Objective ${index + 1} needs ${new Intl.ListFormat('en').format(missing)}.`;
            }
        }

        return '';
    },

    selectScheduleEnd(index, month) {
        if (!this.isMonthSelectable(index, month)) return;

        const entry = this.entries[index];
        entry.rangeStart ||= 1;
        entry.rangeEnd = month;
        this.updateMonthRange(index);
    },

    clearSchedule(index) {
        const entry = this.entries[index];
        entry.months = [];
        entry.rangeStart = '';
        entry.rangeEnd = '';
        this.saveScheduleChange(index);
        this.focusWorkPlanScheduleStart(entry);
    },

    fillScheduleGaps(index) {
        const entry = this.entries[index];
        entry.rangeStart = entry.months[0];
        this.selectScheduleEnd(index, entry.months.at(-1));
        this.focusWorkPlanScheduleStart(entry);
    },

    focusWorkPlanScheduleStart(entry, scroll = false) {
        this.$nextTick(() => {
            const field = this.$refs.form
                ?.querySelector(`[data-work-plan-schedule="${entry.id}"] [data-work-plan-range-start]`);

            if (scroll) field?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            field?.focus({ preventScroll: scroll });
        });
    },

    saveScheduleChange(index) {
        this.clearMonthError(index);
        this.$nextTick(() => this.triggerWorkPlanAutoSave());
    },

    updateMonthRange(index) {
        const entry = this.entries[index];
        if (entry.rangeEnd && entry.rangeEnd < entry.rangeStart) {
            entry.rangeEnd = entry.rangeStart;
        }

        if (!entry.rangeStart || !entry.rangeEnd) return;

        entry.months = this.months.slice(entry.rangeStart - 1, entry.rangeEnd);
        this.saveScheduleChange(index);
    },

    isEntryExpanded(entry) {
        return this.expandedEntryId === entry.id;
    },

    toggleEntry(entry) {
        this.activeEntryId = entry.id;
        this.expandedEntryId = this.isEntryExpanded(entry) ? null : entry.id;
    },

    entrySummary(entry) {
        return String(entry.objective || '').trim()
            || String(entry.expectedOutput || '').trim()
            || 'New objective';
    },

    entryScheduleSummary(entry) {
        const monthCount = entry.months.length;

        return monthCount === 0
            ? 'No months selected'
            : `${monthCount} ${monthCount === 1 ? 'month' : 'months'} scheduled`;
    },

    expandEntryForField(field) {
        const match = String(field.name || '').match(/^entries\[(\d+)]/);
        const entry = this.entries[Number(match?.[1])];

        if (entry) this.expandedEntryId = entry.id;
    },

    get yearGroups() {
        const yearCount = Math.ceil(this.durationMonths / 12);

        return Array.from({ length: yearCount }, (_, index) => {
            const firstMonth = (index * 12) + 1;
            const lastMonth = Math.min(firstMonth + 11, this.durationMonths);

            return {
                year: index + 1,
                months: Array.from(
                    { length: lastMonth - firstMonth + 1 },
                    (_, monthIndex) => firstMonth + monthIndex,
                ),
            };
        });
    },

    yearNumberForMonth(month) {
        return Math.ceil(month / 12);
    },

    localMonthNumber(month) {
        return ((month - 1) % 12) + 1;
    },

    monthScheduleLabel(month) {
        return `Y${this.yearNumberForMonth(month)}/M${this.localMonthNumber(month)} (project M${month})`;
    },

    monthRangeLabel(month) {
        return this.durationMonths > 12
            ? `Y${this.yearNumberForMonth(month)} / M${this.localMonthNumber(month)}`
            : `M${month}`;
    },

    isMonthWithinDuration(month) {
        return Number.isInteger(this.durationMonths)
            && this.durationMonths >= 1
            && Number.isInteger(month) && month >= 1
            && month <= this.durationMonths;
    },

    canAddEntry() {
        if (this.objectivesLinked) return false;
        return this.entries.length < this.maxEntries;
    },

    isMonthSelectable(entryIndex, month) {
        return this.isMonthWithinDuration(month) && month >= (this.entries[entryIndex]?.rangeStart || 1);
    },

    monthSelectionTitle(entryIndex, month) {
        if (!this.isMonthSelectable(entryIndex, month)) {
            return 'Choose an earlier start month first.';
        }

        return `Set end month to ${this.monthScheduleLabel(month)}`;
    },

    limitMonthsToDuration() {
        this.entries.forEach((entry) => {
            entry.months = [...new Set(entry.months.filter((month) => this.isMonthWithinDuration(month)))].sort((a, b) => a - b);
            entry.rangeStart = entry.months[0] ?? '';
            entry.rangeEnd = entry.months.at(-1) ?? '';
        });
        this.monthErrorIndexes = [];
    },

    isComplete() {
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);

        return this.entries.length > 0 && fields.every((field) => field.checkValidity())
            && this.entries.every((entry) => this.missingWorkPlanEntryDetails(entry).length === 0);
    },

    clearWorkPlanValidationHighlights() {
        this.$refs.form?.querySelectorAll('[data-work-plan-invalid]').forEach((field) => {
            field.removeAttribute('data-work-plan-invalid');
            field.removeAttribute('aria-invalid');
        });
    },

    highlightWorkPlanField(field) {
        if (!(field instanceof HTMLElement)) return;

        field.setAttribute('data-work-plan-invalid', 'true');
        field.setAttribute('aria-invalid', 'true');
    },

    highlightWorkPlanSchedule(entry) {
        this.$refs.form
            ?.querySelector(`[data-work-plan-schedule="${entry.id}"]`)
            ?.setAttribute('data-work-plan-invalid', 'true');
    },

    clearWorkPlanFieldHighlight(field) {
        if (!(field instanceof HTMLElement)) return;

        if ('checkValidity' in field && field.checkValidity()) {
            field.removeAttribute('data-work-plan-invalid');
            field.removeAttribute('aria-invalid');
        }
    },

    validateForm({ forExit = false } = {}) {
        this.validationMessage = '';
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);
        const invalidField = fields.find((field) => !field.checkValidity() || (field.required && !field.value.trim()));

        this.clearWorkPlanValidationHighlights();

        if (this.objectivesLinked && this.entries.length === 0) {
            this.validationMessage = 'Save the specific objectives in the Detailed Proposal before preparing the Work Plan.';
            return false;
        }

        if (invalidField) {
            this.highlightWorkPlanField(invalidField);
            this.expandEntryForField(invalidField);
            this.validationMessage = forExit
                ? 'Complete the highlighted required fields before exiting the editor.'
                : 'Complete the highlighted required fields.';
            this.$nextTick(() => {
                invalidField.reportValidity();
                invalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                invalidField.focus();
            });

            return false;
        }

        const invalidEntryIndex = this.entries.findIndex((entry) => entry.months.length === 0 || this.scheduleHasGaps(entry));

        if (invalidEntryIndex !== -1) {
            const entry = this.entries[invalidEntryIndex];
            this.monthErrorIndexes = [invalidEntryIndex];
            this.expandedEntryId = entry.id;
            this.highlightWorkPlanSchedule(entry);
            this.validationMessage = forExit
                ? 'Complete the highlighted required fields before exiting the editor.'
                : 'Choose a continuous schedule for every objective.';
            this.focusWorkPlanScheduleStart(entry, true);

            return false;
        }

        this.monthErrorIndexes = [];
        return true;
    },

    workPlanFormData() {
        const formData = new FormData(this.$refs.form);

        formData.delete('_method');

        return formData;
    },

    startWorkPlanAutoSave() {
        const form = this.workPlanAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        const shouldRecheckCompletion = config.recheckCompletion && !this.workPlanShouldSaveAsDraft();
        this.lastSavedWorkPlan = shouldRecheckCompletion ? '' : this.workPlanFingerprint(form);
        form.addEventListener('input', () => this.triggerWorkPlanAutoSave());
        form.addEventListener('change', () => this.triggerWorkPlanAutoSave());
        form.addEventListener('input', (event) => this.clearWorkPlanFieldHighlight(event.target));
        form.addEventListener('change', (event) => this.clearWorkPlanFieldHighlight(event.target));

        if (shouldRecheckCompletion) this.scheduleWorkPlanAutoSave();
    },

    workPlanAutoSaveForm() {
        return this.$refs.form;
    },

    workPlanFingerprint(form) {
        return JSON.stringify([...new FormData(form).entries()]
            .filter(([name]) => !['_token', '_method', 'document_version', 'draft_version', 'save_as_draft', 'change_note'].includes(name)));
    },

    workPlanAutoSaveStatus(message, state = 'idle') {
        const status = this.$el.querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    triggerWorkPlanAutoSave() {
        this.markProposalPreviewStale();
        this.autoSaveRevision += 1;
        this.scheduleWorkPlanAutoSave();
    },

    scheduleWorkPlanAutoSave() {
        if (this.autoSaveBlocked) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.workPlanAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (this.workPlanFingerprint(form) === this.lastSavedWorkPlan) return;

        this.workPlanAutoSaveStatus('Saving changes soon…');
        this.autoSaveTimer = window.setTimeout(() => this.saveWorkPlan(), 1200);
    },

    saveWorkPlanNow() {
        window.clearTimeout(this.autoSaveTimer);

        return this.saveWorkPlan();
    },

    workPlanShouldSaveAsDraft() {
        return this.$root.dataset.paperProjectDetailsComplete !== 'true' || !this.isComplete();
    },

    async saveWorkPlan() {
        const form = this.workPlanAutoSaveForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked) return;

        const fingerprint = this.workPlanFingerprint(form);

        if (fingerprint === this.lastSavedWorkPlan) return;

        const saveMode = form.querySelector('[data-paper-save-mode]');

        if (saveMode instanceof HTMLInputElement) {
            saveMode.value = this.workPlanShouldSaveAsDraft() ? '1' : '0';
        }

        const savedRevision = this.autoSaveRevision;
        this.autoSaveInFlight = true;
        this.workPlanAutoSaveStatus('Saving changes…', 'saving');

        try {
            const response = await fetch(config.updateUrl || form.action, {
                method: form.method,
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (response.status === 422) {
                this.validationMessage = autoSaveValidationMessage(payload, 'Please review the Work Plan information.');

                if (autoSaveHasStaleVersionError(payload)) {
                    this.autoSaveBlocked = true;
                    this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                    this.workPlanAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                    return;
                }

                this.workPlanAutoSaveStatus('Correct the highlighted information before it can be saved.', 'error');

                return;
            }

            if (!response.ok) {
                throw new Error(payload.message || 'The Work Plan could not be saved.');
            }

            const documentVersion = form.querySelector('[name="document_version"]');

            if (documentVersion instanceof HTMLInputElement) documentVersion.value = String(payload.document_version);

            const completionStatus = document.querySelector('[data-work-plan-completion-status]');
            const completionLabel = payload.saved_as_draft ? 'In progress' : 'Complete';
            if (completionStatus && completionStatus.textContent !== completionLabel) {
                completionStatus.textContent = completionLabel;
            }

            this.lastSavedWorkPlan = fingerprint;

            if (this.autoSaveRevision !== savedRevision) {
                this.scheduleWorkPlanAutoSave();

                return;
            }

            this.lastSavedWorkPlan = this.workPlanFingerprint(form);
            this.$el.dataset.paperDirty = 'false';
            this.validationMessage = '';
            this.workPlanAutoSaveStatus(
                payload.saved_as_draft ? 'Draft saved just now.' : 'Saved just now.',
                'saved',
            );
        } catch (error) {
            this.$el.dataset.paperDirty = 'true';

            if (error instanceof Error && error.message.includes('A teammate saved a newer version of this paper')) {
                this.autoSaveBlocked = true;
                this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                this.workPlanAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                return;
            }

            this.workPlanAutoSaveStatus('Could not save. Check your connection, then continue editing.', 'error');
        } finally {
            this.autoSaveInFlight = false;
        }
    },

    async generatePreview() {
        if (this.previewLoading) return;
        this.previewPaneOpen = true;
        const revision = this.previewRevision;
        this.validationMessage = '';
        this.previewError = '';
        this.downloadError = '';
        this.previewLoading = true;
        this.previewReady = false;

        try {
            const response = await fetch(config.previewUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: this.workPlanFormData(),
            });

            if (response.status === 422) {
                const payload = await response.json();

                this.previewStale = true;
                if (revision !== this.previewRevision) return;

                this.previewError = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Work Plan information.';

                return;
            }

            if (!response.ok) throw new Error('The preview service is unavailable. Please try again.');

            const previewHtml = await response.text();
            this.previewStale = revision !== this.previewRevision;
            if (!this.previewStale) this.previewHtml = previewHtml;
        } catch (error) {
            this.previewStale = true;
            if (revision !== this.previewRevision) return;

            this.previewError = error instanceof Error
                ? error.message
                : 'The preview service is unavailable. Please try again.';
        } finally {
            this.previewLoading = false;
            this.previewReady = Boolean(this.previewHtml);
            if (this.previewStale && revision !== this.previewRevision) {
                this.scheduleProposalPaperPreview();
            }
        }
    },

    async downloadDocument() {
        if (!this.validateForm()) return;

        this.downloadError = '';
        this.downloadLoading = true;

        try {
            const generationConfig = isEmbeddedRevisionEditor() ? revisionGenerationConfig(config) : config;
            const response = await fetch(config.downloadUrl, {
                method: 'POST',
                headers: {
                    Accept: isEmbeddedRevisionEditor() ? 'application/json' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'X-Revision-PDF': isEmbeddedRevisionEditor() ? '1' : '0',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: this.workPlanFormData(),
            });

            if (response.status === 422) {
                const payload = await response.json();

                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Work Plan information.';

                return;
            }

            if (!response.ok) throw new Error('The Word file could not be generated. Please try again.');

            const disposition = response.headers.get('Content-Disposition') || '';
            const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
            const filename = filenameMatch?.[1] || (isEmbeddedRevisionEditor()
                ? 'attachment-a-work-plan.pdf'
                : 'attachment-a-work-plan.docx');
            const blob = await response.blob();
            if (isEmbeddedRevisionEditor()) return await offerRevisionUpload(blob, filename, generationConfig);
            const downloadUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');

            link.href = downloadUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            await offerRevisionUpload(blob, filename, generationConfig);
            URL.revokeObjectURL(downloadUrl);
        } catch (error) {
            this.downloadError = error instanceof Error
                ? error.message
                : 'The Word file could not be generated. Please try again.';
        } finally {
            this.downloadLoading = false;
        }
    },
}));

Alpine.data('proposalDraftMembers', (config = {}) => ({
    candidates: Array.isArray(config.candidates) ? config.candidates : [],
    email: '',
    name: '',
    matchedAccount: null,
    pickerOpen: false,
    highlightedIndex: -1,

    get filteredCandidates() {
        const query = String(this.email || '').trim().toLowerCase();

        if (!query) {
            return this.candidates.slice(0, 8);
        }

        return this.candidates
            .filter((candidate) => [
                candidate.name,
                candidate.email,
                candidate.college,
            ].some((value) => String(value || '').toLowerCase().includes(query)))
            .slice(0, 8);
    },

    init() {
        this.email = String(this.$root.querySelector('[name="email"]')?.value || '').trim();
        this.name = String(this.$root.querySelector('[name="name"]')?.value || '').trim();
        this.syncAccount();
    },

    syncAccount() {
        const normalizedEmail = String(this.email || '').trim().toLowerCase();
        this.matchedAccount = this.candidates.find(
            (candidate) => String(candidate.email || '').trim().toLowerCase() === normalizedEmail,
        ) || null;

        if (this.matchedAccount) {
            this.name = String(this.matchedAccount.name || '');
        }
    },

    openPicker() {
        this.pickerOpen = true;
        this.highlightedIndex = this.filteredCandidates.length > 0 ? 0 : -1;
    },

    closePicker() {
        this.pickerOpen = false;
        this.highlightedIndex = -1;
    },

    handleEmailInput() {
        this.syncAccount();
        this.openPicker();
    },

    selectCandidate(candidate) {
        this.email = String(candidate.email || '');
        this.name = String(candidate.name || '');
        this.matchedAccount = candidate;
        this.closePicker();
    },

    handleEmailKeydown(event) {
        if (event.key === 'Escape') {
            this.closePicker();

            return;
        }

        if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
            return;
        }

        if (!this.pickerOpen) {
            this.openPicker();
        }

        const candidateCount = this.filteredCandidates.length;

        if (candidateCount === 0) {
            return;
        }

        event.preventDefault();

        if (event.key === 'ArrowDown') {
            this.highlightedIndex = (this.highlightedIndex + 1) % candidateCount;

            return;
        }

        if (event.key === 'ArrowUp') {
            this.highlightedIndex = (this.highlightedIndex - 1 + candidateCount) % candidateCount;

            return;
        }

        this.selectCandidate(this.filteredCandidates[this.highlightedIndex < 0 ? 0 : this.highlightedIndex]);
    },

    candidateInitials(name) {
        return String(name || '')
            .trim()
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('') || '?';
    },
}));

Alpine.data('proposalDraftLineItemBudget', (config = {}) => ({
    ...proposalPaperPreviewWorkspace(),
    nextId: 0,
    staff: [],
    budgetCeiling: Number(config.budgetCeiling || 0),
    workspacePeople: Array.isArray(config.workspacePeople) ? config.workspacePeople : [],
    customMooeItems: [],
    customCoItems: [],
    amounts: {},
    leaderCampus: '',
    leaderCollege: '',
    certifiedBy: '',
    certifiedRole: '',
    overrideMooe: false,
    overrideCo: false,
    overrideProject: false,
    mooeOverride: '',
    coOverride: '',
    projectOverride: '',
    levelOfCall: 'constituent_campus',
    approvalBody: '',
    resolutionNumber: '',
    resolutionYear: '',
    validationMessage: '',
    previewHtml: '',
    previewError: '',
    previewLoading: false,
    previewReady: false,
    downloadError: '',
    downloadLoading: false,
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    autoSaveRevision: 0,
    lastSavedLineItemBudget: '',

    init() {
        const data = config.initialData && typeof config.initialData === 'object' ? config.initialData : {};
        this.leaderCampus = String(data.leader_campus ?? config.defaultCampus ?? 'ARASOF-Nasugbu');
        this.leaderCollege = String(data.leader_college ?? '');
        this.certifiedBy = String(data.certified_by ?? '').toUpperCase();
        this.certifiedRole = String(data.certified_role ?? '');
        this.amounts = data.amounts && typeof data.amounts === 'object' ? { ...data.amounts } : {};
        this.staff = Array.isArray(data.staff) && data.staff.length
            ? data.staff.map((member) => this.newStaff(member))
            : [];
        this.customMooeItems = Array.isArray(data.custom_mooe_items)
            ? data.custom_mooe_items.map((item) => this.newBudgetItem(item))
            : [];
        this.customCoItems = Array.isArray(data.custom_co_items)
            ? data.custom_co_items.map((item) => this.newBudgetItem(item))
            : [];
        this.mooeOverride = data.mooe_total_override ?? '';
        this.coOverride = data.co_total_override ?? '';
        this.projectOverride = data.project_total_override ?? '';
        this.overrideMooe = this.hasValue(this.mooeOverride);
        this.overrideCo = this.hasValue(this.coOverride);
        this.overrideProject = this.hasValue(this.projectOverride);
        this.levelOfCall = String(data.level_of_call ?? 'constituent_campus');
        this.approvalBody = String(data.approval_body ?? '');
        this.resolutionNumber = String(data.resolution_number ?? '');
        this.resolutionYear = String(data.resolution_year ?? '');

        this.$nextTick(() => {
            this.startLineItemBudgetAutoSave();
            this.initializeProposalPaperPreview();
        });
    },

    destroy() {
        window.clearTimeout(this.autoSaveTimer);
        this.destroyProposalPaperPreview();
    },

    focusLineItemBudgetSection(section) {
        const target = this.$refs.form?.querySelector(`#line-item-budget-section-${section}`);

        if (!(target instanceof HTMLElement)) return;

        const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
        target.scrollIntoView({ behavior, block: 'start' });
        target.querySelector('input:not([type="hidden"])')?.focus({ preventScroll: true });
    },

    newStaff(values = {}) {
        this.nextId += 1;

        return {
            id: this.nextId,
            name: String(values.name ?? ''),
            campus: String(values.campus ?? config.defaultCampus ?? 'ARASOF-Nasugbu'),
            college: String(values.college ?? ''),
        };
    },

    newBudgetItem(values = {}) {
        this.nextId += 1;

        return {
            id: this.nextId,
            particular: String(values.particular ?? ''),
            amount: values.amount ?? '',
        };
    },

    addStaff() {
        this.staff.push(this.newStaff());
        this.$nextTick(() => this.triggerLineItemBudgetAutoSave());
    },

    syncStaff(member) {
        const normalizedName = String(member.name || '').trim().toLowerCase();
        const workspacePerson = this.workspacePeople.find(
            (person) => String(person.name || '').trim().toLowerCase() === normalizedName,
        );

        if (!workspacePerson) return;

        member.name = String(workspacePerson.name || member.name);

        if (!String(member.college || '').trim()) {
            member.college = String(workspacePerson.college || '');
        }

        this.$nextTick(() => this.triggerLineItemBudgetAutoSave());
    },

    removeStaff(index) {
        this.staff.splice(index, 1);

        this.$nextTick(() => this.triggerLineItemBudgetAutoSave());
    },

    addCustomItem(section) {
        const property = section === 'mooe' ? 'customMooeItems' : 'customCoItems';
        const item = this.newBudgetItem();
        this[property].push(item);
        this.$nextTick(() => {
            focusNewFormEntry(this.$refs.form, `[data-line-item-budget-custom-input="${item.id}"]`);
            this.triggerLineItemBudgetAutoSave();
        });
    },

    removeCustomItem(section, index) {
        const property = section === 'mooe' ? 'customMooeItems' : 'customCoItems';
        this[property].splice(index, 1);
        this.$nextTick(() => this.triggerLineItemBudgetAutoSave());
    },

    hasValue(value) {
        return value !== '' && value !== null && value !== undefined;
    },

    numeric(value) {
        if (!this.hasValue(value)) return 0;

        const number = Number(value);

        return Number.isFinite(number) ? number : 0;
    },

    computedSectionTotal(section) {
        const itemKeys = (config.sections?.[section]?.items || []).map((item) => item.key);
        const customItems = section === 'mooe' ? this.customMooeItems : this.customCoItems;

        return itemKeys.reduce((total, key) => total + this.numeric(this.amounts[key]), 0)
            + customItems.reduce((total, item) => total + this.numeric(item.amount), 0);
    },

    sectionTotal(section) {
        if (section === 'mooe' && this.overrideMooe) return this.numeric(this.mooeOverride);
        if (section === 'co' && this.overrideCo) return this.numeric(this.coOverride);

        return this.computedSectionTotal(section);
    },

    projectTotal() {
        return this.overrideProject
            ? this.numeric(this.projectOverride)
            : this.sectionTotal('mooe') + this.sectionTotal('co');
    },

    budgetOverage() {
        return Math.max(0, this.projectTotal() - this.budgetCeiling);
    },

    isOverBudget() {
        return this.budgetCeiling > 0 && this.budgetOverage() > 0.005;
    },

    budgetLimitMessage() {
        return `The total project cost of Php ${this.formatMoney(this.projectTotal())} cannot exceed the research call budget of Php ${this.formatMoney(this.budgetCeiling)}.`;
    },

    formatMoney(value) {
        return new Intl.NumberFormat('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(this.numeric(value));
    },

    isComplete() {
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);

        return fields.every((field) => field.disabled || field.checkValidity());
    },

    clearLineItemBudgetFieldHighlight(field) {
        if (!(field instanceof HTMLElement)) return;

        if ('checkValidity' in field && field.checkValidity()) {
            field.removeAttribute('data-line-item-budget-invalid');
            field.removeAttribute('aria-invalid');
        }
    },

    validateForm({ forExit = false } = {}) {
        this.validationMessage = '';
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);
        const invalidField = fields.find((field) => !field.disabled && !field.checkValidity());

        if (!invalidField) return true;

        invalidField.setAttribute('data-line-item-budget-invalid', 'true');
        invalidField.setAttribute('aria-invalid', 'true');
        this.validationMessage = forExit
            ? 'Correct the highlighted value before exiting the editor.'
            : 'Correct the highlighted value.';
        invalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
        invalidField.reportValidity();
        invalidField.focus();

        return false;
    },

    formData() {
        const formData = new FormData(this.$refs.form);
        formData.delete('_method');

        return formData;
    },

    startLineItemBudgetAutoSave() {
        const form = this.lineItemBudgetAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        this.lastSavedLineItemBudget = this.lineItemBudgetFingerprint(form);
        form.addEventListener('input', () => this.triggerLineItemBudgetAutoSave());
        form.addEventListener('change', () => this.triggerLineItemBudgetAutoSave());
        form.addEventListener('input', (event) => this.clearLineItemBudgetFieldHighlight(event.target));
        form.addEventListener('change', (event) => this.clearLineItemBudgetFieldHighlight(event.target));
    },

    lineItemBudgetAutoSaveForm() {
        return this.$refs.form;
    },

    lineItemBudgetFingerprint(form) {
        return JSON.stringify([...new FormData(form).entries()]
            .filter(([name]) => !['_token', '_method', 'document_version', 'draft_version', 'save_as_draft', 'change_note'].includes(name)));
    },

    lineItemBudgetAutoSaveStatus(message, state = 'idle') {
        const status = this.$el.querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    triggerLineItemBudgetAutoSave() {
        this.autoSaveRevision += 1;
        this.markProposalPreviewStale();
        this.scheduleLineItemBudgetAutoSave();
    },

    scheduleLineItemBudgetAutoSave() {
        if (this.autoSaveBlocked) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.lineItemBudgetAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (this.lineItemBudgetFingerprint(form) === this.lastSavedLineItemBudget) return;

        this.lineItemBudgetAutoSaveStatus('Saving changes soon…');
        this.autoSaveTimer = window.setTimeout(() => this.saveLineItemBudget(), 1200);
    },

    saveLineItemBudgetNow() {
        window.clearTimeout(this.autoSaveTimer);

        return this.saveLineItemBudget();
    },

    lineItemBudgetShouldSaveAsDraft() {
        return this.$el.dataset.paperProjectDetailsComplete !== 'true'
            || !this.isComplete()
            || this.isOverBudget();
    },

    async saveLineItemBudget() {
        const form = this.lineItemBudgetAutoSaveForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked) return;

        const fingerprint = this.lineItemBudgetFingerprint(form);

        if (fingerprint === this.lastSavedLineItemBudget) return;

        const saveMode = form.querySelector('[data-paper-save-mode]');

        if (saveMode instanceof HTMLInputElement) {
            saveMode.value = this.lineItemBudgetShouldSaveAsDraft() ? '1' : '0';
        }

        const savedRevision = this.autoSaveRevision;
        this.autoSaveInFlight = true;
        this.lineItemBudgetAutoSaveStatus('Saving changes…', 'saving');

        try {
            const response = await fetch(config.updateUrl || form.action, {
                method: form.method,
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (response.status === 422) {
                this.validationMessage = autoSaveValidationMessage(payload, 'Please review the Line-Item Budget information.');

                if (autoSaveHasStaleVersionError(payload)) {
                    this.autoSaveBlocked = true;
                    this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                    this.lineItemBudgetAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                    return;
                }

                this.lineItemBudgetAutoSaveStatus('Correct the highlighted information before it can be saved.', 'error');

                return;
            }

            if (!response.ok) {
                throw new Error(payload.message || 'The Line-Item Budget could not be saved.');
            }

            const documentVersion = form.querySelector('[name="document_version"]');

            if (documentVersion instanceof HTMLInputElement) documentVersion.value = String(payload.document_version);

            this.lastSavedLineItemBudget = fingerprint;

            if (this.autoSaveRevision !== savedRevision) {
                this.scheduleLineItemBudgetAutoSave();

                return;
            }

            this.lastSavedLineItemBudget = this.lineItemBudgetFingerprint(form);
            this.$el.dataset.paperDirty = 'false';
            this.validationMessage = '';
            this.lineItemBudgetAutoSaveStatus(
                payload.saved_as_draft ? 'Draft saved just now.' : 'Saved just now.',
                'saved',
            );
        } catch (error) {
            this.$el.dataset.paperDirty = 'true';

            if (error instanceof Error && error.message.includes('A teammate saved a newer version of this paper')) {
                this.autoSaveBlocked = true;
                this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                this.lineItemBudgetAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                return;
            }

            this.lineItemBudgetAutoSaveStatus('Could not save. Check your connection, then continue editing.', 'error');
        } finally {
            this.autoSaveInFlight = false;
        }
    },

    async generatePreview() {
        if (this.previewLoading) return;

        this.previewPaneOpen = true;
        const revision = this.previewRevision;
        this.validationMessage = '';
        this.previewError = '';
        this.downloadError = '';
        this.previewLoading = true;
        this.previewReady = false;

        try {
            const response = await fetch(config.previewUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.csrfToken },
                body: this.formData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                this.previewStale = true;
                if (revision !== this.previewRevision) return;

                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Line-Item Budget information.';
                this.previewError = this.validationMessage;

                return;
            }

            if (!response.ok) throw new Error('The preview could not be generated. Please try again.');

            const previewHtml = await response.text();
            this.previewStale = revision !== this.previewRevision;
            if (!this.previewStale) this.previewHtml = previewHtml;
        } catch (error) {
            this.previewStale = true;
            if (revision !== this.previewRevision) return;

            this.previewError = error instanceof Error ? error.message : 'The preview could not be generated.';
        } finally {
            this.previewLoading = false;
            this.previewReady = Boolean(this.previewHtml);

            if (this.previewStale && revision !== this.previewRevision) {
                this.scheduleProposalPaperPreview();
            }
        }
    },

    async downloadDocument() {
        if (!this.validateForm() || this.isOverBudget()) {
            if (this.isOverBudget()) this.validationMessage = this.budgetLimitMessage();

            return;
        }

        this.downloadError = '';
        this.downloadLoading = true;

        try {
            const generationConfig = isEmbeddedRevisionEditor() ? revisionGenerationConfig(config) : config;
            const response = await fetch(config.downloadUrl, {
                method: 'POST',
                headers: {
                    Accept: isEmbeddedRevisionEditor() ? 'application/json' : 'application/json, application/pdf',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: this.formData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Line-Item Budget information.';

                return;
            }

            if (!response.ok) throw new Error('The PDF could not be generated. Please try again.');
            const disposition = response.headers.get('Content-Disposition') || '';
            const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
            const filename = filenameMatch?.[1] || 'attachment-b-line-item-budget.pdf';
            const blob = await response.blob();
            if (isEmbeddedRevisionEditor()) return await offerRevisionUpload(blob, filename, generationConfig);
            const downloadUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = downloadUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            await offerRevisionUpload(blob, filename, generationConfig);
            URL.revokeObjectURL(downloadUrl);
        } catch (error) {
            this.downloadError = error instanceof Error ? error.message : 'The PDF could not be generated.';
        } finally {
            this.downloadLoading = false;
        }
    },
}));

Alpine.data('proposalDraftExpenseBreakdown', (config = {}) => ({
    ...proposalPaperPreviewWorkspace({
        initiallyOpen: Array.isArray(config.initialData?.items) && config.initialData.items.length > 0,
        workspaceSelector: '[data-expense-breakdown-workspace]',
    }),
    ...(config.proposalDraftId ? proposalPaperAssistantChanges({ paperSlug: 'expense-breakdown', proposalDraftId: config.proposalDraftId, draftVersion: config.draftVersion,
        resolveChange: (selection) => resolveAssistantProposalChange(selection, document.body.dataset.researchAssistantProposalChangesUrl, config.csrfToken),
        changeHandoff: assistantProposalChangeHandoff(), finishSave: finishPaperEditorAutoSave }) : {}),
    nextId: 0,
    items: [],
    expandedItemId: null,
    budgetCeiling: Number(config.budgetCeiling || 0),
    accountCatalog: config.accountCatalog && typeof config.accountCatalog === 'object'
        ? config.accountCatalog
        : {},
    validationMessage: '',
    previewHtml: '',
    previewError: '',
    previewLoading: false,
    previewReady: false,
    downloadError: '',
    downloadLoading: false,
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    autoSaveRevision: 0,
    lastSavedExpenseBreakdown: '',
    formComplete: false,

    init() {
        const data = config.initialData && typeof config.initialData === 'object' ? config.initialData : {};
        const initialItems = Array.isArray(data.items) ? data.items : [];
        this.items = initialItems.length > 0
            ? initialItems.map((item) => this.newItem(item))
            : [this.newItem()];
        const revisionItemId = Number(String(config.revisionTarget || '').match(/^expense-(?:category|account|sub-account|particulars|unit|quantity|unit-cost|details|purpose)-(\d+)$/)?.[1]);
        this.expandedItemId = this.items.some((item) => item.id === revisionItemId)
            ? revisionItemId
            : (this.items.at(-1)?.id ?? null);

        this.$nextTick(() => {
            this.startExpenseBreakdownAutoSave();
            this.initializeProposalPaperPreview();
            void this.applyPendingAssistantPaperChange?.();
        });
    },

    destroy() {
        window.clearTimeout(this.autoSaveTimer);
        this.destroyProposalPaperPreview();
    },

    newItem(values = {}) {
        this.nextId += 1;

        return {
            id: this.nextId,
            category: String(values.category ?? 'mooe'),
            account: String(values.account ?? ''),
            sub_account: String(values.sub_account ?? ''),
            particulars: String(values.particulars ?? ''),
            details: String(values.details ?? ''),
            purpose: String(values.purpose ?? ''),
            unit: String(values.unit ?? ''),
            quantity: values.quantity ?? '',
            unit_cost: values.unit_cost ?? '',
        };
    },

    accountsFor(item) {
        return Array.isArray(this.accountCatalog[item.category])
            ? this.accountCatalog[item.category]
            : [];
    },

    accountFor(item) {
        return this.accountsFor(item).find((account) => account.label === item.account) || null;
    },

    subAccountsFor(item) {
        const account = this.accountFor(item);

        return Array.isArray(account?.sub_accounts) ? account.sub_accounts : [];
    },

    isContingency(item) {
        return this.accountFor(item)?.is_contingency === true;
    },

    syncGrouping(item, resetAccount = false) {
        const accounts = this.accountsFor(item);

        if (resetAccount || !accounts.some((account) => account.label === item.account)) {
            item.account = '';
            item.sub_account = '';
        }

        const subAccounts = this.subAccountsFor(item);

        if (!subAccounts.some((subAccount) => subAccount.label === item.sub_account)) {
            item.sub_account = subAccounts.length === 1 ? subAccounts[0].label : '';
        }

        if (this.isContingency(item)) {
            item.particulars = 'N/A';
            item.details = 'N/A';
            item.unit = 'N/A';
            item.quantity = 1;

            if (!item.purpose) item.purpose = 'For unexpected/unforeseen expenses';
        }

        this.$nextTick(() => this.triggerExpenseBreakdownAutoSave());
    },

    addItem(copyGrouping = false) {
        const previousItem = this.items[this.items.length - 1] || {};
        const grouping = copyGrouping
            ? {
                category: previousItem.category,
                account: previousItem.account,
                sub_account: previousItem.sub_account,
            }
            : {};

        const item = this.newItem(grouping);
        this.syncGrouping(item);
        this.items.push(item);
        this.expandedItemId = item.id;
        this.$el.dataset.paperDirty = 'true';
        this.$nextTick(() => {
            focusNewFormEntry(this.$refs.form, `[data-expense-item-primary="${item.id}"]`);
            this.triggerExpenseBreakdownAutoSave();
        });
    },

    removeItem(index) {
        if (this.items.length === 1) return;

        const [removedItem] = this.items.splice(index, 1);
        if (this.expandedItemId === removedItem?.id) {
            this.expandedItemId = this.items.at(-1)?.id ?? null;
        }
        this.$el.dataset.paperDirty = 'true';
        this.triggerExpenseBreakdownAutoSave();
        void this.saveExpenseBreakdownNow();
    },

    isItemExpanded(item) {
        return this.expandedItemId === item.id;
    },

    toggleItem(item) {
        this.expandedItemId = this.isItemExpanded(item) ? null : item.id;
    },

    itemSummary(item) {
        if (this.isContingency(item)) {
            return String(item.purpose || '').trim() || 'Contingency expense';
        }

        return String(item.particulars || '').trim()
            || String(item.account || '').trim()
            || 'New expense item';
    },

    itemGroupingSummary(item) {
        const category = item.category === 'capital_outlay' ? 'Capital outlay' : 'MOOE';

        return [category, item.account, item.sub_account].filter(Boolean).join(' · ');
    },

    expandItemForField(field) {
        const match = String(field.name || '').match(/^items\[(\d+)]/);
        const item = this.items[Number(match?.[1])];

        if (item) this.expandedItemId = item.id;
    },

    numeric(value) {
        const number = Number(value);

        return Number.isFinite(number) ? number : 0;
    },

    itemTotal(item) {
        return this.numeric(item.quantity) * this.numeric(item.unit_cost);
    },

    categoryTotal(category) {
        return this.items
            .filter((item) => item.category === category)
            .reduce((total, item) => total + this.itemTotal(item), 0);
    },

    grandTotal() {
        return this.items.reduce((total, item) => total + this.itemTotal(item), 0);
    },

    budgetOverage() {
        return Math.max(0, this.grandTotal() - this.budgetCeiling);
    },

    isOverBudget() {
        return this.budgetCeiling > 0 && this.budgetOverage() > 0.005;
    },

    budgetLimitMessage() {
        return `The total estimated budget of Php ${this.formatMoney(this.grandTotal())} cannot exceed the research call budget of Php ${this.formatMoney(this.budgetCeiling)}.`;
    },

    formatMoney(value) {
        return new Intl.NumberFormat('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(this.numeric(value));
    },

    isComplete() {
        return this.$el.dataset.paperProjectDetailsComplete === 'true' && this.formComplete;
    },

    refreshExpenseBreakdownCompletion() {
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);

        this.formComplete = formControlsAreComplete(fields);
    },

    clearExpenseBreakdownFieldHighlight(field) {
        if (!(field instanceof HTMLElement)) return;

        if ('checkValidity' in field && field.checkValidity()) {
            field.removeAttribute('data-expense-breakdown-invalid');
            field.removeAttribute('aria-invalid');
        }
    },

    validateForm({ forExit = false } = {}) {
        this.validationMessage = '';
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);
        const invalidField = fields.find((field) => !field.disabled && !field.checkValidity());

        if (!invalidField) return true;

        invalidField.setAttribute('data-expense-breakdown-invalid', 'true');
        invalidField.setAttribute('aria-invalid', 'true');
        this.expandItemForField(invalidField);
        this.validationMessage = forExit
            ? 'Complete the highlighted required fields before exiting the editor.'
            : 'Complete the highlighted required fields.';
        this.$nextTick(() => {
            invalidField.reportValidity();
            invalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
            invalidField.focus();
        });

        return false;
    },

    formData() {
        const formData = this.expenseBreakdownFormData();
        formData.delete('_method');

        return formData;
    },

    expenseBreakdownFormData() {
        const formData = new FormData(this.$refs.form);
        const itemFieldNames = [...new Set([...formData.keys()]
            .filter((name) => name.startsWith('items[')))];

        itemFieldNames.forEach((name) => formData.delete(name));

        this.items.forEach((item, index) => {
            [
                'category',
                'account',
                'sub_account',
                'particulars',
                'details',
                'purpose',
                'unit',
                'quantity',
                'unit_cost',
            ].forEach((field) => {
                formData.append(`items[${index}][${field}]`, item[field]);
            });
        });

        return formData;
    },

    startExpenseBreakdownAutoSave() {
        const form = this.expenseBreakdownAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        this.lastSavedExpenseBreakdown = this.expenseBreakdownFingerprint();
        this.refreshExpenseBreakdownCompletion();
        form.addEventListener('input', () => this.triggerExpenseBreakdownAutoSave());
        form.addEventListener('change', () => this.triggerExpenseBreakdownAutoSave());
        form.addEventListener('input', (event) => this.clearExpenseBreakdownFieldHighlight(event.target));
        form.addEventListener('change', (event) => this.clearExpenseBreakdownFieldHighlight(event.target));
    },

    expenseBreakdownAutoSaveForm() {
        return this.$refs.form;
    },

    expenseBreakdownFingerprint() {
        return JSON.stringify([...this.expenseBreakdownFormData().entries()]
            .filter(([name]) => !['_token', '_method', 'document_version', 'draft_version', 'save_as_draft', 'change_note'].includes(name)));
    },

    expenseBreakdownAutoSaveStatus(message, state = 'idle') {
        const status = this.$el.querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    triggerExpenseBreakdownAutoSave() {
        this.autoSaveRevision += 1;
        this.markProposalPreviewStale();
        this.$nextTick(() => this.refreshExpenseBreakdownCompletion());
        this.scheduleExpenseBreakdownAutoSave();
    },

    scheduleExpenseBreakdownAutoSave() {
        if (this.autoSaveBlocked) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.expenseBreakdownAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (this.expenseBreakdownFingerprint() === this.lastSavedExpenseBreakdown) return;

        this.expenseBreakdownAutoSaveStatus('Saving changes soon…');
        this.autoSaveTimer = window.setTimeout(() => this.saveExpenseBreakdown(), 1200);
    },

    saveExpenseBreakdownNow() {
        window.clearTimeout(this.autoSaveTimer);

        return this.saveExpenseBreakdown();
    },

    expenseBreakdownShouldSaveAsDraft() {
        return this.$el.dataset.paperProjectDetailsComplete !== 'true'
            || !this.isComplete()
            || this.isOverBudget();
    },

    async saveExpenseBreakdown() {
        const form = this.expenseBreakdownAutoSaveForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked) return;

        const fingerprint = this.expenseBreakdownFingerprint();

        if (fingerprint === this.lastSavedExpenseBreakdown) return;

        const saveMode = form.querySelector('[data-paper-save-mode]');

        if (saveMode instanceof HTMLInputElement) {
            saveMode.value = this.expenseBreakdownShouldSaveAsDraft() ? '1' : '0';
        }

        const savedRevision = this.autoSaveRevision;
        this.autoSaveInFlight = true;
        this.expenseBreakdownAutoSaveStatus('Saving changes…', 'saving');

        try {
            const response = await fetch(config.updateUrl || form.action, {
                method: form.method,
                body: this.expenseBreakdownFormData(),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (response.status === 422) {
                this.validationMessage = autoSaveValidationMessage(payload, 'Please review the Estimated Expense Breakdown information.');

                if (autoSaveHasStaleVersionError(payload)) {
                    this.autoSaveBlocked = true;
                    this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                    this.expenseBreakdownAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                    return;
                }

                this.expenseBreakdownAutoSaveStatus('Correct the highlighted information before it can be saved.', 'error');

                return;
            }

            if (!response.ok) {
                throw new Error(payload.message || 'The Estimated Expense Breakdown could not be saved.');
            }

            const documentVersion = form.querySelector('[name="document_version"]');

            if (documentVersion instanceof HTMLInputElement) documentVersion.value = String(payload.document_version);

            this.lastSavedExpenseBreakdown = fingerprint;

            if (this.autoSaveRevision !== savedRevision) {
                this.scheduleExpenseBreakdownAutoSave();

                return;
            }

            this.lastSavedExpenseBreakdown = this.expenseBreakdownFingerprint();
            this.$el.dataset.paperDirty = 'false';
            this.validationMessage = '';
            this.expenseBreakdownAutoSaveStatus(
                payload.saved_as_draft ? 'Draft saved just now.' : 'Saved just now.',
                'saved',
            );
        } catch (error) {
            this.$el.dataset.paperDirty = 'true';

            if (error instanceof Error && error.message.includes('A teammate saved a newer version of this paper')) {
                this.autoSaveBlocked = true;
                this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                this.expenseBreakdownAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                return;
            }

            this.expenseBreakdownAutoSaveStatus('Could not save. Check your connection, then continue editing.', 'error');
        } finally {
            this.autoSaveInFlight = false;
        }
    },

    async generatePreview() {
        if (this.previewLoading) return;
        this.previewPaneOpen = true;
        const revision = this.previewRevision;
        this.validationMessage = '';
        this.previewError = '';
        this.downloadError = '';
        this.previewLoading = true;
        this.previewReady = false;

        try {
            const response = await fetch(config.previewUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.csrfToken },
                body: this.formData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                this.previewStale = true;
                if (revision !== this.previewRevision) return;

                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Estimated Expense Breakdown information.';
                this.previewError = this.validationMessage;

                return;
            }

            if (!response.ok) throw new Error('The preview could not be generated. Please try again.');
            const previewHtml = await response.text();
            this.previewStale = revision !== this.previewRevision;
            if (!this.previewStale) this.previewHtml = previewHtml;
        } catch (error) {
            this.previewStale = true;
            if (revision !== this.previewRevision) return;

            this.previewError = error instanceof Error ? error.message : 'The preview could not be generated.';
        } finally {
            this.previewLoading = false;
            this.previewReady = Boolean(this.previewHtml);
            if (this.previewStale && revision !== this.previewRevision) {
                this.scheduleProposalPaperPreview();
            }
        }
    },

    async downloadDocument() {
        if (!this.validateForm() || this.isOverBudget()) {
            if (this.isOverBudget()) this.validationMessage = this.budgetLimitMessage();

            return;
        }

        this.downloadError = '';
        this.downloadLoading = true;

        try {
            const generationConfig = isEmbeddedRevisionEditor() ? revisionGenerationConfig(config) : config;
            const response = await fetch(config.downloadUrl, {
                method: 'POST',
                headers: {
                    Accept: isEmbeddedRevisionEditor() ? 'application/json' : 'application/json, application/pdf',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: this.formData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Estimated Expense Breakdown information.';

                return;
            }

            if (!response.ok) throw new Error('The Excel file could not be generated. Please try again.');
            const disposition = response.headers.get('Content-Disposition') || '';
            const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
            const filename = filenameMatch?.[1] || 'estimated-expense-breakdown.xlsx';
            const blob = await response.blob();
            if (isEmbeddedRevisionEditor()) return await offerRevisionUpload(blob, filename, generationConfig);
            const downloadUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = downloadUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            await offerRevisionUpload(blob, filename, generationConfig);
            URL.revokeObjectURL(downloadUrl);
        } catch (error) {
            this.downloadError = error instanceof Error ? error.message : 'The Excel file could not be generated.';
        } finally {
            this.downloadLoading = false;
        }
    },
}));

Alpine.data('proposalDraftCurriculumVitae', (config = {}) => ({
    ...curriculumVitaePaperWorkspace(),
    nextId: 0,
    people: [],
    activeCvPersonId: null,
    activeCvSection: 'personal',
    cvMemberManagerOpen: false,
    workspacePeople: Array.isArray(config.workspacePeople) ? config.workspacePeople : [],
    workspacePersonQuery: '',
    workspacePickerOpen: false,
    validationMessage: '',
    previewHtml: '',
    previewError: '',
    previewLoading: false,
    previewReady: false,
    downloadError: '',
    downloadLoading: false,
    autoSaveTimer: null,
    autoSaveInFlight: false,
    autoSaveBlocked: false,
    autoSaveRevision: 0,
    lastSavedCurriculumVitae: '',

    init() {
        const initialPeople = Array.isArray(config.initialPeople) ? config.initialPeople : [];
        this.people = initialPeople.length > 0
            ? initialPeople.map((person) => this.newPerson(person))
            : [this.newPerson()];

        this.activeCvPersonId = this.people[0].id;
        this.$nextTick(() => {
            this.startCurriculumVitaeAutoSave();
            this.initializeProposalPaperPreview();
            this.initializeCurriculumVitaeMemberTarget();
            this.focusCurriculumVitaePreview();
        });
    },

    destroy() {
        window.clearTimeout(this.autoSaveTimer);
        this.destroyProposalPaperPreview();
    },

    get activeCvPersonIndex() {
        return this.people.findIndex((person) => person.id === this.activeCvPersonId);
    },

    curriculumVitaeSectionOptions() {
        return Object.entries(config.sections || {}).map(([key, section]) => ({ key, label: section.label, addLabel: section.add_label }));
    },

    toggleCurriculumVitaeMemberManager() {
        this.cvMemberManagerOpen = !this.cvMemberManagerOpen;
        if (this.cvMemberManagerOpen) {
            this.$nextTick(() => this.$el.querySelector('#workspace-cv-person-search')?.focus());
        }
    },

    initializeCurriculumVitaeMemberTarget() {
        const targetId = String(config.revisionTarget || this.$el.querySelector('[data-revision-context]')?.dataset.revisionTarget || '');
        if (!targetId || !/^[a-zA-Z0-9_-]+$/.test(targetId)) return;

        const target = document.getElementById(targetId)
            || [...this.$el.querySelectorAll('[data-revision-section]')]
                .find((element) => element.dataset.revisionSection.split(/\s+/).includes(targetId));
        if (!target || !this.$el.contains(target)) return;

        const member = target.closest('[data-cv-person-id]');
        if (!member) return;

        this.activeCvPersonId = Number(member.dataset.cvPersonId);
        const section = target.closest('details[data-cv-section]');
        this.activeCvSection = section?.dataset.cvSection || 'personal';
        section?.setAttribute('open', '');
    },

    focusCurriculumVitaeField(event) {
        const member = event.target.closest('[data-cv-person-id]');
        if (!member) return;

        this.activeCvPersonId = Number(member.dataset.cvPersonId);
        this.activeCvSection = event.target.closest('details[data-cv-section]')?.dataset.cvSection || 'personal';
        this.focusCurriculumVitaePreview();
    },

    focusCurriculumVitaeSection({ focus = true, scroll = true } = {}) {
        const member = this.$refs.form?.querySelector(`[data-cv-person-id="${this.activeCvPersonId}"]`);
        const target = [...(member?.querySelectorAll('details[data-cv-section]') || [])]
            .find((section) => section.dataset.cvSection === this.activeCvSection);
        if (!target) return;

        target.open = true;
        if (scroll) {
            const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
            target.scrollIntoView({ behavior, block: 'start' });
        }
        if (focus) {
            const field = target.querySelector('input:not(:disabled), textarea, select') || target.querySelector('summary');
            window.requestAnimationFrame(() => field?.focus({ preventScroll: true }));
        }
    },

    newPerson(values = {}) {
        this.nextId += 1;
        const person = {
            id: this.nextId,
            last_name: String(values.last_name ?? ''),
            first_name: String(values.first_name ?? ''),
            middle_name: String(values.middle_name ?? ''),
            agency: String(values.agency ?? ''),
            gender: String(values.gender ?? ''),
            birthday: String(values.birthday ?? ''),
            street: String(values.street ?? ''),
            barangay: String(values.barangay ?? ''),
            municipality: String(values.municipality ?? ''),
            province: String(values.province ?? ''),
            landline: this.normalizeContactNumber(values.landline),
            cellphone: String(values.cellphone ?? ''),
            email: String(values.email ?? ''),
        };

        Object.keys(config.sections || {}).forEach((sectionKey) => {
            const rows = Array.isArray(values[sectionKey]) ? values[sectionKey] : [];
            person[sectionKey] = rows.map((row) => this.newSectionRow(sectionKey, row));
            const defaultRows = Math.max(0, Number(config.sections?.[sectionKey]?.default_rows) || 0);

            while (person[sectionKey].length < defaultRows) {
                person[sectionKey].push(this.newSectionRow(sectionKey));
            }
        });

        return person;
    },

    newSectionRow(sectionKey, values = {}) {
        this.nextId += 1;
        const row = { id: this.nextId };

        (config.sections?.[sectionKey]?.fields || []).forEach((field) => {
            row[field.key] = values[field.key] ?? '';
        });

        if (sectionKey === 'academic_background') {
            const status = String(row.status ?? '').trim().toLowerCase().replace(/[\s_-]+/g, '');
            const academicStatuses = {
                graduated: 'Graduated',
                ongoing: 'Ongoing',
                dropped: 'Dropped',
                terminated: 'Terminated',
            };
            row.status = academicStatuses[status] ?? '';

            if (row.status === 'Ongoing') row.year_end = 'Present';
            if (row.status === 'Graduated' && row.year_end === 'Present') row.year_end = '';
        }

        return row;
    },

    normalizeContactNumber(value) {
        return String(value ?? '').replace(/\D/g, '').slice(0, 11);
    },

    updateAcademicStatus(row, status) {
        row.status = status;

        if (status === 'Ongoing') {
            row.year_end = 'Present';
        } else if (row.year_end === 'Present') {
            row.year_end = '';
        }

        this.$nextTick(() => this.triggerCurriculumVitaeAutoSave());
    },

    addPerson() {
        this.people.push(this.newPerson());
        this.$nextTick(() => {
            this.focusPerson(this.people.length - 1);
            this.triggerCurriculumVitaeAutoSave();
        });
    },

    availableWorkspacePeople() {
        return this.workspacePeople.filter((workspacePerson) => !this.workspacePersonHasCv(workspacePerson));
    },

    filteredWorkspacePeople() {
        return filterWorkspacePeople(this.availableWorkspacePeople(), this.workspacePersonQuery);
    },

    personDisplayName(name) {
        return formatPersonName(name);
    },

    personInitials(name) {
        return personInitials(name);
    },

    workspacePersonHasCv(workspacePerson) {
        const workspaceEmail = String(workspacePerson.email || '').trim().toLowerCase();
        const workspaceName = formatPersonName(workspacePerson.name).toLowerCase();

        return this.people.some((person) => {
            const cvEmail = String(person.email || '').trim().toLowerCase();
            const cvName = formatPersonName([
                person.first_name,
                person.middle_name,
                person.last_name,
            ].filter(Boolean).join(' ')).toLowerCase();

            return (workspaceEmail && cvEmail === workspaceEmail)
                || (workspaceName && cvName === workspaceName);
        });
    },

    addWorkspacePerson(personKey) {
        const workspacePerson = this.workspacePeople.find(
            (person) => String(person.key) === String(personKey),
        );

        if (!workspacePerson) return;

        if (this.workspacePersonHasCv(workspacePerson)) {
            this.validationMessage = `${workspacePerson.name} already has a CV in this proposal.`;
            return;
        }

        this.validationMessage = '';
        this.people.push(this.newPerson(workspacePerson.cv || {}));
        this.workspacePersonQuery = '';
        this.workspacePickerOpen = false;
        this.$nextTick(() => {
            this.focusPerson(this.people.length - 1);
            this.triggerCurriculumVitaeAutoSave();
        });
    },

    removePerson(index) {
        if (this.people.length === 1) return;

        const [removedPerson] = this.people.splice(index, 1);
        if (removedPerson.id === this.activeCvPersonId) {
            this.focusPerson(Math.min(index, this.people.length - 1));
        }
        this.$nextTick(() => {
            this.focusCurriculumVitaePreview();
            this.triggerCurriculumVitaeAutoSave();
        });
    },

    personLabel(person) {
        const name = [person.first_name, person.middle_name, person.last_name]
            .map((part) => String(part || '').trim())
            .filter(Boolean)
            .join(' ');

        return name || 'New project staff member';
    },

    isComplete() {
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);

        return fields.every((field) => field.disabled || field.checkValidity());
    },

    focusPerson(index, { focus = true } = {}) {
        const person = this.people[index];
        if (!person) return;

        this.activeCvPersonId = person.id;
        this.activeCvSection = 'personal';
        this.cvMemberManagerOpen = false;
        this.$nextTick(() => {
            this.focusCurriculumVitaeSection({ focus });
            this.focusCurriculumVitaePreview();
        });
    },

    addSectionRow(personIndex, sectionKey) {
        const person = this.people[personIndex];
        if (!person || !Array.isArray(person[sectionKey])) return;

        const row = this.newSectionRow(sectionKey);
        person[sectionKey].push(row);
        this.activeCvPersonId = person.id;
        this.activeCvSection = sectionKey;
        this.$nextTick(() => {
            this.focusCurriculumVitaeSection({ focus: false, scroll: false });
            focusNewFormEntry(this.$refs.form, `[data-cv-row-id="${row.id}"] input, [data-cv-row-id="${row.id}"] textarea, [data-cv-row-id="${row.id}"] select`);
            this.triggerCurriculumVitaeAutoSave();
        });
    },

    removeSectionRow(personIndex, sectionKey, rowIndex) {
        this.people[personIndex][sectionKey].splice(rowIndex, 1);
        this.$nextTick(() => this.triggerCurriculumVitaeAutoSave());
    },

    clearCurriculumVitaeFieldHighlight(field) {
        if (!(field instanceof HTMLElement)) return;

        if ('checkValidity' in field && field.checkValidity()) {
            field.removeAttribute('data-curriculum-vitae-invalid');
            field.removeAttribute('aria-invalid');
        }
    },

    validateForm({ forExit = false } = {}) {
        this.validationMessage = '';
        const fields = Array.from(this.$refs.form?.querySelectorAll('input, textarea, select') || []);
        const invalidField = fields.find((field) => !field.disabled && !field.checkValidity());

        if (!invalidField) return true;

        const member = invalidField.closest('[data-cv-person-id]');
        if (member) this.activeCvPersonId = Number(member.dataset.cvPersonId);
        const section = invalidField.closest('details[data-cv-section]');
        this.activeCvSection = section?.dataset.cvSection || 'personal';
        section?.setAttribute('open', '');
        invalidField.setAttribute('data-curriculum-vitae-invalid', 'true');
        invalidField.setAttribute('aria-invalid', 'true');
        this.validationMessage = forExit
            ? 'Complete the highlighted required fields before exiting the editor.'
            : 'Complete the highlighted required fields.';
        this.$nextTick(() => {
            window.requestAnimationFrame(() => {
                const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
                invalidField.scrollIntoView({ behavior, block: 'center' });
                invalidField.focus({ preventScroll: true });
                invalidField.reportValidity();
            });
        });

        return false;
    },

    formData() {
        const formData = new FormData(this.$refs.form);
        formData.delete('_method');

        return formData;
    },

    startCurriculumVitaeAutoSave() {
        const form = this.curriculumVitaeAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        this.lastSavedCurriculumVitae = this.curriculumVitaeFingerprint(form);
        form.addEventListener('input', () => this.triggerCurriculumVitaeAutoSave());
        form.addEventListener('change', () => this.triggerCurriculumVitaeAutoSave());
        form.addEventListener('input', (event) => this.clearCurriculumVitaeFieldHighlight(event.target));
        form.addEventListener('change', (event) => this.clearCurriculumVitaeFieldHighlight(event.target));
    },

    curriculumVitaeAutoSaveForm() {
        return this.$refs.form;
    },

    curriculumVitaeFingerprint(form) {
        return JSON.stringify([...new FormData(form).entries()]
            .filter(([name]) => !['_token', '_method', 'document_version', 'draft_version', 'save_as_draft', 'change_note'].includes(name)));
    },

    curriculumVitaeAutoSaveStatus(message, state = 'idle') {
        const status = this.$el.querySelector('[data-proposal-autosave-status]');
        const messageElement = status?.querySelector('[data-proposal-autosave-message]');
        const indicator = status?.querySelector('[data-proposal-autosave-indicator]');

        if (messageElement instanceof HTMLElement) messageElement.textContent = message;

        if (indicator instanceof HTMLElement) {
            indicator.classList.remove('bg-gray-400', 'bg-amber-500', 'bg-green-600', 'bg-red-600');
            indicator.classList.add({
                saving: 'bg-amber-500',
                saved: 'bg-green-600',
                error: 'bg-red-600',
            }[state] ?? 'bg-gray-400');
        }
    },

    triggerCurriculumVitaeAutoSave() {
        this.autoSaveRevision += 1;
        this.markProposalPreviewStale();
        this.scheduleCurriculumVitaeAutoSave();
    },

    scheduleCurriculumVitaeAutoSave() {
        if (this.autoSaveBlocked) return;

        window.clearTimeout(this.autoSaveTimer);

        const form = this.curriculumVitaeAutoSaveForm();

        if (!(form instanceof HTMLFormElement)) return;

        if (this.curriculumVitaeFingerprint(form) === this.lastSavedCurriculumVitae) return;

        this.curriculumVitaeAutoSaveStatus('Saving changes soon...');
        this.autoSaveTimer = window.setTimeout(() => this.saveCurriculumVitae(), 1200);
    },

    saveCurriculumVitaeNow() {
        window.clearTimeout(this.autoSaveTimer);

        return this.saveCurriculumVitae();
    },

    curriculumVitaeShouldSaveAsDraft() {
        return !this.isComplete();
    },

    async saveCurriculumVitae() {
        const form = this.curriculumVitaeAutoSaveForm();

        if (!(form instanceof HTMLFormElement) || this.autoSaveInFlight || this.autoSaveBlocked) return;

        const fingerprint = this.curriculumVitaeFingerprint(form);

        if (fingerprint === this.lastSavedCurriculumVitae) return;

        const saveMode = form.querySelector('[data-paper-save-mode]');

        if (saveMode instanceof HTMLInputElement) {
            saveMode.value = this.curriculumVitaeShouldSaveAsDraft() ? '1' : '0';
        }

        const savedRevision = this.autoSaveRevision;
        this.autoSaveInFlight = true;
        this.curriculumVitaeAutoSaveStatus('Saving changes...', 'saving');

        try {
            const response = await fetch(config.updateUrl || form.action, {
                method: form.method,
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (response.status === 422) {
                this.validationMessage = autoSaveValidationMessage(payload, 'Please review the Curriculum Vitae information.');

                if (autoSaveHasStaleVersionError(payload)) {
                    this.autoSaveBlocked = true;
                    this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                    this.curriculumVitaeAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                    return;
                }

                this.curriculumVitaeAutoSaveStatus('Correct the highlighted information before it can be saved.', 'error');

                return;
            }

            if (!response.ok) {
                throw new Error(payload.message || 'The Curriculum Vitae could not be saved.');
            }

            const documentVersion = form.querySelector('[name="document_version"]');

            if (documentVersion instanceof HTMLInputElement) documentVersion.value = String(payload.document_version);

            this.lastSavedCurriculumVitae = fingerprint;

            if (this.autoSaveRevision !== savedRevision) {
                this.scheduleCurriculumVitaeAutoSave();

                return;
            }

            this.lastSavedCurriculumVitae = this.curriculumVitaeFingerprint(form);
            this.$el.dataset.paperDirty = 'false';
            this.validationMessage = '';
            this.curriculumVitaeAutoSaveStatus(
                payload.saved_as_draft ? 'Draft saved just now.' : 'Saved just now.',
                'saved',
            );
        } catch (error) {
            this.$el.dataset.paperDirty = 'true';

            if (error instanceof Error && error.message.includes('A teammate saved a newer version of this paper')) {
                this.autoSaveBlocked = true;
                this.$el.querySelector('[data-proposal-stale-warning]')?.removeAttribute('hidden');
                this.curriculumVitaeAutoSaveStatus('A newer saved version is available. Load the latest version before saving.', 'error');

                return;
            }

            this.curriculumVitaeAutoSaveStatus('Could not save. Check your connection, then continue editing.', 'error');
        } finally {
            this.autoSaveInFlight = false;
        }
    },

    async generatePreview() {
        if (this.previewLoading) return;

        this.previewPaneOpen = true;
        const revision = this.previewRevision;
        this.validationMessage = '';
        this.previewError = '';
        this.downloadError = '';
        this.previewLoading = true;
        this.previewReady = false;

        try {
            const response = await fetch(config.previewUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.csrfToken },
                body: this.formData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                this.previewStale = true;
                if (revision !== this.previewRevision) return;

                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Curriculum Vitae information.';
                this.previewError = this.validationMessage;

                return;
            }

            if (!response.ok) throw new Error('The CV preview could not be generated. Please try again.');

            const previewHtml = await response.text();
            this.previewStale = revision !== this.previewRevision;
            if (!this.previewStale) this.previewHtml = previewHtml;
        } catch (error) {
            this.previewStale = true;
            if (revision !== this.previewRevision) return;

            this.previewError = error instanceof Error ? error.message : 'The CV preview could not be generated.';
        } finally {
            this.previewLoading = false;
            this.previewReady = Boolean(this.previewHtml);

            if (this.previewStale && revision !== this.previewRevision) {
                this.scheduleProposalPaperPreview();
            }
        }
    },

    async downloadDocument() {
        if (!this.validateForm()) return;

        this.downloadError = '';
        this.downloadLoading = true;

        try {
            const generationConfig = isEmbeddedRevisionEditor() ? revisionGenerationConfig(config) : config;
            const response = await fetch(config.downloadUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Revision-PDF': isEmbeddedRevisionEditor() ? '1' : '0',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: this.formData(),
            });

            if (response.status === 422) {
                const payload = await response.json();
                this.validationMessage = Object.values(payload.errors || {}).flat().join(' ')
                    || 'Please review the Curriculum Vitae information.';

                return;
            }

            if (!response.ok) throw new Error('The Word file could not be generated. Please try again.');
            const disposition = response.headers.get('Content-Disposition') || '';
            const filenameMatch = disposition.match(/filename="?([^";]+)"?/i);
            const filename = filenameMatch?.[1] || (isEmbeddedRevisionEditor()
                ? 'attachment-c-curriculum-vitae.pdf'
                : 'attachment-c-curriculum-vitae.docx');
            const blob = await response.blob();
            if (isEmbeddedRevisionEditor()) return await offerRevisionUpload(blob, filename, generationConfig);
            const downloadUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = downloadUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            await offerRevisionUpload(blob, filename, generationConfig);
            URL.revokeObjectURL(downloadUrl);
        } catch (error) {
            this.downloadError = error instanceof Error ? error.message : 'The Word file could not be generated.';
        } finally {
            this.downloadLoading = false;
        }
    },
}));

registerLazyAlpineComponent(Alpine, 'proposalDraftDetailedProposal', () => import('./detailed-proposal-editor').then(({ default: register }) => register(Alpine, {
    assistantLiteratureHandoff,
    assistantProposalChangeHandoff,
    finishPaperEditorAutoSave,
    initializeSemanticEditors,
    offerRevisionUpload,
    resolveAssistantProposalChange,
    revisionGenerationConfig,
    sanitizedSemanticHtml,
})));

async function initializeResearchCallImageExtractors() {
    if (!document.querySelector('[data-research-call-form]')) return;
    let imageTools;
    try {
        imageTools = await import('./research-call-image-extractor');
    } catch {
        for (const status of document.querySelectorAll('[data-research-call-form]:not([data-research-call-image-ready="true"]) [data-research-call-image-status]')) {
            status.textContent = 'Image reading is temporarily unavailable. You can enter the call details manually.';
            status.classList.remove('hidden');
        }
        return;
    }
    imageTools.default();
}

function showRevisionToolsNotice(form, message) {
    const error = form.querySelector('[data-revision-submit-error]');
    const label = form.querySelector('[data-revision-submit-error-message]');
    if (error) error.hidden = false;
    if (label) label.textContent = message;
}

async function initializeRevisionWorkspace(confirmSubmission) {
    const selector = '[data-revision-workspace], [data-revision-editor-context]';
    if (!document.querySelector(selector)) return;
    for (const root of document.querySelectorAll(selector)) {
        if (root.dataset.revisionToolsState !== 'ready') root.dataset.revisionToolsState = 'loading';
    }
    if (document.querySelector('[data-revision-editor-context]') && document.querySelector('[data-paper-editor][x-ignore]')) return;
    let revisionTools;
    try {
        revisionTools = await import('./revision-workspace');
    } catch {
        for (const root of document.querySelectorAll(selector)) {
            root.dataset.revisionToolsState = 'failed';
            showRevisionToolsNotice(root, 'Revision tools could not load. Reload this page before submitting.');
        }
        window.frameElement?.dispatchEvent(new Event('revision-editor-error'));
        return;
    }
    revisionTools.default(confirmSubmission);
    for (const root of document.querySelectorAll(selector)) {
        root.dataset.revisionToolsState = 'ready';
    }
}

document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-revision-workspace]') || form.dataset.revisionToolsState === 'ready') return;
    event.preventDefault();
    event.stopImmediatePropagation();
    showRevisionToolsNotice(form, form.dataset.revisionToolsState === 'failed'
        ? 'Revision tools could not load. Reload this page before submitting.'
        : 'Revision tools are still loading. Wait a moment, then submit again.');
}, true);

registerPdfAnnotationWorkspace(Alpine);
window.addEventListener('online', () => {
    for (const root of document.querySelectorAll('[data-paper-editor], [data-monitoring-paper-workspace]')) {
        const configuration = activeProposalPaperAutoSave(root.dataset) || activeBackgroundAutoSave(root.dataset);
        if (!configuration || root.dataset.paperDirty !== 'true' || root.hasAttribute('x-ignore')) continue;
        const state = Alpine.$data(root);
        if (!state.autoSaveBlocked && !state.autoSaveInFlight) void state[configuration.saveMethod]?.();
    }
});

for (const storageName of ['localStorage', 'sessionStorage']) {
    try {
        const storage = window[storageName];
        Object.keys(storage).filter(key => key.startsWith('athena-proposal-recovery:') || key === 'athena-proposal-recovery-account')
            .forEach(key => storage.removeItem(key));
    } catch { /* Editing remains available when browser storage is disabled. */ }
}

document.addEventListener('athena:lazy-component-ready', () => {
    initializeRevisionWorkspace(showProposalConfirmation);
});
document.addEventListener('athena:workspace-switched', () => Alpine.store('researchAssistant').syncWorkspaceContext());
initializeWorkspaceSwitching((url) => Livewire.navigate(url));
const initializeManilaClock = createManilaClock();
document.addEventListener('livewire:navigated', initializeManilaClock);
Livewire.start();
initializeFileUploads();
// Embedded editors must advertise loading before their iframe load event.
initializeRevisionWorkspace(showProposalConfirmation);
// Livewire also fires this event on the initial page load.
document.addEventListener('livewire:navigated', initializeAnnouncementImageUploads);
document.addEventListener('livewire:navigated', initializeResearchCallCarousels);
document.addEventListener('livewire:navigated', initializeResearchCallImageExtractors);
document.addEventListener('livewire:navigated', initializeResearchCallPosterPreviews);
document.addEventListener('livewire:navigated', initializeRevisionTargetFocus);
document.addEventListener('livewire:navigated', initializeProposalSubmissionReadiness);
document.addEventListener('livewire:navigated', initializeProposalPdfPreparation);
document.addEventListener('livewire:navigated', initializeResearchManualChecks);
document.addEventListener('livewire:navigated', synchronizePdfReadingAccount);
document.addEventListener('livewire:navigated', initializeTopicLiveStatus);
document.addEventListener('livewire:navigated', () => initializeRevisionWorkspace(showProposalConfirmation));
document.addEventListener('livewire:navigated', initializeSemanticEditors);
document.addEventListener('alpine:initialized', initializeSemanticEditors);
document.addEventListener('alpine:initialized', initializeRevisionTargetFocus);
