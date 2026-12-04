import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../models/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../util/format.dart';
import '../widgets/badges.dart';
import '../widgets/states.dart';
import '../widgets/surface.dart';
import 'task_detail_screen.dart';
import 'task_form_screen.dart';

/// Content width of the task list on desktop, where rows become a table.
const double _listWidth = 1080;

/// Table rows need ~560px of fixed columns plus a readable title, so they start
/// above the rail breakpoint (900); narrower windows keep the cards.
bool _isWide(BuildContext context) => MediaQuery.sizeOf(context).width >= 1024;

/// Tabs: my tasks, team tasks anyone can take, and (for managers) everything visible.
class TaskListScreen extends StatefulWidget {
  const TaskListScreen({super.key, this.refreshTrigger = 0});

  final int refreshTrigger;

  @override
  State<TaskListScreen> createState() => _TaskListScreenState();
}

class _TaskListScreenState extends State<TaskListScreen> {
  int _revision = 0;

  void _refreshAll() {
    if (mounted) setState(() => _revision++);
  }

  Future<void> _create() async {
    final created = await Navigator.of(context).push<Task>(MaterialPageRoute(builder: (_) => const TaskFormScreen()));
    if (created == null || !mounted) return;
    _refreshAll();
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => TaskDetailScreen(taskId: created.id)));
    if (mounted) _refreshAll();
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<Session>().user!;
    final tabs = [('mine', 'Мои'), ('shared', 'Общие'), if (user.canManageTasks) ('all', 'Все')];
    final wide = _isWide(context);

    return DefaultTabController(
      length: tabs.length,
      child: Scaffold(
        appBar: AppBar(
          titleSpacing: 0,
          title: PageTitle(
            'Задачи',
            maxWidth: _listWidth,
            trailing: wide && user.canManageTasks
                ? FilledButton.icon(
                    onPressed: _create,
                    icon: const Icon(Icons.add, size: 18),
                    label: const Text('Новая задача'),
                  )
                : null,
          ),
          bottom: PreferredSize(
            preferredSize: const Size.fromHeight(46),
            child: Readable(
              maxWidth: _listWidth,
              child: TabBar(isScrollable: true, tabs: [for (final t in tabs) Tab(text: t.$2, height: 46)]),
            ),
          ),
        ),
        body: TabBarView(
          children: [
            for (final t in tabs)
              TaskList(
                key: PageStorageKey(t.$1),
                scope: t.$1,
                refreshTrigger: widget.refreshTrigger + _revision,
                onChanged: _refreshAll,
              ),
          ],
        ),
        floatingActionButton: user.canManageTasks && !wide
            ? FloatingActionButton.extended(
                icon: const Icon(Icons.add),
                label: const Text('Новая задача'),
                onPressed: _create,
              )
            : null,
      ),
    );
  }
}

class TaskList extends StatefulWidget {
  const TaskList({super.key, required this.scope, this.refreshTrigger = 0, this.onChanged});

  final String scope;
  final int refreshTrigger;
  final VoidCallback? onChanged;

  @override
  State<TaskList> createState() => _TaskListState();
}

class _TaskListState extends State<TaskList> with AutomaticKeepAliveClientMixin {
  final List<Task> _tasks = [];
  final _searchController = TextEditingController();
  TaskStatus? _status;
  bool _overdueOnly = false;
  String _search = '';
  Timer? _searchDebounce;
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _page = 1;
  bool _hasMore = false;

  /// Bumped per request so a slow response for an old filter is dropped.
  int _generation = 0;

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void didUpdateWidget(covariant TaskList oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.refreshTrigger != widget.refreshTrigger) {
      _load();
    }
  }

  @override
  void dispose() {
    _searchDebounce?.cancel();
    _searchController.dispose();
    super.dispose();
  }

  void _onSearch(String value) {
    _searchDebounce?.cancel();
    _searchDebounce = Timer(const Duration(milliseconds: 300), () {
      if (!mounted || value.trim() == _search) return;
      setState(() => _search = value.trim());
      _load(reset: true);
    });
  }

  void _clearSearch() {
    _searchDebounce?.cancel();
    _searchController.clear();
    if (_search.isEmpty) return;
    setState(() => _search = '');
    _load(reset: true);
  }

  Future<void> _load({bool more = false, bool reset = false}) async {
    final api = context.read<Session>().api;
    final generation = ++_generation;
    setState(() {
      // A new filter must not show the previous filter's tasks while loading.
      if (reset) _tasks.clear();
      if (more) {
        _loadingMore = true;
      } else {
        _loading = _tasks.isEmpty;
        _error = null;
      }
    });
    try {
      final page = await api.tasks(
        scope: widget.scope,
        status: _status,
        overdueOnly: _overdueOnly,
        search: _search.isEmpty ? null : _search,
        page: more ? _page + 1 : 1,
      );
      if (!mounted || generation != _generation) return;
      setState(() {
        if (!more) _tasks.clear();
        _tasks.addAll(page.items);
        _page = page.currentPage;
        _hasMore = page.hasMore;
      });
    } on ApiException catch (e) {
      if (!mounted || generation != _generation) return;
      setState(() => _error = e.message);
      // With tasks still on screen the error view is hidden, so say it here.
      if (_tasks.isNotEmpty) showError(context, e);
    } finally {
      if (mounted && generation == _generation) {
        setState(() {
          _loading = false;
          _loadingMore = false;
        });
      }
    }
  }

  Future<void> _open(Task task) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => TaskDetailScreen(taskId: task.id)));
    if (!mounted) return;
    if (widget.onChanged != null) {
      widget.onChanged!();
    } else {
      _load();
    }
  }

  void _setFilter({TaskStatus? status, bool clearStatus = false, bool? overdue}) {
    setState(() {
      if (clearStatus || status != null) _status = status;
      if (overdue != null) _overdueOnly = overdue;
    });
    _load(reset: true);
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final wide = _isWide(context);
    final statusFilter = _StatusFilter(
      value: _status,
      onChanged: (s) => s == null ? _setFilter(clearStatus: true) : _setFilter(status: s),
    );
    final overdueChip = FilterChip(
      label: const Text('Просроченные'),
      selected: _overdueOnly,
      onSelected: (v) => _setFilter(overdue: v),
    );
    final search = _SearchField(controller: _searchController, onChanged: _onSearch, onClear: _clearSearch);
    return Column(
      children: [
        Readable(
          maxWidth: _listWidth,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            child: wide
                ? Row(
                    children: [
                      statusFilter,
                      const SizedBox(width: 8),
                      overdueChip,
                      const Spacer(),
                      SizedBox(width: 280, child: search),
                    ],
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      search,
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [statusFilter, overdueChip],
                      ),
                    ],
                  ),
          ),
        ),
        Expanded(child: _body(wide)),
      ],
    );
  }

  Widget _body(bool wide) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null && _tasks.isEmpty) return ErrorView(message: _error!, onRetry: _load);

    final me = context.read<Session>().user!.id;
    final groups = groupByDue(
      _tasks,
      due: (t) => t.dueAt,
      closed: (t) => t.status == TaskStatus.done || t.status == TaskStatus.cancelled,
      overdue: (t) => t.isOverdue,
    );
    final danger = CrmColors.of(context).danger;
    final filtered = _search.isNotEmpty || _status != null || _overdueOnly;

    return RefreshIndicator(
      onRefresh: _load,
      child: _tasks.isEmpty
          ? EmptyView(
              message: filtered
                  ? 'Ничего не найдено'
                  : widget.scope == 'shared'
                  ? 'Свободных задач команды нет'
                  : 'Задач нет',
              hint: filtered
                  ? 'Попробуйте изменить поиск или фильтры'
                  : widget.scope == 'shared'
                  ? 'Новые общие задачи появятся здесь и в уведомлениях'
                  : null,
              icon: filtered ? Icons.search_off : Icons.task_alt,
            )
          : ListView(
              padding: EdgeInsets.fromLTRB(0, 12, 0, wide ? 32 : 96),
              children: [
                if (wide)
                  Readable(
                    maxWidth: _listWidth,
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: const _TableHeader(),
                  ),
                for (final (group, tasks) in groups)
                  Readable(
                    maxWidth: _listWidth,
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: 20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          SectionHeader(
                            group.label,
                            count: tasks.length,
                            color: group == DueGroup.overdue ? danger : null,
                          ),
                          if (wide)
                            _TaskTable(tasks: tasks, onOpen: _open)
                          else
                            for (final t in tasks)
                              Padding(
                                padding: const EdgeInsets.only(bottom: 8),
                                child: TaskCard(task: t, showAssignee: t.assignee?.id != me, onTap: () => _open(t)),
                              ),
                        ],
                      ),
                    ),
                  ),
                if (_hasMore)
                  Center(
                    child: _loadingMore
                        ? const Padding(padding: EdgeInsets.all(12), child: CircularProgressIndicator())
                        : OutlinedButton(onPressed: () => _load(more: true), child: const Text('Показать ещё')),
                  ),
              ],
            ),
    );
  }
}

class _SearchField extends StatelessWidget {
  const _SearchField({required this.controller, required this.onChanged, required this.onClear});

  final TextEditingController controller;
  final ValueChanged<String> onChanged;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    final muted = CrmColors.of(context).muted;
    return ValueListenableBuilder<TextEditingValue>(
      valueListenable: controller,
      builder: (context, value, _) => TextField(
        key: const Key('task-search-field'),
        controller: controller,
        onChanged: onChanged,
        textInputAction: TextInputAction.search,
        decoration: InputDecoration(
          hintText: 'Поиск по названию',
          isDense: true,
          prefixIcon: Icon(Icons.search, size: 20, color: muted),
          prefixIconConstraints: const BoxConstraints(minWidth: 40),
          suffixIcon: value.text.isEmpty
              ? null
              : IconButton(
                  key: const Key('task-search-clear'),
                  tooltip: 'Очистить',
                  icon: Icon(Icons.close, size: 18, color: muted),
                  onPressed: onClear,
                ),
        ),
      ),
    );
  }
}

/// Fixed column widths shared by the header and every row of [_TaskTable].
const double _colStatus = 132;
const double _colPriority = 116;
const double _colAssignee = 204;
const double _colDue = 124;
const EdgeInsets _rowPadding = EdgeInsets.symmetric(horizontal: 16);

class _TableHeader extends StatelessWidget {
  const _TableHeader();

  @override
  Widget build(BuildContext context) {
    final style = Theme.of(context).textTheme.labelMedium;
    return Padding(
      padding: _rowPadding.add(const EdgeInsets.only(bottom: 10)),
      child: Row(
        children: [
          Expanded(child: Text('Задача', style: style)),
          SizedBox(
            width: _colStatus,
            child: Text('Статус', style: style),
          ),
          SizedBox(
            width: _colPriority,
            child: Text('Приоритет', style: style),
          ),
          SizedBox(
            width: _colAssignee,
            child: Text('Ответственный', style: style),
          ),
          SizedBox(
            width: _colDue,
            child: Text('Срок', style: style, textAlign: TextAlign.right),
          ),
        ],
      ),
    );
  }
}

/// One due-date group as a single bordered table: denser than cards on desktop.
class _TaskTable extends StatelessWidget {
  const _TaskTable({required this.tasks, required this.onOpen});

  final List<Task> tasks;
  final ValueChanged<Task> onOpen;

  @override
  Widget build(BuildContext context) {
    final c = CrmColors.of(context);
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: c.card,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: c.border),
      ),
      child: Material(
        type: MaterialType.transparency,
        child: Column(
          children: [
            for (var i = 0; i < tasks.length; i++) ...[
              if (i > 0) Divider(height: 1, thickness: 1, color: c.border),
              _TaskRow(task: tasks[i], onTap: () => onOpen(tasks[i])),
            ],
          ],
        ),
      ),
    );
  }
}

class _TaskRow extends StatelessWidget {
  const _TaskRow({required this.task, required this.onTap});

  final Task task;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    final closed = task.status == TaskStatus.done || task.status == TaskStatus.cancelled;
    final who = task.assignee?.name;

    return InkWell(
      onTap: onTap,
      hoverColor: theme.colorScheme.primary.withValues(alpha: 0.04),
      child: Padding(
        padding: _rowPadding.add(const EdgeInsets.symmetric(vertical: 13)),
        child: Row(
          children: [
            Expanded(
              child: Row(
                children: [
                  Flexible(
                    child: Text(
                      task.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleSmall?.copyWith(
                        fontWeight: FontWeight.w500,
                        color: closed ? c.muted : null,
                        decoration: task.status == TaskStatus.cancelled ? TextDecoration.lineThrough : null,
                      ),
                    ),
                  ),
                  if (task.commentsCount > 0) _Counter(Icons.chat_bubble_outline, task.commentsCount),
                  if (task.attachmentsCount > 0) _Counter(Icons.attach_file, task.attachmentsCount),
                  const SizedBox(width: 12),
                ],
              ),
            ),
            SizedBox(
              width: _colStatus,
              child: Align(alignment: Alignment.centerLeft, child: StatusPill(task.status)),
            ),
            SizedBox(
              width: _colPriority,
              child: Align(alignment: Alignment.centerLeft, child: PriorityMark(task.priority)),
            ),
            SizedBox(
              width: _colAssignee,
              child: Padding(
                padding: const EdgeInsets.only(right: 12),
                child: task.isShared || who == null
                    ? Row(
                        children: [
                          Icon(Icons.groups_outlined, size: 18, color: theme.colorScheme.primary),
                          const SizedBox(width: 8),
                          Flexible(
                            child: Text(
                              task.team != null ? 'Общая · ${task.team!.name}' : 'Общая',
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.primary),
                            ),
                          ),
                        ],
                      )
                    : Row(
                        children: [
                          Avatar(who, size: 22),
                          const SizedBox(width: 8),
                          Flexible(
                            child: Text(who, overflow: TextOverflow.ellipsis, style: theme.textTheme.bodySmall),
                          ),
                        ],
                      ),
              ),
            ),
            SizedBox(
              width: _colDue,
              child: Text(
                formatDue(task.dueAt),
                textAlign: TextAlign.right,
                style: metaStyle(
                  context,
                  color: task.isOverdue ? c.danger : c.muted,
                  weight: task.isOverdue ? FontWeight.w500 : FontWeight.w400,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// "Статус: все ▾" chip that opens a menu instead of a row of chips that
/// overflows on phones.
class _StatusFilter extends StatelessWidget {
  const _StatusFilter({required this.value, required this.onChanged});

  final TaskStatus? value;
  final ValueChanged<TaskStatus?> onChanged;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final c = CrmColors.of(context);
    final active = value != null;
    return PopupMenuButton<TaskStatus?>(
      tooltip: 'Фильтр по статусу',
      position: PopupMenuPosition.under,
      onSelected: onChanged,
      itemBuilder: (_) => [
        const PopupMenuItem(value: null, child: Text('Все статусы')),
        for (final s in TaskStatus.values)
          PopupMenuItem(
            value: s,
            child: Row(
              children: [
                Container(
                  width: 8,
                  height: 8,
                  decoration: BoxDecoration(color: statusColor(s, context), shape: BoxShape.circle),
                ),
                const SizedBox(width: 10),
                Text(s.label),
              ],
            ),
          ),
      ],
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 150),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
        decoration: BoxDecoration(
          color: active ? scheme.primaryContainer : c.card,
          borderRadius: BorderRadius.circular(999),
          border: Border.all(color: active ? Colors.transparent : c.border),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              active ? value!.label : 'Все статусы',
              style: TextStyle(
                fontWeight: FontWeight.w500,
                fontSize: 13,
                color: active ? scheme.onPrimaryContainer : scheme.onSurface,
              ),
            ),
            const SizedBox(width: 2),
            Icon(Icons.expand_more, size: 18, color: active ? scheme.onPrimaryContainer : c.muted),
          ],
        ),
      ),
    );
  }
}

class TaskCard extends StatelessWidget {
  const TaskCard({super.key, required this.task, required this.onTap, this.showAssignee = true});

  final Task task;
  final VoidCallback onTap;

  /// Hidden on the employee's own tasks, where it would always be their name.
  final bool showAssignee;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    final closed = task.status == TaskStatus.done || task.status == TaskStatus.cancelled;
    final dueColor = task.isOverdue ? c.danger : c.muted;
    final who = task.assignee?.name ?? (task.team != null ? 'Команда «${task.team!.name}»' : null);

    return HoverCard(
      onTap: onTap,
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  task.title,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleMedium?.copyWith(
                    color: closed ? c.muted : null,
                    decoration: task.status == TaskStatus.cancelled ? TextDecoration.lineThrough : null,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Padding(
                padding: const EdgeInsets.only(top: 3),
                child: Text(
                  formatDue(task.dueAt),
                  style: metaStyle(
                    context,
                    color: dueColor,
                    weight: task.isOverdue ? FontWeight.w500 : FontWeight.w400,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Expanded(
                child: Wrap(
                  spacing: 10,
                  runSpacing: 6,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    StatusPill(task.status),
                    PriorityMark(task.priority),
                    if (task.isShared)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.groups_outlined, size: 16, color: theme.colorScheme.primary),
                          const SizedBox(width: 3),
                          Text('Общая', style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.primary)),
                        ],
                      ),
                  ],
                ),
              ),
              if (task.commentsCount > 0) _Counter(Icons.chat_bubble_outline, task.commentsCount),
              if (task.attachmentsCount > 0) _Counter(Icons.attach_file, task.attachmentsCount),
            ],
          ),
          if (showAssignee && who != null && !task.isShared) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                Avatar(who, size: 20),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(who, style: theme.textTheme.bodySmall, overflow: TextOverflow.ellipsis),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

class _Counter extends StatelessWidget {
  const _Counter(this.icon, this.value);

  final IconData icon;
  final int value;

  @override
  Widget build(BuildContext context) {
    final muted = CrmColors.of(context).muted;
    return Padding(
      padding: const EdgeInsets.only(left: 10),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 14, color: muted),
          const SizedBox(width: 3),
          Text('$value', style: monoStyle(context, size: 12)),
        ],
      ),
    );
  }
}
