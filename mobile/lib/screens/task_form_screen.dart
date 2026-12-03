import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../models/models.dart';
import '../state/session.dart';
import '../util/file_pick.dart';
import '../util/format.dart';
import '../widgets/states.dart';
import '../widgets/surface.dart';

/// Task creation and editing for managers: title, description, assignee or
/// team, deadline, priority and attached files/screenshots.
class TaskFormScreen extends StatefulWidget {
  const TaskFormScreen({super.key, this.task});

  /// The task to edit; null creates a new one.
  final Task? task;

  @override
  State<TaskFormScreen> createState() => _TaskFormScreenState();
}

class _TaskFormScreenState extends State<TaskFormScreen> {
  final _form = GlobalKey<FormState>();
  late final _title = TextEditingController(text: widget.task?.title);
  late final _description = TextEditingController(text: widget.task?.description);
  List<Person> _people = [];
  List<Team> _teams = [];
  late int? _assigneeId = widget.task?.assignee?.id;
  late int? _teamId = widget.task?.team?.id;
  late TaskPriority _priority = widget.task?.priority ?? TaskPriority.medium;
  late DateTime _due =
      widget.task?.dueAt ??
      DateTime.now()
          .add(const Duration(days: 1))
          .copyWith(hour: 18, minute: 0, second: 0, millisecond: 0, microsecond: 0);

  bool get _editing => widget.task != null;
  final List<UploadFile> _files = [];
  bool _loading = true;
  bool _saving = false;
  Map<String, List<String>> _fieldErrors = {};
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadDirectory();
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<void> _loadDirectory() async {
    final api = context.read<Session>().api;
    try {
      final results = await Future.wait([api.users(), api.teams()]);
      if (!mounted) return;
      final people = results[0] as List<Person>;
      final teams = results[1] as List<Team>;
      // The dropdowns need the current values among their items, even if the
      // assignee was deactivated or the team is outside the directory list.
      final task = widget.task;
      setState(() {
        _people = [
          ...people,
          if (task?.assignee != null && !people.any((p) => p.id == task!.assignee!.id)) task!.assignee!,
        ];
        _teams = [...teams, if (task?.team != null && !teams.any((t) => t.id == task!.team!.id)) task!.team!];
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _pickDue() async {
    final date = await showDatePicker(
      context: context,
      initialDate: _due,
      // An overdue task being edited keeps its past date selectable.
      firstDate: _due.isBefore(DateTime.now()) ? _due : DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 730)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(_due));
    if (time == null) return;
    setState(() => _due = DateTime(date.year, date.month, date.day, time.hour, time.minute));
  }

  Future<void> _addFiles() async {
    final files = await pickUploadFiles();
    if (files.isNotEmpty) setState(() => _files.addAll(files));
  }

  Future<void> _save() async {
    setState(() => _fieldErrors = {});
    if (!_form.currentState!.validate()) return;
    if (_assigneeId == null && _teamId == null) {
      setState(
        () => _fieldErrors = {
          'team_id': ['Выберите ответственного или команду'],
        },
      );
      return;
    }
    setState(() => _saving = true);
    final api = context.read<Session>().api;
    try {
      final Task task;
      if (_editing) {
        task = await api.updateTask(
          widget.task!.id,
          title: _title.text.trim(),
          description: _description.text.trim(),
          assigneeId: _assigneeId,
          teamId: _teamId,
          priority: _priority,
          dueAt: _due,
        );
        if (_files.isNotEmpty) await api.upload(task.id, _files, kind: 'attachment');
      } else {
        task = await api.createTask(
          title: _title.text.trim(),
          description: _description.text.trim(),
          assigneeId: _assigneeId,
          teamId: _teamId,
          priority: _priority,
          dueAt: _due,
          attachments: _files,
        );
      }
      if (mounted) Navigator.of(context).pop(task);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _fieldErrors = e.fieldErrors);
      showError(context, e);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  String? _err(String field) => _fieldErrors[field]?.first;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_editing ? 'Изменить задачу' : 'Новая задача'),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: FilledButton(
              key: const Key('task-form-save'),
              onPressed: _saving || _loading ? null : _save,
              child: Text(_editing ? 'Сохранить' : 'Создать'),
            ),
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
          ? ErrorView(
              message: _error!,
              onRetry: () {
                setState(() {
                  _error = null;
                  _loading = true;
                });
                _loadDirectory();
              },
            )
          : Form(
              key: _form,
              child: ListView(
                padding: const EdgeInsets.symmetric(vertical: 16),
                children: [
                  Readable(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (_saving) const LinearProgressIndicator(),
                        TextFormField(
                          controller: _title,
                          decoration: InputDecoration(labelText: 'Название', errorText: _err('title')),
                          validator: (v) => (v == null || v.trim().isEmpty) ? 'Введите название' : null,
                        ),
                        const SizedBox(height: 16),
                        TextFormField(
                          controller: _description,
                          minLines: 4,
                          maxLines: 10,
                          decoration: const InputDecoration(labelText: 'Подробное описание', alignLabelWithHint: true),
                        ),
                        const SizedBox(height: 16),
                        DropdownButtonFormField<int?>(
                          initialValue: _assigneeId,
                          isExpanded: true,
                          decoration: InputDecoration(
                            labelText: 'Ответственный сотрудник',
                            errorText: _err('assignee_id'),
                          ),
                          items: [
                            const DropdownMenuItem(value: null, child: Text('— не назначать (общая задача) —')),
                            for (final p in _people) DropdownMenuItem(value: p.id, child: Text(p.name)),
                          ],
                          onChanged: (v) => setState(() => _assigneeId = v),
                        ),
                        const SizedBox(height: 16),
                        DropdownButtonFormField<int?>(
                          initialValue: _teamId,
                          isExpanded: true,
                          decoration: InputDecoration(
                            labelText: 'Команда',
                            helperText: 'Без ответственного задачу сможет взять любой участник команды',
                            helperMaxLines: 2,
                            errorText: _err('team_id'),
                          ),
                          items: [
                            const DropdownMenuItem(value: null, child: Text('—')),
                            for (final t in _teams) DropdownMenuItem(value: t.id, child: Text(t.name)),
                          ],
                          onChanged: (v) => setState(() => _teamId = v),
                        ),
                        const SizedBox(height: 16),
                        InkWell(
                          onTap: _pickDue,
                          child: InputDecorator(
                            decoration: InputDecoration(
                              labelText: 'Дата и время выполнения',
                              errorText: _err('due_at'),
                            ),
                            child: Row(
                              children: [
                                const Icon(Icons.event, size: 20),
                                const SizedBox(width: 8),
                                Text(formatDateTime(_due)),
                              ],
                            ),
                          ),
                        ),
                        const SizedBox(height: 16),
                        Text('Приоритет', style: Theme.of(context).textTheme.labelLarge),
                        const SizedBox(height: 8),
                        SegmentedButton<TaskPriority>(
                          segments: [
                            for (final p in TaskPriority.values) ButtonSegment(value: p, label: Text(p.label)),
                          ],
                          selected: {_priority},
                          showSelectedIcon: false,
                          onSelectionChanged: (s) => setState(() => _priority = s.first),
                        ),
                        const SizedBox(height: 16),
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                _editing ? 'Добавить файлы (${_files.length})' : 'Файлы и скриншоты (${_files.length})',
                                style: Theme.of(context).textTheme.labelLarge,
                              ),
                            ),
                            TextButton.icon(
                              onPressed: _addFiles,
                              icon: const Icon(Icons.attach_file),
                              label: const Text('Добавить'),
                            ),
                          ],
                        ),
                        for (final (i, f) in _files.indexed)
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            leading: const Icon(Icons.insert_drive_file_outlined),
                            title: Text(f.name, overflow: TextOverflow.ellipsis),
                            subtitle: Text(formatSize(f.bytes.length)),
                            trailing: IconButton(
                              icon: const Icon(Icons.close),
                              onPressed: () => setState(() => _files.removeAt(i)),
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}
