<x-filament-panels::page>
    <style>
        .kb-wrap {
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
        }
        .kb-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            border-radius: 0.75rem;
            background: #ffffff;
            border: 1px solid #e2e8f0;
        }
        .dark .kb-toolbar {
            background: #18181b;
            border-color: #27272a;
        }
        .kb-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.375rem;
        }
        .kb-tab {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.375rem 0.75rem;
            border-radius: 0.5rem;
            font-size: 0.8125rem;
            font-weight: 500;
            color: #475569;
            background: transparent;
            border: 1px solid transparent;
            cursor: pointer;
            transition: background 120ms ease, color 120ms ease;
        }
        .kb-tab:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
        .kb-tab.is-active {
            background: rgba(13, 116, 128, 0.1);
            color: #0d7480;
            border-color: rgba(13, 116, 128, 0.25);
        }
        .dark .kb-tab {
            color: #a1a1aa;
        }
        .dark .kb-tab:hover {
            background: #27272a;
            color: #f4f4f5;
        }
        .dark .kb-tab.is-active {
            background: rgba(20, 184, 166, 0.16);
            color: #5eead4;
            border-color: rgba(45, 212, 191, 0.3);
        }
        .kb-tab.is-drop-ready {
            border-style: dashed;
            border-color: rgba(13, 116, 128, 0.45);
        }
        .dark .kb-tab.is-drop-ready {
            border-color: rgba(45, 212, 191, 0.5);
        }
        .kb-tab.is-drop-over {
            border-style: solid !important;
            border-color: #0d7480 !important;
            background: rgba(13, 116, 128, 0.16) !important;
            color: #0d7480 !important;
            transform: scale(1.03);
        }
        .dark .kb-tab.is-drop-over {
            border-color: #2dd4bf !important;
            background: rgba(20, 184, 166, 0.24) !important;
            color: #5eead4 !important;
        }
        .kb-badge-danger {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.25rem;
            padding: 0 0.35rem;
            height: 1.125rem;
            border-radius: 9999px;
            font-size: 0.6875rem;
            font-weight: 600;
            background: #fee2e2;
            color: #b91c1c;
        }
        .dark .kb-badge-danger {
            background: rgba(239, 68, 68, 0.2);
            color: #fca5a5;
        }
        .kb-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }
        .kb-input,
        .kb-select {
            height: 2.125rem;
            padding: 0 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #0f172a;
            font-size: 0.8125rem;
            outline: none;
        }
        .kb-input:focus,
        .kb-select:focus {
            border-color: #0d7480;
            box-shadow: 0 0 0 2px rgba(13, 116, 128, 0.15);
        }
        .dark .kb-input,
        .dark .kb-select {
            background: #09090b;
            border-color: #3f3f46;
            color: #f4f4f5;
        }
        .kb-hint {
            font-size: 0.75rem;
            color: #64748b;
            margin-top: -0.5rem;
        }
        .dark .kb-hint {
            color: #a1a1aa;
        }
        .kb-board {
            display: grid;
            grid-template-columns: repeat(6, minmax(220px, 1fr));
            gap: 0.875rem;
            overflow-x: auto;
            padding-bottom: 0.5rem;
            align-items: start;
        }
        .kb-col {
            display: flex;
            flex-direction: column;
            min-height: 24rem;
            border-radius: 0.875rem;
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            overflow: hidden;
            transition: border-color 140ms ease, background-color 140ms ease, box-shadow 140ms ease;
        }
        .dark .kb-col {
            background: #141417;
            border-color: #27272a;
        }
        .kb-col.is-over {
            border-color: #0d7480;
            border-style: dashed;
            background: rgba(13, 116, 128, 0.06);
            box-shadow: 0 0 0 3px rgba(13, 116, 128, 0.12);
        }
        .dark .kb-col.is-over {
            border-color: #2dd4bf;
            background: rgba(20, 184, 166, 0.1);
        }
        .kb-col-bar {
            height: 3px;
            width: 100%;
        }
        .kb-col-bar--primary { background: #0d7480; }
        .kb-col-bar--gray { background: #94a3b8; }
        .kb-col-bar--info { background: #0284c7; }
        .kb-col-bar--warning { background: #d97706; }
        .kb-col-bar--success { background: #059669; }
        .kb-col-bar--danger { background: #dc2626; }
        .kb-col-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.75rem 0.875rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .dark .kb-col-head {
            border-color: #27272a;
        }
        .kb-col-title {
            font-size: 0.875rem;
            font-weight: 600;
            color: #0f172a;
        }
        .dark .kb-col-title {
            color: #f4f4f5;
        }
        .kb-col-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.5rem;
            height: 1.375rem;
            padding: 0 0.4rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #e2e8f0;
            color: #334155;
        }
        .dark .kb-col-count {
            background: #27272a;
            color: #d4d4d8;
        }
        .kb-col-body {
            display: flex;
            flex-direction: column;
            gap: 0.625rem;
            padding: 0.625rem;
            flex: 1;
        }
        .kb-empty {
            margin: auto 0;
            padding: 1.5rem 0.75rem;
            text-align: center;
            font-size: 0.75rem;
            color: #94a3b8;
            border: 1px dashed #cbd5e1;
            border-radius: 0.625rem;
        }
        .dark .kb-empty {
            color: #71717a;
            border-color: #3f3f46;
        }
        .kb-card {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            padding: 0.75rem;
            border-radius: 0.625rem;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            cursor: grab;
            transition: transform 120ms ease, box-shadow 120ms ease, opacity 120ms ease, border-color 120ms ease;
        }
        .kb-card:hover {
            border-color: #94a3b8;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
            transform: translateY(-1px);
        }
        .kb-card:active {
            cursor: grabbing;
        }
        .kb-card.is-dragging {
            opacity: 0.45;
            border-style: dashed;
            border-color: #0d7480;
        }
        .kb-card.is-locked {
            cursor: default;
        }
        .dark .kb-card {
            background: #1c1c21;
            border-color: #2e2e36;
        }
        .dark .kb-card:hover {
            border-color: #52525b;
        }
        .kb-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.375rem;
            flex-wrap: wrap;
        }
        .kb-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.125rem 0.45rem;
            border-radius: 0.375rem;
            font-size: 0.6875rem;
            font-weight: 600;
        }
        .kb-pill--gray { background: #f1f5f9; color: #475569; }
        .kb-pill--info { background: #e0f2fe; color: #0369a1; }
        .kb-pill--warning { background: #fef3c7; color: #b45309; }
        .kb-pill--danger { background: #fee2e2; color: #b91c1c; }
        .dark .kb-pill--gray { background: #27272a; color: #d4d4d8; }
        .dark .kb-pill--info { background: rgba(14, 165, 233, 0.2); color: #7dd3fc; }
        .dark .kb-pill--warning { background: rgba(245, 158, 11, 0.2); color: #fcd34d; }
        .dark .kb-pill--danger { background: rgba(239, 68, 68, 0.2); color: #fca5a5; }
        .kb-card-title {
            font-size: 0.875rem;
            font-weight: 600;
            line-height: 1.35;
            color: #0f172a;
            text-decoration: none;
            word-break: break-word;
        }
        .kb-card-title:hover {
            color: #0d7480;
            text-decoration: underline;
        }
        .dark .kb-card-title {
            color: #f4f4f5;
        }
        .dark .kb-card-title:hover {
            color: #5eead4;
        }
        .kb-card-meta {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            font-size: 0.75rem;
            color: #64748b;
        }
        .dark .kb-card-meta {
            color: #a1a1aa;
        }
        .kb-card-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding-top: 0.5rem;
            border-top: 1px solid #f1f5f9;
            font-size: 0.75rem;
            color: #64748b;
        }
        .dark .kb-card-foot {
            border-color: #27272a;
            color: #a1a1aa;
        }
        .kb-due-overdue {
            color: #dc2626;
            font-weight: 600;
        }
        .dark .kb-due-overdue {
            color: #f87171;
        }
        .kb-counts {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
    </style>

    @php($columns = $this->getColumns())
    @php($overdueCount = $this->getOverdueCount())

    <div
        class="kb-wrap"
        x-data="{
            draggingId: null,
            draggingFrom: null,
            overStatus: null,
            overBucket: null,
            startDrag(event, id, status) {
                this.draggingId = id;
                this.draggingFrom = status;
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(id));
            },
            endDrag() {
                this.draggingId = null;
                this.draggingFrom = null;
                this.overStatus = null;
                this.overBucket = null;
            },
            dropOn(status) {
                const id = this.draggingId;
                const from = this.draggingFrom;
                this.endDrag();
                if (id && status && from !== status) {
                    $wire.moveTask(id, status);
                }
            },
            dropOnBucket(bucket) {
                const id = this.draggingId;
                this.endDrag();
                if (id && bucket) {
                    $wire.moveTaskToBucket(id, bucket);
                }
            }
        }"
    >
        <div class="kb-toolbar">
            <div class="kb-tabs">
                <button
                    type="button"
                    wire:click="$set('scope', 'all')"
                    class="kb-tab {{ $scope === 'all' ? 'is-active' : '' }}"
                    :class="{ 'is-drop-ready': draggingId !== null, 'is-drop-over': overBucket === 'all' }"
                    x-on:dragover.prevent="if (draggingId) overBucket = 'all'"
                    x-on:dragleave="if (!$el.contains($event.relatedTarget)) overBucket = null"
                    x-on:drop.prevent="dropOnBucket('all')"
                    title="Перетащите просроченную задачу сюда, чтобы снять просрочку (срок на завтра)"
                >
                    Все
                </button>
                <button
                    type="button"
                    wire:click="$set('scope', 'overdue')"
                    class="kb-tab {{ $scope === 'overdue' ? 'is-active' : '' }}"
                    :class="{ 'is-drop-ready': draggingId !== null, 'is-drop-over': overBucket === 'overdue' }"
                    x-on:dragover.prevent="if (draggingId) overBucket = 'overdue'"
                    x-on:dragleave="if (!$el.contains($event.relatedTarget)) overBucket = null"
                    x-on:drop.prevent="dropOnBucket('overdue')"
                    title="Перетащите задачу сюда, чтобы отметить просроченной"
                >
                    Просроченные
                    @if ($overdueCount > 0)
                        <span class="kb-badge-danger">{{ $overdueCount }}</span>
                    @endif
                </button>
                <button
                    type="button"
                    wire:click="$set('scope', 'shared')"
                    class="kb-tab {{ $scope === 'shared' ? 'is-active' : '' }}"
                    :class="{ 'is-drop-ready': draggingId !== null, 'is-drop-over': overBucket === 'shared' }"
                    x-on:dragover.prevent="if (draggingId) overBucket = 'shared'"
                    x-on:dragleave="if (!$el.contains($event.relatedTarget)) overBucket = null"
                    x-on:drop.prevent="dropOnBucket('shared')"
                    title="Перетащите задачу сюда, чтобы вернуть в общие задачи команды"
                >
                    Общие, не взяты
                </button>
                <button
                    type="button"
                    wire:click="$set('scope', 'mine')"
                    class="kb-tab {{ $scope === 'mine' ? 'is-active' : '' }}"
                    :class="{ 'is-drop-ready': draggingId !== null, 'is-drop-over': overBucket === 'mine' }"
                    x-on:dragover.prevent="if (draggingId) overBucket = 'mine'"
                    x-on:dragleave="if (!$el.contains($event.relatedTarget)) overBucket = null"
                    x-on:drop.prevent="dropOnBucket('mine')"
                    title="Перетащите задачу сюда, чтобы назначить её на себя"
                >
                    Мои
                </button>
            </div>

            <div class="kb-controls">
                <select wire:model.live="priority" class="kb-select" aria-label="Приоритет">
                    @foreach ($this->getPriorityOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Поиск по названию..."
                    class="kb-input"
                />
            </div>
        </div>

        <div class="kb-hint">
            Перетащите карточку в любую колонку (смена статуса туда и обратно) или прямо на вкладки сверху: «Просроченные», «Общие, не взяты», «Мои» (или на «Все», чтобы снять просрочку).
        </div>

        <div class="kb-board">
            @foreach ($columns as $column)
                @php($status = $column['status'])
                @php($statusValue = $status->value)
                @php($tasks = $column['tasks'])
                <div
                    class="kb-col"
                    :class="{ 'is-over': overStatus === '{{ $statusValue }}' }"
                    x-on:dragover.prevent="overStatus = '{{ $statusValue }}'"
                    x-on:dragleave="if (!$el.contains($event.relatedTarget)) overStatus = null"
                    x-on:drop.prevent="dropOn('{{ $statusValue }}')"
                    data-status="{{ $statusValue }}"
                >
                    <div class="kb-col-bar kb-col-bar--{{ $status->getColor() }}"></div>
                    <div class="kb-col-head">
                        <span class="kb-col-title">{{ $status->getLabel() }}</span>
                        <span class="kb-col-count">{{ $tasks->count() }}</span>
                    </div>

                    <div class="kb-col-body">
                        @forelse ($tasks as $task)
                            @php($movable = $this->canMove($task))
                            <article
                                wire:key="kb-task-{{ $task->id }}"
                                class="kb-card {{ $movable ? '' : 'is-locked' }}"
                                :class="{ 'is-dragging': draggingId === {{ $task->id }} }"
                                draggable="{{ $movable ? 'true' : 'false' }}"
                                @if ($movable)
                                    x-on:dragstart="startDrag($event, {{ $task->id }}, '{{ $statusValue }}')"
                                    x-on:dragend="endDrag()"
                                @endif
                            >
                                <div class="kb-card-top">
                                    <span class="kb-pill kb-pill--{{ $task->priority->getColor() }}">
                                        {{ $task->priority->getLabel() }}
                                    </span>
                                    @if ($task->isOverdue())
                                        <span class="kb-pill kb-pill--danger">Просрочена</span>
                                    @elseif ($task->isRelevanceExpired())
                                        <span class="kb-pill kb-pill--warning">Проверить актуальность</span>
                                    @endif
                                </div>

                                <a href="{{ $this->taskUrl($task) }}" class="kb-card-title" draggable="false">
                                    {{ $task->title }}
                                </a>

                                <div class="kb-card-meta">
                                    <span>
                                        @if ($task->assignee)
                                            {{ $task->assignee->name }}
                                        @else
                                            Общая задача
                                        @endif
                                        @if ($task->team)
                                            · {{ $task->team->name }}
                                        @endif
                                    </span>
                                </div>

                                <div class="kb-card-foot">
                                    <span class="{{ $task->isOverdue() ? 'kb-due-overdue' : '' }}">
                                        @if ($task->isBacklog())
                                            @if ($task->relevant_until)
                                                Актуально до {{ $task->relevant_until->format('d.m.Y') }}
                                            @else
                                                Без срока
                                            @endif
                                        @elseif ($task->due_at)
                                            {{ $task->due_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
                                        @else
                                            Без дедлайна
                                        @endif
                                    </span>
                                    <span class="kb-counts">
                                        @if ($task->comments_count > 0)
                                            <span title="Комментарии">💬 {{ $task->comments_count }}</span>
                                        @endif
                                        @if ($task->attachments_count > 0)
                                            <span title="Вложения">📎 {{ $task->attachments_count }}</span>
                                        @endif
                                    </span>
                                </div>
                            </article>
                        @empty
                            <div class="kb-empty">
                                Перетащите задачу сюда
                            </div>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
