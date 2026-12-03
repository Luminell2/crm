import 'package:flutter/material.dart';

import '../models/models.dart';
import '../theme.dart';

Color priorityColor(TaskPriority p, BuildContext context) {
  final c = CrmColors.of(context);
  return switch (p) {
    TaskPriority.low => c.neutral,
    TaskPriority.medium => Theme.of(context).colorScheme.primary,
    TaskPriority.high => c.warning,
    TaskPriority.urgent => c.danger,
  };
}

Color statusColor(TaskStatus s, BuildContext context) {
  final c = CrmColors.of(context);
  return switch (s) {
    TaskStatus.newTask => c.neutral,
    TaskStatus.inProgress => Theme.of(context).colorScheme.primary,
    TaskStatus.onReview => c.warning,
    TaskStatus.done => c.success,
    TaskStatus.cancelled => c.neutral,
  };
}

class Pill extends StatelessWidget {
  const Pill({super.key, required this.label, required this.color, this.icon});

  final String label;
  final Color color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.11), borderRadius: BorderRadius.circular(999)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[Icon(icon, size: 14, color: color), const SizedBox(width: 4)],
          Text(
            label,
            style: TextStyle(color: color, fontSize: 12.5, fontWeight: FontWeight.w600, height: 1.1),
          ),
        ],
      ),
    );
  }
}

class StatusPill extends StatelessWidget {
  const StatusPill(this.status, {super.key});

  final TaskStatus status;

  @override
  Widget build(BuildContext context) => Pill(label: status.label, color: statusColor(status, context));
}

/// Priority as a signal-strength mark plus label: reads at a glance without
/// competing with the status pill.
class PriorityMark extends StatelessWidget {
  const PriorityMark(this.priority, {super.key, this.showLabel = true});

  final TaskPriority priority;
  final bool showLabel;

  @override
  Widget build(BuildContext context) {
    final color = priorityColor(priority, context);
    final level = priority.index + 1;
    final off = CrmColors.of(context).border;
    return Tooltip(
      message: 'Приоритет: ${priority.label.toLowerCase()}',
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              for (var i = 1; i <= 4; i++)
                Container(
                  width: 3,
                  height: 4.0 + i * 2.5,
                  margin: const EdgeInsets.only(right: 2),
                  decoration: BoxDecoration(color: i <= level ? color : off, borderRadius: BorderRadius.circular(1)),
                ),
            ],
          ),
          if (showLabel) ...[
            const SizedBox(width: 4),
            Text(
              priority.label,
              style: TextStyle(color: color, fontSize: 12.5, fontWeight: FontWeight.w600),
            ),
          ],
        ],
      ),
    );
  }
}

/// Initials on a tinted square; the tint is stable per name.
class Avatar extends StatelessWidget {
  const Avatar(this.name, {super.key, this.size = 36});

  final String name;
  final double size;

  static const _tints = [
    Color(0xFF0D7480),
    Color(0xFF3D6A8A),
    Color(0xFF7A5C2E),
    Color(0xFF5B6E3A),
    Color(0xFF8A4B5C),
    Color(0xFF4F5D8A),
  ];

  @override
  Widget build(BuildContext context) {
    final parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    final initials = parts.take(2).map((p) => p.characters.first.toUpperCase()).join();
    final tint = _tints[name.hashCode.abs() % _tints.length];
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: tint.withValues(alpha: 0.14), borderRadius: BorderRadius.circular(size * 0.3)),
      child: Text(
        initials,
        style: TextStyle(color: tint, fontWeight: FontWeight.w600, fontSize: size < 28 ? 9 : size * 0.36),
      ),
    );
  }
}
