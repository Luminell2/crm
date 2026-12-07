import 'dart:convert';

import 'package:crm_tasks/api/api_client.dart';
import 'package:crm_tasks/api/crm_api.dart';
import 'package:crm_tasks/main.dart';
import 'package:crm_tasks/models/models.dart';
import 'package:crm_tasks/screens/task_detail_screen.dart';
import 'package:crm_tasks/screens/task_form_screen.dart';
import 'package:crm_tasks/screens/task_list_screen.dart';
import 'package:crm_tasks/state/session.dart';
import 'package:crm_tasks/theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import 'fixtures.dart';

Map<String, dynamic> _task({
  required int id,
  required String title,
  String priority = 'medium',
  String status = 'new',
  bool shared = false,
  bool overdue = false,
  DateTime? dueAt,
  int commentsCount = 0,
  int attachmentsCount = 0,
  Map<String, dynamic>? permissions,
}) {
  final t = taskJson(id: id, status: status, shared: shared, overdue: overdue, permissions: permissions);
  t['title'] = title;
  t['priority'] = priority;
  t['comments_count'] = commentsCount;
  t['attachments_count'] = attachmentsCount;
  if (dueAt != null) t['due_at'] = dueAt.toIso8601String();
  return t;
}

Map<String, dynamic> _perms({
  bool accept = false,
  bool changeStatus = true,
  List<String>? allowed,
  bool comment = true,
  bool attach = true,
  bool update = false,
}) => {
  'accept': accept,
  'change_status': changeStatus,
  'allowed_statuses':
      allowed ??
      (update ? ['new', 'in_progress', 'on_review', 'done', 'cancelled'] : ['in_progress', 'on_review', 'done']),
  'comment': comment,
  'attach': attach,
  'update': update,
};

void main() {
  setUpAll(() => initializeDateFormatting('ru'));
  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  void setViewport(WidgetTester tester, Size size) {
    tester.view.physicalSize = size;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
  }

  testWidgets('desktop table view, search debounce/clear, resize persistence, and filters', (tester) async {
    setViewport(tester, const Size(1280, 800));
    final taskQueries = <Map<String, String>>[];
    final tasks = [
      _task(
        id: 1,
        title: 'Сверить счета',
        priority: 'high',
        status: 'in_progress',
        overdue: true,
        commentsCount: 2,
        dueAt: DateTime.now().subtract(const Duration(hours: 2)),
      ),
      _task(
        id: 2,
        title: 'Проверить договоры',
        priority: 'low',
        status: 'new',
        shared: true,
        attachmentsCount: 1,
        dueAt: DateTime.now().add(const Duration(days: 2)),
      ),
    ];

    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        if (req.url.path == '/api/auth/login') {
          return jsonResponse({'token': 'tok', 'user': userJson(manager: true)});
        }
        if (req.url.path == '/api/notifications') {
          return jsonResponse({
            'data': [],
            'meta': {'current_page': 1, 'last_page': 1, 'unread_count': 0},
          });
        }
        if (req.url.path == '/api/tasks/1') {
          return jsonResponse({
            'data': {...tasks[0], 'permissions': _perms(update: true)},
          });
        }
        if (req.url.path == '/api/tasks') {
          final qp = req.url.queryParameters;
          taskQueries.add(qp);
          final q = qp['search']?.toLowerCase() ?? '';
          final st = qp['status'];
          final ov = qp['overdue'] == '1';
          final filtered = tasks.where((t) {
            if (q.isNotEmpty && !(t['title'] as String).toLowerCase().contains(q)) return false;
            if (st != null && t['status'] != st) return false;
            if (ov && t['is_overdue'] != true) return false;
            return true;
          }).toList();
          return jsonResponse({
            'data': filtered,
            'meta': {'current_page': 1, 'last_page': 1},
          });
        }
        return jsonResponse({'message': 'not found'}, 404);
      }),
    );

    final session = Session(CrmApi(client));
    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-email')), 'manager@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    // Desktop header button instead of FAB + table headers + shared/assigned columns.
    expect(find.widgetWithText(FilledButton, 'Новая задача'), findsOneWidget);
    expect(find.byType(FloatingActionButton), findsNothing);
    for (final header in ['Задача', 'Статус', 'Приоритет', 'Ответственный', 'Срок']) {
      expect(find.text(header), findsOneWidget);
    }
    expect(find.text('Сверить счета'), findsOneWidget);
    expect(find.text('Иван Петров'), findsOneWidget);
    expect(find.text('Общая · Отдел разработки'), findsOneWidget);

    // Debounced search query + empty filtered state.
    await tester.enterText(find.byKey(const Key('task-search-field')), 'несуществующая');
    await tester.pump(const Duration(milliseconds: 350));
    await tester.pumpAndSettle();
    expect(taskQueries.any((q) => q['search'] == 'несуществующая'), isTrue);
    expect(find.text('Ничего не найдено'), findsOneWidget);
    expect(find.text('Попробуйте изменить поиск или фильтры'), findsOneWidget);

    // Resizing across the 1024px breakpoint keeps search controller text intact.
    tester.view.physicalSize = const Size(390, 844);
    await tester.pumpAndSettle();
    expect(tester.widget<TextField>(find.byKey(const Key('task-search-field'))).controller!.text, 'несуществующая');
    tester.view.physicalSize = const Size(1280, 800);
    await tester.pumpAndSettle();
    expect(tester.widget<TextField>(find.byKey(const Key('task-search-field'))).controller!.text, 'несуществующая');

    // Clear button resets search immediately.
    taskQueries.clear();
    await tester.tap(find.byKey(const Key('task-search-clear')));
    await tester.pumpAndSettle();
    expect(taskQueries.any((q) => !q.containsKey('search')), isTrue);
    expect(find.text('Сверить счета'), findsOneWidget);

    // Status filter + overdue filter chip.
    taskQueries.clear();
    await tester.tap(find.text('Все статусы'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('В работе').last);
    await tester.pumpAndSettle();
    expect(taskQueries.any((q) => q['status'] == 'in_progress'), isTrue);

    await tester.tap(find.text('Просроченные'));
    await tester.pumpAndSettle();
    expect(taskQueries.any((q) => q['overdue'] == '1' && q['status'] == 'in_progress'), isTrue);

    // Reset filters cleanly and open row.
    await tester.tap(find.text('Просроченные'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('В работе').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Все статусы').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Сверить счета'));
    await tester.pumpAndSettle();
    expect(find.text('Задача #1'), findsOneWidget);
  });

  testWidgets('narrow TaskCard does not overflow and accepting shared task refreshes Мои tab', (tester) async {
    setViewport(tester, const Size(360, 800));

    // Isolated overflow check on crowded shared urgent review card at 360px.
    final crowded = Task.fromJson(
      _task(
        id: 77,
        title: 'Срочно проверить длинное название задачи с несколькими словами',
        priority: 'urgent',
        status: 'on_review',
        shared: true,
        overdue: true,
        commentsCount: 14,
        attachmentsCount: 8,
        dueAt: DateTime.now().subtract(const Duration(hours: 3)),
      ),
    );
    await tester.pumpWidget(
      MaterialApp(
        theme: buildTheme(Brightness.light),
        locale: const Locale('ru'),
        supportedLocales: const [Locale('ru')],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,
        home: Scaffold(
          body: Padding(
            padding: const EdgeInsets.all(16),
            child: TaskCard(task: crowded, onTap: () {}),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);

    // Cross-tab sync: accepting in "Общие" refreshes kept-alive "Мои".
    var accepted = false;
    final sharedTask = _task(
      id: 11,
      title: 'Общая задача команды',
      shared: true,
      dueAt: DateTime.now().add(const Duration(days: 1)),
    );
    final mineTask = _task(id: 10, title: 'Моя текущая задача', dueAt: DateTime.now().add(const Duration(days: 2)));

    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        if (req.url.path == '/api/auth/login') {
          return jsonResponse({'token': 'tok', 'user': userJson(manager: false)});
        }
        if (req.url.path == '/api/notifications') {
          return jsonResponse({
            'data': [],
            'meta': {'current_page': 1, 'last_page': 1, 'unread_count': 0},
          });
        }
        if (req.url.path == '/api/tasks') {
          final scope = req.url.queryParameters['scope'];
          if (scope == 'mine') {
            return jsonResponse({
              'data': accepted
                  ? [
                      mineTask,
                      {
                        ...sharedTask,
                        'is_shared': false,
                        'status': 'in_progress',
                        'assignee': {'id': 3, 'name': 'Иван Петров'},
                      },
                    ]
                  : [mineTask],
              'meta': {'current_page': 1, 'last_page': 1},
            });
          }
          if (scope == 'shared') {
            return jsonResponse({
              'data': accepted ? [] : [sharedTask],
              'meta': {'current_page': 1, 'last_page': 1},
            });
          }
        }
        if (req.url.path == '/api/tasks/11') {
          return jsonResponse({
            'data': {...sharedTask, 'permissions': _perms(accept: !accepted, changeStatus: accepted)},
          });
        }
        if (req.url.path == '/api/tasks/11/accept') {
          accepted = true;
          return jsonResponse({
            'data': {
              ...sharedTask,
              'is_shared': false,
              'status': 'in_progress',
              'assignee': {'id': 3, 'name': 'Иван Петров'},
              'permissions': _perms(),
            },
          });
        }
        return jsonResponse({'message': 'not found'}, 404);
      }),
    );

    final session = Session(CrmApi(client));
    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-email')), 'ivan@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    expect(find.text('Моя текущая задача'), findsOneWidget);
    expect(find.text('Общая задача команды'), findsNothing);

    await tester.tap(find.text('Общие'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Общая задача команды'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Принять в работу'));
    await tester.pumpAndSettle();

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.text('Свободных задач команды нет'), findsOneWidget);

    await tester.tap(find.text('Мои'));
    await tester.pumpAndSettle();
    expect(find.text('Общая задача команды'), findsOneWidget);
  });

  testWidgets('TaskFormScreen validates, shows presets, creates task updating list, and handles far-future due dates', (
    tester,
  ) async {
    setViewport(tester, const Size(390, 844));
    final store = <Map<String, dynamic>>[
      _task(id: 1, title: 'Существующая задача', dueAt: DateTime.now().add(const Duration(days: 1))),
    ];
    Map<String, dynamic>? createdPayload;

    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        if (req.url.path == '/api/auth/login') {
          return jsonResponse({'token': 'tok', 'user': userJson(manager: true)});
        }
        if (req.url.path == '/api/notifications') {
          return jsonResponse({
            'data': [],
            'meta': {'current_page': 1, 'last_page': 1, 'unread_count': 0},
          });
        }
        if (req.url.path == '/api/users') {
          return jsonResponse({
            'data': [
              {'id': 3, 'name': 'Иван Петров'},
            ],
          });
        }
        if (req.url.path == '/api/teams') {
          return jsonResponse({
            'data': [
              {'id': 1, 'name': 'Отдел разработки'},
            ],
          });
        }
        if (req.url.path == '/api/tasks' && req.method == 'POST') {
          final raw = utf8.decode(req.bodyBytes, allowMalformed: true);
          final titleMatch = RegExp(r'name="title"[^\n]*\r\n(?:[^\r\n]+\r\n)*\r\n([^\r\n]+)').firstMatch(raw);
          createdPayload = {'title': titleMatch?.group(1)};
          final created = _task(
            id: 99,
            title: createdPayload!['title'] as String? ?? 'Новая',
            shared: true,
            dueAt: DateTime.now().add(const Duration(days: 3)),
            permissions: _perms(accept: true, update: true),
          );
          store.add(created);
          return jsonResponse({'data': created}, 201);
        }
        if (req.url.path == '/api/tasks') {
          return jsonResponse({
            'data': store,
            'meta': {'current_page': 1, 'last_page': 1},
          });
        }
        if (req.url.path == '/api/tasks/99') {
          return jsonResponse({'data': store.last});
        }
        return jsonResponse({'message': 'not found'}, 404);
      }),
    );

    final session = Session(CrmApi(client));
    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-email')), 'manager@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Все'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(FloatingActionButton));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);

    for (final s in ['Что сделать', 'Кто и когда', 'Файлы и скриншоты']) {
      expect(find.text(s), findsOneWidget);
    }
    expect(find.text('Завтра 18:00'), findsOneWidget);
    expect(find.text('Через 3 дня'), findsOneWidget);
    expect(find.text('Через неделю'), findsOneWidget);
    expect(find.text('Без команды'), findsOneWidget);

    await tester.enterText(find.byType(TextFormField).first, 'Созданная из теста');
    await tester.tap(find.byKey(const Key('task-form-save')));
    await tester.pumpAndSettle();
    expect(find.text('Выберите ответственного или команду'), findsOneWidget);

    // Selecting team clears the error and shows the shared-task helper in the save bar.
    await tester.ensureVisible(find.text('Без команды'));
    await tester.tap(find.text('Без команды'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Отдел разработки').last);
    await tester.pumpAndSettle();
    expect(find.text('Выберите ответственного или команду'), findsNothing);
    expect(find.text('Задачу сможет взять любой участник команды'), findsOneWidget);

    await tester.ensureVisible(find.text('Через 3 дня'));
    await tester.tap(find.text('Через 3 дня'));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('task-form-save')));
    await tester.pumpAndSettle();
    expect(createdPayload?['title'], 'Созданная из теста');
    expect(find.text('Задача #99'), findsOneWidget);

    // Returning from detail shows the created task on the kept-alive list without manual pull-to-refresh.
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.text('Созданная из теста'), findsOneWidget);

    // Far-future task (>730 days) opens date picker without assertion error.
    final farFuture = Task.fromJson(
      _task(id: 500, title: 'Долгосрочная', dueAt: DateTime.now().add(const Duration(days: 1100))),
    );
    await tester.pumpWidget(
      ChangeNotifierProvider.value(
        value: session,
        child: MaterialApp(
          theme: buildTheme(Brightness.light),
          locale: const Locale('ru'),
          supportedLocales: const [Locale('ru')],
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          home: TaskFormScreen(task: farFuture),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byIcon(Icons.event));
    await tester.tap(find.byIcon(Icons.event));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(find.byType(DatePickerDialog), findsOneWidget);
  });

  testWidgets('TaskDetailScreen workflow stepper, menu, closed and cancelled tasks', (tester) async {
    Future<Session> pumpDetail(Map<String, dynamic> taskData, {void Function(String)? onStatus}) async {
      final client = ApiClient(
        baseUrl: 'http://api.test/api',
        httpClient: MockClient((req) async {
          if (req.url.path == '/api/tasks/10' && req.method == 'GET') {
            return jsonResponse({'data': taskData});
          }
          if (req.url.path == '/api/tasks/10/status' && req.method == 'PATCH') {
            final next = (jsonDecode(req.body) as Map<String, dynamic>)['status'] as String;
            onStatus?.call(next);
            return jsonResponse({
              'data': {...taskData, 'status': next},
            });
          }
          return jsonResponse({'message': 'not found'}, 404);
        }),
      );
      final session = Session(CrmApi(client));
      await tester.pumpWidget(
        ChangeNotifierProvider.value(
          value: session,
          child: MaterialApp(
            theme: buildTheme(Brightness.light),
            locale: const Locale('ru'),
            supportedLocales: const [Locale('ru')],
            localizationsDelegates: GlobalMaterialLocalizations.delegates,
            home: TaskDetailScreen(key: UniqueKey(), taskId: 10),
          ),
        ),
      );
      await tester.pumpAndSettle();
      return session;
    }

    // Wide open task shows all 4 stepper labels, next step button, and status menu.
    setViewport(tester, const Size(1280, 800));
    String? patched;
    await pumpDetail(
      _task(id: 10, title: 'Задача', status: 'new', permissions: _perms(update: true)),
      onStatus: (s) => patched = s,
    );
    for (final l in ['Новая', 'В работе', 'На проверке', 'Выполнена']) {
      expect(find.text(l), findsAtLeastNWidgets(1));
    }
    expect(find.text('Взять в работу'), findsOneWidget);
    expect(find.text('Другой статус'), findsOneWidget);

    await tester.tap(find.text('Другой статус'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Выполнена').last);
    await tester.pumpAndSettle();
    expect(patched, 'done');

    // Done task: no primary filled step button, "Сменить статус" only.
    await pumpDetail(_task(id: 10, title: 'Готово', status: 'done', permissions: _perms(update: true)));
    expect(find.text('Взять в работу'), findsNothing);
    expect(find.text('Отправить на проверку'), findsNothing);
    expect(find.text('Отметить выполненной'), findsNothing);
    expect(find.text('Сменить статус'), findsOneWidget);

    // Cancelled task: stepper hidden; employee gets no status button.
    await pumpDetail(
      _task(
        id: 10,
        title: 'Отменена',
        status: 'cancelled',
        permissions: _perms(changeStatus: false, allowed: []),
      ),
    );
    expect(find.text('В работе'), findsNothing);
    expect(find.text('На проверке'), findsNothing);
    expect(find.text('Выполнена'), findsNothing);
    expect(find.text('Сменить статус'), findsNothing);

    // Narrow 390px: only current step label rendered under stepper.
    tester.view.physicalSize = const Size(390, 844);
    await pumpDetail(_task(id: 10, title: 'Проверка', status: 'on_review', permissions: _perms()));
    expect(find.text('В работе'), findsNothing);
    expect(find.text('Выполнена'), findsNothing);
    expect(find.text('На проверке'), findsNWidgets(2)); // StatusPill + current stepper label
    expect(tester.takeException(), isNull);
  });

  testWidgets('NotificationsScreen groups by day, uses meta unread_count, paginates and marks all read', (
    tester,
  ) async {
    setViewport(tester, const Size(420, 844));
    final log = <String>[];
    final now = DateTime.now();
    final todayAt = DateTime(now.year, now.month, now.day, 9, 5);
    final yesterdayAt = DateTime(now.year, now.month, now.day - 1, 18, 15);
    final olderAt = DateTime(now.year, now.month, now.day - 5, 11, 0);

    var markedAll = false;
    var openedMarked = false;

    final page1 = [
      {
        'id': 'n1',
        'type': 'task_commented',
        'title': 'Комментарий',
        'message': 'Посмотри отчёт',
        'task_id': 10,
        'read_at': todayAt.toIso8601String(),
        'created_at': todayAt.toIso8601String(),
      },
      {
        'id': 'n2',
        'type': 'task_due_today',
        'title': 'Дедлайн вчера',
        'message': 'Закрыть задачу',
        'task_id': 10,
        'read_at': yesterdayAt.toIso8601String(),
        'created_at': yesterdayAt.toIso8601String(),
      },
      {
        'id': 'n3',
        'type': 'task_overdue',
        'title': 'Старое событие',
        'message': 'Срок вышел',
        'task_id': 10,
        'read_at': olderAt.toIso8601String(),
        'created_at': olderAt.toIso8601String(),
      },
    ];
    List<Map<String, dynamic>> page2() => [
      {
        'id': 'n4',
        'type': 'task_assigned',
        'title': 'Назначена задача',
        'message': 'Проверь чек-лист',
        'task_id': 10,
        'read_at': (markedAll || openedMarked) ? todayAt.toIso8601String() : null,
        'created_at': todayAt.toIso8601String(),
      },
    ];

    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        log.add('${req.method} ${req.url.path}?${req.url.query}');
        if (req.url.path == '/api/auth/login') {
          return jsonResponse({'token': 'tok', 'user': userJson(manager: false)});
        }
        if (req.url.path == '/api/tasks') {
          return jsonResponse({
            'data': [],
            'meta': {'current_page': 1, 'last_page': 1},
          });
        }
        if (req.url.path == '/api/tasks/10') {
          return jsonResponse({'data': _task(id: 10, title: 'Задача из уведомления', permissions: _perms())});
        }
        if (req.url.path == '/api/notifications') {
          final unread = (markedAll || openedMarked) ? 0 : 1;
          if (req.url.queryParameters['unread'] == '1') {
            return jsonResponse({
              'data': [],
              'meta': {'current_page': 1, 'last_page': 1, 'unread_count': unread},
            });
          }
          final p = int.tryParse(req.url.queryParameters['page'] ?? '1') ?? 1;
          return jsonResponse({
            'data': p == 1 ? page1 : page2(),
            'meta': {'current_page': p, 'last_page': 2, 'unread_count': unread},
          });
        }
        if (req.url.path == '/api/notifications/n4/read') {
          openedMarked = true;
          return jsonResponse({'message': 'ok'});
        }
        if (req.url.path == '/api/notifications/read-all') {
          markedAll = true;
          return jsonResponse({'message': 'ok'});
        }
        return jsonResponse({'message': 'not found'}, 404);
      }),
    );

    final session = Session(CrmApi(client));
    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-email')), 'ivan@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Уведомления'));
    await tester.pumpAndSettle();

    // Grouped by day headers; time-only under Сегодня/Вчера and full date under Раньше.
    expect(find.text('Сегодня'), findsOneWidget);
    expect(find.text('Вчера'), findsOneWidget);
    expect(find.text('Раньше'), findsOneWidget);
    expect(find.text('09:05'), findsOneWidget);
    expect(find.text('18:15'), findsOneWidget);
    final olderFormatted = '${DateFormat('d MMMM', 'ru').format(olderAt)} 11:00';
    expect(find.text(olderFormatted), findsOneWidget);

    // "Прочитать все" is driven by meta.unread_count (1 on page 2), even though page 1 items are read.
    expect(find.text('Прочитать все'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Показать ещё'), 200);
    await tester.tap(find.text('Показать ещё'));
    await tester.pumpAndSettle();
    expect(find.text('Назначена задача'), findsOneWidget);

    // Opening unread notification marks it read and opens its task.
    await tester.tap(find.text('Назначена задача'));
    await tester.pumpAndSettle();
    expect(log.any((l) => l.startsWith('POST /api/notifications/n4/read')), isTrue);
    expect(find.text('Задача из уведомления'), findsOneWidget);
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();

    // Reset unread to verify "Прочитать все".
    openedMarked = false;
    await tester.tap(find.text('Задачи'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Уведомления'));
    await tester.pumpAndSettle();
    expect(find.text('Прочитать все'), findsOneWidget);
    await tester.tap(find.text('Прочитать все'));
    await tester.pumpAndSettle();
    expect(log.any((l) => l.startsWith('POST /api/notifications/read-all')), isTrue);
    expect(find.text('Прочитать все'), findsNothing);
  });

  testWidgets('ProfileScreen creates MCP token after password confirmation and revokes it', (tester) async {
    setViewport(tester, const Size(390, 844));
    final tokens = <Map<String, dynamic>>[];

    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        if (req.url.path == '/api/auth/login') {
          return jsonResponse({'token': 'tok', 'user': userJson(manager: false)});
        }
        if (req.url.path == '/api/notifications') {
          return jsonResponse({
            'data': [],
            'meta': {'current_page': 1, 'last_page': 1, 'unread_count': 0},
          });
        }
        if (req.url.path == '/api/tasks') {
          return jsonResponse({
            'data': [],
            'meta': {'current_page': 1, 'last_page': 1},
          });
        }
        if (req.url.path == '/api/mcp-tokens' && req.method == 'GET') {
          return jsonResponse({'data': tokens, 'mcp_url': 'http://api.test/mcp/crm'});
        }
        if (req.url.path == '/api/mcp-tokens' && req.method == 'POST') {
          final body = jsonDecode(req.body) as Map<String, dynamic>;
          if (body['password'] != 'password') {
            return jsonResponse({
              'message': 'Неверный пароль.',
              'errors': {
                'password': ['Неверный пароль.'],
              },
            }, 422);
          }
          final created = {
            'id': 42,
            'name': body['name'],
            'expires_at': DateTime.now().add(const Duration(days: 90)).toUtc().toIso8601String(),
          };
          tokens.add(created);
          return jsonResponse({
            'data': created,
            'token': '42|mcp-secret-token',
            'mcp_url': 'http://api.test/mcp/crm',
            'config': {
              'mcpServers': {
                'crm': {
                  'url': 'http://api.test/mcp/crm',
                  'headers': {'Authorization': 'Bearer 42|mcp-secret-token'},
                },
              },
            },
          }, 201);
        }
        if (req.url.path == '/api/mcp-tokens/42' && req.method == 'DELETE') {
          tokens.clear();
          return jsonResponse({'message': 'ok'});
        }
        return jsonResponse({'message': 'not found'}, 404);
      }),
    );

    final session = Session(CrmApi(client));
    await tester.pumpWidget(CrmApp(session: session));
    await session.restore();
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('login-email')), 'ivan@crm.local');
    await tester.enterText(find.byKey(const Key('login-password')), 'password');
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Профиль'));
    await tester.pumpAndSettle();

    expect(find.text('MCP-доступ для ИИ-агентов'), findsOneWidget);
    await tester.tap(find.byKey(const Key('create-mcp-token')));
    await tester.pumpAndSettle();

    // Wrong password shows inline error
    await tester.enterText(find.byKey(const Key('mcp-token-password')), 'wrong');
    await tester.tap(find.byKey(const Key('mcp-token-submit')));
    await tester.pumpAndSettle();
    expect(find.text('Неверный пароль.'), findsOneWidget);

    // Correct password issues token and reveals one-time secret + copy buttons
    await tester.enterText(find.byKey(const Key('mcp-token-password')), 'password');
    await tester.tap(find.byKey(const Key('mcp-token-submit')));
    await tester.pumpAndSettle();

    expect(find.text('42|mcp-secret-token'), findsOneWidget);
    expect(find.byKey(const Key('copy-mcp-token')), findsOneWidget);
    expect(find.byKey(const Key('copy-mcp-json')), findsOneWidget);

    // Revoking removes the token from the list
    await tester.ensureVisible(find.byKey(const Key('revoke-mcp-token-42')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('revoke-mcp-token-42')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('revoke-mcp-token-42')), findsNothing);
  });
}
