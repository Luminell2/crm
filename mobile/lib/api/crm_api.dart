import '../models/models.dart';
import 'api_client.dart';

/// Typed wrapper over the CRM endpoints.
class CrmApi {
  CrmApi(this.client);

  final ApiClient client;

  Future<({String token, User user})> login(String email, String password) async {
    final json =
        await client.post('auth/login', {'email': email, 'password': password, 'device_name': 'flutter'})
            as Map<String, dynamic>;
    return (token: json['token'] as String, user: User.fromJson(json['user'] as Map<String, dynamic>));
  }

  Future<User> me() async =>
      User.fromJson((await client.get('auth/me') as Map<String, dynamic>)['data'] as Map<String, dynamic>);

  Future<void> logout({String? deviceToken}) => client.post('auth/logout', {'device_token': ?deviceToken});

  Future<void> registerDeviceToken(String token, {required String platform, String? deviceName}) =>
      client.post('device-tokens', {'token': token, 'platform': platform, 'device_name': ?deviceName});

  Future<void> unregisterDeviceToken(String token) => client.delete('device-tokens', {'token': token});

  Future<Paged<Task>> tasks({
    String scope = 'all',
    TaskStatus? status,
    TaskPriority? priority,
    bool overdueOnly = false,
    String? search,
    int page = 1,
  }) async {
    final json =
        await client.get(
              'tasks',
              query: {
                'scope': scope,
                'status': status?.value,
                'priority': priority?.value,
                'overdue': overdueOnly ? '1' : null,
                'search': search,
                'page': page,
              },
            )
            as Map<String, dynamic>;
    return Paged.fromJson(json, Task.fromJson);
  }

  Future<Task> task(int id) async => _task(await client.get('tasks/$id'));

  Future<Task> createTask({
    required String title,
    String? description,
    int? assigneeId,
    int? teamId,
    required TaskPriority priority,
    required DateTime dueAt,
    List<UploadFile> attachments = const [],
  }) async {
    final json = await client.multipart(
      'tasks',
      fields: {
        'title': title,
        if (description != null && description.isNotEmpty) 'description': description,
        if (assigneeId != null) 'assignee_id': '$assigneeId',
        if (teamId != null) 'team_id': '$teamId',
        'priority': priority.value,
        'due_at': dueAt.toUtc().toIso8601String(),
      },
      fileField: 'attachments',
      files: attachments,
    );
    return _task(json);
  }

  /// Manager edit. Assignee and team are always sent so clearing one reaches the server.
  Future<Task> updateTask(
    int id, {
    required String title,
    String? description,
    int? assigneeId,
    int? teamId,
    required TaskPriority priority,
    required DateTime dueAt,
  }) async => _task(
    await client.patch('tasks/$id', {
      'title': title,
      'description': (description == null || description.isEmpty) ? null : description,
      'assignee_id': assigneeId,
      'team_id': teamId,
      'priority': priority.value,
      'due_at': dueAt.toUtc().toIso8601String(),
    }),
  );

  Future<Task> accept(int id) async => _task(await client.post('tasks/$id/accept'));

  Future<Task> changeStatus(int id, TaskStatus status) async =>
      _task(await client.patch('tasks/$id/status', {'status': status.value}));

  Future<Comment> addComment(int taskId, String body) async {
    final json = await client.post('tasks/$taskId/comments', {'body': body}) as Map<String, dynamic>;
    return Comment.fromJson(json['data'] as Map<String, dynamic>);
  }

  Future<List<Attachment>> upload(int taskId, List<UploadFile> files, {String kind = 'result'}) async {
    final json =
        await client.multipart('tasks/$taskId/attachments', fields: {'kind': kind}, files: files)
            as Map<String, dynamic>;
    return [for (final a in json['data'] as List) Attachment.fromJson(a as Map<String, dynamic>)];
  }

  Future<List<Person>> users() async {
    final json = await client.get('users') as Map<String, dynamic>;
    return [for (final u in json['data'] as List) Person.fromJson(u as Map<String, dynamic>)];
  }

  Future<List<Team>> teams() async {
    final json = await client.get('teams') as Map<String, dynamic>;
    return [for (final t in json['data'] as List) Team.fromJson(t as Map<String, dynamic>)];
  }

  Future<Paged<AppNotification>> notifications({int page = 1}) async {
    final json = await client.get('notifications', query: {'page': page}) as Map<String, dynamic>;
    return Paged.fromJson(json, AppNotification.fromJson);
  }

  Future<int> unreadCount() async {
    final json = await client.get('notifications', query: {'unread': '1'}) as Map<String, dynamic>;
    return (json['meta'] as Map<String, dynamic>)['unread_count'] as int? ?? 0;
  }

  Future<void> markRead(String id) => client.post('notifications/$id/read');

  Future<void> markAllRead() => client.post('notifications/read-all');

  Future<({List<McpToken> tokens, String mcpUrl})> mcpTokens() async {
    final json = await client.get('mcp-tokens') as Map<String, dynamic>;
    return (
      tokens: [for (final t in (json['data'] as List)) McpToken.fromJson(t as Map<String, dynamic>)],
      mcpUrl: json['mcp_url'] as String? ?? '',
    );
  }

  Future<CreatedMcpToken> createMcpToken({required String name, required String password}) async {
    final json = await client.post('mcp-tokens', {'name': name, 'password': password}) as Map<String, dynamic>;
    return CreatedMcpToken.fromJson(json);
  }

  Future<void> revokeMcpToken(int id) => client.delete('mcp-tokens/$id');

  Task _task(dynamic json) => Task.fromJson((json as Map<String, dynamic>)['data'] as Map<String, dynamic>);
}
