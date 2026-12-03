import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api/api_client.dart';
import '../api/crm_api.dart';
import '../models/models.dart';

/// Holds the logged-in user and token; screens listen to it to switch between
/// the login screen and the app.
class Session extends ChangeNotifier {
  Session(this.api) {
    api.client.onUnauthorized = _expire;
  }

  static const _tokenKey = 'auth_token';

  final CrmApi api;
  User? user;
  bool restoring = true;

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
  }

  Future<void> login(String email, String password) async {
    final result = await api.login(email.trim(), password);
    api.client.token = result.token;
    user = result.user;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_tokenKey, result.token);
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await api.logout();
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
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_tokenKey);
  }
}
