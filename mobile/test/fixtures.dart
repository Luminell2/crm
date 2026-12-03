import 'dart:convert';

import 'package:http/http.dart' as http;

/// JSON response the way Laravel sends it: UTF-8 bytes, no charset in the header.
http.Response jsonResponse(Object? body, [int status = 200]) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json'});

Map<String, dynamic> userJson({bool manager = false}) => {
  'id': manager ? 2 : 3,
  'name': manager ? 'Руководитель' : 'Иван Петров',
  'email': manager ? 'manager@crm.local' : 'ivan@crm.local',
  'role': manager ? 'manager' : 'employee',
  'role_label': manager ? 'Руководитель' : 'Сотрудник',
  'position': null,
  'can_manage_tasks': manager,
  'teams': [
    {'id': 1, 'name': 'Отдел разработки'},
  ],
};

Map<String, dynamic> taskJson({
  int id = 10,
  String status = 'new',
  bool shared = false,
  bool overdue = false,
  Map<String, dynamic>? permissions,
}) => {
  'id': id,
  'title': 'Подготовить отчёт',
  'description': 'Квартальный отчёт',
  'priority': 'urgent',
  'priority_label': 'Срочный',
  'status': status,
  'status_label': 'Новая',
  'due_at': '2026-12-11T18:00:00+05:00',
  'is_overdue': overdue,
  'is_shared': shared,
  'accepted_at': null,
  'completed_at': null,
  'created_at': '2026-12-03T10:00:00+05:00',
  'creator': {'id': 2, 'name': 'Руководитель'},
  'assignee': shared ? null : {'id': 3, 'name': 'Иван Петров'},
  'team': {'id': 1, 'name': 'Отдел разработки'},
  'attachments_count': 1,
  'comments_count': 0,
  'attachments': [
    {
      'id': 5,
      'kind': 'result',
      'name': 'report.pdf',
      'mime_type': 'application/pdf',
      'size': 2048,
      'is_image': false,
      'download_url': 'http://localhost:8000/api/attachments/5/download',
      'signed_url': 'http://localhost:8000/files/5/signed?signature=x',
      'uploaded_by': {'id': 3, 'name': 'Иван Петров'},
      'created_at': '2026-12-03T10:00:00+05:00',
    },
  ],
  'comments': [],
  'permissions': ?permissions,
};
