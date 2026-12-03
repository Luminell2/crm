// Contract test against a running backend with demo seed data:
//   flutter test test/live_api_test.dart --dart-define=LIVE_API_URL=http://localhost:8000/api
// Skipped when LIVE_API_URL is not set (CI unit runs).
@TestOn('vm')
library;

import 'dart:convert';

import 'package:crm_tasks/api/api_client.dart';
import 'package:crm_tasks/api/crm_api.dart';
import 'package:crm_tasks/models/models.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

const liveUrl = String.fromEnvironment('LIVE_API_URL');

void main() {
  final skip = liveUrl.isEmpty ? 'LIVE_API_URL not set' : null;

  Future<CrmApi> loginAs(String email) async {
    final api = CrmApi(ApiClient(baseUrl: liveUrl));
    final result = await api.login(email, 'password');
    api.client.token = result.token;
    return api;
  }

  test('employee flow against the real API', () async {
    final manager = await loginAs('manager@crm.local');
    final ivan = await loginAs('ivan@crm.local');
    final maria = await loginAs('maria@crm.local');

    final me = await ivan.me();
    expect(me.name, 'Иван Петров'); // UTF-8 survives the round trip
    expect(me.canManageTasks, isFalse);

    // Manager creates a shared team task with a file.
    final teams = await manager.teams();
    final created = await manager.createTask(
      title: 'Контрактный тест ${DateTime.now().millisecondsSinceEpoch}',
      description: 'Создано из Flutter',
      teamId: teams.first.id,
      priority: TaskPriority.high,
      dueAt: DateTime.now().add(const Duration(days: 2)),
      attachments: [UploadFile(name: 'скрин.png', bytes: utf8.encode('fake png'))],
    );
    expect(created.isShared, isTrue);
    expect(created.attachments.single.name, 'скрин.png');

    // Signed link downloads without a token.
    final file = await http.get(Uri.parse(created.attachments.single.signedUrl));
    expect(file.statusCode, 200);
    expect(utf8.decode(file.bodyBytes), 'fake png');

    // Both team members see it in "shared"; Ivan takes it.
    expect((await maria.tasks(scope: 'shared')).items.map((t) => t.id), contains(created.id));
    final detail = await ivan.task(created.id);
    expect(detail.permissions.accept, isTrue);
    final accepted = await ivan.accept(created.id);
    expect(accepted.assignee!.name, 'Иван Петров');
    expect(accepted.status, TaskStatus.inProgress);

    // Maria can no longer see it.
    await expectLater(maria.task(created.id), throwsA(isA<ApiException>().having((e) => e.statusCode, 'status', 403)));

    // Ivan comments, uploads a result and finishes.
    await ivan.addComment(created.id, 'Готово, отчёт во вложении');
    final results = await ivan.upload(created.id, [UploadFile(name: 'отчёт.txt', bytes: utf8.encode('итог'))]);
    expect(results.single.isResult, isTrue);
    await expectLater(ivan.changeStatus(created.id, TaskStatus.cancelled), throwsA(isA<ApiException>()));
    final done = await ivan.changeStatus(created.id, TaskStatus.done);
    expect(done.status, TaskStatus.done);
    expect(done.completedAt, isNotNull);
    expect(done.comments.single.body, 'Готово, отчёт во вложении');

    // Manager got notified about the status change and comment (delivered by the queue worker).
    var types = <String>[];
    for (var i = 0; i < 20 && !(types.contains('task_status_changed') && types.contains('task_commented')); i++) {
      if (i > 0) await Future<void>.delayed(const Duration(milliseconds: 500));
      types = [for (final n in (await manager.notifications()).items) n.type];
    }
    expect(types, containsAll(['task_status_changed', 'task_commented']));
    expect(await manager.unreadCount(), greaterThan(0));

    // Device token registration & cleanup round trip.
    final deviceToken = 'live-test-token-${DateTime.now().millisecondsSinceEpoch}';
    await ivan.registerDeviceToken(deviceToken, platform: 'android', deviceName: 'Live Test');
    await ivan.unregisterDeviceToken(deviceToken);
  }, skip: skip);
}
