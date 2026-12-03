import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../state/session.dart';
import '../theme.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_busy) return; // Enter in the password field while a login is in flight
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.read<Session>().login(_email.text, _password.text);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: LayoutBuilder(
        builder: (context, box) {
          final form = Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 32),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 380),
                child: _formBody(context, showMark: box.maxWidth < 880),
              ),
            ),
          );
          if (box.maxWidth < 880) return SafeArea(child: form);
          return Row(
            children: [
              const Expanded(child: _BrandPanel()),
              Expanded(child: form),
            ],
          );
        },
      ),
    );
  }

  Widget _formBody(BuildContext context, {required bool showMark}) {
    final theme = Theme.of(context);
    return AutofillGroup(
      child: Form(
        key: _form,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // On wide screens the brand panel already carries the mark.
            if (showMark) ...[
              const Align(alignment: Alignment.centerLeft, child: BrandMark()),
              const SizedBox(height: 28),
            ],
            Text('Вход в кабинет', style: theme.textTheme.headlineMedium),
            const SizedBox(height: 6),
            Text(
              'Логин и пароль выдаёт администратор',
              style: theme.textTheme.bodyMedium?.copyWith(color: CrmColors.of(context).muted),
            ),
            const SizedBox(height: 28),
            TextFormField(
              key: const Key('login-email'),
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.next,
              autofillHints: const [AutofillHints.username],
              decoration: const InputDecoration(labelText: 'E-mail', prefixIcon: Icon(Icons.alternate_email, size: 20)),
              validator: (v) => (v == null || !v.contains('@')) ? 'Введите e-mail' : null,
            ),
            const SizedBox(height: 14),
            TextFormField(
              key: const Key('login-password'),
              controller: _password,
              obscureText: true,
              autofillHints: const [AutofillHints.password],
              decoration: const InputDecoration(labelText: 'Пароль', prefixIcon: Icon(Icons.lock_outline, size: 20)),
              validator: (v) => (v == null || v.isEmpty) ? 'Введите пароль' : null,
              onFieldSubmitted: (_) => _submit(),
            ),
            if (_error != null) ...[
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: theme.colorScheme.error.withValues(alpha: 0.08),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Row(
                  children: [
                    Icon(Icons.error_outline, size: 18, color: theme.colorScheme.error),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(_error!, style: TextStyle(color: theme.colorScheme.error)),
                    ),
                  ],
                ),
              ),
            ],
            const SizedBox(height: 24),
            FilledButton(
              key: const Key('login-submit'),
              onPressed: _busy ? null : _submit,
              child: _busy
                  ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Text('Войти'),
            ),
          ],
        ),
      ),
    );
  }
}

/// Product mark: a check on a teal tile, plus the product name.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.onDark = false});

  final bool onDark;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 34,
          height: 34,
          decoration: BoxDecoration(
            color: onDark ? Colors.white : scheme.primary,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Icon(Icons.done_all, size: 20, color: onDark ? scheme.primary : scheme.onPrimary),
        ),
        const SizedBox(width: 10),
        Text(
          'Задачи',
          style: TextStyle(
            fontSize: 18,
            fontWeight: FontWeight.w600,
            letterSpacing: -0.3,
            color: onDark ? Colors.white : scheme.onSurface,
          ),
        ),
      ],
    );
  }
}

/// Left half of the wide login: what the cabinet is for, in three facts.
class _BrandPanel extends StatelessWidget {
  const _BrandPanel();

  static const _facts = [
    (Icons.assignment_ind_outlined, 'Свои и общие задачи команды в одном списке'),
    (Icons.notifications_active_outlined, 'Напоминания за день и в день дедлайна'),
    (Icons.task_outlined, 'Статус, комментарии и результат прямо в задаче'),
  ];

  @override
  Widget build(BuildContext context) {
    const onTeal = Color(0xFFE6F4F5);
    return Container(
      color: const Color(0xFF0B5F69),
      padding: const EdgeInsets.fromLTRB(56, 48, 56, 48),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const BrandMark(onDark: true),
          const Spacer(),
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 460),
            child: const Text(
              'Сроки, исполнители и результат каждой задачи',
              style: TextStyle(
                color: Colors.white,
                fontSize: 40,
                height: 1.1,
                fontWeight: FontWeight.w600,
                letterSpacing: -1.4,
              ),
            ),
          ),
          const SizedBox(height: 36),
          for (final (icon, text) in _facts)
            Padding(
              padding: const EdgeInsets.only(bottom: 16),
              child: Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.1),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Icon(icon, size: 19, color: onTeal),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Text(text, style: const TextStyle(color: onTeal, fontSize: 15.5, height: 1.4)),
                  ),
                ],
              ),
            ),
          const Spacer(),
          Text('CRM · Задачи', style: monoStyle(context, color: onTeal.withValues(alpha: 0.6))),
        ],
      ),
    );
  }
}
