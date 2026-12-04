import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../config.dart';
import '../services/push_service.dart';
import '../state/session.dart';
import '../theme.dart';
import 'notifications_screen.dart';
import 'profile_screen.dart';
import 'task_detail_screen.dart';
import 'task_list_screen.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, this.initialTaskId});

  /// Opened from an e-mail link like `/#/tasks/42`.
  final int? initialTaskId;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  int _tab = 0;

  /// Keeps the tab pages (filters, scroll, loaded lists) alive when the layout
  /// switches between bottom bar and side rail.
  final _pagesKey = GlobalKey();
  int _unread = 0;
  int _tasksRefresh = 0;
  int _notificationsRefresh = 0;
  Timer? _poll;
  StreamSubscription<PushNotificationEvent>? _fgSub;
  StreamSubscription<PushNotificationEvent>? _openSub;

  @override
  void initState() {
    super.initState();
    _refreshUnread();
    _poll = Timer.periodic(AppConfig.notificationPollInterval, (_) => _refreshUnread());
    final push = context.read<Session>().push;
    _fgSub = push.onForegroundMessage.listen(_handleForegroundPush);
    _openSub = push.onMessageOpened.listen(_handleOpenedPush);
    final taskId = widget.initialTaskId;
    if (taskId != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _openTask(taskId);
      });
    }
    unawaited(_checkInitialPush(push));
  }

  @override
  void dispose() {
    _poll?.cancel();
    _fgSub?.cancel();
    _openSub?.cancel();
    super.dispose();
  }

  Future<void> _checkInitialPush(PushService push) async {
    final event = await push.getInitialMessage();
    final taskId = event?.taskId;
    if (taskId == null || taskId == widget.initialTaskId || !mounted) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _openTask(taskId);
    });
  }

  void _handleForegroundPush(PushNotificationEvent event) {
    _refreshUnread();
    if (!mounted) return;
    setState(() => _notificationsRefresh++);
    final text = [if (event.title.isNotEmpty) event.title, if (event.body.isNotEmpty) event.body].join(': ');
    if (text.isEmpty) return;
    final messenger = ScaffoldMessenger.of(context);
    messenger.hideCurrentSnackBar();
    messenger.showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        content: Text(text, maxLines: 2, overflow: TextOverflow.ellipsis),
        action: event.taskId == null
            ? null
            : SnackBarAction(label: 'Открыть', onPressed: () => _openTask(event.taskId!)),
      ),
    );
  }

  void _handleOpenedPush(PushNotificationEvent event) {
    _refreshUnread();
    if (!mounted) return;
    setState(() => _notificationsRefresh++);
    if (event.taskId != null) {
      _openTask(event.taskId!);
    }
  }

  Future<void> _openTask(int taskId) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => TaskDetailScreen(taskId: taskId)));
    if (mounted) {
      setState(() => _tasksRefresh++);
      _refreshUnread();
    }
  }

  Future<void> _refreshUnread() async {
    try {
      final count = await context.read<Session>().api.unreadCount();
      if (mounted) setState(() => _unread = count);
    } on ApiException {
      // Badge is best-effort; the next poll retries.
    }
  }

  void _select(int i) {
    setState(() {
      _tab = i;
      if (i == 1) _notificationsRefresh++;
    });
    _refreshUnread();
  }

  Widget _bell({required bool selected}) => Badge(
    isLabelVisible: _unread > 0,
    label: Text('$_unread'),
    child: Icon(selected ? Icons.notifications : Icons.notifications_outlined),
  );

  @override
  Widget build(BuildContext context) {
    final pages = IndexedStack(
      key: _pagesKey,
      index: _tab,
      children: [
        TaskListScreen(refreshTrigger: _tasksRefresh),
        NotificationsScreen(
          onChanged: _refreshUnread,
          onTaskVisited: () {
            if (mounted) setState(() => _tasksRefresh++);
          },
          refreshTrigger: _notificationsRefresh,
        ),
        const ProfileScreen(),
      ],
    );

    // Desktop browsers and tablets get a side rail instead of a bottom bar.
    if (MediaQuery.sizeOf(context).width >= 900) {
      return Scaffold(
        body: Row(
          children: [
            NavigationRail(
              selectedIndex: _tab,
              onDestinationSelected: _select,
              labelType: NavigationRailLabelType.all,
              leading: const Padding(padding: EdgeInsets.fromLTRB(0, 12, 0, 20), child: _RailMark()),
              destinations: [
                const NavigationRailDestination(
                  icon: Icon(Icons.checklist_outlined),
                  selectedIcon: Icon(Icons.checklist),
                  label: Text('Задачи'),
                ),
                NavigationRailDestination(
                  icon: _bell(selected: false),
                  selectedIcon: _bell(selected: true),
                  label: const Text('Уведомления'),
                ),
                const NavigationRailDestination(
                  icon: Icon(Icons.person_outline),
                  selectedIcon: Icon(Icons.person),
                  label: Text('Профиль'),
                ),
              ],
            ),
            VerticalDivider(width: 1, color: CrmColors.of(context).border),
            Expanded(child: pages),
          ],
        ),
      );
    }

    return Scaffold(
      body: pages,
      bottomNavigationBar: DecoratedBox(
        decoration: BoxDecoration(
          border: Border(top: BorderSide(color: CrmColors.of(context).border)),
        ),
        child: NavigationBar(
          selectedIndex: _tab,
          onDestinationSelected: _select,
          destinations: [
            const NavigationDestination(
              icon: Icon(Icons.checklist_outlined),
              selectedIcon: Icon(Icons.checklist),
              label: 'Задачи',
            ),
            NavigationDestination(
              icon: _bell(selected: false),
              selectedIcon: _bell(selected: true),
              label: 'Уведомления',
            ),
            const NavigationDestination(
              icon: Icon(Icons.person_outline),
              selectedIcon: Icon(Icons.person),
              label: 'Профиль',
            ),
          ],
        ),
      ),
    );
  }
}

class _RailMark extends StatelessWidget {
  const _RailMark();

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Container(
      width: 40,
      height: 40,
      decoration: BoxDecoration(color: scheme.primary, borderRadius: BorderRadius.circular(12)),
      child: Icon(Icons.done_all, size: 22, color: scheme.onPrimary),
    );
  }
}
