import 'dart:convert';

import 'package:crm_tasks/api/api_client.dart';
import 'package:crm_tasks/api/crm_api.dart';
import 'package:crm_tasks/models/models.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'fixtures.dart';

void main() {
  test('sends bearer token and query filters', () async {
    late http.Request seen;
    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        seen = req;
        return jsonResponse({
          'data': [taskJson()],
          'meta': {'current_page': 1, 'last_page': 2},
        }, 200);
      }),
    )..token = 'tok';

    final page = await CrmApi(client).tasks(scope: 'mine', status: TaskStatus.inProgress, overdueOnly: true);

    expect(seen.url.path, '/api/tasks');
    expect(seen.url.queryParameters, {'scope': 'mine', 'status': 'in_progress', 'overdue': '1', 'page': '1'});
    expect(seen.headers['Authorization'], 'Bearer tok');
    expect(page.items.single.id, 10);
    expect(page.hasMore, isTrue);
  });

  test('turns Laravel validation errors into ApiException', () async {
    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient(
        (_) async => jsonResponse({
          'message': 'The given data was invalid.',
          'errors': {
            'email': ['Неверный логин или пароль.'],
          },
        }, 422),
      ),
    );

    expect(
      () => CrmApi(client).login('a@b.c', 'x'),
      throwsA(
        isA<ApiException>()
            .having((e) => e.message, 'message', 'Неверный логин или пароль.')
            .having((e) => e.fieldError('email'), 'field', 'Неверный логин или пароль.'),
      ),
    );
  });

  test('401 triggers onUnauthorized', () async {
    var expired = false;
    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((_) async => jsonResponse({'message': 'Unauthenticated.'}, 401)),
    )..onUnauthorized = () => expired = true;

    await expectLater(CrmApi(client).me(), throwsA(isA<ApiException>()));
    expect(expired, isTrue);
  });

  test('changes status with PATCH and JSON body', () async {
    late http.Request seen;
    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        seen = req;
        return jsonResponse({'data': taskJson(status: 'done')}, 200);
      }),
    );

    final task = await CrmApi(client).changeStatus(10, TaskStatus.done);

    expect(seen.method, 'PATCH');
    expect(seen.url.path, '/api/tasks/10/status');
    expect(jsonDecode(seen.body), {'status': 'done'});
    expect(task.status, TaskStatus.done);
  });

  test('uploads result files as multipart', () async {
    late http.BaseRequest seen;
    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient.streaming((req, body) async {
        seen = req;
        final payload = utf8.decode(await body.toBytes(), allowMalformed: true);
        expect(payload, contains('name="files[]"; filename="photo.png"'));
        expect(payload, contains('name="kind"'));
        return http.StreamedResponse(
          Stream.value(
            utf8.encode(
              jsonEncode({
                'data': [taskJson()['attachments'][0]],
              }),
            ),
          ),
          201,
        );
      }),
    );

    final files = await CrmApi(client).upload(10, [UploadFile(name: 'photo.png', bytes: utf8.encode('png'))]);

    expect(seen.url.path, '/api/tasks/10/attachments');
    expect(files.single.name, 'report.pdf');
  });

  test('registers, unregisters, and logs out device token', () async {
    final requests = <({String method, String path, Map<String, dynamic>? body})>[];
    final client = ApiClient(
      baseUrl: 'http://api.test/api',
      httpClient: MockClient((req) async {
        requests.add((
          method: req.method,
          path: req.url.path,
          body: req.body.isEmpty ? null : jsonDecode(req.body) as Map<String, dynamic>,
        ));
        return jsonResponse({'message': 'ok'}, 200);
      }),
    )..token = 'tok';

    final api = CrmApi(client);
    await api.registerDeviceToken('fcm-1', platform: 'android', deviceName: 'Pixel');
    await api.unregisterDeviceToken('fcm-1');
    await api.logout(deviceToken: 'fcm-1');

    expect(requests[0].method, 'POST');
    expect(requests[0].path, '/api/device-tokens');
    expect(requests[0].body, {'token': 'fcm-1', 'platform': 'android', 'device_name': 'Pixel'});
    expect(requests[1].method, 'DELETE');
    expect(requests[1].path, '/api/device-tokens');
    expect(requests[1].body, {'token': 'fcm-1'});
    expect(requests[2].method, 'POST');
    expect(requests[2].path, '/api/auth/logout');
    expect(requests[2].body, {'device_token': 'fcm-1'});
  });
}
