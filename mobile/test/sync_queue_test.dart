import 'package:flutter_test/flutter_test.dart';
import 'package:consra_site/data/local/app_database.dart';
import 'package:consra_site/data/network/api_client.dart';
import 'package:consra_site/data/sync/sync_engine.dart';

class FakeTransport implements SyncTransport {
  bool failNext = false;
  final List<Map<String, dynamic>> pushedActions = [];
  String nextDeltaCursor = '2026-12-09T12:00:00Z';

  @override
  Future<Map<String, dynamic>> deltaPull({String? since, int? projectId}) async {
    return {'server_time': nextDeltaCursor, 'projects': [], 'tasks': [], 'documents': [], 'snags': []};
  }

  @override
  Future<List<Map<String, dynamic>>> pushBatch(List<Map<String, dynamic>> actions) async {
    if (failNext) throw Exception('Network timeout');
    pushedActions.addAll(actions);
    return actions.map((a) {
      final isConflict = a['action_type'] == 'task.progress' && a['payload']?['simulate_conflict'] == true;
      return {
        'client_action_id': a['client_action_id'],
        'status': isConflict ? 'conflict' : 'applied',
      };
    }).toList();
  }

  @override
  Future<Map<String, dynamic>> initUpload({
    required String originalName,
    required String mimeType,
    required int totalSize,
    required int chunkSize,
    Map<String, dynamic>? meta,
  }) async =>
      {'upload_uuid': 'uuid-1', 'total_chunks': 1};

  @override
  Future<void> uploadChunk(String uploadUuid, int chunkIndex, List<int> bytes) async {}

  @override
  Future<Map<String, dynamic>> completeUpload(String uploadUuid) async => {'upload': {'status': 'completed'}};

  @override
  Future<void> registerPushToken({required String deviceId, required String platform, required String fcmToken}) async {}
}

void main() {
  test('queues actions offline and syncs cleanly when back online', () async {
    bool online = false;
    final store = SyncQueueStore();
    final transport = FakeTransport();
    final engine = SyncEngine(store: store, transport: transport, isOnline: () async => online);

    await engine.enqueue(
      clientActionId: 'c-1',
      actionType: 'daily_report.create',
      payload: {'project_id': 1, 'work_done': 'Foundation'},
    );
    await engine.enqueue(
      clientActionId: 'c-2',
      actionType: 'task.progress',
      payload: {'wbs_item_id': 5, 'progress_percent': 80},
    );

    final offlineSnap = await engine.syncNow();
    expect(offlineSnap.state, SyncState.offline);
    expect(offlineSnap.pendingCount, 2);
    expect(transport.pushedActions, isEmpty);

    online = true;
    final onlineSnap = await engine.syncNow();
    expect(onlineSnap.state, SyncState.idle);
    expect(onlineSnap.pendingCount, 0);
    expect(transport.pushedActions.length, 2);
  });

  test('tracks conflicts without dropping queue state', () async {
    final store = SyncQueueStore();
    final transport = FakeTransport();
    final engine = SyncEngine(store: store, transport: transport, isOnline: () async => true);

    await engine.enqueue(
      clientActionId: 'c-conflict',
      actionType: 'task.progress',
      payload: {'wbs_item_id': 5, 'simulate_conflict': true},
    );

    final snap = await engine.syncNow();
    expect(snap.conflictCount, 1);
    expect(snap.pendingCount, 0);
  });
}
