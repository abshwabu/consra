import 'dart:async';
import 'dart:io';
import 'dart:math';

import '../local/app_database.dart';
import '../network/api_client.dart';

enum SyncState { idle, syncing, offline, error }

class SyncStatusSnapshot {
  final SyncState state;
  final int pendingCount;
  final int conflictCount;
  final DateTime? lastSyncedAt;
  final String? lastError;

  const SyncStatusSnapshot({
    required this.state,
    required this.pendingCount,
    this.conflictCount = 0,
    this.lastSyncedAt,
    this.lastError,
  });
}

class SyncEngine {
  final SyncQueueStore store;
  final SyncTransport transport;
  final Future<bool> Function() isOnline;

  final _statusController = StreamController<SyncStatusSnapshot>.broadcast();
  String? _lastDeltaCursor;
  int _conflictCount = 0;
  DateTime? _lastSyncedAt;

  SyncEngine({
    required this.store,
    required this.transport,
    required this.isOnline,
  });

  Stream<SyncStatusSnapshot> get statusStream => _statusController.stream;

  Future<QueuedAction> enqueue({
    required String clientActionId,
    required String actionType,
    required Map<String, dynamic> payload,
    String conflictStrategy = 'reject_stale',
  }) async {
    final action = await store.insertAction(
      clientActionId: clientActionId,
      actionType: actionType,
      payload: payload,
      clientTimestamp: DateTime.now().toUtc(),
      conflictStrategy: conflictStrategy,
    );
    await _emitStatus(await isOnline() ? SyncState.idle : SyncState.offline);
    return action;
  }

  Future<SyncStatusSnapshot> syncNow({int? projectId}) async {
    if (!await isOnline()) {
      return _emitStatus(SyncState.offline);
    }

    await _emitStatus(SyncState.syncing);

    try {
      // 1. Push queued offline actions in batches
      final pending = await store.pendingActions();
      if (pending.isNotEmpty) {
        final results = await transport.pushBatch(pending.map((e) => e.toApiJson()).toList());
        for (final res in results) {
          final id = res['client_action_id'] as String;
          final status = res['status'] as String;
          if (status == 'applied') {
            await store.markActionStatus(id, 'synced');
          } else if (status == 'conflict') {
            _conflictCount++;
            await store.markActionStatus(id, 'conflict', error: 'Server has newer version');
          } else {
            await store.markActionStatus(id, 'failed', error: res['error']?.toString());
          }
        }
      }

      // 2. Resume chunked media uploads
      await _processResumableUploads();

      // 3. Delta pull since last server cursor
      final delta = await transport.deltaPull(since: _lastDeltaCursor, projectId: projectId);
      _lastDeltaCursor = delta['server_time'] as String?;
      _lastSyncedAt = DateTime.now().toUtc();

      return _emitStatus(SyncState.idle);
    } catch (e) {
      return _emitStatus(SyncState.error, error: e.toString());
    }
  }

  Future<void> _processResumableUploads({int chunkSize = 262144}) async {
    final uploads = await store.pendingUploads();
    for (final upload in uploads) {
      final file = File(upload.localFilePath);
      if (!await file.exists()) {
        await store.updateMediaProgress(upload.localFilePath, status: 'failed');
        continue;
      }

      final bytes = await file.readAsBytes();
      String? uuid = upload.uploadUuid;
      int totalChunks = upload.totalChunks;

      if (uuid == null) {
        final init = await transport.initUpload(
          originalName: upload.originalName,
          mimeType: upload.mimeType,
          totalSize: bytes.length,
          chunkSize: chunkSize,
          meta: upload.meta,
        );
        uuid = init['upload_uuid'] as String;
        totalChunks = init['total_chunks'] as int;
        await store.updateMediaProgress(
          upload.localFilePath,
          uploadUuid: uuid,
          totalChunks: totalChunks,
          status: 'uploading',
        );
      }

      for (int i = upload.lastUploadedChunk + 1; i < totalChunks; i++) {
        final start = i * chunkSize;
        final end = min(bytes.length, start + chunkSize);
        await transport.uploadChunk(uuid, i, bytes.sublist(start, end));
        await store.updateMediaProgress(upload.localFilePath, lastChunk: i);
      }

      await transport.completeUpload(uuid);
      await store.updateMediaProgress(upload.localFilePath, status: 'completed');
    }
  }

  Future<SyncStatusSnapshot> _emitStatus(SyncState state, {String? error}) async {
    final snapshot = SyncStatusSnapshot(
      state: state,
      pendingCount: await store.pendingCount(),
      conflictCount: _conflictCount,
      lastSyncedAt: _lastSyncedAt,
      lastError: error,
    );
    _statusController.add(snapshot);
    return snapshot;
  }

  void dispose() {
    _statusController.close();
  }
}
