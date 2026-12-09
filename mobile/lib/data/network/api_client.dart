import 'dart:convert';
import 'package:dio/dio.dart';

abstract class SyncTransport {
  Future<Map<String, dynamic>> deltaPull({String? since, int? projectId});
  Future<List<Map<String, dynamic>>> pushBatch(List<Map<String, dynamic>> actions);
  Future<Map<String, dynamic>> initUpload({
    required String originalName,
    required String mimeType,
    required int totalSize,
    required int chunkSize,
    Map<String, dynamic>? meta,
  });
  Future<void> uploadChunk(String uploadUuid, int chunkIndex, List<int> bytes);
  Future<Map<String, dynamic>> completeUpload(String uploadUuid);
  Future<void> registerPushToken({required String deviceId, required String platform, required String fcmToken});
}

class ApiClient implements SyncTransport {
  final Dio _dio;

  ApiClient({required String baseUrl, String? authToken})
      : _dio = Dio(BaseOptions(
          baseUrl: baseUrl,
          connectTimeout: const Duration(seconds: 15),
          receiveTimeout: const Duration(seconds: 30),
          headers: {
            'Accept': 'application/json',
            'Accept-Encoding': 'gzip',
            if (authToken != null) 'Authorization': 'Bearer $authToken',
          },
        ));

  void setToken(String token) {
    _dio.options.headers['Authorization'] = 'Bearer $token';
  }

  Future<Map<String, dynamic>> login(String email, String password) async {
    final res = await _dio.post('/api/v1/auth/login', data: {'email': email, 'password': password});
    return Map<String, dynamic>.from(res.data['data'] as Map);
  }

  @override
  Future<Map<String, dynamic>> deltaPull({String? since, int? projectId}) async {
    final res = await _dio.get('/api/v1/mobile/sync/delta', queryParameters: {
      if (since != null) 'since': since,
      if (projectId != null) 'project_id': projectId,
    });
    return Map<String, dynamic>.from(res.data['data'] as Map);
  }

  @override
  Future<List<Map<String, dynamic>>> pushBatch(List<Map<String, dynamic>> actions) async {
    final res = await _dio.post('/api/v1/mobile/sync/push', data: {'actions': actions});
    final list = res.data['data']['results'] as List;
    return list.map((e) => Map<String, dynamic>.from(e as Map)).toList();
  }

  @override
  Future<Map<String, dynamic>> initUpload({
    required String originalName,
    required String mimeType,
    required int totalSize,
    required int chunkSize,
    Map<String, dynamic>? meta,
  }) async {
    final res = await _dio.post('/api/v1/mobile/uploads/init', data: {
      'original_name': originalName,
      'mime_type': mimeType,
      'total_size': totalSize,
      'chunk_size': chunkSize,
      if (meta != null) 'meta': meta,
    });
    return Map<String, dynamic>.from(res.data['data'] as Map);
  }

  @override
  Future<void> uploadChunk(String uploadUuid, int chunkIndex, List<int> bytes) async {
    await _dio.post('/api/v1/mobile/uploads/$uploadUuid/chunk', data: {
      'chunk_index': chunkIndex,
      'data': base64Encode(bytes),
    });
  }

  @override
  Future<Map<String, dynamic>> completeUpload(String uploadUuid) async {
    final res = await _dio.post('/api/v1/mobile/uploads/$uploadUuid/complete');
    return Map<String, dynamic>.from(res.data['data'] as Map);
  }

  @override
  Future<void> registerPushToken({required String deviceId, required String platform, required String fcmToken}) async {
    await _dio.post('/api/v1/mobile/push-tokens', data: {
      'device_id': deviceId,
      'platform': platform,
      'fcm_token': fcmToken,
    });
  }
}
