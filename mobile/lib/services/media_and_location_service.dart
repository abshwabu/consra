import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:record/record.dart';

import '../data/local/app_database.dart';
import '../data/network/api_client.dart';

class GeotaggedMedia {
  final String filePath;
  final String originalName;
  final String mimeType;
  final double? latitude;
  final double? longitude;
  final DateTime capturedAt;
  final bool isVoiceNote;

  const GeotaggedMedia({
    required this.filePath,
    required this.originalName,
    required this.mimeType,
    this.latitude,
    this.longitude,
    required this.capturedAt,
    this.isVoiceNote = false,
  });

  Map<String, dynamic> toMeta() => {
        if (latitude != null) 'latitude': latitude,
        if (longitude != null) 'longitude': longitude,
        'captured_at': capturedAt.toUtc().toIso8601String(),
        'is_voice_note': isVoiceNote,
      };
}

class MediaAndLocationService {
  final ImagePicker _picker = ImagePicker();
  final AudioRecorder _recorder = AudioRecorder();

  Future<Position?> currentPosition() async {
    try {
      final enabled = await Geolocator.isLocationServiceEnabled();
      if (!enabled) return null;
      var perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied) {
        perm = await Geolocator.requestPermission();
      }
      if (perm == LocationPermission.deniedForever || perm == LocationPermission.denied) {
        return null;
      }
      return await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.high));
    } catch (_) {
      return null;
    }
  }

  Future<GeotaggedMedia?> captureSitePhoto({int imageQuality = 75}) async {
    final XFile? file = await _picker.pickImage(source: ImageSource.camera, imageQuality: imageQuality);
    if (file == null) return null;
    final pos = await currentPosition();
    return GeotaggedMedia(
      filePath: file.path,
      originalName: p.basename(file.path),
      mimeType: 'image/jpeg',
      latitude: pos?.latitude,
      longitude: pos?.longitude,
      capturedAt: DateTime.now().toUtc(),
    );
  }

  Future<String?> startVoiceNote() async {
    if (!await _recorder.hasPermission()) return null;
    final dir = await getApplicationDocumentsDirectory();
    final path = p.join(dir.path, 'voice_${DateTime.now().millisecondsSinceEpoch}.m4a');
    await _recorder.start(const RecordConfig(encoder: AudioEncoder.aacLc, bitRate: 64000), path: path);
    return path;
  }

  Future<GeotaggedMedia?> stopVoiceNote() async {
    final path = await _recorder.stop();
    if (path == null) return null;
    final pos = await currentPosition();
    return GeotaggedMedia(
      filePath: path,
      originalName: p.basename(path),
      mimeType: 'audio/mp4',
      latitude: pos?.latitude,
      longitude: pos?.longitude,
      capturedAt: DateTime.now().toUtc(),
      isVoiceNote: true,
    );
  }

  Future<void> queueMediaForUpload(SyncQueueStore store, GeotaggedMedia media, {int totalSize = 0}) async {
    await store.insertMediaUpload(QueuedMediaUpload(
      localFilePath: media.filePath,
      originalName: media.originalName,
      mimeType: media.mimeType,
      totalSize: totalSize,
      meta: media.toMeta(),
    ));
  }

  Future<void> registerPushNotifications(ApiClient apiClient, String deviceId, String platform) async {
    try {
      final token = await FirebaseMessaging.instance.getToken();
      if (token != null) {
        await apiClient.registerPushToken(deviceId: deviceId, platform: platform, fcmToken: token);
      }
    } catch (_) {
      // Ignore in offline/headless environments; retried on next sync.
    }
  }
}
