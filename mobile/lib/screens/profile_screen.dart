import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../api/crm_api.dart';
import '../models/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/badges.dart';
import '../widgets/surface.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  List<McpToken> _tokens = const [];
  String _mcpUrl = '';
  bool _loadingTokens = true;
  CreatedMcpToken? _justCreated;

  @override
  void initState() {
    super.initState();
    _loadTokens();
  }

  Future<void> _loadTokens() async {
    final api = context.read<Session>().api;
    try {
      final result = await api.mcpTokens();
      if (!mounted) return;
      setState(() {
        _tokens = result.tokens;
        _mcpUrl = result.mcpUrl;
        _loadingTokens = false;
      });
    } on ApiException {
      if (!mounted) return;
      setState(() => _loadingTokens = false);
    }
  }

  Future<void> _openCreateDialog() async {
    final created = await showDialog<CreatedMcpToken>(
      context: context,
      builder: (_) => _CreateMcpTokenDialog(api: context.read<Session>().api),
    );
    if (created == null || !mounted) return;
    setState(() {
      _justCreated = created;
      _mcpUrl = created.mcpUrl;
      _tokens = [created.info, ..._tokens];
    });
  }

  Future<void> _revoke(McpToken token) async {
    final api = context.read<Session>().api;
    try {
      await api.revokeMcpToken(token.id);
      if (!mounted) return;
      setState(() {
        _tokens = _tokens.where((t) => t.id != token.id).toList();
        if (_justCreated?.info.id == token.id) _justCreated = null;
      });
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Токен «${token.name}» отозван')));
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _copy(String text, String label) async {
    await Clipboard.setData(ClipboardData(text: text));
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$label скопирован')));
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    final user = session.user!;
    final theme = Theme.of(context);
    final c = CrmColors.of(context);

    Widget row(IconData icon, String label, String value, {Widget? trailing}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        children: [
          Icon(icon, size: 18, color: c.muted),
          const SizedBox(width: 12),
          SizedBox(width: 112, child: Text(label, style: theme.textTheme.labelMedium)),
          Expanded(
            child: Text(value, style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500)),
          ),
          ?trailing,
        ],
      ),
    );

    return Scaffold(
      appBar: AppBar(titleSpacing: 0, title: const PageTitle('Профиль')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(0, 20, 0, 32),
        children: [
          Readable(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    Avatar(user.name, size: 56),
                    const SizedBox(width: 16),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(user.name, style: theme.textTheme.titleLarge),
                          const SizedBox(height: 2),
                          Text(
                            [user.roleLabel, if (user.position != null) user.position!].join(' · '),
                            style: theme.textTheme.bodyMedium?.copyWith(color: c.muted),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 24),
                HoverCard(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                  child: Column(
                    children: [
                      row(Icons.alternate_email, 'Логин', user.email),
                      const Divider(),
                      row(
                        Icons.groups_outlined,
                        'Команды',
                        user.teams.isEmpty ? '—' : user.teams.map((t) => t.name).join(', '),
                      ),
                      const Divider(),
                      row(
                        session.pushRegistered ? Icons.notifications_active_outlined : Icons.notifications_off_outlined,
                        'Push-уведомления',
                        session.pushRegistered ? 'Включены' : 'Выключены',
                        trailing: !session.pushRegistered && session.push.isSupported
                            ? TextButton(onPressed: () => session.syncPushToken(), child: const Text('Включить'))
                            : null,
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 20),
                _buildMcpSection(context),
                const SizedBox(height: 24),
                OutlinedButton.icon(
                  onPressed: () => session.logout(),
                  icon: const Icon(Icons.logout, size: 18),
                  label: const Text('Выйти'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildMcpSection(BuildContext context) {
    final theme = Theme.of(context);
    final c = CrmColors.of(context);
    final dateFmt = DateFormat('d MMM yyyy', 'ru');

    return HoverCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Icon(Icons.key_outlined, size: 19, color: theme.colorScheme.primary),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('MCP-доступ для ИИ-агентов', style: theme.textTheme.titleSmall),
                    if (_mcpUrl.isNotEmpty) Text(_mcpUrl, style: monoStyle(context, size: 12, color: c.muted)),
                  ],
                ),
              ),
              FilledButton.tonalIcon(
                key: const Key('create-mcp-token'),
                onPressed: _openCreateDialog,
                icon: const Icon(Icons.add, size: 18),
                label: const Text('Токен'),
              ),
            ],
          ),
          if (_justCreated != null) ...[
            const SizedBox(height: 14),
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: theme.colorScheme.primary.withValues(alpha: 0.08),
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: theme.colorScheme.primary.withValues(alpha: 0.3)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          'Токен «${_justCreated!.info.name}» — сохраните сейчас (показывается один раз)',
                          style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.primary),
                        ),
                      ),
                      IconButton(
                        tooltip: 'Скрыть',
                        icon: const Icon(Icons.close, size: 16),
                        onPressed: () => setState(() => _justCreated = null),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  SelectableText(_justCreated!.token, style: monoStyle(context, size: 12)),
                  const SizedBox(height: 10),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      FilledButton.icon(
                        key: const Key('copy-mcp-token'),
                        onPressed: () => _copy(_justCreated!.token, 'Токен'),
                        icon: const Icon(Icons.copy, size: 16),
                        label: const Text('Копировать токен'),
                      ),
                      OutlinedButton.icon(
                        key: const Key('copy-mcp-json'),
                        onPressed: () =>
                            _copy(const JsonEncoder.withIndent('  ').convert(_justCreated!.config), 'JSON-конфиг'),
                        icon: const Icon(Icons.code, size: 16),
                        label: const Text('Копировать JSON'),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 12),
          if (_loadingTokens)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 8),
              child: Center(child: SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2))),
            )
          else if (_tokens.isEmpty)
            Text(
              'Активных MCP-токенов пока нет. Выпустите токен с подтверждением пароля, чтобы подключить Claude, Cursor или другого агента.',
              style: theme.textTheme.bodySmall?.copyWith(color: c.muted),
            )
          else
            Column(
              children: [
                for (var i = 0; i < _tokens.length; i++) ...[
                  if (i > 0) const Divider(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              _tokens[i].name,
                              style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
                            ),
                            Text(
                              _tokens[i].expiresAt != null
                                  ? 'До ${dateFmt.format(_tokens[i].expiresAt!.toLocal())}'
                                  : 'Бессрочный',
                              style: theme.textTheme.bodySmall?.copyWith(color: c.muted),
                            ),
                          ],
                        ),
                      ),
                      TextButton(
                        key: Key('revoke-mcp-token-${_tokens[i].id}'),
                        onPressed: () => _revoke(_tokens[i]),
                        child: Text('Отозвать', style: TextStyle(color: theme.colorScheme.error)),
                      ),
                    ],
                  ),
                ],
              ],
            ),
        ],
      ),
    );
  }
}

class _CreateMcpTokenDialog extends StatefulWidget {
  const _CreateMcpTokenDialog({required this.api});

  final CrmApi api;

  @override
  State<_CreateMcpTokenDialog> createState() => _CreateMcpTokenDialogState();
}

class _CreateMcpTokenDialogState extends State<_CreateMcpTokenDialog> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController(text: 'Claude Desktop');
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy || !_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final created = await widget.api.createMcpToken(name: _name.text.trim(), password: _password.text);
      if (!mounted) return;
      Navigator.of(context).pop(created);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.message;
        _busy = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return AlertDialog(
      title: const Text('Новый MCP-токен'),
      content: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 380),
        child: Form(
          key: _form,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text('Введите название клиента и подтвердите текущий пароль.'),
              const SizedBox(height: 14),
              TextFormField(
                key: const Key('mcp-token-name'),
                controller: _name,
                decoration: const InputDecoration(labelText: 'Название клиента'),
                validator: (v) => (v == null || v.trim().length < 2) ? 'Минимум 2 символа' : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                key: const Key('mcp-token-password'),
                controller: _password,
                obscureText: true,
                decoration: const InputDecoration(labelText: 'Текущий пароль'),
                validator: (v) => (v == null || v.isEmpty) ? 'Введите пароль' : null,
                onFieldSubmitted: (_) => _submit(),
              ),
              if (_error != null) ...[
                const SizedBox(height: 10),
                Text(_error!, style: TextStyle(color: theme.colorScheme.error, fontSize: 13)),
              ],
            ],
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: _busy ? null : () => Navigator.of(context).pop(), child: const Text('Отмена')),
        FilledButton(
          key: const Key('mcp-token-submit'),
          onPressed: _busy ? null : _submit,
          child: _busy
              ? const SizedBox(height: 16, width: 16, child: CircularProgressIndicator(strokeWidth: 2))
              : const Text('Выпустить'),
        ),
      ],
    );
  }
}
