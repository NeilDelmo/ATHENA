@props(['projects', 'preferences'])

<section
    x-data="projectWorkspace(@js(['projects' => $projects, 'workspace' => $preferences, 'saveUrl' => route('research_head.projects.workspace.update'), 'documentsUrlTemplate' => route('research_head.projects.workspace.documents', '__PROJECT__'), 'displayStorageKey' => 'athena-report-library:'.auth()->id()]))"
    @keydown.escape.window="endDrag(); closePreview()"
    @keydown.capture="handleWorkspaceKeydown($event)"
    x-cloak
    @dragover.capture="projectFileDragOver($event)" @dragleave.capture="if (!$el.contains($event.relatedTarget)) projectFileDragActive = false" @drop.capture="projectFileDrop($event)"
    data-project-workspace data-project-file-library
    data-workspace-sizing
    data-size="medium" :data-size="size"
    aria-labelledby="workspace-heading"
    class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900"
>
    <svg class="hidden" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <symbol id="workspace-folder-art" viewBox="0 0 80 64">
                <path d="M5 13a5 5 0 0 1 5-5h20l7 7h33a5 5 0 0 1 5 5v32a5 5 0 0 1-5 5H10a5 5 0 0 1-5-5Z" fill="#D99417" />
                <path d="M9 23h62v28H9Z" fill="#FFF4C7" />
                <path d="M4 25a4 4 0 0 1 4-4h64a4 4 0 0 1 4 4l-4 29a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4Z" fill="#F5C451" stroke="#D99417" stroke-width="1.5" />
                <path d="M9 27h61" stroke="#FFE8A0" stroke-width="2" />
            </symbol>
            <symbol id="workspace-file-art" viewBox="0 0 56 64">
                <path d="M8 2h27l13 13v45a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Z" fill="#FFF" stroke="#94A3B8" stroke-width="1.5" />
                <path d="M35 2v13h13M15 24h25M15 30h25M15 36h18" fill="none" stroke="#CBD5E1" stroke-width="2" />
            </symbol>
        </defs>
    </svg>

    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700">
        <div>
            <h2 id="workspace-heading" class="text-xl font-bold text-slate-950 dark:text-white">Project library</h2>
            <p class="mt-1 text-base text-slate-500 dark:text-slate-400">Browse year folders, open a project, then explore its documents.</p>
        </div>
        <span class="text-base text-slate-500 dark:text-slate-400" role="status" x-text="saving ? 'Saving…' : 'Your personal workspace'"></span>
    </header>

    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-700" role="toolbar" aria-label="File actions">
        <x-project-file-new-menu upload-when="activeProject">
            <button x-show="!activeProject" type="button" class="project-new-action" :disabled="saving || stale" @click="openCreate(); $dispatch('open-modal', 'project-workspace-dialog')">
                <x-report-library-icon name="new" class="!size-5" />
                New folder
            </button>
        </x-project-file-new-menu>
        <button x-show="canOpenSelection" type="button" class="workspace-secondary" :disabled="!canOpenSelection" @click="openSelection(); if (previewDocument) $dispatch('open-modal', 'project-workspace-preview')">Open</button>
        <button x-show="canCopySelection" type="button" class="workspace-secondary" :disabled="saving || stale" @click="copySelection()" title="Copy shortcut (Ctrl/⌘+C)">Copy</button>
        <button x-show="canCutSelection" type="button" class="workspace-secondary" :disabled="saving || stale" @click="copySelection('cut')" title="Cut (Ctrl/⌘+X)">Cut</button>
        <button x-show="clipboard" type="button" class="workspace-secondary" :disabled="!canPaste" @click="pasteSelection()" title="Paste into this personal folder (Ctrl/⌘+V)">Paste</button>
        <button x-show="canMoveSelection" type="button" class="workspace-secondary" :disabled="saving || stale || !canMoveSelection" @click="openMove(); $dispatch('open-modal', 'project-workspace-dialog')">Move to…</button>
        <button x-show="selectedFolder" type="button" class="workspace-secondary" :disabled="saving || stale || !selectedFolder" @click="openRename(selectedFolder); $dispatch('open-modal', 'project-workspace-dialog')">Rename</button>
        <button x-show="selectedFolder" type="button" class="workspace-secondary" :disabled="saving || stale || !selectedFolder" @click="openDelete(selectedFolder); $dispatch('open-modal', 'project-workspace-dialog')">Remove folder</button>
        <button x-show="selectedShortcut" type="button" class="workspace-secondary" :disabled="saving || stale" @click="removeSelectedShortcut()">Remove shortcut</button>
        <button x-show="undoWorkspace" type="button" class="workspace-icon" :disabled="!canUndo" @click="undo()" aria-label="Undo" title="Undo last change">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m8 5-5 5 5 5M3 10h10a7 7 0 0 1 7 7" /></svg>
        </button>
        <button x-show="hasItemDetails" type="button" data-item-details-toggle class="workspace-secondary" aria-label="Item details" :aria-expanded="itemDetailsOpen" @click="openItemDetails($el)">Details</button>
        <x-report-library-view-controls class="ml-auto" />
    </div>

    <x-project-upload-status />

    <div class="flex min-w-0 flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
        <div class="flex shrink-0 gap-1">
            <button type="button" class="workspace-icon" :disabled="!canGoBack" @click="back()" aria-label="Back" title="Back"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m12 5-7 7 7 7M5 12h15" /></svg></button>
            <button type="button" class="workspace-icon" :disabled="!canGoUp" @click="up()" aria-label="Up" title="Up one folder"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m5 12 7-7 7 7M12 5v15" /></svg></button>
        </div>
        <nav aria-label="Folder path" class="flex min-h-11 min-w-0 flex-[1_1_16rem] flex-wrap items-center gap-x-2 gap-y-1 rounded-lg border border-slate-200 px-3 py-1.5 text-base dark:border-slate-700">
            <button type="button" @click="openLocation('all')" :aria-current="location === 'all' ? 'location' : null" class="workspace-path-link shrink-0">Project library</button>
            <template x-for="crumb in breadcrumbs" :key="crumb.id">
                <span class="flex min-w-0 max-w-full items-baseline gap-2">
                    <span class="shrink-0 text-slate-400" aria-hidden="true">›</span>
                    <template x-if="crumb.id !== location || documentFolderId">
                        <button type="button" @click="openLocation(crumb.id)" class="workspace-path-link" x-text="crumb.name"></button>
                    </template>
                    <template x-if="crumb.id === location && !documentFolderId">
                        <span aria-current="location" class="min-w-0 break-words font-semibold text-slate-950 dark:text-white" x-text="crumb.name"></span>
                    </template>
                </span>
            </template>
            <template x-for="folder in documentFolderPath" :key="folder.id">
                <span class="flex min-w-0 items-baseline gap-2">
                    <span class="text-slate-400" aria-hidden="true">›</span>
                    <button type="button" class="workspace-path-link" :aria-current="folder.id === documentFolderId ? 'location' : null" @click="openDocumentFolder(folder.id)" x-text="folder.name"></button>
                </span>
            </template>
        </nav>
        <label class="relative w-full shrink-0 sm:w-60">
            <svg class="pointer-events-none absolute left-3 top-3 h-5 w-5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 5 5" /></svg>
            <input type="search" x-model="query" @input="page = 1" aria-label="Search this location" :placeholder="activeProject ? 'Search project documents' : 'Folder, project or leader'" class="workspace-input w-full pl-10">
        </label>
    </div>

    <div class="grid min-w-0 lg:grid-cols-[200px_minmax(0,1fr)]">
        <nav aria-label="Project folders" class="hidden max-h-[640px] overflow-y-auto border-r border-slate-200 bg-slate-50/60 p-3 dark:border-slate-700 dark:bg-slate-950/30 lg:block">
            <button type="button" class="workspace-nav" :class="{'workspace-drop-target': dropTarget === 'root'}" :aria-current="location === 'all' ? 'location' : null" @click="openLocation('all')" @dragover.stop="dragOver($event, null)" @dragleave.stop="dragLeave($event, null)" @drop.stop="drop($event, null)">
                <svg class="h-5 w-6 shrink-0" aria-hidden="true"><use href="#workspace-folder-art" /></svg><span class="truncate">Project library</span>
            </button>
            <button type="button" class="workspace-nav" :aria-current="location === 'unfiled' ? 'location' : null" @click="openLocation('unfiled')" @dragover.stop="dragOver($event, null)" @drop.stop="drop($event, null)"><span class="flex-1">Unfiled projects</span><span class="workspace-count" x-text="unfiledCount"></span></button>
            <details class="mt-4" open>
                <summary class="disclosure-summary secondary-action w-full justify-start text-left">Years</summary>
                <template x-for="item in years" :key="item.year">
                    <button type="button" class="workspace-nav" :aria-current="location === 'year:' + item.year ? 'location' : null" @click="openLocation('year:' + item.year)"><svg class="h-5 w-6 shrink-0" aria-hidden="true"><use href="#workspace-folder-art" /></svg><span x-text="item.year"></span><span class="workspace-count" x-text="item.count"></span></button>
                </template>
            </details>
            <details class="mt-4" open>
                <summary class="disclosure-summary secondary-action w-full justify-start text-left">My folders</summary>
                <p x-show="!folders.length" class="px-3 py-2 text-base leading-6 text-slate-500 dark:text-slate-400">Use New folder to start organizing.</p>
                <template x-for="folder in folderTree" :key="folder.id">
                    <button type="button" class="workspace-nav" :class="{'workspace-drop-target': dropTarget === folder.id}" :style="{paddingLeft: (12 + Math.min(folder.depth, 5) * 12) + 'px'}" :aria-current="location === folder.id ? 'location' : null" :aria-label="'Open folder ' + folder.name" :title="folderPath(folder.id).map(item => item.name).join(' / ')" @click="openLocation(folder.id)" @dragover.stop="dragOver($event, folder.id)" @dragleave.stop="dragLeave($event, folder.id)" @drop.stop="drop($event, folder.id)"><svg class="h-5 w-6 shrink-0" aria-hidden="true"><use href="#workspace-folder-art" /></svg><span class="truncate" x-text="folder.name"></span><span class="workspace-count" x-text="folderCount(folder.id)"></span></button>
                </template>
            </details>
        </nav>

        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 dark:border-slate-800">
                <label class="flex w-full min-w-0 flex-none items-center gap-2 lg:hidden"><span class="shrink-0 text-base text-slate-500">Go to</span><select :value="location" x-effect="const selectedLocation = location; $nextTick(() => { $el.value = selectedLocation })" @change="openLocation($event.target.value)" aria-label="Go to folder" class="workspace-input min-w-0 flex-1"><option value="all">Project library</option><option value="unfiled">Unfiled projects</option><template x-for="item in years" :key="item.year"><option :value="'year:' + item.year" x-text="item.year"></option></template><template x-for="folder in folderTree" :key="folder.id"><option :value="folder.id" x-text="'— '.repeat(folder.depth) + folder.name"></option></template><template x-if="activeProject"><option :value="location" x-text="activeProject.title"></option></template></select></label>
                <span class="hidden min-w-0 flex-1 truncate text-base font-semibold text-slate-800 dark:text-slate-100 lg:block" :title="locationLabel" x-text="locationLabel"></span>
                <label x-show="location === 'all'" class="flex items-center gap-2 text-base text-slate-500 dark:text-slate-400">Browse<select :value="grouping" @change="setPreference('grouping', $event.target.value)" :disabled="saving || stale" aria-label="Browse projects" class="workspace-input max-w-[180px]"><option value="year">Year folders</option><option value="none">All projects</option></select></label>
                <label x-show="!activeProject" class="flex items-center gap-2 text-base text-slate-500 dark:text-slate-400">Sort<select :value="sort" @change="setPreference('sort', $event.target.value)" :disabled="saving || stale" aria-label="Sort items" class="workspace-input max-w-[180px]"><option value="attention">Needs attention</option><option value="title">Name</option><option value="newest">Newest first</option><option value="oldest">Oldest first</option></select></label>
                <label x-show="activeProject || currentFolder" class="flex items-center gap-2 text-base text-slate-500 dark:text-slate-400">Documents<select x-model="documentSort" aria-label="Sort documents" class="workspace-input max-w-[180px]"><option value="name">Name</option><option value="newest">Newest first</option><option value="oldest">Oldest first</option><option value="size">Largest first</option></select></label>
            </div>

            <div x-show="error || notice" class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 text-base dark:border-slate-800" :class="error ? 'text-red-700 dark:text-red-300' : 'text-slate-600 dark:text-slate-300'" role="status"><span class="min-w-0 flex-1" x-text="error || notice"></span><button x-show="stale" type="button" class="workspace-secondary" @click="window.location.reload()">Reload workspace</button></div>
            <div x-show="clipboard" class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50 px-5 py-2 text-base text-slate-600 dark:border-slate-800 dark:bg-slate-950/30 dark:text-slate-300" role="status"><span x-text="clipboard?.mode === 'cut' ? 'Cut pending. Open a destination folder and choose Paste.' : 'Copied. Open a personal folder and paste a shortcut.'"></span><button type="button" class="workspace-secondary" @click="cancelClipboard()">Cancel clipboard</button></div>

            <template x-if="activeProject">
                <x-project-library-details project="activeProject" data-project-summary class="mx-4 mt-4 sm:mx-5" />
            </template>

            <div class="project-library-browser">
                <div data-workspace-items data-library-view-surface data-project-file-surface tabindex="0" aria-label="Project folders and files" @wheel="resizeWithWheel($event)" @contextmenu="openViewMenu($event)" class="relative min-h-[400px] max-h-[640px] overflow-y-auto px-4 py-5 sm:px-5" :class="{'workspace-drop-target': projectFileDragActive || (!activeProject && dropTarget === (currentFolder ? currentFolder.id : 'root'))}" @click="if (!$event.target.closest('[data-workspace-item]')) clearSelection()" @dragover.stop="if (!activeProject && !location.startsWith('year:') && !$event.target.closest('[data-workspace-item]')) dragOver($event, currentFolder?.id || null)" @dragleave="dragLeave($event, currentFolder?.id || null)" @drop.stop="if (!activeProject && !location.startsWith('year:') && !$event.target.closest('[data-workspace-item]')) drop($event, currentFolder?.id || null)">
                    <template x-if="!activeProject">
                        <div>
                            <div :class="view === 'grid' ? 'workspace-items-grid' : 'workspace-items-list'">
                                <template x-if="location === 'all' && grouping === 'year' && !query && statusFilter === 'all'">
                                    <div class="contents">
                                        <template x-for="item in years" :key="item.year">
                                            <div role="button" tabindex="0" class="workspace-item" data-workspace-item data-workspace-year data-item-type="year" :data-item-id="item.year" :class="{'workspace-selected': selectedYear === item.year}" :aria-pressed="selectedYear === item.year" :aria-description="item.has_new_activity ? 'New activity' : item.needs_attention ? 'Review needed' : null" :aria-label="'Select year ' + item.year" @click.stop="selectYear(item.year, $event)" @dblclick.stop="openLocation('year:' + item.year)" @keydown="handleItemKeydown($event, 'year', item.year)">
                                                <span class="workspace-project-cover" aria-hidden="true"><svg class="workspace-item-graphic"><use href="#workspace-folder-art" /></svg><span x-cloak x-show="item.needs_attention" class="workspace-activity-badge" data-workspace-activity-badge title="New activity or review needed"></span></span><span class="workspace-item-name" x-text="item.year"></span><span class="workspace-item-meta"><span x-text="item.count + (item.count === 1 ? ' project' : ' projects')"></span> <span x-cloak x-show="item.has_new_activity" class="workspace-new-label" data-workspace-new-label title="Unread project activity">New</span></span><span x-show="item.needs_attention" class="sr-only">New activity or review needed</span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-for="folder in childFolders" :key="folder.id">
                                    <div role="button" tabindex="0" class="workspace-item" data-workspace-item data-workspace-folder data-item-type="folder" :data-item-id="folder.id" :class="{'workspace-selected': selectedFolderId === folder.id, 'workspace-drop-target': dropTarget === folder.id, 'opacity-50': isCutItem('folder', folder.id)}" :aria-pressed="selectedFolderId === folder.id" :aria-description="folderHasNewActivity(folder.id) ? 'New activity' : folderNeedsAttention(folder.id) ? 'Review needed' : null" :aria-label="'Select folder ' + folder.name" :draggable="!saving && !stale" @click.stop="selectFolder(folder.id, $event)" @dblclick.stop="openLocation(folder.id)" @keydown="handleItemKeydown($event, 'folder', folder.id)" @dragstart.stop="startFolderDrag($event, folder.id)" @dragend.stop="endDrag()" @dragover.stop="dragOver($event, folder.id)" @dragleave.stop="dragLeave($event, folder.id)" @drop.stop="drop($event, folder.id)">
                                        <span class="workspace-project-cover" aria-hidden="true"><svg class="workspace-item-graphic"><use href="#workspace-folder-art" /></svg><span x-cloak x-show="folderNeedsAttention(folder.id)" class="workspace-activity-badge" data-workspace-activity-badge title="New activity or review needed"></span></span><span class="workspace-item-name" :title="folder.name" x-text="folder.name"></span><span class="workspace-item-meta"><span x-text="folderCount(folder.id) + ' projects'"></span> <span x-cloak x-show="folderHasNewActivity(folder.id)" class="workspace-new-label" data-workspace-new-label title="Unread project activity">New</span></span><span x-show="folderNeedsAttention(folder.id)" class="sr-only">New activity or review needed</span>
                                    </div>
                                </template>
                                <template x-if="location !== 'all' || grouping !== 'year' || query || statusFilter !== 'all'">
                                    <div class="contents">
                                        <template x-for="project in pagedProjects" :key="project.id">
                                            <div x-data="{posterFailed: false}" role="button" tabindex="0" class="workspace-item" data-workspace-item data-workspace-project data-item-type="project" :data-item-id="project.id" :class="{'workspace-selected': selectedIds.includes(project.id), 'opacity-50': isCutItem('project', project.id)}" :aria-pressed="selectedIds.includes(project.id)" :aria-description="project.has_new_activity ? 'New activity' : hasAttention(project) ? 'Review needed' : null" :aria-label="'Select project ' + project.title" :title="project.title" :draggable="!saving && !stale" @click.stop="selectProject(project.id, $event)" @dblclick.stop="activateProject(project.id, $event)" @keydown="handleItemKeydown($event, 'project', project.id)" @dragstart.stop="startProjectDrag($event, project.id)" @dragend.stop="endDrag()" @dragover.stop @drop.stop.prevent="endDrag()">
                                                <span class="workspace-project-cover" aria-hidden="true" data-workspace-project-cover><svg class="workspace-item-graphic"><use href="#workspace-folder-art" /></svg><template x-if="project.poster_url && !posterFailed"><img :src="project.poster_url" alt="" loading="lazy" draggable="false" x-on:error="posterFailed = true"></template><span x-cloak x-show="hasAttention(project)" class="workspace-activity-badge" data-workspace-activity-badge title="New activity or review needed"></span></span><span class="workspace-item-name" x-text="project.title"></span><span class="workspace-item-meta"><span x-text="project.status_label"></span> <span x-cloak x-show="project.has_new_activity" class="workspace-new-label" data-workspace-new-label title="Unread project activity">New</span></span><span x-show="hasAttention(project)" class="sr-only">New activity or review needed</span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-for="shortcut in folderShortcuts" :key="shortcut.id">
                                    <div role="button" tabindex="0" class="workspace-item" data-workspace-item data-workspace-shortcut data-item-type="shortcut" :data-item-id="shortcut.id" :class="{'workspace-selected': selectedShortcutId === shortcut.id, 'opacity-50': isCutItem('shortcut', shortcut.id)}" :aria-pressed="selectedShortcutId === shortcut.id" :aria-description="hasAttention(shortcut) ? 'New activity or review needed' : null" :aria-label="'Select shortcut ' + shortcut.filename" :title="shortcut.filename" @click.stop="selectShortcut(shortcut.id)" @dblclick.stop="openShortcut(shortcut.id); $dispatch('open-modal', 'project-workspace-preview')" @keydown="handleItemKeydown($event, 'shortcut', shortcut.id); if ($event.key === 'Enter' && previewDocument) $dispatch('open-modal', 'project-workspace-preview')">
                                        <span class="workspace-file-graphic" aria-hidden="true"><svg><use href="#workspace-file-art" /></svg><span class="workspace-file-type">↗</span><span x-cloak x-show="hasAttention(shortcut)" class="workspace-activity-badge" data-workspace-activity-badge title="New activity or review needed"></span></span><span x-show="hasAttention(shortcut)" class="sr-only">New activity or review needed</span>
                                        <span class="workspace-item-name" x-text="shortcut.filename"></span><span class="workspace-item-meta">Shortcut</span><span x-show="view === 'list'" class="workspace-item-meta" x-text="documentDetails(shortcut)"></span>
                                    </div>
                                </template>
                            </div>
                            <p x-show="documentsLoading && currentFolder" role="status" class="mt-4 text-base text-slate-500 dark:text-slate-400">Loading document shortcuts…</p>
                            <div x-show="!filteredProjects.length && !childFolders.length && !folderShortcuts.length && !(location === 'all' && grouping === 'year' && years.length && !query)" class="flex min-h-[260px] flex-col items-center justify-center gap-3 text-center"><svg class="h-16 w-20 opacity-60" aria-hidden="true"><use href="#workspace-folder-art" /></svg><p class="text-lg font-semibold text-slate-700 dark:text-slate-200" x-text="query ? 'No matching items' : 'This folder is empty'"></p><p class="max-w-sm text-base leading-6 text-slate-500 dark:text-slate-400" x-text="query ? 'Try another folder, project or leader name.' : 'Paste a shortcut here, drag a project folder here, or use Move to.'"></p></div>
                            <div x-show="documentsError && currentFolder" role="alert" class="mt-4 rounded-lg bg-gray-50 p-4 text-base text-red-800 dark:bg-slate-800 dark:text-red-300"><p x-text="documentsError"></p><button type="button" class="workspace-secondary mt-2" @click="loadShortcuts()">Retry shortcuts</button></div>
                            <div x-show="pageCount > 1 && (location !== 'all' || grouping !== 'year' || query)" class="mt-5 flex items-center justify-end gap-3"><button type="button" class="workspace-secondary" :disabled="page <= 1" @click="setPage(page - 1)">Previous</button><span class="text-base text-slate-500" x-text="page + ' / ' + pageCount"></span><button type="button" class="workspace-secondary" :disabled="page >= pageCount" @click="setPage(page + 1)">Next</button></div>
                        </div>
                    </template>

                    <template x-if="activeProject">
                        <div>
                            <x-project-file-upload x-bind:action="{{ \Illuminate\Support\Js::from(route('topics.library-uploads.begin', ['topic' => '__PROJECT__', 'upload' => '__UPLOAD__'])) }}.replace('__PROJECT__', activeProject.id)"
                                x-bind:data-project-upload-topic="activeProject.id" x-bind:data-project-upload-folder="documentFolderId" />
                            <p x-show="documentsLoading" role="status" class="py-20 text-center text-base text-slate-500 dark:text-slate-400">Loading project documents…</p>
                            <div x-show="documentsError" role="alert" class="rounded-lg bg-gray-50 p-5 text-base text-red-800 dark:bg-slate-800 dark:text-red-300"><p x-text="documentsError"></p><button type="button" class="workspace-secondary mt-3" @click="retryDocuments()">Try again</button></div>
                            <template x-for="group in documentGroups" :key="group.key">
                                <section class="mb-7 last:mb-0">
                                    <h3 class="mb-3 border-b border-slate-100 pb-2 text-base font-semibold text-slate-700 dark:border-slate-800 dark:text-slate-200" x-text="group.label"></h3>
                                    <div :class="view === 'grid' ? 'workspace-items-grid' : 'workspace-items-list'">
                                        <template x-for="folder in group.folders" :key="folder.id">
                                            <x-project-upload-folder symbol="workspace-folder-art" selected="selectedDocumentFolderId === folder.id" select="selectDocumentFolder(folder.id)" />
                                        </template>
                                        <template x-for="document in group.documents" :key="document.key">
                                            <div x-data="{thumbnailFailed: false}" role="button" tabindex="0" class="workspace-item" data-workspace-item data-workspace-document data-item-type="document" :data-item-id="document.key" :class="{'workspace-selected': selectedDocument?.key === document.key}" :aria-pressed="selectedDocument?.key === document.key" :aria-description="hasAttention(document) ? 'New activity or review needed' : null" :aria-label="'Select document ' + document.filename" :title="document.filename" @click.stop="selectDocument(document.key, $event)" @dblclick.stop="openDocument(document.key); $dispatch('open-modal', 'project-workspace-preview')" @keydown="handleItemKeydown($event, 'document', document.key); if ($event.key === 'Enter' && previewDocument) $dispatch('open-modal', 'project-workspace-preview')">
                                                <template x-if="document.preview_kind === 'image' && !thumbnailFailed"><span class="workspace-image-graphic" aria-hidden="true"><img :src="document.thumbnail_url || document.view_url" alt="" loading="lazy" draggable="false" x-on:error="thumbnailFailed = true"></span></template>
                                                <template x-if="document.preview_kind !== 'image' || thumbnailFailed"><span class="workspace-file-graphic" aria-hidden="true"><svg><use href="#workspace-file-art" /></svg><span class="workspace-file-type" :class="{'!bg-blue-700': document.filename?.toLowerCase().endsWith('.docx'), '!bg-emerald-700': document.preview_kind === 'image'}" x-text="document.preview_kind === 'image' ? document.filename.split('.').pop().toUpperCase() : (document.filename?.toLowerCase().endsWith('.docx') ? 'DOCX' : 'PDF')"></span><span x-cloak x-show="hasAttention(document)" class="workspace-activity-badge" data-workspace-activity-badge title="New activity or review needed"></span></span></template>
                                                <span class="workspace-item-name" x-text="document.filename"></span><span class="workspace-item-meta" x-text="document.title"></span><span x-show="view === 'list'" class="workspace-item-meta" x-text="documentDetails(document)"></span><span x-show="hasAttention(document)" class="sr-only">New activity or review needed</span>
                                            </div>
                                        </template>
                                    </div>
                                </section>
                            </template>
                            <div x-show="!documentsLoading && !documentsError && !documentGroups.length" class="flex min-h-[260px] flex-col items-center justify-center gap-3 text-center"><svg class="h-16 w-14 opacity-60" aria-hidden="true"><use href="#workspace-file-art" /></svg><p class="text-lg font-semibold text-slate-700 dark:text-slate-200" x-text="query ? 'No matching documents' : 'No documents available'"></p><p class="text-base text-slate-500 dark:text-slate-400">Available project papers and reports appear here.</p></div>
                        </div>
                    </template>
                </div>

                <div class="project-library-details-placeholder px-4 py-5 text-sm text-zinc-600 dark:text-zinc-400" x-show="!showSelectedProjectDetails && !hasItemDetails">
                    Select an item to see its details.
                </div>
                <template x-if="showSelectedProjectDetails">
                    <aside data-project-details-pane aria-label="Selected project" class="project-library-details-pane min-w-0">
                        <x-project-library-details project="selectedProject" data-selected-project-summary>
                            <x-slot:controls>
                                <button type="button" class="workspace-icon" aria-label="Close project details" @click="dismissProjectDetails($el)">
                                    <span aria-hidden="true" class="text-2xl leading-none">&times;</span>
                                </button>
                            </x-slot:controls>
                            <x-slot:actions>
                                <button type="button" class="workspace-secondary" @click="openSelection()">Open folder</button>
                            </x-slot:actions>
                        </x-project-library-details>
                    </aside>
                </template>
                <x-project-item-details x-show="hasItemDetails">
                    <template x-if="selectedFile">
                        <div class="space-y-3">
                            <h4 class="break-words text-lg font-semibold text-slate-950 dark:text-white" x-text="selectedFile.filename"></h4>
                            <p class="break-words text-sm leading-6 text-slate-600 dark:text-slate-300" x-text="(selectedShortcut ? 'Shortcut · ' : '') + documentDetails(selectedFile)"></p>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" x-show="selectedFile.view_url" class="workspace-secondary" @click="openSelection(); $dispatch('open-modal', 'project-workspace-preview')">Preview</button>
                                <a class="workspace-secondary" :href="selectedFile.download_url" :download="selectedDocument?.generated_comment_response ? selectedFile.filename : null">Download</a>
                            </div>
                        </div>
                    </template>
                    <div x-show="selectedFolder || selectedYear || selectedDocumentFolder" class="space-y-2">
                        <h4 class="break-words text-lg font-semibold text-slate-950 dark:text-white" x-text="selectedDocumentFolder?.name || selectedFolder?.name || selectedYear"></h4>
                        <p class="text-sm text-slate-600 dark:text-slate-300" x-text="selectedDocumentFolder ? 'Project folder' : selectedFolder ? 'Personal folder' : 'Implementation year'"></p>
                        <button type="button" class="workspace-secondary" @click="openSelection()">Open folder</button>
                    </div>
                </x-project-item-details>
            </div>
            <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-5 py-3 text-base leading-6 text-slate-500 dark:border-slate-800 dark:text-slate-400"><span x-text="selectedCount ? selectedCount + ' selected' : (activeProject ? documentGroups.reduce((count, group) => count + group.documents.length, 0) + ' documents' : (location === 'all' && grouping === 'year' && !query ? years.length + childFolders.length + ' folders' : filteredProjects.length + ' projects'))"></span><span>Select to see details. Double-click or use Open. Ctrl / ⌘ selects multiple projects.</span></footer>
        </div>
    </div>

    <x-modal name="project-workspace-dialog" maxWidth="md" focusable>
        <form @submit.prevent="submitDialog().then(() => { if (!dialog) { $dispatch('close-modal', 'project-workspace-dialog'); $nextTick(() => { if (trigger && !trigger.offsetParent) $el.closest('[data-project-workspace]').querySelector('[data-project-new-trigger]').focus() }) } })" :tabindex="saving ? 0 : null" class="p-6" role="dialog" aria-modal="true" aria-labelledby="workspace-dialog-heading">
            <h2 id="workspace-dialog-heading" class="text-xl font-bold text-slate-950 dark:text-white" x-text="({create: 'New folder', rename: 'Rename folder', move: 'Move to a folder', delete: 'Remove folder'})[dialog]"></h2>
            <div x-show="dialog === 'create' || dialog === 'rename'" class="mt-5"><p x-show="dialog === 'create'" class="mb-3 text-base text-slate-500 dark:text-slate-400" x-text="'In: ' + (currentFolder ? currentFolder.name : 'Project library')"></p><label for="workspace-folder-name" class="block text-base font-medium text-slate-700 dark:text-slate-300">Folder name</label><input id="workspace-folder-name" x-model="folderName" maxlength="80" type="text" :disabled="saving || !(dialog === 'create' || dialog === 'rename')" :required="dialog === 'create' || dialog === 'rename'" class="workspace-input mt-2 w-full" autocomplete="off"></div>
            <div x-show="dialog === 'move'" class="mt-5"><label for="workspace-destination" class="block text-base font-medium text-slate-700 dark:text-slate-300">Destination</label><select id="workspace-destination" x-model="destinationId" :disabled="saving || dialog !== 'move'" class="workspace-input mt-2 w-full"><option value="" :disabled="!!selectedShortcut">Unfiled / top level</option><template x-for="folder in destinationFolders" :key="folder.id"><option :value="folder.id" x-text="'— '.repeat(folder.depth) + folder.name"></option></template></select></div>
            <p x-show="dialog === 'delete'" class="mt-4 text-base leading-7 text-slate-600 dark:text-slate-300">Remove this personal folder, its subfolders and their shortcuts? Projects with no other folder return to Unfiled. Original records and documents are kept.</p>
            <p x-show="error" role="alert" class="mt-3 text-base text-red-700 dark:text-red-300" x-text="error"></p>
            <div class="mt-6 flex justify-end gap-3"><button type="button" class="workspace-secondary" :disabled="saving" @click="closeDialog(); $dispatch('close-modal', 'project-workspace-dialog')">Cancel</button><button type="submit" class="workspace-primary" :disabled="saving || stale" x-text="saving ? 'Saving…' : ({create: 'Create folder', rename: 'Save name', move: 'Move', delete: 'Remove folder'})[dialog]"></button></div>
        </form>
    </x-modal>

    <x-modal name="project-workspace-preview" maxWidth="6xl" focusable>
        <template x-if="show && previewDocument">
            <section x-data="{imageFailed: false}" role="dialog" aria-modal="true" aria-labelledby="workspace-preview-heading">
                <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700"><div class="min-w-0 flex-1"><h2 id="workspace-preview-heading" class="break-words text-lg font-bold text-slate-950 dark:text-white" x-text="previewDocument.filename"></h2><p class="mt-1 text-base text-slate-500 dark:text-slate-400" x-text="previewDocument.source"></p></div><a class="workspace-secondary" :href="previewDocument.download_url" :download="previewDocument.generated_comment_response ? previewDocument.filename : null">Download</a><button type="button" class="workspace-secondary" @click="$dispatch('close'); closePreview()">Close</button></header>
                <template x-if="previewDocument.view_url && previewDocument.preview_kind === 'image'">
                    <div class="bg-slate-50 p-4 dark:bg-slate-950" data-workspace-image-preview><img x-show="!imageFailed" :src="previewDocument.view_url" :alt="previewDocument.note || previewDocument.title" class="mx-auto max-h-[75dvh] max-w-full object-contain" x-on:error="imageFailed = true"><p x-show="imageFailed" role="alert" class="p-5 text-base text-red-700 dark:text-red-300">The poster could not be loaded. Try opening it again or use Download.</p><p x-show="previewDocument.note" class="mt-3 text-center text-base leading-6 text-slate-500 dark:text-slate-400" x-text="previewDocument.note"></p></div>
                </template>
                <template x-if="previewDocument.view_url && previewDocument.preview_kind !== 'image'">
                    <x-proposal-revision-pdf :configuration="[]" configuration-expression="{pdfUrl: previewDocument.view_url, annotations: [], canAnnotate: false, fitWidth: true}" loading-label="Loading document…" viewer-label="Project document preview" class="!h-[75dvh]" />
                </template>
                <p x-show="!previewDocument.view_url" class="p-8 text-base leading-7 text-slate-600 dark:text-slate-300">This document is available to download. Use Download to open the original file.</p>
            </section>
        </template>
    </x-modal>
</section>
