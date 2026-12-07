/// Data classes mirroring the Laravel API resources.
library;

DateTime? _date(Object? v) => v == null ? null : DateTime.parse(v as String).toLocal();

enum TaskStatus {
  newTask('new', 'Новая'),
  inProgress('in_progress', 'В работе'),
  onReview('on_review', 'На проверке'),
  done('done', 'Выполнена'),
  cancelled('cancelled', 'Отменена');

  const TaskStatus(this.value, this.label);
  final String value;
  final String label;

  static TaskStatus parse(String v) => values.firstWhere((s) => s.value == v, orElse: () => newTask);
}

enum TaskPriority {
  low('low', 'Низкий'),
  medium('medium', 'Средний'),
  high('high', 'Высокий'),
  urgent('urgent', 'Срочный');

  const TaskPriority(this.value, this.label);
  final String value;
  final String label;

  static TaskPriority parse(String v) => values.firstWhere((p) => p.value == v, orElse: () => medium);
}

class Person {
  const Person({required this.id, required this.name});

  factory Person.fromJson(Map<String, dynamic> j) => Person(id: j['id'] as int, name: j['name'] as String);

  final int id;
  final String name;
}

class Team {
  const Team({required this.id, required this.name});

  factory Team.fromJson(Map<String, dynamic> j) => Team(id: j['id'] as int, name: j['name'] as String);

  final int id;
  final String name;
}

class User {
  const User({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    required this.roleLabel,
    required this.canManageTasks,
    this.position,
    this.teams = const [],
  });

  factory User.fromJson(Map<String, dynamic> j) => User(
    id: j['id'] as int,
    name: j['name'] as String,
    email: j['email'] as String,
    role: j['role'] as String,
    roleLabel: j['role_label'] as String? ?? j['role'] as String,
    position: j['position'] as String?,
    canManageTasks: j['can_manage_tasks'] as bool? ?? false,
    teams: [for (final t in (j['teams'] as List? ?? [])) Team.fromJson(t as Map<String, dynamic>)],
  );

  final int id;
  final String name;
  final String email;
  final String role;
  final String roleLabel;
  final String? position;
  final bool canManageTasks;
  final List<Team> teams;
}

class Attachment {
  const Attachment({
    required this.id,
    required this.kind,
    required this.name,
    required this.size,
    required this.isImage,
    required this.downloadUrl,
    required this.signedUrl,
    this.mimeType,
    this.uploadedBy,
    this.createdAt,
  });

  factory Attachment.fromJson(Map<String, dynamic> j) => Attachment(
    id: j['id'] as int,
    kind: j['kind'] as String,
    name: j['name'] as String,
    mimeType: j['mime_type'] as String?,
    size: j['size'] as int? ?? 0,
    isImage: j['is_image'] as bool? ?? false,
    downloadUrl: j['download_url'] as String,
    signedUrl: j['signed_url'] as String? ?? j['download_url'] as String,
    uploadedBy: j['uploaded_by'] == null ? null : Person.fromJson(j['uploaded_by'] as Map<String, dynamic>),
    createdAt: _date(j['created_at']),
  );

  final int id;
  final String kind;
  final String name;
  final String? mimeType;
  final int size;
  final bool isImage;
  final String downloadUrl;
  final String signedUrl;
  final Person? uploadedBy;
  final DateTime? createdAt;

  bool get isResult => kind == 'result';
}

class Comment {
  const Comment({required this.id, required this.body, required this.author, this.createdAt});

  factory Comment.fromJson(Map<String, dynamic> j) => Comment(
    id: j['id'] as int,
    body: j['body'] as String,
    author: Person.fromJson(j['author'] as Map<String, dynamic>),
    createdAt: _date(j['created_at']),
  );

  final int id;
  final String body;
  final Person author;
  final DateTime? createdAt;
}

class TaskPermissions {
  const TaskPermissions({
    this.accept = false,
    this.changeStatus = false,
    this.allowedStatuses = const [],
    this.comment = false,
    this.attach = false,
    this.update = false,
  });

  factory TaskPermissions.fromJson(Map<String, dynamic> j) => TaskPermissions(
    accept: j['accept'] as bool? ?? false,
    changeStatus: j['change_status'] as bool? ?? false,
    allowedStatuses: [for (final s in (j['allowed_statuses'] as List? ?? [])) TaskStatus.parse(s as String)],
    comment: j['comment'] as bool? ?? false,
    attach: j['attach'] as bool? ?? false,
    update: j['update'] as bool? ?? false,
  );

  final bool accept;
  final bool changeStatus;
  final List<TaskStatus> allowedStatuses;
  final bool comment;
  final bool attach;
  final bool update;
}

class Task {
  const Task({
    required this.id,
    required this.title,
    required this.priority,
    required this.status,
    required this.dueAt,
    required this.isOverdue,
    required this.isShared,
    this.description,
    this.creator,
    this.assignee,
    this.team,
    this.acceptedAt,
    this.completedAt,
    this.attachmentsCount = 0,
    this.commentsCount = 0,
    this.attachments = const [],
    this.comments = const [],
    this.permissions = const TaskPermissions(),
  });

  factory Task.fromJson(Map<String, dynamic> j) {
    final attachments = [
      for (final a in (j['attachments'] as List? ?? [])) Attachment.fromJson(a as Map<String, dynamic>),
    ];
    final comments = [for (final c in (j['comments'] as List? ?? [])) Comment.fromJson(c as Map<String, dynamic>)];
    return Task(
      id: j['id'] as int,
      title: j['title'] as String,
      description: j['description'] as String?,
      priority: TaskPriority.parse(j['priority'] as String),
      status: TaskStatus.parse(j['status'] as String),
      dueAt: _date(j['due_at'])!,
      isOverdue: j['is_overdue'] as bool? ?? false,
      isShared: j['is_shared'] as bool? ?? false,
      creator: j['creator'] == null ? null : Person.fromJson(j['creator'] as Map<String, dynamic>),
      assignee: j['assignee'] == null ? null : Person.fromJson(j['assignee'] as Map<String, dynamic>),
      team: j['team'] == null ? null : Team.fromJson(j['team'] as Map<String, dynamic>),
      acceptedAt: _date(j['accepted_at']),
      completedAt: _date(j['completed_at']),
      attachmentsCount: j['attachments_count'] as int? ?? attachments.length,
      commentsCount: j['comments_count'] as int? ?? comments.length,
      attachments: attachments,
      comments: comments,
      permissions: j['permissions'] == null
          ? const TaskPermissions()
          : TaskPermissions.fromJson(j['permissions'] as Map<String, dynamic>),
    );
  }

  final int id;
  final String title;
  final String? description;
  final TaskPriority priority;
  final TaskStatus status;
  final DateTime dueAt;
  final bool isOverdue;
  final bool isShared;
  final Person? creator;
  final Person? assignee;
  final Team? team;
  final DateTime? acceptedAt;
  final DateTime? completedAt;
  final int attachmentsCount;
  final int commentsCount;
  final List<Attachment> attachments;
  final List<Comment> comments;
  final TaskPermissions permissions;
}

class AppNotification {
  const AppNotification({
    required this.id,
    required this.type,
    required this.title,
    required this.message,
    this.taskId,
    this.readAt,
    this.createdAt,
  });

  factory AppNotification.fromJson(Map<String, dynamic> j) => AppNotification(
    id: j['id'] as String,
    type: j['type'] as String,
    title: j['title'] as String? ?? '',
    message: j['message'] as String? ?? '',
    taskId: j['task_id'] as int?,
    readAt: _date(j['read_at']),
    createdAt: _date(j['created_at']),
  );

  final String id;
  final String type;
  final String title;
  final String message;
  final int? taskId;
  final DateTime? readAt;
  final DateTime? createdAt;

  bool get isRead => readAt != null;
}

class McpToken {
  const McpToken({required this.id, required this.name, this.lastUsedAt, this.expiresAt, this.createdAt});

  factory McpToken.fromJson(Map<String, dynamic> j) => McpToken(
    id: j['id'] as int,
    name: j['name'] as String,
    lastUsedAt: _date(j['last_used_at']),
    expiresAt: _date(j['expires_at']),
    createdAt: _date(j['created_at']),
  );

  final int id;
  final String name;
  final DateTime? lastUsedAt;
  final DateTime? expiresAt;
  final DateTime? createdAt;
}

class CreatedMcpToken {
  const CreatedMcpToken({required this.info, required this.token, required this.mcpUrl, required this.config});

  factory CreatedMcpToken.fromJson(Map<String, dynamic> j) => CreatedMcpToken(
    info: McpToken.fromJson(j['data'] as Map<String, dynamic>),
    token: j['token'] as String,
    mcpUrl: j['mcp_url'] as String,
    config: j['config'] as Map<String, dynamic>,
  );

  final McpToken info;
  final String token;
  final String mcpUrl;
  final Map<String, dynamic> config;
}

/// One page of a Laravel paginated response.
class Paged<T> {
  const Paged({required this.items, required this.currentPage, required this.lastPage, this.meta = const {}});

  factory Paged.fromJson(Map<String, dynamic> j, T Function(Map<String, dynamic>) parse) {
    final meta = j['meta'] as Map<String, dynamic>? ?? const {};
    return Paged(
      items: [for (final e in (j['data'] as List)) parse(e as Map<String, dynamic>)],
      currentPage: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      meta: meta,
    );
  }

  final List<T> items;
  final int currentPage;
  final int lastPage;
  final Map<String, dynamic> meta;

  bool get hasMore => currentPage < lastPage;
}
