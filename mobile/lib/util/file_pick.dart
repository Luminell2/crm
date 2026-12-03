import 'package:file_picker/file_picker.dart';

import '../api/api_client.dart';

/// Lets the user pick files or screenshots; returns bytes so it works on web too.
Future<List<UploadFile>> pickUploadFiles() async {
  final picked = await FilePicker.pickFiles();
  return [for (final f in picked) UploadFile(name: f.name, bytes: await f.readAsBytes())];
}
