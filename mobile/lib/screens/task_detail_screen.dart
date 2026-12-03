import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/api_client.dart';
import '../models/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../util/file_pick.dart';
import '../util/format.dart';
import '../widgets/badges.dart';
import '../widgets/states.dart';
import '../widgets/surface.dart';
import 'task_form_screen.dart';

class TaskDetailScreen extends StatefulWidget {
  const TaskDetailScreen({super.key, required this.taskId});

  final int taskId;

  @override
  State<TaskDetailScreen> createState() => _TaskDetailScreenState();
}

class _TaskDetailScreenState extends State<TaskDetailScreen> {
  Task? _task;
  String? _error;
  bool _busy = false;
  final _comment = TextEditingController();

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _comment.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final task = await context.read<Session>().api.task(widget.taskId);
      if (mounted) setState(() => _task = task);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  /// Runs an action that returns the updated task and shows errors in a snackbar.
  Future<void> _run(Future<Task?> Function() action, {String? done}) async {
    setState(() => _busy = true);
    try {
      final updated = await action();
      if (!mounted) return;
      if (updated != null) setState(() => _task = updated);
      if (done != null) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(done)));
    } on ApiException catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _accept() =>
      _run(() => context.read<Session>().api.accept(widget.taskId), done: 'Задача принята в работу');

  Future<void> _setStatus(TaskStatus status) =>
      _run(() => context.read<Session>().api.changeStatus(widget.taskId, status), done: 'Статус: ${status.label}');

  Future<void> _sendComment() async {
    final text = _comment.text.trim();
    if (text.isEmpty) return;
    final api = context.read<Session>().api;
    await _run(() async {
      await api.addComment(widget.taskId, text);
      _comment.clear();
      return api.task(widget.taskId);
    });
  }

  Future<void> _uploadResult() async {
    final api = context.read<Session>().api;
    final files = await pickUploadFiles();
    if (files.isEmpty) return;
    await _run(() async {
      await api.upload(widget.taskId, files, kind: 'result');
      return api.task(widget.taskId);
    }, done: 'Файлы загружены');
  }

  Future<void> _edit(Task task) async {
    final updated = await Navigator.of(
      context,
    ).push<Task>(MaterialPageRoute(builder: (_) => TaskFormScreen(task: task)));
    // The form may have uploaded files after saving; reload for the full card.
    if (updated != null && mounted) await _load();
  }

  Future<void> _openFile(Attachment a) async {
    final ok = await launchUrl(Uri.parse(a.signedUrl), mode: LaunchMode.externalApplication);
    if (!ok && mounted) showError(context, 'Не удалось открыть файл');
  }

  @override
  Widget build(BuildContext context) {
    final task = _task;
    return Scaffold(
      appBar: AppBar(
        title: task == null ? const Text('Задача') : Text('Задача #${task.id}', style: monoStyle(context, size: 15)),
        actions: [
          if (task != null && task.permissions.update)
            Padding(
              padding: const EdgeInsets.only(right: 8),
              child: TextButton.icon(
                onPressed: _busy ? null : () => _edit(task),
                icon: const Icon(Icons.edit_outlined, size: 18),
                label: const Text('Изменить'),
              ),
            ),
        ],
        bottom: _busy
            ? const PreferredSize(preferredSize: Size.fromHeight(2), child: LinearProgressIndicator(minHeight: 2))
            : null,
      ),
      body: task == null
          ? (_error != null
                ? ErrorView(message: _error!, onRetry: _load)
                : const Center(child: CircularProgressIndicator()))
          : RefreshIndicator(onRefresh: _load, child: _content(task)),
      bottomNavigationBar: task != null && task.permissions.comment ? _commentBar() : null,
    );
  }

  Widget _content(Task task) {
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    final p = task.permissions;
    final materials = task.attachments.where((a) => !a.isResult).toList();
    final results = task.attachments.where((a) => a.isResult).toList();

    return ListView(
      padding: const EdgeInsets.fromLTRB(0, 20, 0, 32),
      children: [
        Readable(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Wrap(
                spacing: 10,
                runSpacing: 8,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  StatusPill(task.status),
                  PriorityMark(task.priority),
                  if (task.isShared)
                    Pill(label: 'Общая задача команды', color: theme.colorScheme.primary, icon: Icons.groups_outlined),
                  if (task.isOverdue) Pill(label: 'Просрочена', color: c.danger, icon: Icons.warning_amber_rounded),
                ],
              ),
              const SizedBox(height: 12),
              Text(task.title, style: theme.textTheme.headlineSmall),
              const SizedBox(height: 20),
              _facts(task),
              if (p.accept) ...[
                const SizedBox(height: 16),
                FilledButton.icon(
                  onPressed: _busy ? null : _accept,
                  icon: const Icon(Icons.play_arrow_rounded),
                  label: const Text('Принять в работу'),
                ),
              ],
              if (p.changeStatus && p.allowedStatuses.isNotEmpty) ...[
                const SizedBox(height: 24),
                const SectionHeader('Статус'),
                SegmentedButton<TaskStatus>(
                  showSelectedIcon: false,
                  emptySelectionAllowed: true,
                  segments: [
                    for (final s in p.allowedStatuses)
                      ButtonSegment(
                        value: s,
                        label: Text(s.label, overflow: TextOverflow.ellipsis),
                      ),
                  ],
                  selected: {if (p.allowedStatuses.contains(task.status)) task.status},
                  onSelectionChanged: _busy
                      ? null
                      : (v) {
                          if (v.isNotEmpty && v.first != task.status) _setStatus(v.first);
                        },
                ),
              ],
              if ((task.description ?? '').isNotEmpty) ...[
                const SizedBox(height: 28),
                const SectionHeader('Описание'),
                SelectableText(task.description!, style: theme.textTheme.bodyLarge),
              ],
              const SizedBox(height: 28),
              _filesSection('Файлы и скриншоты', materials, empty: 'Постановщик не приложил файлов'),
              const SizedBox(height: 28),
              _filesSection(
                'Результат выполнения',
                results,
                empty: p.attach ? 'Приложите отчёт, скриншот или архив с результатом' : 'Результат ещё не приложен',
                action: p.attach
                    ? TextButton.icon(
                        onPressed: _busy ? null : _uploadResult,
                        icon: const Icon(Icons.upload_file, size: 18),
                        label: const Text('Прикрепить'),
                      )
                    : null,
              ),
              const SizedBox(height: 28),
              SectionHeader('Комментарии', count: task.comments.length),
              if (task.comments.isEmpty)
                Text('Пока нет комментариев', style: theme.textTheme.bodySmall)
              else
                for (final cm in task.comments) _commentTile(cm),
            ],
          ),
        ),
      ],
    );
  }

  /// Who and when, as a two-column grid on a single card.
  Widget _facts(Task task) {
    final rows = <(IconData, String, String)>[
      (Icons.schedule, 'Срок', formatDateTime(task.dueAt)),
      (Icons.person_outline, 'Ответственный', task.assignee?.name ?? 'не назначен'),
      if (task.team != null) (Icons.groups_outlined, 'Команда', task.team!.name),
      if (task.creator != null) (Icons.edit_note, 'Постановщик', task.creator!.name),
      if (task.acceptedAt != null) (Icons.play_circle_outline, 'Принята', formatDateTime(task.acceptedAt!)),
      if (task.completedAt != null) (Icons.check_circle_outline, 'Выполнена', formatDateTime(task.completedAt!)),
    ];
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    return HoverCard(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
      child: LayoutBuilder(
        builder: (context, box) {
          final cols = box.maxWidth >= 440 ? 2 : 1;
          final width = (box.maxWidth - (cols - 1) * 16) / cols;
          return Wrap(
            spacing: 16,
            children: [
              for (final (icon, label, value) in rows)
                SizedBox(
                  width: width,
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Padding(
                          padding: const EdgeInsets.only(top: 2),
                          child: Icon(icon, size: 18, color: c.muted),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(label, style: theme.textTheme.labelMedium),
                              const SizedBox(height: 2),
                              Text(
                                value,
                                style: theme.textTheme.bodyMedium?.copyWith(
                                  fontWeight: FontWeight.w500,
                                  color: label == 'Срок' && task.isOverdue ? c.danger : null,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }

  Widget _commentTile(Comment cm) {
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Avatar(cm.author.name, size: 32),
          const SizedBox(width: 10),
          Expanded(
            child: Container(
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
              decoration: BoxDecoration(
                color: c.card,
                border: Border.all(color: c.border),
                borderRadius: const BorderRadius.only(
                  topRight: Radius.circular(12),
                  bottomLeft: Radius.circular(12),
                  bottomRight: Radius.circular(12),
                  topLeft: Radius.circular(4),
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(child: Text(cm.author.name, style: theme.textTheme.labelLarge)),
                      if (cm.createdAt != null) Text(formatDue(cm.createdAt!), style: metaStyle(context, size: 12)),
                    ],
                  ),
                  const SizedBox(height: 4),
                  SelectableText(cm.body, style: theme.textTheme.bodyMedium),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _filesSection(String title, List<Attachment> files, {required String empty, Widget? action}) {
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionHeader(title, count: files.isEmpty ? null : files.length, action: action),
        if (files.isEmpty)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: c.border),
            ),
            child: Text(empty, style: theme.textTheme.bodySmall),
          ),
        for (final a in files)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: HoverCard(
              onTap: () => _openFile(a),
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
              child: Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: theme.colorScheme.primaryContainer,
                      borderRadius: BorderRadius.circular(9),
                    ),
                    child: Icon(
                      a.isImage ? Icons.image_outlined : Icons.description_outlined,
                      size: 19,
                      color: theme.colorScheme.onPrimaryContainer,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(a.name, overflow: TextOverflow.ellipsis, style: theme.textTheme.bodyMedium),
                        Text(
                          [formatSize(a.size), if (a.uploadedBy != null) a.uploadedBy!.name].join(' · '),
                          style: theme.textTheme.bodySmall,
                        ),
                      ],
                    ),
                  ),
                  Icon(Icons.open_in_new, size: 18, color: c.muted),
                ],
              ),
            ),
          ),
      ],
    );
  }

  Widget _commentBar() {
    final c = CrmColors.of(context);
    return Container(
      decoration: BoxDecoration(
        color: c.card,
        border: Border(top: BorderSide(color: c.border)),
      ),
      child: SafeArea(
        child: Padding(
          padding: EdgeInsets.fromLTRB(12, 10, 8, 10 + MediaQuery.viewInsetsOf(context).bottom),
          child: Readable(
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _comment,
                    minLines: 1,
                    maxLines: 4,
                    textInputAction: TextInputAction.send,
                    onSubmitted: (_) => _sendComment(),
                    decoration: const InputDecoration(hintText: 'Написать комментарий', isDense: true),
                  ),
                ),
                const SizedBox(width: 4),
                IconButton.filled(
                  onPressed: _busy ? null : _sendComment,
                  icon: const Icon(Icons.arrow_upward_rounded),
                  tooltip: 'Отправить',
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
