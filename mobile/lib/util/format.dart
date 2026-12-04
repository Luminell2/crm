import 'package:intl/intl.dart';

final _dateTime = DateFormat('dd.MM.yyyy HH:mm', 'ru');
final _date = DateFormat('d MMMM', 'ru');

String formatDateTime(DateTime d) => _dateTime.format(d);

/// "сегодня 18:00", "завтра 09:00" or a date — deadlines read faster this way.
String formatDue(DateTime due, {DateTime? now}) {
  final time = DateFormat.Hm('ru').format(due);
  final diff = _dayIndex(due) - _dayIndex(now ?? DateTime.now());
  return switch (diff) {
    0 => 'сегодня $time',
    1 => 'завтра $time',
    -1 => 'вчера $time',
    _ => '${_date.format(due)} $time',
  };
}

String formatTime(DateTime d) => DateFormat.Hm('ru').format(d);

/// Groups a newest-first feed into "Сегодня", "Вчера" and "Раньше", keeping order.
List<(String, List<T>)> groupByDay<T>(List<T> items, {required DateTime? Function(T) at, DateTime? now}) {
  final today = _dayIndex(now ?? DateTime.now());
  final groups = <(String, List<T>)>[];
  for (final item in items) {
    final d = at(item);
    final days = d == null ? 2 : today - _dayIndex(d);
    final label = days <= 0
        ? 'Сегодня'
        : days == 1
        ? 'Вчера'
        : olderLabel;
    if (groups.isEmpty || groups.last.$1 != label) groups.add((label, <T>[]));
    groups.last.$2.add(item);
  }
  return groups;
}

const olderLabel = 'Раньше';

String formatSize(int bytes) {
  if (bytes < 1024) return '$bytes Б';
  if (bytes < 1024 * 1024) return '${(bytes / 1024).toStringAsFixed(0)} КБ';
  return '${(bytes / 1024 / 1024).toStringAsFixed(1)} МБ';
}

/// Calendar day number. Built from UTC dates because two local midnights are
/// 23 or 25 hours apart on a DST switch, which breaks `difference().inDays`.
int _dayIndex(DateTime d) => DateTime.utc(d.year, d.month, d.day).millisecondsSinceEpoch ~/ Duration.millisecondsPerDay;

/// Deadline bucket for the task list.
enum DueGroup {
  overdue('Просрочено'),
  today('Сегодня'),
  tomorrow('Завтра'),
  later('Позже'),
  closed('Закрытые');

  const DueGroup(this.label);
  final String label;
}

/// Buckets tasks by deadline, keeping the API order inside each bucket.
/// Done and cancelled tasks go last regardless of their date.
List<(DueGroup, List<T>)> groupByDue<T>(
  List<T> items, {
  required DateTime Function(T) due,
  required bool Function(T) closed,
  required bool Function(T) overdue,
  DateTime? now,
}) {
  final today = _dayIndex(now ?? DateTime.now());
  final buckets = {for (final g in DueGroup.values) g: <T>[]};
  for (final item in items) {
    final days = _dayIndex(due(item)) - today;
    final group = closed(item)
        ? DueGroup.closed
        : overdue(item)
        ? DueGroup.overdue
        : days <= 0
        ? DueGroup.today
        : days == 1
        ? DueGroup.tomorrow
        : DueGroup.later;
    buckets[group]!.add(item);
  }
  return [
    for (final g in DueGroup.values)
      if (buckets[g]!.isNotEmpty) (g, buckets[g]!),
  ];
}
