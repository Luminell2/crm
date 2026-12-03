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

/// Tabs: my tasks, team tasks anyone can take, and (for managers) everything visible.
class TaskListScreen extends StatelessWidget {
  const TaskListScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final user = context.watch<Session>().user!;
    final tabs = [('mine', 'Мои'), ('shared', 'Общие'), if (user.canManageTasks) ('all', 'Все')];

    return DefaultTabController(
      length: tabs.length,
      child: Scaffold(
        appBar: AppBar(
          titleSpacing: 0,
          title: const PageTitle('Задачи'),
          bottom: PreferredSize(
            preferredSize: const Size.fromHeight(46),
            child: Readable(
              child: TabBar(isScrollable: true, tabs: [for (final t in tabs) Tab(text: t.$2, height: 46)]),
            ),
          ),
        ),
        body: TabBarView(
          children: [for (final t in tabs) TaskList(key: PageStorageKey(t.$1), scope: t.$1)],
        ),
        floatingActionButton: user.canManageTasks
            ? FloatingActionButton.extended(
                icon: const Icon(Icons.add),
                label: const Text('Новая задача'),
                onPressed: () async {
                  final created = await Navigator.of(
                    context,
                  ).push<Task>(MaterialPageRoute(builder: (_) => const TaskFormScreen()));
                  if (created != null && context.mounted) {
                    Navigator.of(context).push(MaterialPageRoute(builder: (_) => TaskDetailScreen(taskId: created.id)));
                  }
                },
              )
            : null,
      ),
    );
  }
}

class TaskList extends StatefulWidget {
  const TaskList({super.key, required this.scope});

  final String scope;

  @override
  State<TaskList> createState() => _TaskListState();
}

class _TaskListState extends State<TaskList> with AutomaticKeepAliveClientMixin {
  final List<Task> _tasks = [];
  TaskStatus? _status;
  bool _overdueOnly = false;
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
    if (mounted) _load();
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
    return Column(
      children: [
        Readable(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            child: Row(
              children: [
                _StatusFilter(
                  value: _status,
                  onChanged: (s) => s == null ? _setFilter(clearStatus: true) : _setFilter(status: s),
                ),
                const SizedBox(width: 8),
                FilterChip(
                  label: const Text('Просроченные'),
                  selected: _overdueOnly,
                  onSelected: (v) => _setFilter(overdue: v),
                ),
              ],
            ),
          ),
        ),
        Expanded(child: _body()),
      ],
    );
  }

  Widget _body() {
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

    return RefreshIndicator(
      onRefresh: _load,
      child: _tasks.isEmpty
          ? EmptyView(
              message: widget.scope == 'shared' ? 'Свободных задач команды нет' : 'Задач нет',
              hint: widget.scope == 'shared' ? 'Новые общие задачи появятся здесь и в уведомлениях' : null,
              icon: Icons.task_alt,
            )
          : ListView(
              padding: const EdgeInsets.fromLTRB(0, 12, 0, 96),
              children: [
                for (final (group, tasks) in groups)
                  Readable(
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
            children: [
              StatusPill(task.status),
              const SizedBox(width: 10),
              PriorityMark(task.priority),
              if (task.isShared) ...[
                const SizedBox(width: 10),
                Icon(Icons.groups_outlined, size: 16, color: theme.colorScheme.primary),
                const SizedBox(width: 3),
                Text('Общая', style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.primary)),
              ],
              const Spacer(),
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
