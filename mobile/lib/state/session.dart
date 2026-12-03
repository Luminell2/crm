import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api/api_client.dart';
import '../api/crm_api.dart';
import '../models/models.dart';
import '../services/push_service.dart';

/// Holds the logged-in user and token; screens listen to it to switch between
/// the login screen and the app.
class Session extends ChangeNotifier {
  Session(this.api, {PushService? push}) : push = push ?? NoopPushService() {
    api.client.onUnauthorized = _expire;
  }

  static const _tokenKey = 'auth_token';

  final CrmApi api;
  final PushService push;
  User? user;
  bool restoring = true;
  bool pushRegistered = false;
  String? _registeredPushToken;
  StreamSubscription<String>? _tokenRefreshSub;

  bool get isLoggedIn => user != null;

  Future<void> restore() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final token = prefs.getString(_tokenKey);
      if (token != null) {
        api.client.token = token;
        user = await api.me();
      }
    } on ApiException {
      await _clear();
    } finally {
      restoring = false;
      notifyListeners();
    }
    if (user != null) {
      unawaited(syncPushToken());
    }
  }

  Future<void> login(String email, String password) async {
    final result = await api.login(email.trim(), password);
    api.client.token = result.token;
    user = result.user;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, result.token);
    notifyListeners();
    unawaited(syncPushToken());
  }

  Future<void> syncPushToken() async {
    if (user == null || !push.isSupported) return;
    _tokenRefreshSub ??= push.onTokenRefresh.listen((token) {
      if (user != null && token.isNotEmpty) {
        unawaited(_sendPushToken(token));
      }
    });
    final token = await push.getToken();
    if (token == null || token.isEmpty || user == null) {
      if (pushRegistered) {
        pushRegistered = false;
        notifyListeners();
      }
      return;
    }
    await _sendPushToken(token);
  }

  Future<void> _sendPushToken(String token) async {
    try {
      await api.registerDeviceToken(token, platform: push.platform);
      if (user == null) return;
      _registeredPushToken = token;
      if (!pushRegistered) {
        pushRegistered = true;
        notifyListeners();
      }
    } on ApiException {
      // Push registration is best-effort; retry next launch or from Profile.
    }
  }

  Future<void> logout() async {
    final deviceToken = _registeredPushToken;
    _clearPushState();
    try {
      await api.logout(deviceToken: deviceToken);
    } on ApiException {
      // Token may already be invalid; logging out locally is what matters.
    }
    await _clear();
    notifyListeners();
  }

  void _expire() {
    if (user == null) return;
    _clear();
    notifyListeners();
  }

  Future<void> _clear() async {
    user = null;
    api.client.token = null;
    _clearPushState();
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
  }

  void _clearPushState() {
    _registeredPushToken = null;
    pushRegistered = false;
    final sub = _tokenRefreshSub;
    _tokenRefreshSub = null;
    if (sub != null) {
      unawaited(sub.cancel());
    }
  }

  @override
  void dispose() {
    _tokenRefreshSub?.cancel();
    push.dispose();
    super.dispose();
  }
}
