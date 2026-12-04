import 'package:crm_tasks/config.dart';
import 'package:crm_tasks/main.dart';
import 'package:crm_tasks/models/models.dart';
import 'package:crm_tasks/util/format.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'fixtures.dart';

void main() {
  setUpAll(() => initializeDateFormatting('ru'));

  test('parses a detailed task with permissions and attachments', () {
    final task = Task.fromJson(
      taskJson(
        shared: true,
        permissions: {
          'accept': true,
          'change_status': false,
          'allowed_statuses': <String>[],
          'comment': true,
          'attach': false,
          'update': false,
        },
      ),
    );

    expect(task.priority, TaskPriority.urgent);
    expect(task.status, TaskStatus.newTask);
    expect(task.isShared, isTrue);
    expect(task.assignee, isNull);
    expect(task.team!.name, 'Отдел разработки');
    expect(task.permissions.accept, isTrue);
    expect(task.attachments.single.isResult, isTrue);
    expect(task.attachments.single.signedUrl, contains('signature'));
    expect(task.dueAt.toUtc(), DateTime.utc(2026, 12, 11, 13));
  });

  test('list items without permissions get safe defaults', () {
    final task = Task.fromJson(taskJson());
    expect(task.permissions.accept, isFalse);
    expect(task.permissions.allowedStatuses, isEmpty);
  });

  test('unknown enum values fall back instead of crashing', () {
    expect(TaskStatus.parse('archived'), TaskStatus.newTask);
    expect(TaskPriority.parse('???'), TaskPriority.medium);
  });

  test('formats deadlines relative to today', () {
    final now = DateTime(2026, 12, 10, 12);
    expect(formatDue(DateTime(2026, 12, 10, 18, 0), now: now), 'сегодня 18:00');
    expect(formatDue(DateTime(2026, 12, 11, 9, 5), now: now), 'завтра 09:05');
    expect(formatDue(DateTime(2026, 12, 9, 9, 0), now: now), 'вчера 09:00');
    expect(formatSize(2048), '2 КБ');
  });

  test('groups a feed by day, keeping order', () {
    final now = DateTime(2026, 12, 10, 12);
    final feed = [
      DateTime(2026, 12, 10, 9),
      DateTime(2026, 12, 10, 1),
      DateTime(2026, 12, 9, 23),
      DateTime(2026, 12, 1),
      null,
    ];
    final groups = groupByDay(feed, at: (d) => d, now: now);
    expect([for (final g in groups) g.$1], ['Сегодня', 'Вчера', 'Раньше']);
    expect(groups[0].$2, [DateTime(2026, 12, 10, 9), DateTime(2026, 12, 10, 1)]);
    expect(groups[2].$2, [DateTime(2026, 12, 1), null]);
    expect(formatTime(DateTime(2026, 12, 10, 9, 5)), '09:05');
  });

  test('reads task id from e-mail deep link', () {
    expect(taskIdFromRoute('/tasks/42'), 42);
    expect(taskIdFromRoute('/'), isNull);
  });

  test('groups tasks by deadline, closed ones last', () {
    final now = DateTime(2026, 12, 3, 10);
    final items = [
      (id: 1, due: DateTime(2026, 12, 5, 9), closed: false, overdue: false),
      (id: 2, due: DateTime(2026, 12, 2, 18), closed: false, overdue: true),
      (id: 3, due: DateTime(2026, 12, 3, 18), closed: false, overdue: false),
      (id: 4, due: DateTime(2026, 12, 4, 9), closed: false, overdue: false),
      (id: 5, due: DateTime(2026, 12, 1, 9), closed: true, overdue: false),
    ];
    final groups = groupByDue(items, due: (t) => t.due, closed: (t) => t.closed, overdue: (t) => t.overdue, now: now);

    expect(
      [for (final g in groups) g.$1],
      [DueGroup.overdue, DueGroup.today, DueGroup.tomorrow, DueGroup.later, DueGroup.closed],
    );
    expect([for (final g in groups) g.$2.single.id], [2, 3, 4, 1, 5]);
  });

  test('provides the default Firebase Web Push VAPID public key when unset', () {
    expect(
      AppConfig.firebaseWebVapidKey,
      'BMbBjeVcOn-3D9BKdd6u1NrMiUEHX0d0ivmrjlESvv0-RJfvmKxwXbMEzgSaPw03IOzcoj1m_dVf9XeHQYhPgIQ',
    );
  });
}
