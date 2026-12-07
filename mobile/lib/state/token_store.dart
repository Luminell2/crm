import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Persists the Sanctum bearer token across app launches.
abstract interface class TokenStore {
  Future<String?> read();
  Future<void> write(String token);
  Future<void> delete();
}

/// Hardware-backed Keychain / Keystore (WebCrypto on HTTPS/localhost) storage.
/// Falls back to in-memory storage when platform crypto is unavailable (e.g.
/// Web over plain HTTP on a LAN IP where `window.crypto.subtle` is undefined).
class SecureTokenStore implements TokenStore {
  SecureTokenStore({FlutterSecureStorage? storage}) : _storage = storage ?? _defaultStorage;

  static const _tokenKey = 'auth_token';
  static const _defaultStorage = FlutterSecureStorage(
    iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock),
  );

  final FlutterSecureStorage _storage;
  String? _fallbackToken;

  @override
  Future<String?> read() async {
    try {
      return await _storage.read(key: _tokenKey);
    } catch (_) {
      return _fallbackToken;
    }
  }

  @override
  Future<void> write(String token) async {
    _fallbackToken = token;
    try {
      await _storage.write(key: _tokenKey, value: token);
    } catch (_) {
      // Non-secure Web context (plain HTTP on LAN IP) lacks WebCrypto; keep in-memory.
    }
  }

  @override
  Future<void> delete() async {
    _fallbackToken = null;
    try {
      await _storage.delete(key: _tokenKey);
    } catch (_) {
      // Best-effort cleanup when platform storage is unavailable.
    }
  }
}
