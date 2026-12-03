import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../config.dart';

/// Normalized push message payload surfaced to the UI.
class PushNotificationEvent {
  const PushNotificationEvent({required this.title, required this.body, this.taskId, this.type});

  final String title;
  final String body;
  final int? taskId;
  final String? type;
}

/// Abstraction over Firebase Cloud Messaging so widget tests can stub pushes.
abstract class PushService {
  bool get isSupported;
  String get platform;
  Future<String?> getToken();
  Stream<String> get onTokenRefresh;
  Stream<PushNotificationEvent> get onForegroundMessage;
  Stream<PushNotificationEvent> get onMessageOpened;
  Future<PushNotificationEvent?> getInitialMessage();
  void dispose() {}
}

class NoopPushService implements PushService {
  @override
  bool get isSupported => false;

  @override
  String get platform => 'unsupported';

  @override
  Future<String?> getToken() async => null;

  @override
  Stream<String> get onTokenRefresh => const Stream.empty();

  @override
  Stream<PushNotificationEvent> get onForegroundMessage => const Stream.empty();

  @override
  Stream<PushNotificationEvent> get onMessageOpened => const Stream.empty();

  @override
  Future<PushNotificationEvent?> getInitialMessage() async => null;

  @override
  void dispose() {}
}

class FirebasePushService implements PushService {
  FirebaseMessaging get _messaging => FirebaseMessaging.instance;

  @override
  String get platform {
    if (kIsWeb) return 'web';
    return switch (defaultTargetPlatform) {
      TargetPlatform.android => 'android',
      TargetPlatform.iOS => 'ios',
      _ => 'unsupported',
    };
  }

  @override
  bool get isSupported => platform != 'unsupported';

  @override
  Future<String?> getToken() async {
    if (!isSupported) return null;
    if (kIsWeb && AppConfig.firebaseWebVapidKey.isEmpty) return null;

    try {
      if (kIsWeb && !await _messaging.isSupported()) {
        return null;
      }

      final settings = await _messaging.requestPermission(alert: true, badge: true, sound: true);

      if (settings.authorizationStatus != AuthorizationStatus.authorized &&
          settings.authorizationStatus != AuthorizationStatus.provisional) {
        return null;
      }

      if (!kIsWeb && defaultTargetPlatform == TargetPlatform.iOS) {
        await _messaging.setForegroundNotificationPresentationOptions(alert: true, badge: true, sound: true);
      }

      // FCM HTTP v1 targets registration tokens via getToken/onTokenRefresh.
      // ignore: deprecated_member_use
      final token = await _messaging.getToken(vapidKey: kIsWeb ? AppConfig.firebaseWebVapidKey : null);
      return (token == null || token.isEmpty) ? null : token;
    } on Exception {
      return null;
    }
  }

  @override
  Stream<String> get onTokenRefresh {
    if (!isSupported) return const Stream.empty();
    // ignore: deprecated_member_use
    return _messaging.onTokenRefresh;
  }

  @override
  Stream<PushNotificationEvent> get onForegroundMessage {
    if (!isSupported) return const Stream.empty();
    return FirebaseMessaging.onMessage.map(_toEvent);
  }

  @override
  Stream<PushNotificationEvent> get onMessageOpened {
    if (!isSupported) return const Stream.empty();
    return FirebaseMessaging.onMessageOpenedApp.map(_toEvent);
  }

  @override
  Future<PushNotificationEvent?> getInitialMessage() async {
    if (!isSupported) return null;
    try {
      final msg = await _messaging.getInitialMessage();
      return msg == null ? null : _toEvent(msg);
    } on Exception {
      return null;
    }
  }

  @override
  void dispose() {}

  PushNotificationEvent _toEvent(RemoteMessage msg) {
    final data = msg.data;
    final taskId = int.tryParse('${data['task_id'] ?? ''}');
    final title = msg.notification?.title ?? (data['title'] as String?) ?? '';
    final body = msg.notification?.body ?? (data['body'] as String?) ?? '';
    final type = data['type'] as String?;
    return PushNotificationEvent(title: title, body: body, taskId: taskId, type: type);
  }
}
