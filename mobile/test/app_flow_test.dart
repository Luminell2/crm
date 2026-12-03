import 'dart:convert';

import 'package:crm_tasks/api/api_client.dart';
import 'package:crm_tasks/api/crm_api.dart';
import 'package:crm_tasks/main.dart';
import 'package:crm_tasks/state/session.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fixtures.dart';

/// Fake backend for the widget tests.
http.Client fakeBackend({required List<String> log, Map<String, dynamic>? edits}) => MockClient((req) async {
  log.add('${req.method} ${req.url.path}');
  final path = req.url.path;
  if (path == '/api/auth/login') {
    final body = jsonDecode(req.body) as Map<String, dynamic>;
    if (body['password'] != 'password') {
      return jsonResponse({
        'message': 'x',
        'errors': {
          'email': ['Неверный логин или пароль.'],
        },
      }, 422);
    }
    final manager = (body['email'] as String).startsWith('manager');
    return jsonResponse({'token': 't', 'user': userJson(manager: manager)}, 200);
  }
  if (path == '/api/users') {
    return jsonResponse({
      'data': [
        {'id': 3, 'name': 'Иван Петров'},
      ],
    }, 200);
  }
  if (path == '/api/teams') {
    return jsonResponse({
      'data': [
        {'id': 1, 'name': 'Отдел разработки'},
      ],
    }, 200);
  }
  if (path == '/api/tasks/10') {
    if (req.method == 'PATCH') edits?.addAll(jsonDecode(req.body) as Map<String, dynamic>);
    final task = taskJson(permissions: {..._perms(accept: false), 'update': true});
    if (edits?['title'] != null) task['title'] = edits!['title'];
    return jsonResponse({'data': task}, 200);
  }
  if (path == '/api/tasks') {
    final scope = req.url.queryParameters['scope'];
    final tasks = scope == 'shared' ? [taskJson(id: 11, shared: true)] : [taskJson()];
    return jsonResponse({
      'data': tasks,
      'meta': {'current_page': 1, 'last_page': 1},
    }, 200);
  }
  if (path == '/api/notifications') {
    return jsonResponse({
      'data': [],
      'meta': {'current_page': 1, 'last_page': 1, 'unread_count': 2},
    }, 200);
  }
  if (path == '/api/tasks/11/accept') {
    return jsonResponse({'data': taskJson(id: 11, status: 'in_progress', permissions: _perms(accept: false))}, 200);
  }
  if (path == '/api/tasks/11') {
    return jsonResponse({'data': taskJson(id: 11, shared: true, permissions: _perms(accept: true))}, 200);
  }
  return jsonResponse({'message': 'not found'}, 404);
});

Map<String, dynamic> _perms({required bool accept}) => {
  'accept': accept,
  'change_status': !accept,
  'allowed_statuses': accept ? <String>[] : ['in_progress', 'on_review', 'done'],
  'comment': true,
  'attach': !accept,
  'update': false,
};

void main() {
  setUpAll(() => initializeDateFormatting('ru'));
  setUp(() => SharedPreferences.setMockInitialValues({}));

  Future<Session> pumpApp(WidgetTester tester, List<String> log) async {
    final session = Session(
      CrmApi(
        ApiClient(
          baseUrl: 'http://api.test/api',
          httpClient: fakeBackend(log: log),
        ),
      ),
    );
    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();
    return session;
  }

  testWidgets('login validates input and shows server error', (tester) async {
    final log = <String>[];
    await pumpApp(tester, log);

    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pump();
    expect(find.text('Введите e-mail'), findsOneWidget);
    expect(log, isEmpty);

    await tester.enterText(find.byKey(const Key('login-email')), 'ivan@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'wrong');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();
    expect(find.text('Неверный логин или пароль.'), findsOneWidget);
  });

  testWidgets('employee logs in, sees own tasks and accepts a shared one', (tester) async {
    final log = <String>[];
    await pumpApp(tester, log);

    await tester.enterText(find.byKey(const Key('login-email')), 'ivan@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    // Employees get "Мои" and "Общие" tabs, no "Все", no create button.
    expect(find.text('Мои'), findsOneWidget);
    expect(find.text('Общие'), findsOneWidget);
    expect(find.text('Все'), findsNothing);
    expect(find.byType(FloatingActionButton), findsNothing);
    expect(find.text('Подготовить отчёт'), findsOneWidget);
    expect(find.text('2'), findsOneWidget); // unread badge

    await tester.tap(find.text('Общие'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Подготовить отчёт').last);
    await tester.pumpAndSettle();

    expect(find.text('Принять в работу'), findsOneWidget);
    await tester.tap(find.text('Принять в работу'));
    await tester.pumpAndSettle();

    expect(log, contains('POST /api/tasks/11/accept'));
    expect(find.text('Принять в работу'), findsNothing);
    expect(find.text('На проверке'), findsOneWidget); // status chips now available
  });

  testWidgets('manager edits a task from its card', (tester) async {
    final log = <String>[];
    final edits = <String, dynamic>{};
    final session = Session(
      CrmApi(
        ApiClient(
          baseUrl: 'http://api.test/api',
          httpClient: fakeBackend(log: log, edits: edits),
        ),
      ),
    );
    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-email')), 'manager@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Подготовить отчёт').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Изменить'));
    await tester.pumpAndSettle();

    expect(find.text('Изменить задачу'), findsOneWidget);
    await tester.enterText(find.byType(TextFormField).first, 'Отчёт за квартал');
    await tester.tap(find.byKey(const Key('task-form-save')));
    await tester.pumpAndSettle();

    expect(log, contains('PATCH /api/tasks/10'));
    expect(edits['title'], 'Отчёт за квартал');
    // Unchanged fields are sent as they were, assignee and team explicitly.
    expect(edits['assignee_id'], 3);
    expect(edits['team_id'], 1);
    expect(edits['priority'], 'urgent');
    // Back on the reloaded card.
    expect(find.text('Отчёт за квартал'), findsOneWidget);
  });
}
