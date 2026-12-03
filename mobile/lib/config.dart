/// Build-time configuration. Override with
/// `flutter run --dart-define=API_BASE_URL=https://crm.example.com/api`.
class AppConfig {
  static const _apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://localhost:8088/api');

  /// A value starting with `/` (e.g. `/api`) is resolved against the page
  /// origin, so one web build works on any domain behind the same proxy.
  static String get apiBaseUrl => _apiBaseUrl.startsWith('/') ? Uri.base.resolve(_apiBaseUrl).toString() : _apiBaseUrl;

  /// How often the app refreshes the unread notification badge.
  static const notificationPollInterval = Duration(seconds: 60);

  /// Optional Web Push VAPID public key from Firebase Project Settings -> Cloud Messaging.
  static const firebaseWebVapidKey = String.fromEnvironment('FIREBASE_WEB_VAPID_KEY');
}
