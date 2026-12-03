import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../config.dart';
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
  Timer? _poll;

  @override
  void initState() {
    super.initState();
    _refreshUnread();
    _poll = Timer.periodic(AppConfig.notificationPollInterval, (_) => _refreshUnread());
    final taskId = widget.initialTaskId;
    if (taskId != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        Navigator.of(context).push(MaterialPageRoute(builder: (_) => TaskDetailScreen(taskId: taskId)));
      });
    }
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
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
    setState(() => _tab = i);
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
        const TaskListScreen(),
        NotificationsScreen(onChanged: _refreshUnread),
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
