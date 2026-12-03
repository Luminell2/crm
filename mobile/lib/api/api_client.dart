import 'dart:convert';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

/// Error returned by the backend. [fieldErrors] holds Laravel validation
/// messages keyed by field name.
class ApiException implements Exception {
  ApiException(this.message, {this.statusCode, this.fieldErrors = const {}});

  final String message;
  final int? statusCode;
  final Map<String, List<String>> fieldErrors;

  bool get isUnauthorized => statusCode == 401;

  String? fieldError(String field) => fieldErrors[field]?.first;

  @override
  String toString() => message;
}

/// A file picked on any platform (web has no paths, so we always send bytes).
class UploadFile {
  const UploadFile({required this.name, required this.bytes});

  final String name;
  final Uint8List bytes;
}

/// Thin JSON-over-HTTP client for the Laravel API with bearer-token auth.
class ApiClient {
  ApiClient({required this.baseUrl, http.Client? httpClient}) : _http = httpClient ?? http.Client();

  final String baseUrl;
  final http.Client _http;
  String? token;

  /// Called when the server rejects the token so the session can log out.
  void Function()? onUnauthorized;

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final base = Uri.parse(baseUrl.endsWith('/') ? baseUrl : '$baseUrl/');
    final uri = base.resolve(path.startsWith('/') ? path.substring(1) : path);
    final params = <String, String>{
      for (final e in (query ?? {}).entries)
        if (e.value != null && '${e.value}'.isNotEmpty) e.key: '${e.value}',
    };
    return params.isEmpty ? uri : uri.replace(queryParameters: params);
  }

  Map<String, String> get _headers => {
    'Accept': 'application/json',
    if (token != null) 'Authorization': 'Bearer $token',
  };

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) =>
      _send(_http.get(_uri(path, query), headers: _headers));

  Future<dynamic> post(String path, [Map<String, dynamic>? body]) => _send(
    _http.post(_uri(path), headers: {..._headers, 'Content-Type': 'application/json'}, body: jsonEncode(body ?? {})),
  );

  Future<dynamic> patch(String path, Map<String, dynamic> body) => _send(
    _http.patch(_uri(path), headers: {..._headers, 'Content-Type': 'application/json'}, body: jsonEncode(body)),
  );

  Future<dynamic> delete(String path, [Map<String, dynamic>? body]) => _send(
    _http.delete(
      _uri(path),
      headers: {..._headers, if (body != null) 'Content-Type': 'application/json'},
      body: body == null ? null : jsonEncode(body),
    ),
  );

  /// Multipart POST; [files] are sent as `fileField[]`.
  Future<dynamic> multipart(
    String path, {
    Map<String, String> fields = const {},
    String fileField = 'files',
    List<UploadFile> files = const [],
  }) async {
    final request = http.MultipartRequest('POST', _uri(path))
      ..headers.addAll(_headers)
      ..fields.addAll(fields);
    for (final f in files) {
      request.files.add(http.MultipartFile.fromBytes('$fileField[]', f.bytes, filename: f.name));
    }
    return _send(_http.send(request).then(http.Response.fromStream));
  }

  Future<dynamic> _send(Future<http.Response> pending) async {
    final http.Response response;
    try {
      response = await pending;
    } on Exception catch (e) {
      throw ApiException('Нет связи с сервером: $e');
    }

    // Laravel sends `application/json` without a charset, which package:http
    // would decode as latin1; JSON is always UTF-8.
    final text = utf8.decode(response.bodyBytes, allowMalformed: true);
    final body = text.isEmpty ? null : _decode(text);
    if (response.statusCode >= 200 && response.statusCode < 300) {
      return body;
    }

    if (response.statusCode == 401) {
      onUnauthorized?.call();
    }

    final map = body is Map<String, dynamic> ? body : const <String, dynamic>{};
    final errors = <String, List<String>>{};
    final rawErrors = map['errors'];
    if (rawErrors is Map) {
      rawErrors.forEach((k, v) => errors['$k'] = [for (final m in (v as List)) '$m']);
    }
    throw ApiException(
      // 429 comes from the framework in English; show our own text.
      response.statusCode == 429
          ? _statusMessage(429)
          : errors.values.firstOrNull?.first ?? map['message'] as String? ?? _statusMessage(response.statusCode),
      statusCode: response.statusCode,
      fieldErrors: errors,
    );
  }

  dynamic _decode(String body) {
    try {
      return jsonDecode(body);
    } on FormatException {
      return null;
    }
  }

  String _statusMessage(int code) => switch (code) {
    401 => 'Сессия истекла, войдите снова.',
    403 => 'Недостаточно прав.',
    404 => 'Не найдено.',
    >= 500 => 'Ошибка сервера ($code).',
    _ => 'Ошибка запроса ($code).',
  };
}
