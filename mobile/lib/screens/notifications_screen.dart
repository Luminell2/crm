import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../models/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../util/format.dart';
import '../widgets/states.dart';
import '../widgets/surface.dart';
import 'task_detail_screen.dart';

IconData notificationIcon(String type) => switch (type) {
  'task_assigned' => Icons.assignment_ind_outlined,
  'shared_task_available' => Icons.groups_outlined,
  'task_due_tomorrow' => Icons.event_outlined,
  'task_due_today' => Icons.today_outlined,
  'task_overdue' || 'task_overdue_manager' => Icons.warning_amber_rounded,
  'task_commented' => Icons.chat_bubble_outline,
  _ => Icons.notifications_outlined,
};

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key, required this.onChanged, this.refreshTrigger = 0});

  /// Lets the home screen refresh its unread badge.
  final VoidCallback onChanged;
  final int refreshTrigger;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  List<AppNotification> _items = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void didUpdateWidget(covariant NotificationsScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.refreshTrigger != widget.refreshTrigger) {
      _load();
    }
  }

  Future<void> _load() async {
    try {
      final page = await context.read<Session>().api.notifications();
      if (mounted) {
        setState(() {
          _items = page.items;
          _error = null;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _open(AppNotification n) async {
    final api = context.read<Session>().api;
    if (!n.isRead) {
      try {
        await api.markRead(n.id);
      } on ApiException catch (e) {
        if (mounted) showError(context, e);
      }
      widget.onChanged();
    }
    if (n.taskId != null && mounted) {
      await Navigator.of(context).push(MaterialPageRoute(builder: (_) => TaskDetailScreen(taskId: n.taskId!)));
    }
    if (mounted) _load();
  }

  Future<void> _readAll() async {
    try {
      await context.read<Session>().api.markAllRead();
    } on ApiException catch (e) {
      if (mounted) showError(context, e);
    }
    widget.onChanged();
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final unread = _items.where((n) => !n.isRead).length;
    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: PageTitle(
          'Уведомления',
          trailing: unread > 0
              ? TextButton.icon(
                  onPressed: _readAll,
                  icon: const Icon(Icons.done_all, size: 18),
                  label: const Text('Прочитать все'),
                )
              : null,
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null && _items.isEmpty
          ? ErrorView(message: _error!, onRetry: _load)
          : RefreshIndicator(
              onRefresh: _load,
              child: _items.isEmpty
                  ? const EmptyView(
                      message: 'Уведомлений нет',
                      hint: 'Здесь появятся назначения, напоминания о сроках и комментарии',
                      icon: Icons.notifications_none,
                    )
                  : ListView(
                      padding: const EdgeInsets.fromLTRB(0, 16, 0, 32),
                      children: [
                        for (final (label, items) in groupByDay(_items, at: (n) => n.createdAt))
                          Readable(
                            padding: const EdgeInsets.symmetric(horizontal: 16),
                            child: Padding(
                              padding: const EdgeInsets.only(bottom: 16),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  SectionHeader(label, count: items.length),
                                  for (final n in items)
                                    Padding(
                                      padding: const EdgeInsets.only(bottom: 8),
                                      child: _NotificationCard(n, timeOnly: label != olderLabel, onTap: () => _open(n)),
                                    ),
                                ],
                              ),
                            ),
                          ),
                      ],
                    ),
            ),
    );
  }
}

class _NotificationCard extends StatelessWidget {
  const _NotificationCard(this.n, {required this.onTap, this.timeOnly = false});

  final AppNotification n;
  final VoidCallback onTap;

  /// Under a "Сегодня"/"Вчера" header the day is already said.
  final bool timeOnly;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    final alert = n.type.startsWith('task_overdue');
    final tint = alert
        ? c.danger
        : n.type.startsWith('task_due')
        ? c.warning
        : theme.colorScheme.primary;

    return HoverCard(
      onTap: onTap,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(color: tint.withValues(alpha: 0.11), borderRadius: BorderRadius.circular(10)),
            child: Icon(notificationIcon(n.type), size: 19, color: tint),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  // Time and unread dot stay on the first line when the title wraps.
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        n.title,
                        style: theme.textTheme.titleSmall?.copyWith(
                          fontWeight: n.isRead ? FontWeight.w500 : FontWeight.w600,
                          color: n.isRead ? c.muted : null,
                        ),
                      ),
                    ),
                    if (n.createdAt != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 2),
                        child: Text(
                          timeOnly ? formatTime(n.createdAt!) : formatDue(n.createdAt!),
                          style: metaStyle(context, size: 12),
                        ),
                      ),
                    if (!n.isRead) ...[
                      const SizedBox(width: 8),
                      Container(
                        margin: const EdgeInsets.only(top: 6),
                        width: 8,
                        height: 8,
                        decoration: BoxDecoration(color: theme.colorScheme.primary, shape: BoxShape.circle),
                      ),
                    ],
                  ],
                ),
                const SizedBox(height: 3),
                Text(n.message, style: theme.textTheme.bodyMedium?.copyWith(color: n.isRead ? c.muted : null)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
