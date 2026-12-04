<x-app-layout>
    @php
        $canBulkAct = fn ($item) => auth()->user()->isSuperAdmin() || $item->user_id === auth()->id();
        $selectableFolders = $folders->filter($canBulkAct);
        $selectableDocuments = $documents->filter($canBulkAct);
        $selectionOrder = $selectableFolders->map(fn ($item) => 'folder-'.$item->id)
            ->concat($selectableDocuments->map(fn ($item) => 'document-'.$item->id))
            ->values();
    @endphp
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <div class="space-y-8 relative min-h-[500px]" x-data="{
        showCreateFolder: false,
        showUpload: false,
        showRenameFolder: false,
        showRenameFile: false,
        showMove: false,
        showShareModal: false,
        showBulkShareModal: false,
        shareItemType: 'folder',
        shareItemId: null,
        shareItemName: '',
        sharePublicLinks: [],
        shareInternalShares: [],
        shareTab: 'internal',
        openShareModal(type, id, name, publicLinks = [], shares = []) {
            this.shareItemType = type;
            this.shareItemId = id;
            this.shareItemName = name;
            this.sharePublicLinks = publicLinks;
            this.shareInternalShares = shares;
            this.showShareModal = true;
        },
        activeFolderId: null,
        activeFolderName: '',
        activeFileId: null,
        activeFileName: '',
        activeType: '',
        allFolders: @js($folders),
        selectionOrder: @js($selectionOrder),
        selectedItems: [],
        selectionAnchor: null,
        isSelected(key) {
            return this.selectedItems.includes(key);
        },
        selectedIds(type) {
            return this.selectedItems
                .filter(key => key.startsWith(`${type}-`))
                .map(key => Number(key.substring(type.length + 1)));
        },
        toggleSelection(event, key) {
            if (event.shiftKey && this.selectionAnchor) {
                const anchorIndex = this.selectionOrder.indexOf(this.selectionAnchor);
                const currentIndex = this.selectionOrder.indexOf(key);
                if (anchorIndex !== -1 && currentIndex !== -1) {
                    const start = Math.min(anchorIndex, currentIndex);
                    const end = Math.max(anchorIndex, currentIndex) + 1;
                    const range = this.selectionOrder.slice(start, end);
                    this.selectedItems = event.ctrlKey || event.metaKey
                        ? [...new Set([...this.selectedItems, ...range])]
                        : range;
                    return;
                }
            }
            this.selectedItems = this.isSelected(key)
                ? this.selectedItems.filter(item => item !== key)
                : [...this.selectedItems, key];
            this.selectionAnchor = key;
        },
        handleItemModifierClick(event, key) {
            if (!(event.ctrlKey || event.metaKey || event.shiftKey)) return;
            if (event.target.closest('a, button, input, form, select')) return;
            event.preventDefault();
            this.toggleSelection(event, key);
        },
        clearSelection() {
            this.selectedItems = [];
            this.selectionAnchor = null;
        },
        itemKeysByType(type) {
            return this.selectionOrder.filter(key => key.startsWith(`${type}-`));
        },
        areAllItemsOfTypeSelected(type) {
            const itemKeys = this.itemKeysByType(type);
            return itemKeys.length > 0 && itemKeys.every(key => this.selectedItems.includes(key));
        },
        toggleTypeSelection(type) {
            const itemKeys = this.itemKeysByType(type);
            if (this.areAllItemsOfTypeSelected(type)) {
                this.selectedItems = this.selectedItems.filter(key => !itemKeys.includes(key));
                if (this.selectionAnchor && itemKeys.includes(this.selectionAnchor)) {
                    this.selectionAnchor = null;
                }
                return;
            }
            this.selectedItems = [...new Set([...this.selectedItems, ...itemKeys])];
            this.selectionAnchor = itemKeys[0] ?? this.selectionAnchor;
        },
        isDragging: false,
        isInternalDrag: false,
        dragItem: null,
        dragOverFolderId: null,
        isMovingItem: false,
        startItemDrag(event, type, id) {
            this.dragItem = { type, id };
            this.isInternalDrag = true;
            this.isDragging = false;
            this.dragOverFolderId = null;
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('application/x-simadu-drive-item', JSON.stringify({ type, id }));
                event.dataTransfer.setData('text/plain', `${type}-${id}`);
            }
        },
        endItemDrag() {
            this.dragItem = null;
            this.isInternalDrag = false;
            this.dragOverFolderId = null;
        },
        canDropOnFolder(folderId) {
            return !!this.dragItem && !(this.dragItem.type === 'folder' && this.dragItem.id === folderId);
        },
        dragOverFolder(event, folderId) {
            if (!this.canDropOnFolder(folderId)) return;
            this.dragOverFolderId = folderId;
            if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
        },
        dragLeaveFolder(event, folderId) {
            if (event.currentTarget.contains(event.relatedTarget)) return;
            if (this.dragOverFolderId === folderId) this.dragOverFolderId = null;
        },
        async dropOnFolder(event, folderId = null) {
            this.dragOverFolderId = null;

            // Item dari komputer: unggah langsung ke folder yang menjadi target drop.
            if (!this.dragItem) {
                await this.handleDrop(event, folderId);
                return;
            }

            if (this.isMovingItem) return;

            const item = this.dragItem;
            if (item.type === 'folder' && item.id === folderId) {
                this.endItemDrag();
                return;
            }

            this.endItemDrag();
            this.isMovingItem = true;

            try {
                if (item.type === 'folder') {
                    await axios.post(`/folders/${item.id}/move`, { parent_id: folderId });
                } else {
                    await axios.post(`/documents/${item.id}/move`, { folder_id: folderId });
                }
                window.location.reload();
            } catch (error) {
                this.isMovingItem = false;
                const response = error.response?.data;
                const firstValidationError = response?.errors
                    ? Object.values(response.errors)[0]?.[0]
                    : null;
                alert(firstValidationError || response?.message || 'Gagal memindahkan item. Silakan coba lagi.');
            }
        },
        uploads: [],
        contextMenu: { show: false, x: 0, y: 0, type: '', id: null, name: '', publicLinks: [], shares: [], returnFocus: null },
        contextMenuWidth: 192,
        contextMenuHeight: 256,
        contextMenuMargin: 16,
        dialogReturnFocus: null,
        activateDialog(dialog) {
            if (dialog.contains(document.activeElement)) return;
            if (!this.dialogReturnFocus) this.dialogReturnFocus = document.activeElement;
            requestAnimationFrame(() => dialog.focus());
        },
        restoreDialogFocus(nextTick) {
            if (!this.dialogReturnFocus) return;
            const returnFocus = this.dialogReturnFocus;
            this.dialogReturnFocus = null;
            nextTick(() => returnFocus.focus());
        },
        containDialogFocus(event, root) {
            const dialogIsOpen = this.showCreateFolder || this.showUpload || this.showRenameFolder
                || this.showRenameFile || this.showMove || this.showShareModal || this.showBulkShareModal;
            if (!dialogIsOpen) return;
            const dialog = [...root.querySelectorAll('[role=&quot;dialog&quot;]')]
                .find(element => getComputedStyle(element).display !== 'none');
            if (dialog && !dialog.contains(event.target)) dialog.focus();
        },
        closeDialogs() {
            this.showCreateFolder = false;
            this.showUpload = false;
            this.showRenameFolder = false;
            this.showRenameFile = false;
            this.showMove = false;
            this.showShareModal = false;
            this.showBulkShareModal = false;
        },
        openContextMenu(e, type, id, name, publicLinks = [], shares = []) {
            const isActionButton = e.currentTarget.matches('button');
            if (isActionButton && this.contextMenu.show && this.contextMenu.type === type && this.contextMenu.id === id) {
                this.contextMenu.show = false;
                this.contextMenu.returnFocus = null;
                return;
            }
            const trigger = isActionButton
                ? e.currentTarget
                : e.currentTarget.querySelector('[x-ref=&quot;actionsTrigger&quot;]');
            const triggerRect = trigger?.getBoundingClientRect();
            const requestedX = isActionButton && triggerRect
                ? triggerRect.right - this.contextMenuWidth
                : e.clientX;
            const requestedY = isActionButton && triggerRect
                ? triggerRect.bottom + 8
                : e.clientY;
            this.contextMenu.show = true;
            this.contextMenu.returnFocus = trigger;
            this.contextMenu.x = Math.max(this.contextMenuMargin, Math.min(requestedX, window.innerWidth - this.contextMenuWidth - this.contextMenuMargin));
            this.contextMenu.y = Math.max(this.contextMenuMargin, Math.min(requestedY, window.innerHeight - this.contextMenuHeight - this.contextMenuMargin));
            this.contextMenu.type = type;
            this.contextMenu.id = id;
            this.contextMenu.name = name;
            this.contextMenu.publicLinks = publicLinks;
            this.contextMenu.shares = shares;
        },
        closeContextMenu(nextTick) {
            if (!this.contextMenu.show) return;
            const returnFocus = this.contextMenu.returnFocus;
            this.contextMenu.show = false;
            this.contextMenu.returnFocus = null;
            if (returnFocus) nextTick(() => returnFocus.focus());
        },
        async handleDrop(e, targetFolderId = undefined) {
            this.isDragging = false;
            this.dragOverFolderId = null;

            if (this.isInternalDrag) {
                this.endItemDrag();
                return;
            }

            let destinationFolderId = targetFolderId !== undefined
                ? targetFolderId
                : {{ $folder ? $folder->id : 'null' }};

            let items = e.dataTransfer.items;
            if (items && items.length) {
                let entries = [];
                for (let i = 0; i < items.length; i++) {
                    let entry = items[i].webkitGetAsEntry ? items[i].webkitGetAsEntry() : null;
                    if (entry) entries.push(entry);
                }
                if (entries.length) {
                    await this.traverseEntries(entries, destinationFolderId);
                    return;
                }
            }
            let files = e.dataTransfer.files;
            if (files && files.length) {
                this.processFiles(files, destinationFolderId);
            }
        },
        async traverseEntries(entries, parentId) {
            for (let entry of entries) {
                if (entry.isFile) {
                    let file = await new Promise((resolve) => entry.file(resolve));
                    this.uploadSingleFile(file, parentId);
                } else if (entry.isDirectory) {
                    try {
                        let res = await axios.post('{{ route('folders.create-ajax') }}', {
                            nama: entry.name,
                            parent_id: parentId
                        });
                        let newFolderId = res.data.id;
                        let dirReader = entry.createReader();
                        let childEntries = await new Promise((resolve) => {
                            let results = [];
                            let read = () => {
                                dirReader.readEntries((readResults) => {
                                    if (readResults.length === 0) {
                                        resolve(results);
                                    } else {
                                        results = results.concat(Array.from(readResults));
                                        read();
                                    }
                                });
                            };
                            read();
                        });
                        await this.traverseEntries(childEntries, newFolderId);
                    } catch (err) {
                        console.error('Error creating folder during drag-and-drop', err);
                    }
                }
            }
        },
        handleFileInput(e) {
            this.processFiles(e.target.files);
            this.showUpload = false;
        },
        processFiles(files, folderId = undefined) {
            let targetFolderId = folderId !== undefined ? folderId : {{ $folder ? $folder->id : 'null' }};
            Array.from(files).forEach(file => {
                this.uploadSingleFile(file, targetFolderId);
            });
        },
        uploadSingleFile(file, folderId) {
            let uploadId = Date.now() + Math.random().toString(36).substr(2, 9);
            let maxUploadBytes = {{ $maxUploadMb }} * 1024 * 1024;
            if (file.size > maxUploadBytes) {
                this.uploads.push({ id: uploadId, name: file.name, progress: 0, status: 'error', error: 'File exceeds the maximum size of {{ $maxUploadMb }} MB.', controller: null });
                return;
            }
            let controller = new AbortController();
            let upload = { id: uploadId, name: file.name, progress: 0, status: 'uploading', error: null, controller: controller };
            this.uploads.push(upload);

            let formData = new FormData();
            formData.append('files[]', file);
            if (folderId) formData.append('folder_id', folderId);

            axios.post('{{ route('documents.upload') }}', formData, {
                signal: controller.signal,
                headers: { 'Content-Type': 'multipart/form-data', 'Accept': 'application/json' },
                onUploadProgress: (progressEvent) => {
                    let percentCompleted = Math.round((progressEvent.loaded * 100) / progressEvent.total);
                    let target = this.uploads.find(u => u.id === uploadId);
                    if(target) target.progress = percentCompleted;
                }
            }).then(res => {
                let target = this.uploads.find(u => u.id === uploadId);
                if(target) { target.status = 'completed'; target.progress = 100; }
                if (!this.uploads.some(u => u.status === 'uploading')) {
                    setTimeout(() => window.location.reload(), 1000);
                }
            }).catch(err => {
                if (axios.isCancel(err)) return;
                let target = this.uploads.find(u => u.id === uploadId);
                if(target) { target.status = 'error'; target.error = err.response?.data?.message || err.message; }
                if (!this.uploads.some(u => u.status === 'uploading')) {
                    setTimeout(() => window.location.reload(), 1000);
                }
            });
        },
        cancelUpload(uploadId) {
            let target = this.uploads.find(u => u.id === uploadId);
            if (target) {
                if (target.controller) {
                    target.controller.abort();
                }
                this.uploads = this.uploads.filter(u => u.id !== uploadId);
            }
        },
        clearUploads() {
            if (this.uploads.some(u => u.status === 'uploading')) {
                if (!confirm('Batalkan semua unggahan yang sedang berjalan?')) {
                    return;
                }
            }
            this.uploads.forEach(u => {
                if (u.status === 'uploading' && u.controller) {
                    u.controller.abort();
                }
            });
            this.uploads = [];
        }
    }"
    @click="if (contextMenu.show) closeContextMenu($nextTick)"
    @contextmenu.prevent="contextMenu.show = false"
    @dragover.prevent="if (!isInternalDrag) isDragging = true"
    @dragleave.prevent="if (!isInternalDrag) isDragging = false"
    @drop.prevent="handleDrop($event)"
    @focusin.window="containDialogFocus($event, $root)"
    @keydown.escape.window="closeDialogs(); closeContextMenu($nextTick)">

        <!-- Drag and Drop Visual Overlay -->
        <div x-show="isDragging" x-transition class="absolute inset-0 z-50 bg-indigo-50/90 border-4 border-dashed border-indigo-500 rounded-2xl flex items-center justify-center pointer-events-none">
            <div class="text-center text-indigo-600">
                <svg class="w-20 h-20 mx-auto mb-4 animate-bounce" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <h2 class="text-2xl font-bold">Lepaskan file di sini</h2>
                <p class="font-medium mt-1">File akan diunggah otomatis ke folder ini</p>
            </div>
        </div>
        <!-- Public Link Success Notification Banner -->
        @if(session('public_link_url'))
            <div class="flex flex-col gap-3 rounded-2xl bg-indigo-600 p-4 text-white shadow-lg sm:flex-row sm:items-center sm:justify-between" x-data="{ copied: false }">
                <div class="flex min-w-0 items-center space-x-3 sm:mr-4">
                    <div class="w-9 h-9 rounded-xl bg-white/10 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                    </div>
                    <div class="truncate">
                        <p class="text-xs text-indigo-100 font-medium">Public Link Berhasil Dibuat!</p>
                        <p class="text-sm font-bold truncate">{{ session('public_link_url') }}</p>
                    </div>
                </div>
                <button @click="navigator.clipboard.writeText('{{ session('public_link_url') }}'); copied = true; setTimeout(() => copied = false, 2000)" class="flex w-full shrink-0 items-center justify-center rounded-xl bg-white px-4 py-2 text-xs font-bold text-indigo-600 shadow-sm transition-all hover:bg-indigo-50 sm:w-auto">
                    <svg class="w-4 h-4 mr-1.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                    <span x-text="copied ? 'Berhasil Di-copy!' : 'Copy Link'">Copy Link</span>
                </button>
            </div>
        @endif

        <!-- Drive Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <!-- Breadcrumbs -->
                <nav class="flex items-center gap-2 overflow-x-auto whitespace-nowrap text-sm font-medium text-slate-500">
                    <a href="{{ route('drive.index') }}"
                       @dragover.prevent.stop="dragOverFolder($event, 0)"
                       @dragenter.prevent.stop="dragOverFolder($event, 0)"
                       @dragleave="dragLeaveFolder($event, 0)"
                       @drop.prevent.stop="dropOnFolder($event, null)"
                       :class="dragOverFolderId === 0 ? 'text-indigo-600 underline decoration-2 underline-offset-4' : ''"
                       class="transition-colors hover:text-indigo-600">My Drive</a>
                    @foreach($breadcrumbs as $bc)
                        <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        <a href="{{ route('drive.index', $bc->id) }}"
                           @dragover.prevent.stop="dragOverFolder($event, {{ $bc->id }})"
                           @dragenter.prevent.stop="dragOverFolder($event, {{ $bc->id }})"
                           @dragleave="dragLeaveFolder($event, {{ $bc->id }})"
                           @drop.prevent.stop="dropOnFolder($event, {{ $bc->id }})"
                           :class="dragOverFolderId === {{ $bc->id }} ? 'text-indigo-600 underline decoration-2 underline-offset-4' : ''"
                           class="max-w-48 truncate transition-colors hover:text-indigo-600" title="{{ $bc->nama }}">{{ $bc->nama }}</a>
                    @endforeach
                </nav>
                <h1 class="mt-2 break-words text-2xl font-bold text-slate-800">
                    {{ $folder ? $folder->nama : 'My Drive' }}
                </h1>
            </div>

            <!-- Action buttons -->
            <div class="flex w-full flex-col items-stretch gap-3 sm:w-auto sm:flex-row sm:items-center">
                <button @click="showCreateFolder = true" class="inline-flex w-full items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition-all hover:bg-slate-50 sm:w-auto">
                    <svg class="w-4 h-4 mr-2 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m-9 1V4a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>
                    New Folder
                </button>
                <button @click="showUpload = true" class="inline-flex w-full items-center justify-center rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-indigo-600/10 transition-all hover:bg-indigo-700 sm:w-auto">
<svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
  <path d="M8.71,7.71,11,5.41V15a1,1,0,0,0,2,0V5.41l2.29,2.3a1,1,0,0,0,1.42,0,1,1,0,0,0,0-1.42l-4-4a1,1,0,0,0-.33-.21,1,1,0,0,0-.76,0,1,1,0,0,0-.33.21l-4,4A1,1,0,1,0,8.71,7.71ZM21,12a1,1,0,0,0-1,1v6a1,1,0,0,1-1,1H5a1,1,0,0,1-1-1V13a1,1,0,0,0-2,0v6a3,3,0,0,0,3,3H19a3,3,0,0,0,3-3V13A1,1,0,0,0,21,12Z"/>
</svg>
                    Upload Files
                </button>
            </div>
        </div>

        <div x-show="selectedItems.length > 0" x-cloak data-bulk-action-bar class="sticky top-4 z-30 flex flex-col gap-3 rounded-2xl border border-indigo-200 bg-white/95 p-3 shadow-lg backdrop-blur sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm font-semibold text-slate-700"><span x-text="selectedItems.length"></span> item selected</p>
                <button type="button" @click="clearSelection()" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Clear</button>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row">
                <form action="{{ route('documents.bulk-download') }}" method="POST" class="contents">
                    @csrf
                    <template x-for="id in selectedIds('folder')" :key="`download-folder-${id}`">
                        <input type="hidden" name="folder_ids[]" :value="id">
                    </template>
                    <template x-for="id in selectedIds('document')" :key="`download-document-${id}`">
                        <input type="hidden" name="document_ids[]" :value="id">
                    </template>
                    <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 px-4 text-sm font-semibold text-emerald-700 hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Download ZIP</button>
                </form>
                <button type="button" @click="dialogReturnFocus = $event.currentTarget; showBulkShareModal = true" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-indigo-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">Share selected</button>
            </div>
        </div>

        <!-- Folders Section -->
        @if(!$folders->isEmpty())
        <div>
            <div class="mb-4 flex items-center gap-3">
                @if(!$selectableFolders->isEmpty())
                    <input type="checkbox" :checked="areAllItemsOfTypeSelected('folder')" x-effect="$el.indeterminate = selectedIds('folder').length > 0 && !areAllItemsOfTypeSelected('folder')" @click.stop="toggleTypeSelection('folder')" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" aria-label="Select all folders">
                @endif
                <h2 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Folders</h2>
                <span class="ml-auto hidden text-[11px] font-medium text-slate-400 sm:block">Tarik & lepas item ke folder untuk memindahkan</span>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 xl:grid-cols-4">
                @foreach($folders as $f)
                    <div
                        draggable="true"
                        @dragstart="startItemDrag($event, 'folder', {{ $f->id }})"
                        @dragend="endItemDrag()"
                        @dragover.prevent.stop="dragOverFolder($event, {{ $f->id }})"
                        @dragenter.prevent.stop="dragOverFolder($event, {{ $f->id }})"
                        @dragleave="dragLeaveFolder($event, {{ $f->id }})"
                        @drop.prevent.stop="dropOnFolder($event, {{ $f->id }})"
                        @click="handleItemModifierClick($event, 'folder-{{ $f->id }}')"
                        @contextmenu.stop.prevent="openContextMenu($event, 'folder', {{ $f->id }}, {{ Js::from($f->nama) }}, {{ $f->publicLinks->toJson() }}, {{ $f->shares->map(fn($s) => ['id' => $s->id, 'permission' => $s->permission, 'recipient' => $s->sharedTo ? ($s->sharedTo->nama ?? $s->sharedTo->name ?? 'Unknown') : 'Unknown'])->toJson() }})"
                        :class="dragOverFolderId === {{ $f->id }}
                            ? 'border-indigo-500 bg-indigo-50 ring-2 ring-indigo-300'
                            : (isSelected('folder-{{ $f->id }}') ? 'border-indigo-400 bg-indigo-50/60 ring-2 ring-indigo-100' : 'border-slate-200 bg-white')"
                        class="group rounded-2xl border p-4 shadow-sm hover:shadow-md transition-all flex items-center justify-between relative cursor-context-menu">
                        @if($canBulkAct($f))
                            <input type="checkbox" :checked="isSelected('folder-{{ $f->id }}')" @click.stop="toggleSelection($event, 'folder-{{ $f->id }}')" class="mr-3 h-4 w-4 shrink-0 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" aria-label="Select folder {{ $f->nama }}">
                        @endif
                        <a href="{{ route('drive.index', $f->id) }}" class="flex items-center space-x-3 truncate flex-1 mr-2">
                            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                            </div>
                            <span class="font-semibold text-slate-700 text-sm truncate group-hover:text-indigo-600 transition-colors">
                                {{ $f->nama }}
                            </span>
                        </a>

                        <div>
                            <button x-ref="actionsTrigger" type="button" @click.stop="openContextMenu($event, 'folder', {{ $f->id }}, {{ Js::from($f->nama) }}, {{ $f->publicLinks->toJson() }}, {{ $f->shares->map(fn($s) => ['id' => $s->id, 'permission' => $s->permission, 'recipient' => $s->sharedTo ? ($s->sharedTo->nama ?? $s->sharedTo->name ?? 'Unknown') : 'Unknown'])->toJson() }})" :aria-expanded="contextMenu.show && contextMenu.type === 'folder' && contextMenu.id === {{ $f->id }}" class="p-1 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2" aria-haspopup="menu" aria-label="Open folder actions for {{ $f->nama }}">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/></svg>
                            </button>
                        </div>
                        <div x-show="dragOverFolderId === {{ $f->id }} && isInternalDrag" x-cloak class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center rounded-2xl bg-indigo-600/10">
                            <span class="rounded-full bg-indigo-600 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-white shadow-sm">Pindahkan ke sini</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        <!-- Files Section -->
        <div>
            <div class="mb-4 flex items-center gap-3 lg:hidden">
                @if(!$selectableDocuments->isEmpty())
                    <input type="checkbox" :checked="areAllItemsOfTypeSelected('document')" x-effect="$el.indeterminate = selectedIds('document').length > 0 && !areAllItemsOfTypeSelected('document')" @click.stop="toggleTypeSelection('document')" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" aria-label="Select all files">
                @endif
                <h2 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Files</h2>
            </div>
            <h2 class="mb-4 hidden text-xs font-bold uppercase tracking-wider text-slate-400 lg:block">Files</h2>
            @if($documents->isEmpty())
                <div class="bg-white border border-slate-200 rounded-2xl p-12 text-center shadow-sm">
                    <div class="w-16 h-16 rounded-full bg-slate-50 text-slate-400 flex items-center justify-center mx-auto mb-4">
                        <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    </div>
                    <p class="text-slate-500 font-medium">No files in this folder.</p>
                    <p class="text-slate-400 text-sm mt-1">Click "Upload Files" to add files.</p>
                </div>
            @else
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div data-responsive-card-list class="divide-y divide-slate-100 lg:hidden">
                        @foreach($documents as $doc)
                            <article
                                x-data="{ open: false }"
                                draggable="true"
                                @dragstart="startItemDrag($event, 'document', {{ $doc->id }})"
                                @dragend="endItemDrag()"
                                @keydown.escape.stop.prevent="open = false; $refs.actionsTrigger.focus()"
                                @click="handleItemModifierClick($event, 'document-{{ $doc->id }}')"
                                @contextmenu.stop.prevent="openContextMenu($event, 'file', {{ $doc->id }}, {{ Js::from($doc->nama) }}, {{ $doc->publicLinks->toJson() }}, {{ $doc->shares->map(fn($s) => ['id' => $s->id, 'permission' => $s->permission, 'recipient' => $s->sharedTo ? ($s->sharedTo->nama ?? $s->sharedTo->name ?? 'Unknown') : 'Unknown'])->toJson() }})"
                                :class="isSelected('document-{{ $doc->id }}') ? 'bg-indigo-50/60 ring-2 ring-inset ring-indigo-100' : ''"
                                class="space-y-4 p-4 sm:p-5"
                            >
                                <div class="flex min-w-0 items-start gap-3">
                                    @if($canBulkAct($doc))
                                        <input type="checkbox" :checked="isSelected('document-{{ $doc->id }}')" @click.stop="toggleSelection($event, 'document-{{ $doc->id }}')" class="mt-2 h-4 w-4 shrink-0 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" aria-label="Select file {{ $doc->nama }}">
                                    @endif
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-500">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <a href="{{ route('documents.show', $doc->id) }}" class="block break-words text-sm font-semibold text-slate-800 transition-colors hover:text-indigo-600">{{ $doc->nama }}</a>
                                        <p class="break-all text-xs text-slate-400">{{ $doc->nama_file_asli }}</p>
                                    </div>
                                </div>
                                <dl class="grid grid-cols-1 gap-2 rounded-xl border border-slate-100 bg-gradient-to-br from-slate-50 via-white to-indigo-50/40 p-2 text-sm sm:grid-cols-3">
                                    <div class="min-w-0 rounded-lg border border-slate-100 bg-gradient-to-br from-white to-indigo-50/60 px-3 py-2.5">
                                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Category</dt>
                                        <dd class="mt-1">
                                            @if($doc->documentCategory)
                                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium" style="background-color: {{ $doc->documentCategory->warna }}20; color: {{ $doc->documentCategory->warna }}">{{ $doc->documentCategory->nama }}</span>
                                            @else
                                                <span class="text-xs text-slate-400">Uncategorized</span>
                                            @endif
                                        </dd>
                                    </div>
                                    <div class="min-w-0 rounded-lg border border-slate-100 bg-gradient-to-br from-white to-slate-50 px-3 py-2.5">
                                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Size</dt>
                                        <dd class="mt-1 font-medium text-slate-600">{{ $doc->formattedSize() }}</dd>
                                    </div>
                                    <div class="min-w-0 rounded-lg border border-slate-100 bg-gradient-to-br from-white to-emerald-50/50 px-3 py-2.5">
                                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-400">Last Modified</dt>
                                        <dd class="mt-1 text-slate-500">{{ $doc->updated_at->diffForHumans() }}</dd>
                                    </div>
                                </dl>
                                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-3">
                                    <a href="{{ route('documents.preview', $doc->id) }}" target="_blank" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-indigo-100 bg-indigo-50 text-indigo-600 shadow-sm hover:bg-indigo-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2" aria-label="Preview {{ $doc->nama }}">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </a>
                                    <a href="{{ route('documents.download', $doc->id) }}" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-emerald-100 bg-emerald-50 text-emerald-600 shadow-sm hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2" aria-label="Download {{ $doc->nama }}">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                    </a>
                                    <button x-ref="actionsTrigger" type="button" @click="open = !open" :aria-expanded="open" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-600 shadow-sm hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2" aria-label="Open file actions for {{ $doc->nama }}">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/></svg>
                                    </button>
                                </div>
                                <div x-show="open" @click.away="open = false" @keydown.escape.stop.prevent="open = false; $refs.actionsTrigger.focus()" x-transition class="grid grid-cols-1 gap-1 rounded-xl border border-slate-200 bg-slate-50 p-2 sm:grid-cols-2">
                                    <button @click="dialogReturnFocus = $refs.actionsTrigger; open = false; openShareModal('document', {{ $doc->id }}, {{ Js::from($doc->nama) }}, {{ $doc->publicLinks->toJson() }}, {{ $doc->shares->map(fn($s) => ['id' => $s->id, 'permission' => $s->permission, 'recipient' => $s->sharedTo ? ($s->sharedTo->nama ?? $s->sharedTo->name ?? 'Unknown') : 'Unknown'])->toJson() }})" class="min-h-10 rounded-lg px-3 text-left text-sm font-semibold text-indigo-600 hover:bg-indigo-50">Share & Links</button>
                                    <a href="{{ route('documents.show', $doc->id) }}" class="flex min-h-10 items-center rounded-lg px-3 text-sm text-slate-700 hover:bg-white">Details</a>
                                    <button @click="dialogReturnFocus = $refs.actionsTrigger; open = false; activeFileId = {{ $doc->id }}; activeFileName = {{ Js::from($doc->nama) }}; showRenameFile = true" class="min-h-10 rounded-lg px-3 text-left text-sm text-slate-700 hover:bg-white">Rename</button>
                                    <button @click="dialogReturnFocus = $refs.actionsTrigger; open = false; activeFileId = {{ $doc->id }}; activeFileName = {{ Js::from($doc->nama) }}; activeType = 'file'; showMove = true" class="min-h-10 rounded-lg px-3 text-left text-sm text-slate-700 hover:bg-white">Move to...</button>
                                    <form action="{{ route('documents.destroy', $doc->id) }}" method="POST" onsubmit="return confirm('Move document to Trash?');" class="sm:col-span-2">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="min-h-10 w-full rounded-lg px-3 text-left text-sm text-rose-600 hover:bg-rose-50">Delete</button>
                                    </form>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    <div data-responsive-desktop-table class="hidden w-full lg:block" role="region" aria-label="Files table" tabindex="0">
                        <table class="w-full table-fixed text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 text-xs font-bold uppercase tracking-wider border-b border-slate-100">
                                    <th class="w-10 px-2 py-3 xl:pl-6">
                                        @if(!$selectableDocuments->isEmpty())
                                            <input type="checkbox" :checked="areAllItemsOfTypeSelected('document')" x-effect="$el.indeterminate = selectedIds('document').length > 0 && !areAllItemsOfTypeSelected('document')" @click.stop="toggleTypeSelection('document')" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" aria-label="Select all files">
                                        @else
                                            <span class="sr-only">Select</span>
                                        @endif
                                    </th>
                                    <th class="px-2 py-3 xl:px-6">Name</th>
                                    <th class="px-2 py-3 xl:px-6">Category</th>
                                    <th class="whitespace-nowrap px-2 py-3 xl:px-6">Size</th>
                                    <th class="px-2 py-3 xl:px-6">Last Modified</th>
                                    <th class="px-2 py-3 text-right xl:px-6">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($documents as $doc)
                                    <tr draggable="true" @dragstart="startItemDrag($event, 'document', {{ $doc->id }})" @dragend="endItemDrag()" @click="handleItemModifierClick($event, 'document-{{ $doc->id }}')" @contextmenu.stop.prevent="openContextMenu($event, 'file', {{ $doc->id }}, {{ Js::from($doc->nama) }}, {{ $doc->publicLinks->toJson() }}, {{ $doc->shares->map(fn($s) => ['id' => $s->id, 'permission' => $s->permission, 'recipient' => $s->sharedTo ? ($s->sharedTo->nama ?? $s->sharedTo->name ?? 'Unknown') : 'Unknown'])->toJson() }})" :class="isSelected('document-{{ $doc->id }}') ? 'bg-indigo-50/70 ring-1 ring-inset ring-indigo-100' : 'hover:bg-slate-50/80'" class="transition-colors text-sm text-slate-700 cursor-context-menu">
                                        <td class="px-2 py-4 xl:pl-6">
                                            @if($canBulkAct($doc))
                                                <input type="checkbox" :checked="isSelected('document-{{ $doc->id }}')" @click.stop="toggleSelection($event, 'document-{{ $doc->id }}')" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" aria-label="Select file {{ $doc->nama }}">
                                            @endif
                                        </td>
                                        <td class="px-2 py-4 font-semibold text-slate-800 xl:px-6">
                                            <div class="flex items-center space-x-3">
                                                <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-500 flex items-center justify-center shrink-0">
                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                </div>
                                                <div class="min-w-0 break-words">
                                                    <a href="{{ route('documents.show', $doc->id) }}" class="hover:text-indigo-600 transition-colors">
                                                        {{ $doc->nama }}
                                                    </a>
                                                    <span class="block break-all text-[10px] text-slate-400">{{ $doc->nama_file_asli }}</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-2 py-4 xl:px-6">
                                            @if($doc->documentCategory)
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" style="background-color: {{ $doc->documentCategory->warna }}20; color: {{ $doc->documentCategory->warna }}">
                                                    {{ $doc->documentCategory->nama }}
                                                </span>
                                            @else
                                                <span class="text-slate-400 text-xs">Uncategorized</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-2 py-4 font-medium text-slate-500 xl:px-6">
                                            {{ $doc->formattedSize() }}
                                        </td>
                                        <td class="break-words px-2 py-4 text-slate-400 xl:px-6">
                                            {{ $doc->updated_at->diffForHumans() }}
                                        </td>
                                        <td class="px-2 py-4 text-right xl:px-6">
                                            <div class="flex flex-wrap items-center justify-end gap-1 xl:gap-2">
                                                <a href="{{ route('documents.preview', $doc->id) }}" target="_blank" class="p-1.5 text-slate-500 hover:text-indigo-600 rounded-lg hover:bg-slate-100 transition-all" title="Preview" aria-label="Preview {{ $doc->nama }}">
                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                </a>
                                                <a href="{{ route('documents.download', $doc->id) }}" class="p-1.5 text-slate-500 hover:text-emerald-600 rounded-lg hover:bg-slate-100 transition-all" title="Download" aria-label="Download {{ $doc->nama }}">
                                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                                </a>

                                                <div>
                                                    <button x-ref="actionsTrigger" type="button" @click.stop="openContextMenu($event, 'file', {{ $doc->id }}, {{ Js::from($doc->nama) }}, {{ $doc->publicLinks->toJson() }}, {{ $doc->shares->map(fn($s) => ['id' => $s->id, 'permission' => $s->permission, 'recipient' => $s->sharedTo ? ($s->sharedTo->nama ?? $s->sharedTo->name ?? 'Unknown') : 'Unknown'])->toJson() }})" :aria-expanded="contextMenu.show && contextMenu.type === 'file' && contextMenu.id === {{ $doc->id }}" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2" aria-haspopup="menu" aria-label="Open file actions for {{ $doc->nama }}">
                                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/></svg>
                                                    </button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <!-- Modals Section -->

        <!-- Create Folder Modal -->
        <div x-show="showCreateFolder" x-init="$watch('showCreateFolder', value => value ? activateDialog($el) : restoreDialogFocus($nextTick))" tabindex="-1" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm sm:items-center" x-cloak role="dialog" aria-modal="true" aria-labelledby="create-folder-title">
            <div class="my-4 max-h-[calc(100vh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl sm:p-6" @click.away="showCreateFolder = false">
                <h3 id="create-folder-title" class="text-lg font-bold text-slate-800 mb-4">New Folder</h3>
                <form action="{{ route('folders.store') }}" method="POST">
                    @csrf
                    @if($folder)
                        <input type="hidden" name="parent_id" value="{{ $folder->id }}">
                    @endif
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Folder Name</label>
                            <input type="text" name="nama" required placeholder="Enter folder name..." class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" @click="showCreateFolder = false" class="w-full rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 transition-all hover:bg-slate-250 sm:w-auto">Cancel</button>
                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:bg-indigo-700 sm:w-auto">Create</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Upload Files Modal -->
        <div x-show="showUpload" x-init="$watch('showUpload', value => value ? activateDialog($el) : restoreDialogFocus($nextTick))" tabindex="-1" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm sm:items-center" x-cloak x-data="{ selectedFiles: [] }" role="dialog" aria-modal="true" aria-labelledby="upload-files-title">
            <div class="my-4 max-h-[calc(100vh-2rem)] w-full max-w-lg overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl sm:p-6" @click.away="showUpload = false; selectedFiles = []">
                <h3 id="upload-files-title" class="text-lg font-bold text-slate-800 mb-4">Upload Files</h3>
                <form action="{{ route('documents.upload') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @if($folder)
                        <input type="hidden" name="folder_id" value="{{ $folder->id }}">
                    @endif
                    <div class="space-y-6">
                        <div class="relative flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 p-4 transition-colors hover:border-indigo-500 sm:p-8">
                            <input type="file" name="files[]" multiple required class="absolute inset-0 opacity-0 cursor-pointer" @change="selectedFiles = Array.from($event.target.files)">
                            <div class="w-12 h-12 rounded-full bg-slate-50 text-slate-400 flex items-center justify-center mb-3">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            </div>
                            <span class="text-slate-600 font-semibold text-sm" x-text="selectedFiles.length > 0 ? `${selectedFiles.length} file dipilih` : 'Drag and drop files here, or click to browse'">Drag and drop files here, or click to browse</span>
                            <span class="text-slate-400 text-xs mt-1">Maximum size: {{ $maxUploadMb }}MB per file</span>
                        </div>

                        <!-- Selected Files List -->
                        <template x-if="selectedFiles.length > 0">
                            <div class="space-y-2 max-h-40 overflow-y-auto bg-slate-50 p-3 rounded-xl border border-slate-100">
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Daftar File Dipilih:</p>
                                <div class="space-y-1">
                                    <template x-for="file in selectedFiles" :key="file.name + file.size">
                                        <div class="flex items-center justify-between py-1 px-2 bg-white border border-slate-100 rounded-lg text-xs">
                                            <span class="font-medium text-slate-700 truncate max-w-[70%]" x-text="file.name"></span>
                                            <span class="text-slate-400" x-text="(file.size / 1024).toFixed(1) + ' KB'"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" @click="showUpload = false; selectedFiles = []" class="w-full rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 transition-all hover:bg-slate-250 sm:w-auto">Cancel</button>
                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:bg-indigo-700 sm:w-auto">Upload</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Rename Folder Modal -->
        <div x-show="showRenameFolder" x-init="$watch('showRenameFolder', value => value ? activateDialog($el) : restoreDialogFocus($nextTick))" tabindex="-1" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm sm:items-center" x-cloak role="dialog" aria-modal="true" aria-labelledby="rename-folder-title">
            <div class="my-4 max-h-[calc(100vh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl sm:p-6" @click.away="showRenameFolder = false">
                <h3 id="rename-folder-title" class="text-lg font-bold text-slate-800 mb-4">Rename Folder</h3>
                <form :action="`/folders/${activeFolderId}`" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Folder Name</label>
                            <input type="text" name="nama" required :value="activeFolderName" class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" @click="showRenameFolder = false" class="w-full rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 transition-all hover:bg-slate-250 sm:w-auto">Cancel</button>
                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:bg-indigo-700 sm:w-auto">Rename</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Rename File Modal -->
        <div x-show="showRenameFile" x-init="$watch('showRenameFile', value => value ? activateDialog($el) : restoreDialogFocus($nextTick))" tabindex="-1" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm sm:items-center" x-cloak role="dialog" aria-modal="true" aria-labelledby="rename-file-title">
            <div class="my-4 max-h-[calc(100vh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl sm:p-6" @click.away="showRenameFile = false">
                <h3 id="rename-file-title" class="text-lg font-bold text-slate-800 mb-4">Rename File</h3>
                <form :action="`/documents/${activeFileId}`" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">File Name</label>
                            <input type="text" name="nama" required :value="activeFileName" class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" @click="showRenameFile = false" class="w-full rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 transition-all hover:bg-slate-250 sm:w-auto">Cancel</button>
                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:bg-indigo-700 sm:w-auto">Rename</button>
                    </div>
                </form>
            </div>
        </div>

        @include('drive.partials.bulk-share-modal')

        <!-- Share Item Modal -->
        <div x-show="showShareModal" x-init="$watch('showShareModal', value => value ? activateDialog($el) : restoreDialogFocus($nextTick))" tabindex="-1" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm sm:items-center" x-cloak role="dialog" aria-modal="true" aria-labelledby="share-item-title">
            <div class="my-4 max-h-[calc(100vh-2rem)] w-full max-w-lg space-y-6 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl sm:p-6" @click.away="showShareModal = false">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 id="share-item-title" class="text-lg font-bold text-slate-800" x-text="`Share ${shareItemType === 'folder' ? 'Folder' : 'File'}`"></h3>
                        <p class="text-xs text-slate-500 font-medium truncate max-w-xs mt-0.5" x-text="shareItemName"></p>
                    </div>
                    <button type="button" @click="showShareModal = false" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg" aria-label="Close share dialog">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Navigation Tabs -->
                <div class="flex border-b border-slate-100">
                    <button @click="shareTab = 'internal'" class="pb-2 px-4 text-xs font-bold uppercase tracking-wider border-b-2 transition-all" :class="shareTab === 'internal' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-400 hover:text-slate-600'">
                        Internal Share
                    </button>
                    <button @click="shareTab = 'public'" class="pb-2 px-4 text-xs font-bold uppercase tracking-wider border-b-2 transition-all" :class="shareTab === 'public' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-400 hover:text-slate-600'">
                        Public Link
                    </button>
                </div>

                <!-- Tab 1: Internal Share -->
                <div x-show="shareTab === 'internal'" class="space-y-6">
                    <form action="{{ route('shares.store') }}" method="POST" class="space-y-4">
                        @csrf
                        <input type="hidden" name="shareable_type" :value="shareItemType">
                        <input type="hidden" name="shareable_id" :value="shareItemId">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" x-data="{ targetType: 'user' }">
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Share Target</label>
                                <select name="shared_to_type" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500" x-model="targetType">
                                    <option value="user">Specific User</option>
                                    <option value="unit">Unit Kerja</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Permission</label>
                                <select name="permission" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500">
                                    <option value="viewer">Viewer (Read Only)</option>
                                    <option value="editor">Editor (Upload/Edit)</option>
                                    <option value="manager">Manager (Full Access)</option>
                                </select>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Select Recipient</label>
                                <select name="shared_to_id" required class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500">
                                    <template x-if="targetType === 'user'">
                                        @foreach($users as $u)
                                            <option value="{{ $u->id }}">{{ $u->nama }} ({{ $u->email }})</option>
                                        @endforeach
                                    </template>
                                    <template x-if="targetType === 'unit'">
                                        @foreach($unitKerjas as $uk)
                                            <option value="{{ $uk->id }}">{{ $uk->nama }}</option>
                                        @endforeach
                                    </template>
                                </select>
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-xl shadow-sm transition-all">
                                Share Item
                            </button>
                        </div>
                    </form>

                    <!-- Active Internal Shares -->
                    <template x-if="shareInternalShares && shareInternalShares.length > 0">
                        <div class="space-y-2 border-t border-slate-100 pt-4">
                            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Active Internal Shares</h4>
                            <div class="space-y-2 max-h-36 overflow-y-auto">
                                <template x-for="s in shareInternalShares" :key="s.id">
                                    <div class="flex items-center justify-between p-2.5 bg-slate-50 border border-slate-100 rounded-xl text-xs">
                                        <div>
                                            <span class="font-semibold text-slate-700 block" x-text="s.recipient"></span>
                                            <span class="text-[10px] text-slate-400 uppercase tracking-wide font-medium" x-text="s.permission"></span>
                                        </div>
                                        <form :action="`/shares/${s.id}`" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-rose-500 hover:text-rose-700 p-1 font-semibold hover:bg-rose-50 rounded-lg transition-colors">
                                                Unshare
                                            </button>
                                        </form>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Tab 2: Public Link -->
                <div x-show="shareTab === 'public'" class="space-y-6">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Active Public Links</h4>
                            <span class="text-[11px] text-slate-400" x-text="`${sharePublicLinks.length} link aktif`"></span>
                        </div>

                        <template x-if="sharePublicLinks && sharePublicLinks.length > 0">
                            <div class="space-y-2 max-h-52 overflow-y-auto pr-1">
                                <template x-for="link in sharePublicLinks" :key="link.id">
                                    <div class="p-3 bg-emerald-50 border border-emerald-100 rounded-xl space-y-2" x-data="{ linkCopied: false }">
                                        <div class="flex items-center justify-between gap-3">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <span class="px-2 py-0.5 bg-emerald-600 text-white font-bold text-[10px] rounded-md uppercase" x-text="link.permission"></span>
                                                <template x-if="link.has_password">
                                                    <span class="px-2 py-0.5 bg-amber-100 text-amber-700 font-semibold text-[10px] rounded-md">Password</span>
                                                </template>
                                            </div>
                                            <form :action="`/public-links/${link.id}`" method="POST" onsubmit="return confirm('Revoke this public link?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-500 hover:text-rose-700 text-xs font-semibold hover:underline">Revoke</button>
                                            </form>
                                        </div>
                                        <div class="flex items-center gap-2 bg-white border border-emerald-200 rounded-lg p-2">
                                            <input type="text" readonly class="w-full min-w-0 text-xs font-mono text-slate-700 bg-transparent focus:outline-none" :value="link.url" @focus="$el.select()">
                                            <button @click="navigator.clipboard.writeText(link.url); linkCopied = true; setTimeout(() => linkCopied = false, 2000)" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-md transition-all shrink-0">
                                                <span x-text="linkCopied ? 'Copied!' : 'Copy'">Copy</span>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <template x-if="!sharePublicLinks || sharePublicLinks.length === 0">
                            <div class="p-4 bg-slate-50 border border-dashed border-slate-200 rounded-xl text-xs text-slate-500">
                                Belum ada public link aktif untuk item ini.
                            </div>
                        </template>
                    </div>

                    <form action="{{ route('public-links.store') }}" method="POST" class="space-y-4">
                        @csrf
                        <input type="hidden" name="linkable_type" :value="shareItemType">
                        <input type="hidden" name="linkable_id" :value="shareItemId">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Permission</label>
                                <select name="permission" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500">
                                    <option value="viewer">Viewer (View Only)</option>
                                    <option value="editor">Editor (Allow Download/Upload)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Password (Optional)</label>
                                <input type="password" name="password" placeholder="Leave blank for none" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Expiration (Optional)</label>
                                <input type="datetime-local" name="expires_at" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Max Access Count</label>
                                <input type="number" name="max_access_count" min="1" placeholder="Unlimited" class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500">
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 !bg-emerald-600 hover:!bg-emerald-700 !text-white text-xs font-semibold rounded-xl shadow-sm transition-all disabled:!bg-emerald-300 disabled:cursor-not-allowed disabled:opacity-60">
                                Create Public Link
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>

        <!-- Move Modal -->
        <div x-show="showMove" x-init="$watch('showMove', value => value ? activateDialog($el) : restoreDialogFocus($nextTick))" tabindex="-1" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 backdrop-blur-sm sm:items-center" x-cloak role="dialog" aria-modal="true" aria-labelledby="move-item-title">
            <div class="my-4 max-h-[calc(100vh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl sm:p-6" @click.away="showMove = false">
                <h3 id="move-item-title" class="text-lg font-bold text-slate-800 mb-2">Move Item</h3>
                <p class="text-slate-400 text-xs mb-4">Select target destination folder</p>
                <form :action="activeType === 'folder' ? `/folders/${activeFolderId}/move` : `/documents/${activeFileId}/move`" method="POST">
                    @csrf
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Destination Folder</label>
                            <select name="parent_id" class="w-full px-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500" x-init="$el.name = (activeType === 'folder') ? 'parent_id' : 'folder_id'">
                                <option value="">[My Drive - Root]</option>
                                <template x-for="f in allFolders">
                                    <option :value="f.id" x-text="f.nama"></option>
                                </template>
                            </select>
                        </div>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" @click="showMove = false" class="w-full rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 transition-all hover:bg-slate-250 sm:w-auto">Cancel</button>
                        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:bg-indigo-700 sm:w-auto">Move</button>
                    </div>
                </form>
            </div>
        </div>
        <!-- Move Progress Toast -->
        <div x-show="isMovingItem" x-cloak x-transition class="fixed bottom-24 right-6 z-[110] flex items-center gap-2 rounded-xl bg-slate-800 px-4 py-3 text-sm font-semibold text-white shadow-2xl">
            <svg class="h-4 w-4 animate-spin text-indigo-300" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            Memindahkan item...
        </div>

        <!-- Floating Upload Progress -->
        <div x-show="uploads.length > 0" x-transition class="fixed inset-x-4 bottom-4 z-50 flex max-h-[400px] w-auto max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl sm:inset-x-auto sm:bottom-6 sm:right-6 sm:w-96" x-cloak>
            <div class="bg-slate-800 text-white px-4 py-3 flex items-center justify-between shadow-sm cursor-pointer" @click="document.getElementById('uploadList').classList.toggle('hidden')">
                <h3 class="text-sm font-semibold flex items-center">
                    <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    Uploading <span class="mx-1" x-text="uploads.filter(u => u.status === 'uploading').length"></span> items
                </h3>
                <button @click.stop="clearUploads()" class="text-slate-300 hover:text-white p-1 rounded-lg hover:bg-slate-700 transition-colors" title="Batal & Tutup Semua">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div id="uploadList" class="overflow-y-auto flex-1 p-2 space-y-1">
                <template x-for="u in uploads" :key="u.id">
                    <div class="p-3 bg-white border border-slate-100 rounded-xl flex items-start justify-between space-x-3" :class="{'bg-rose-50/50': u.status === 'error', 'bg-emerald-50/30': u.status === 'completed'}">
                        <div class="flex items-start space-x-3 flex-1 min-w-0">
                            <div class="mt-1 shrink-0">
                                <template x-if="u.status === 'uploading'">
                                    <svg class="w-5 h-5 text-indigo-500 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                </template>
                                <template x-if="u.status === 'completed'">
                                    <svg class="w-5 h-5 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                </template>
                                <template x-if="u.status === 'error'">
                                    <svg class="w-5 h-5 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </template>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-slate-700 truncate" x-text="u.name"></p>
                                <template x-if="u.status === 'uploading'">
                                    <div class="mt-2 w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-indigo-600 h-1.5 rounded-full transition-all duration-300" :style="`width: ${u.progress}%`"></div>
                                    </div>
                                </template>
                                <template x-if="u.status === 'error'">
                                    <p class="text-xs text-rose-500 mt-1 truncate" x-text="u.error"></p>
                                </template>
                            </div>
                        </div>
                        <template x-if="u.status === 'uploading'">
                            <button @click.stop="cancelUpload(u.id)" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg hover:bg-slate-100 transition-colors shrink-0" title="Batal Unggah">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        <!-- Custom Right Click Context Menu -->
        <div x-show="contextMenu.show"
             x-transition.opacity.duration.200ms
             class="fixed bg-white border border-slate-200 rounded-xl shadow-2xl py-1.5 z-[100] w-48 overflow-hidden"
             :style="`left: ${contextMenu.x}px; top: ${contextMenu.y}px;`"
             x-effect="if (contextMenu.show) requestAnimationFrame(() => $el.focus())"
             @click.stop
             @keydown.escape.stop.prevent="closeContextMenu($nextTick)"
             tabindex="-1"
             role="menu"
             aria-label="Item actions"
             x-cloak>

            <template x-if="contextMenu.type === 'folder'">
                <div>
                    <button @click="dialogReturnFocus = contextMenu.returnFocus; openShareModal('folder', contextMenu.id, contextMenu.name, contextMenu.publicLinks, contextMenu.shares); contextMenu.show = false" class="w-full flex items-center px-4 py-2 text-xs text-indigo-600 font-semibold hover:bg-indigo-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                        Share & Links
                    </button>
                    <button @click="dialogReturnFocus = contextMenu.returnFocus; showRenameFolder = true; activeFolderId = contextMenu.id; activeFolderName = contextMenu.name; contextMenu.show = false" class="w-full flex items-center px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Rename
                    </button>
                    <button @click="dialogReturnFocus = contextMenu.returnFocus; showMove = true; activeFolderId = contextMenu.id; activeFolderName = contextMenu.name; activeType = 'folder'; contextMenu.show = false" class="w-full flex items-center px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        Move to...
                    </button>
                    <hr class="border-slate-100 my-1">
                    <button @click="if(confirm('Move folder and all contents to Trash?')) { $refs.deleteFolderForm.action = `/folders/${contextMenu.id}`; $refs.deleteFolderForm.submit(); }" class="w-full flex items-center px-4 py-2 text-xs text-rose-600 hover:bg-rose-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Delete
                    </button>
                </div>
            </template>

            <template x-if="contextMenu.type === 'file'">
                <div>
                    <button @click="dialogReturnFocus = contextMenu.returnFocus; openShareModal('document', contextMenu.id, contextMenu.name, contextMenu.publicLinks, contextMenu.shares); contextMenu.show = false" class="w-full flex items-center px-4 py-2 text-xs text-indigo-600 font-semibold hover:bg-indigo-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                        Share & Links
                    </button>
                    <a :href="`/documents/${contextMenu.id}`" class="w-full flex items-center px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Details
                    </a>
                    <a :href="`/documents/${contextMenu.id}/preview`" target="_blank" class="w-full flex items-center px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        Preview
                    </a>
                    <a :href="`/documents/${contextMenu.id}/download`" class="w-full flex items-center px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        Download
                    </a>
                    <hr class="border-slate-100 my-1">
                    <button @click="dialogReturnFocus = contextMenu.returnFocus; showRenameFile = true; activeFileId = contextMenu.id; activeFileName = contextMenu.name; contextMenu.show = false" class="w-full flex items-center px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Rename
                    </button>
                    <button @click="dialogReturnFocus = contextMenu.returnFocus; showMove = true; activeFileId = contextMenu.id; activeFileName = contextMenu.name; activeType = 'file'; contextMenu.show = false" class="w-full flex items-center px-4 py-2 text-xs text-slate-700 hover:bg-slate-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        Move to...
                    </button>
                    <hr class="border-slate-100 my-1">
                    <button @click="if(confirm('Move document to Trash?')) { $refs.deleteFileForm.action = `/documents/${contextMenu.id}`; $refs.deleteFileForm.submit(); }" class="w-full flex items-center px-4 py-2 text-xs text-rose-600 hover:bg-rose-50 text-left transition-colors">
                        <svg class="w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Delete
                    </button>
                </div>
            </template>
        </div>

        <form x-ref="deleteFolderForm" method="POST" class="hidden">@csrf @method('DELETE')</form>
        <form x-ref="deleteFileForm" method="POST" class="hidden">@csrf @method('DELETE')</form>
    </div>
</x-app-layout>
