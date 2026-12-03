import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../state/session.dart';
import '../theme.dart';
import '../widgets/badges.dart';
import '../widgets/surface.dart';

class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    final user = session.user!;
    final theme = Theme.of(context);
    final c = CrmColors.of(context);

    Widget row(IconData icon, String label, String value, {Widget? trailing}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        children: [
          Icon(icon, size: 18, color: c.muted),
          const SizedBox(width: 12),
          SizedBox(width: 112, child: Text(label, style: theme.textTheme.labelMedium)),
          Expanded(
            child: Text(value, style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500)),
          ),
          ?trailing,
        ],
      ),
    );

    return Scaffold(
      appBar: AppBar(titleSpacing: 0, title: const PageTitle('Профиль')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(0, 20, 0, 32),
        children: [
          Readable(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    Avatar(user.name, size: 56),
                    const SizedBox(width: 16),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(user.name, style: theme.textTheme.titleLarge),
                          const SizedBox(height: 2),
                          Text(
                            [user.roleLabel, if (user.position != null) user.position!].join(' · '),
                            style: theme.textTheme.bodyMedium?.copyWith(color: c.muted),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 24),
                HoverCard(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                  child: Column(
                    children: [
                      row(Icons.alternate_email, 'Логин', user.email),
                      const Divider(),
                      row(
                        Icons.groups_outlined,
                        'Команды',
                        user.teams.isEmpty ? '—' : user.teams.map((t) => t.name).join(', '),
                      ),
                      const Divider(),
                      row(
                        session.pushRegistered ? Icons.notifications_active_outlined : Icons.notifications_off_outlined,
                        'Push-уведомления',
                        session.pushRegistered ? 'Включены' : 'Выключены',
                        trailing: !session.pushRegistered && session.push.isSupported
                            ? TextButton(onPressed: () => session.syncPushToken(), child: const Text('Включить'))
                            : null,
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 24),
                OutlinedButton.icon(
                  onPressed: () => session.logout(),
                  icon: const Icon(Icons.logout, size: 18),
                  label: const Text('Выйти'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
