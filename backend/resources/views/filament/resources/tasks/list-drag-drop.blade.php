<div>
    <style>
        .crm-task-row {
            cursor: grab;
        }
        .crm-task-row:active {
            cursor: grabbing;
        }
        .crm-task-row.is-dragging {
            opacity: 0.45;
        }
        body.crm-dragging-task .fi-tabs-item[data-tab-key]:not([data-tab-key="all"]) {
            outline: 1.5px dashed rgba(13, 116, 128, 0.45);
            outline-offset: -2px;
            transition: background-color 120ms ease, outline-color 120ms ease, transform 120ms ease;
        }
        .dark body.crm-dragging-task .fi-tabs-item[data-tab-key]:not([data-tab-key="all"]) {
            outline-color: rgba(45, 212, 191, 0.5);
        }
        .fi-tabs-item.crm-drop-hover {
            outline: 2px solid #0d7480 !important;
            background: rgba(13, 116, 128, 0.14) !important;
            transform: scale(1.03);
        }
        .dark .fi-tabs-item.crm-drop-hover {
            outline-color: #2dd4bf !important;
            background: rgba(20, 184, 166, 0.22) !important;
        }
        .crm-dnd-hint {
            margin-top: 0.75rem;
            font-size: 0.75rem;
            color: #64748b;
            text-align: center;
        }
        .dark .crm-dnd-hint {
            color: #a1a1aa;
        }
    </style>

    <div
        class="crm-dnd-hint"
        x-data="{
            draggingTaskId: null,
            droppableTabs: ['backlog', 'open', 'overdue', 'review', 'shared', 'done'],
            init() {
                this.markRows();
                this._observer = new MutationObserver(() => this.markRows());
                const root = this.$root.closest('[wire\\:id]') || document.body;
                this._observer.observe(root, { childList: true, subtree: true });

                this._onDragStart = (e) => {
                    const row = e.target.closest('tr.crm-task-row');
                    if (!row) return;
                    const match = row.className.match(/crm-task-id-(\d+)/);
                    if (!match) return;
                    this.draggingTaskId = parseInt(match[1], 10);
                    row.classList.add('is-dragging');
                    document.body.classList.add('crm-dragging-task');
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', match[1]);
                    }
                };

                this._onDragEnd = () => {
                    this.cleanup();
                };

                this._onDragOver = (e) => {
                    if (!this.draggingTaskId) return;
                    const tab = e.target.closest('button.fi-tabs-item[data-tab-key]');
                    if (!tab || !this.droppableTabs.includes(tab.dataset.tabKey)) return;
                    e.preventDefault();
                    if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                    document.querySelectorAll('.fi-tabs-item.crm-drop-hover').forEach((el) => {
                        if (el !== tab) el.classList.remove('crm-drop-hover');
                    });
                    tab.classList.add('crm-drop-hover');
                };

                this._onDragLeave = (e) => {
                    const tab = e.target.closest('button.fi-tabs-item[data-tab-key]');
                    if (tab && !tab.contains(e.relatedTarget)) {
                        tab.classList.remove('crm-drop-hover');
                    }
                };

                this._onDrop = (e) => {
                    if (!this.draggingTaskId) return;
                    const tab = e.target.closest('button.fi-tabs-item[data-tab-key]');
                    if (!tab || !this.droppableTabs.includes(tab.dataset.tabKey)) return;
                    e.preventDefault();
                    e.stopPropagation();
                    const taskId = this.draggingTaskId;
                    const tabKey = tab.dataset.tabKey;
                    this.cleanup();
                    $wire.moveTaskToTab(taskId, tabKey);
                };

                document.addEventListener('dragstart', this._onDragStart);
                document.addEventListener('dragend', this._onDragEnd);
                document.addEventListener('dragover', this._onDragOver);
                document.addEventListener('dragleave', this._onDragLeave);
                document.addEventListener('drop', this._onDrop);
            },
            markRows() {
                document.querySelectorAll('tr.crm-task-row').forEach((row) => {
                    if (row.getAttribute('draggable') !== 'true') {
                        row.setAttribute('draggable', 'true');
                    }
                    row.querySelectorAll('a').forEach((a) => {
                        if (a.getAttribute('draggable') !== 'false') {
                            a.setAttribute('draggable', 'false');
                        }
                    });
                });
            },
            cleanup() {
                this.draggingTaskId = null;
                document.body.classList.remove('crm-dragging-task');
                document.querySelectorAll('tr.crm-task-row.is-dragging').forEach((r) => r.classList.remove('is-dragging'));
                document.querySelectorAll('.fi-tabs-item.crm-drop-hover').forEach((t) => t.classList.remove('crm-drop-hover'));
            },
            destroy() {
                this._observer?.disconnect();
                document.removeEventListener('dragstart', this._onDragStart);
                document.removeEventListener('dragend', this._onDragEnd);
                document.removeEventListener('dragover', this._onDragOver);
                document.removeEventListener('dragleave', this._onDragLeave);
                document.removeEventListener('drop', this._onDrop);
                this.cleanup();
            }
        }"
    >
        Подсказка: перетащите любую строку таблицы мышью прямо на вкладку сверху («Бэклог», «Открытые», «Просроченные», «На проверке», «Общие, не взяты», «Выполненные»), чтобы перенести задачу.
    </div>
</div>
