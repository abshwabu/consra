import 'package:flutter/material.dart';
import '../../data/sync/sync_engine.dart';

class SyncStatusIndicator extends StatelessWidget {
  final SyncEngine syncEngine;
  final int? activeProjectId;

  const SyncStatusIndicator({
    super.key,
    required this.syncEngine,
    this.activeProjectId,
  });

  @override
  Widget build(BuildContext context) {
    return StreamBuilder<SyncStatusSnapshot>(
      stream: syncEngine.statusStream,
      initialData: const SyncStatusSnapshot(state: SyncState.idle, pendingCount: 0),
      builder: (context, snapshot) {
        final data = snapshot.data!;
        final (Color color, String label, IconData icon) = switch (data.state) {
          SyncState.syncing => (Colors.blue, 'Syncing...', Icons.sync),
          SyncState.offline => (Colors.orange, 'Offline (${data.pendingCount})', Icons.cloud_off),
          SyncState.error => (Colors.red, 'Sync Error (${data.pendingCount})', Icons.error_outline),
          SyncState.idle => (
              data.pendingCount > 0 ? Colors.amber : Colors.green,
              data.pendingCount > 0 ? 'Pending (${data.pendingCount})' : 'Synced',
              data.pendingCount > 0 ? Icons.cloud_upload : Icons.cloud_done,
            ),
        };

        return ActionChip(
          avatar: Icon(icon, size: 16, color: color),
          label: Text(label, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600)),
          onPressed: () => syncEngine.syncNow(projectId: activeProjectId),
        );
      },
    );
  }
}
