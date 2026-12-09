import 'package:flutter/material.dart';
import 'package:uuid/uuid.dart';
import '../../data/sync/sync_engine.dart';
import '../../services/media_and_location_service.dart';

class MyTasksScreen extends StatefulWidget {
  final int projectId;
  final SyncEngine syncEngine;
  final MediaAndLocationService mediaService;

  const MyTasksScreen({
    super.key,
    required this.projectId,
    required this.syncEngine,
    required this.mediaService,
  });

  @override
  State<MyTasksScreen> createState() => _MyTasksScreenState();
}

class _MyTasksScreenState extends State<MyTasksScreen> {
  final _progressCtrl = TextEditingController(text: '50');
  bool _recordingVoice = false;

  Future<void> _updateTaskProgress(int wbsItemId) async {
    final pct = double.tryParse(_progressCtrl.text) ?? 0;
    await widget.syncEngine.enqueue(
      clientActionId: const Uuid().v4(),
      actionType: 'task.progress',
      payload: {'wbs_item_id': wbsItemId, 'progress_percent': pct},
    );
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Task progress queued offline and ready to sync.')),
      );
    }
  }

  Future<void> _capturePhoto() async {
    final media = await widget.mediaService.captureSitePhoto();
    if (media != null) {
      await widget.mediaService.queueMediaForUpload(widget.syncEngine.store, media);
    }
  }

  Future<void> _toggleVoiceNote() async {
    if (!_recordingVoice) {
      await widget.mediaService.startVoiceNote();
      setState(() => _recordingVoice = true);
    } else {
      final media = await widget.mediaService.stopVoiceNote();
      setState(() => _recordingVoice = false);
      if (media != null) {
        await widget.mediaService.queueMediaForUpload(widget.syncEngine.store, media);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('My Tasks & Progress')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            TextField(
              controller: _progressCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Progress %', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: _capturePhoto,
                    icon: const Icon(Icons.camera_alt),
                    label: const Text('Geotag Photo'),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: _toggleVoiceNote,
                    icon: Icon(_recordingVoice ? Icons.stop : Icons.mic),
                    label: Text(_recordingVoice ? 'Stop Voice' : 'Voice Note'),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () => _updateTaskProgress(1),
              child: const Text('Queue Progress Update'),
            ),
          ],
        ),
      ),
    );
  }
}
