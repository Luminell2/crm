import 'dart:async';
import 'dart:convert';

import 'package:crm_tasks/api/api_client.dart';
import 'package:crm_tasks/api/crm_api.dart';
import 'package:crm_tasks/main.dart';
import 'package:crm_tasks/services/push_service.dart';
import 'package:crm_tasks/state/session.dart';
import 'package:crm_tasks/state/token_store.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'fixtures.dart';

/// Fake backend for the widget tests.
http.Client fakeBackend({
  required List<String> log,
  Map<String, dynamic>? edits,
  List<Map<String, dynamic>>? payloads,
  int Function()? unreadCount,
}) => MockClient((req) async {
  log.add('${req.method} ${req.url.path}');
  if (payloads != null && req.body.isNotEmpty) {
    payloads.add({'method': req.method, 'path': req.url.path, 'body': jsonDecode(req.body)});
  }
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
  if (path == '/api/auth/me') {
    return jsonResponse({'data': userJson()});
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
      'meta': {'current_page': 1, 'last_page': 1, 'unread_count': unreadCount?.call() ?? 2},
    }, 200);
  }
  if (path == '/api/device-tokens') {
    return jsonResponse({
      'data': {'id': 1, 'platform': 'android', 'device_name': null},
    }, 200);
  }
  if (path == '/api/auth/logout') {
    return jsonResponse({'message': 'ok'}, 200);
  }
  if (path == '/api/tasks/11/status') {
    final status = (jsonDecode(req.body) as Map<String, dynamic>)['status'] as String;
    return jsonResponse({'data': taskJson(id: 11, status: status, permissions: _perms(accept: false))}, 200);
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
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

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
    // The next workflow step is one button; the other statuses sit in a menu.
    expect(find.text('Отправить на проверку'), findsOneWidget);
    expect(find.text('Другой статус'), findsOneWidget);
    await tester.tap(find.text('Отправить на проверку'));
    await tester.pumpAndSettle();

    expect(log, contains('PATCH /api/tasks/11/status'));
    expect(find.text('Отметить выполненной'), findsOneWidget);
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

  testWidgets('registers and refreshes push token, handles foreground/tap pushes, and unregisters on logout', (
    tester,
  ) async {
    final log = <String>[];
    final payloads = <Map<String, dynamic>>[];
    var unread = 2;
    final push = _FakePushService(token: 'fcm-initial');

    final session = Session(
      CrmApi(
        ApiClient(
          baseUrl: 'http://api.test/api',
          httpClient: fakeBackend(log: log, payloads: payloads, unreadCount: () => unread),
        ),
      ),
      push: push,
    );

    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-email')), 'ivan@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    expect(payloads.any((p) => p['path'] == '/api/device-tokens' && p['body']['token'] == 'fcm-initial'), isTrue);
    expect(session.pushRegistered, isTrue);

    // Token refresh updates registration on backend.
    push.tokenRefresh.add('fcm-refreshed');
    await tester.pumpAndSettle();
    expect(payloads.any((p) => p['path'] == '/api/device-tokens' && p['body']['token'] == 'fcm-refreshed'), isTrue);

    // Foreground push increments badge, shows SnackBar, and opens TaskDetailScreen.
    unread = 3;
    push.foreground.add(const PushNotificationEvent(title: 'Новый комментарий', body: 'Проверь отчёт', taskId: 10));
    await tester.pumpAndSettle();
    expect(find.text('3'), findsOneWidget);
    expect(find.text('Новый комментарий: Проверь отчёт'), findsOneWidget);

    await tester.tap(find.text('Открыть'));
    await tester.pumpAndSettle();
    expect(log, contains('GET /api/tasks/10'));
    expect(find.text('Квартальный отчёт'), findsOneWidget);

    // Return to home, then simulate tapping a background notification.
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();

    push.opened.add(const PushNotificationEvent(title: 'Задача', body: 'Открыть', taskId: 10));
    await tester.pumpAndSettle();
    expect(find.text('Квартальный отчёт'), findsOneWidget);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();

    // Profile shows push status and logout sends the latest device token.
    await tester.tap(find.text('Профиль').last);
    await tester.pumpAndSettle();
    expect(find.text('Включены'), findsOneWidget);

    await tester.ensureVisible(find.text('Выйти'));
    await tester.tap(find.byIcon(Icons.logout));
    await tester.pumpAndSettle();
    expect(log, contains('POST /api/auth/logout'));
    expect(payloads.where((p) => p['path'] == '/api/auth/logout').toList(), [
      {
        'method': 'POST',
        'path': '/api/auth/logout',
        'body': {'device_token': 'fcm-refreshed'},
      },
    ]);
  });

  test('persists bearer token in SecureTokenStore across restore and deletes on logout', () async {
    final log = <String>[];
    CrmApi makeApi() => CrmApi(
      ApiClient(
        baseUrl: 'http://api.test/api',
        httpClient: fakeBackend(log: log),
      ),
    );

    final first = Session(makeApi());
    await first.login('ivan@crm.local', 'password');

    final restored = Session(makeApi());
    await restored.restore();
    expect(restored.isLoggedIn, isTrue);
    expect(restored.user?.email, 'ivan@crm.local');

    await restored.logout();

    final afterLogout = Session(makeApi());
    await afterLogout.restore();
    expect(afterLogout.isLoggedIn, isFalse);
  });

  test('login succeeds with in-memory fallback when SecureTokenStore throws', () async {
    final log = <String>[];
    final store = SecureTokenStore(storage: _ThrowingSecureStorage());
    final session = Session(
      CrmApi(
        ApiClient(
          baseUrl: 'http://api.test/api',
          httpClient: fakeBackend(log: log),
        ),
      ),
      tokenStore: store,
    );

    await session.login('ivan@crm.local', 'password');
    expect(session.isLoggedIn, isTrue);
    expect(await store.read(), isNotNull);

    await session.logout();
    expect(session.isLoggedIn, isFalse);
    expect(await store.read(), isNull);
  });
}

class _FakePushService implements PushService {
  _FakePushService({this.token});

  String? token;
  final tokenRefresh = StreamController<String>.broadcast();
  final foreground = StreamController<PushNotificationEvent>.broadcast();
  final opened = StreamController<PushNotificationEvent>.broadcast();

  @override
  bool get isSupported => true;

  @override
  String get platform => 'android';

  @override
  Future<String?> getToken() async => token;

  @override
  Stream<String> get onTokenRefresh => tokenRefresh.stream;

  @override
  Stream<PushNotificationEvent> get onForegroundMessage => foreground.stream;

  @override
  Stream<PushNotificationEvent> get onMessageOpened => opened.stream;

  @override
  Future<PushNotificationEvent?> getInitialMessage() async => null;

  @override
  void dispose() {
    tokenRefresh.close();
    foreground.close();
    opened.close();
  }
}

class _ThrowingSecureStorage extends FlutterSecureStorage {
  const _ThrowingSecureStorage();

  @override
  Future<String?> read({
    required String key,
    AppleOptions? iOptions,
    AndroidOptions? aOptions,
    LinuxOptions? lOptions,
    WebOptions? webOptions,
    AppleOptions? mOptions,
    WindowsOptions? wOptions,
  }) => Future.error(UnsupportedError('WebCrypto unavailable over plain HTTP'));

  @override
  Future<void> write({
    required String key,
    required String? value,
    AppleOptions? iOptions,
    AndroidOptions? aOptions,
    LinuxOptions? lOptions,
    WebOptions? webOptions,
    AppleOptions? mOptions,
    WindowsOptions? wOptions,
  }) => Future.error(UnsupportedError('WebCrypto unavailable over plain HTTP'));

  @override
  Future<void> delete({
    required String key,
    AppleOptions? iOptions,
    AndroidOptions? aOptions,
    LinuxOptions? lOptions,
    WebOptions? webOptions,
    AppleOptions? mOptions,
    WindowsOptions? wOptions,
  }) => Future.error(UnsupportedError('WebCrypto unavailable over plain HTTP'));
}
