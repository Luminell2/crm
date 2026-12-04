/// Build-time configuration. Override with
/// `flutter run --dart-define=API_BASE_URL=https://crm.example.com/api`.
class AppConfig {
  static const _apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://localhost:8088/api');

  /// A value starting with `/` (e.g. `/api`) is resolved against the page
  /// origin, so one web build works on any domain behind the same proxy.
  static String get apiBaseUrl => _apiBaseUrl.startsWith('/') ? Uri.base.resolve(_apiBaseUrl).toString() : _apiBaseUrl;

  /// How often the app refreshes the unread notification badge.
  static const notificationPollInterval = Duration(seconds: 60);

  static const _defaultFirebaseWebVapidKey =
      'BMbBjeVcOn-3D9BKdd6u1NrMiUEHX0d0ivmrjlESvv0-RJfvmKxwXbMEzgSaPw03IOzcoj1m_dVf9XeHQYhPgIQ';
  static const _firebaseWebVapidKey = String.fromEnvironment('FIREBASE_WEB_VAPID_KEY');

  /// Public Web Push VAPID key from Firebase Project Settings -> Cloud Messaging.
  /// Override at build time via `--dart-define=FIREBASE_WEB_VAPID_KEY=...`.
  static String get firebaseWebVapidKey =>
      _firebaseWebVapidKey.isEmpty ? _defaultFirebaseWebVapidKey : _firebaseWebVapidKey;
}
