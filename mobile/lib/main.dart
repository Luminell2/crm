import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:provider/provider.dart';

import 'api/api_client.dart';
import 'api/crm_api.dart';
import 'config.dart';
import 'firebase_options.dart';
import 'screens/home_screen.dart';
import 'screens/login_screen.dart';
import 'services/push_service.dart';
import 'state/session.dart';
import 'theme.dart';

@pragma('vm:entry-point')
Future<void> _firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  try {
    await Firebase.initializeApp(options: DefaultFirebaseOptions.currentPlatform);
  } on Exception {
    // Ignore on unsupported platforms or when already initialized.
  }
}

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('ru');
  PushService push = NoopPushService();
  final probe = FirebasePushService();
  if (probe.isSupported) {
    try {
      await Firebase.initializeApp(options: DefaultFirebaseOptions.currentPlatform);
      if (!kIsWeb) {
        FirebaseMessaging.onBackgroundMessage(_firebaseMessagingBackgroundHandler);
      }
      push = probe;
    } on Exception {
      push = NoopPushService();
    }
  }
  final session = Session(CrmApi(ApiClient(baseUrl: AppConfig.apiBaseUrl)), push: push);
  runApp(CrmApp(session: session));
  await session.restore();
}

class CrmApp extends StatelessWidget {
  const CrmApp({super.key, required this.session});

  final Session session;

  @override
  Widget build(BuildContext context) {
    return ChangeNotifierProvider.value(
      value: session,
      child: MaterialApp(
        title: 'CRM · Задачи',
        debugShowCheckedModeBanner: false,
        theme: buildTheme(Brightness.light),
        darkTheme: buildTheme(Brightness.dark),
        locale: const Locale('ru'),
        supportedLocales: const [Locale('ru'), Locale('en')],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,
        // MaterialApp only builds a Navigator when onGenerateRoute (or home/routes) is set.
        onGenerateRoute: (settings) => MaterialPageRoute(
          settings: settings,
          builder: (_) => AuthGate(initialTaskId: taskIdFromRoute(settings.name ?? '/')),
        ),
        // Keep `/tasks/42` as a single route instead of the default `/`, `/tasks`, `/tasks/42` stack.
        onGenerateInitialRoutes: (route) => [
          MaterialPageRoute(builder: (_) => AuthGate(initialTaskId: taskIdFromRoute(route))),
        ],
      ),
    );
  }
}

/// `/tasks/42` → 42 (e-mail links point at `/#/tasks/42`).
int? taskIdFromRoute(String route) {
  final match = RegExp(r'^/tasks/(\d+)$').firstMatch(route);
  return match == null ? null : int.parse(match.group(1)!);
}

class AuthGate extends StatelessWidget {
  const AuthGate({super.key, this.initialTaskId});

  final int? initialTaskId;

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    if (session.restoring) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (!session.isLoggedIn) {
      // Session expired while a task screen was open: drop back to login.
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (context.mounted) Navigator.of(context).popUntil((r) => r.isFirst);
      });
    }
    return session.isLoggedIn
        ? HomeScreen(key: ValueKey(session.user!.id), initialTaskId: initialTaskId)
        : const LoginScreen();
  }
}
