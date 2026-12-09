import 'dart:convert';
import 'package:drift/drift.dart';

/// Offline-first Drift (SQLite) schema for Consra Site App.
class CachedProjects extends Table {
  IntColumn get id => integer()();
  TextColumn get code => text()();
  TextColumn get name => text()();
  TextColumn get status => text()();
  RealColumn get progressPercent => real().withDefault(const Constant(0.0))();
  TextColumn get siteLocation => text().nullable()();
  DateTimeColumn get updatedAt => dateTime()();

  @override
  Set<Column> get primaryKey => {id};
}

class CachedTasks extends Table {
  IntColumn get id => integer()();
  IntColumn get projectId => integer()();
  TextColumn get code => text()();
  TextColumn get title => text()();
  TextColumn get status => text()();
  TextColumn get priority => text().withDefault(const Constant('medium'))();
  RealColumn get progressPercent => real().withDefault(const Constant(0.0))();
  DateTimeColumn get dueDate => dateTime().nullable()();
  DateTimeColumn get updatedAt => dateTime()();

  @override
  Set<Column> get primaryKey => {id};
}

class CachedDocuments extends Table {
  IntColumn get id => integer()();
  IntColumn get projectId => integer().nullable()();
  TextColumn get documentNumber => text()();
  TextColumn get title => text()();
  TextColumn get category => text()();
  IntColumn get currentVersionId => integer().nullable()();
  IntColumn get currentVersionNumber => integer().withDefault(const Constant(1))();

  @override
  Set<Column> get primaryKey => {id};
}

class SyncQueueItems extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get clientActionId => text().unique()();
  TextColumn get actionType => text()();
  TextColumn get payloadJson => text()();
  TextColumn get conflictStrategy => text().withDefault(const Constant('reject_stale'))();
  TextColumn get status => text().withDefault(const Constant('pending'))(); // pending, syncing, conflict, failed, synced
  IntColumn get retryCount => integer().withDefault(const Constant(0))();
  TextColumn get lastError => text().nullable()();
  DateTimeColumn get clientTimestamp => dateTime()();
  DateTimeColumn get createdAt => dateTime().withDefault(currentDateAndTime)();
}

class PendingMediaUploads extends Table {
  IntColumn get id => integer().autoIncrement()();
  TextColumn get localFilePath => text()();
  TextColumn get originalName => text()();
  TextColumn get mimeType => text()();
  TextColumn get attachableType => text().nullable()();
  IntColumn get attachableId => integer().nullable()();
  TextColumn get metaJson => text().withDefault(const Constant('{}'))();
  TextColumn get uploadUuid => text().nullable()();
  IntColumn get lastUploadedChunk => integer().withDefault(const Constant(-1))();
  IntColumn get totalChunks => integer().withDefault(const Constant(1))();
  TextColumn get status => text().withDefault(const Constant('pending'))(); // pending, uploading, completed, failed
}

/// Lightweight in-memory/SQLite-backed store abstraction used by SyncEngine and unit tests.
class SyncQueueStore {
  final List<QueuedAction> _actions = [];
  final List<QueuedMediaUpload> _uploads = [];
  int _autoId = 1;

  Future<QueuedAction> insertAction({
    required String clientActionId,
    required String actionType,
    required Map<String, dynamic> payload,
    required DateTime clientTimestamp,
    String conflictStrategy = 'reject_stale',
  }) async {
    final item = QueuedAction(
      id: _autoId++,
      clientActionId: clientActionId,
      actionType: actionType,
      payload: payload,
      clientTimestamp: clientTimestamp,
      conflictStrategy: conflictStrategy,
    );
    _actions.add(item);
    return item;
  }

  Future<List<QueuedAction>> pendingActions() async {
    return _actions.where((a) => a.status == 'pending' || a.status == 'failed').toList();
  }

  Future<List<QueuedAction>> allActions() async => List.unmodifiable(_actions);

  Future<void> markActionStatus(String clientActionId, String status, {String? error}) async {
    final idx = _actions.indexWhere((a) => a.clientActionId == clientActionId);
    if (idx != -1) {
      final current = _actions[idx];
      _actions[idx] = current.copyWith(
        status: status,
        retryCount: status == 'failed' ? current.retryCount + 1 : current.retryCount,
        lastError: error,
      );
    }
  }

  Future<int> pendingCount() async {
    return _actions.where((a) => a.status == 'pending' || a.status == 'failed').length +
        _uploads.where((u) => u.status != 'completed').length;
  }

  Future<QueuedMediaUpload> insertMediaUpload(QueuedMediaUpload upload) async {
    _uploads.add(upload);
    return upload;
  }

  Future<List<QueuedMediaUpload>> pendingUploads() async {
    return _uploads.where((u) => u.status != 'completed').toList();
  }

  Future<void> updateMediaProgress(String localPath, {String? uploadUuid, int? lastChunk, int? totalChunks, String? status}) async {
    final idx = _uploads.indexWhere((u) => u.localFilePath == localPath);
    if (idx != -1) {
      final cur = _uploads[idx];
      _uploads[idx] = cur.copyWith(
        uploadUuid: uploadUuid ?? cur.uploadUuid,
        lastUploadedChunk: lastChunk ?? cur.lastUploadedChunk,
        totalChunks: totalChunks ?? cur.totalChunks,
        status: status ?? cur.status,
      );
    }
  }
}

class QueuedAction {
  final int id;
  final String clientActionId;
  final String actionType;
  final Map<String, dynamic> payload;
  final DateTime clientTimestamp;
  final String conflictStrategy;
  final String status;
  final int retryCount;
  final String? lastError;

  const QueuedAction({
    required this.id,
    required this.clientActionId,
    required this.actionType,
    required this.payload,
    required this.clientTimestamp,
    this.conflictStrategy = 'reject_stale',
    this.status = 'pending',
    this.retryCount = 0,
    this.lastError,
  });

  Map<String, dynamic> toApiJson() => {
        'client_action_id': clientActionId,
        'action_type': actionType,
        'client_timestamp': clientTimestamp.toUtc().toIso8601String(),
        'conflict_strategy': conflictStrategy,
        'payload': payload,
      };

  String encodePayload() => jsonEncode(payload);

  QueuedAction copyWith({String? status, int? retryCount, String? lastError}) => QueuedAction(
        id: id,
        clientActionId: clientActionId,
        actionType: actionType,
        payload: payload,
        clientTimestamp: clientTimestamp,
        conflictStrategy: conflictStrategy,
        status: status ?? this.status,
        retryCount: retryCount ?? this.retryCount,
        lastError: lastError ?? this.lastError,
      );
}

class QueuedMediaUpload {
  final String localFilePath;
  final String originalName;
  final String mimeType;
  final int totalSize;
  final Map<String, dynamic> meta;
  final String? uploadUuid;
  final int lastUploadedChunk;
  final int totalChunks;
  final String status;

  const QueuedMediaUpload({
    required this.localFilePath,
    required this.originalName,
    required this.mimeType,
    required this.totalSize,
    this.meta = const {},
    this.uploadUuid,
    this.lastUploadedChunk = -1,
    this.totalChunks = 1,
    this.status = 'pending',
  });

  QueuedMediaUpload copyWith({
    String? uploadUuid,
    int? lastUploadedChunk,
    int? totalChunks,
    String? status,
  }) =>
      QueuedMediaUpload(
        localFilePath: localFilePath,
        originalName: originalName,
        mimeType: mimeType,
        totalSize: totalSize,
        meta: meta,
        uploadUuid: uploadUuid ?? this.uploadUuid,
        lastUploadedChunk: lastUploadedChunk ?? this.lastUploadedChunk,
        totalChunks: totalChunks ?? this.totalChunks,
        status: status ?? this.status,
      );
}
