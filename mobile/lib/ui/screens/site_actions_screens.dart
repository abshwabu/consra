import 'package:flutter/material.dart';
import 'package:uuid/uuid.dart';
import '../../data/sync/sync_engine.dart';
import '../../services/media_and_location_service.dart';

class DailyReportScreen extends StatelessWidget {
  final int projectId;
  final SyncEngine syncEngine;

  const DailyReportScreen({super.key, required this.projectId, required this.syncEngine});

  @override
  Widget build(BuildContext context) {
    final workDoneCtrl = TextEditingController();
    final workforceCtrl = TextEditingController(text: '12');

    return Scaffold(
      appBar: AppBar(title: const Text('Daily Site Report')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            TextField(controller: workforceCtrl, decoration: const InputDecoration(labelText: 'Workforce Count')),
            const SizedBox(height: 12),
            TextField(controller: workDoneCtrl, maxLines: 3, decoration: const InputDecoration(labelText: 'Work Done')),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () async {
                await syncEngine.enqueue(
                  clientActionId: const Uuid().v4(),
                  actionType: 'daily_report.create',
                  payload: {
                    'project_id': projectId,
                    'report_date': DateTime.now().toIso8601String().substring(0, 10),
                    'workforce_count': int.tryParse(workforceCtrl.text) ?? 0,
                    'work_done': workDoneCtrl.text,
                  },
                );
                if (context.mounted) Navigator.pop(context);
              },
              child: const Text('Save Daily Report (Offline-First)'),
            ),
          ],
        ),
      ),
    );
  }
}

class AttendanceScreen extends StatelessWidget {
  final int projectId;
  final SyncEngine syncEngine;
  final MediaAndLocationService mediaService;

  const AttendanceScreen({super.key, required this.projectId, required this.syncEngine, required this.mediaService});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Site Attendance (QR / GPS)')),
      body: Center(
        child: FilledButton.icon(
          icon: const Icon(Icons.my_location),
          label: const Text('GPS Check-In (Offline Capable)'),
          onPressed: () async {
            final pos = await mediaService.currentPosition();
            await syncEngine.enqueue(
              clientActionId: const Uuid().v4(),
              actionType: 'attendance.checkin',
              payload: {
                'project_id': projectId,
                'employee_id': 1,
                'attendance_date': DateTime.now().toIso8601String().substring(0, 10),
                'method': 'gps',
                'latitude': pos?.latitude,
                'longitude': pos?.longitude,
              },
            );
            if (context.mounted) Navigator.pop(context);
          },
        ),
      ),
    );
  }
}

class MaterialActionScreen extends StatelessWidget {
  final int projectId;
  final SyncEngine syncEngine;

  const MaterialActionScreen({super.key, required this.projectId, required this.syncEngine});

  @override
  Widget build(BuildContext context) {
    final notesCtrl = TextEditingController();
    return Scaffold(
      appBar: AppBar(title: const Text('Material Request & Issue')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            TextField(controller: notesCtrl, decoration: const InputDecoration(labelText: 'Material & Quantity Notes')),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () async {
                await syncEngine.enqueue(
                  clientActionId: const Uuid().v4(),
                  actionType: 'material.request',
                  payload: {'project_id': projectId, 'notes': notesCtrl.text},
                );
                if (context.mounted) Navigator.pop(context);
              },
              child: const Text('Queue Material Request'),
            ),
          ],
        ),
      ),
    );
  }
}

class SnagReportScreen extends StatelessWidget {
  final int projectId;
  final SyncEngine syncEngine;

  const SnagReportScreen({super.key, required this.projectId, required this.syncEngine});

  @override
  Widget build(BuildContext context) {
    final titleCtrl = TextEditingController();
    return Scaffold(
      appBar: AppBar(title: const Text('Inspections & Snags')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            TextField(controller: titleCtrl, decoration: const InputDecoration(labelText: 'Snag / Inspection Issue')),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () async {
                await syncEngine.enqueue(
                  clientActionId: const Uuid().v4(),
                  actionType: 'snag.create',
                  payload: {'project_id': projectId, 'title': titleCtrl.text},
                );
                if (context.mounted) Navigator.pop(context);
              },
              child: const Text('Log Snag (Offline-First)'),
            ),
          ],
        ),
      ),
    );
  }
}

class IncidentReportScreen extends StatelessWidget {
  final int projectId;
  final SyncEngine syncEngine;

  const IncidentReportScreen({super.key, required this.projectId, required this.syncEngine});

  @override
  Widget build(BuildContext context) {
    final descCtrl = TextEditingController();
    return Scaffold(
      appBar: AppBar(title: const Text('Safety Incident Report')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            TextField(controller: descCtrl, maxLines: 3, decoration: const InputDecoration(labelText: 'Incident Description')),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () async {
                await syncEngine.enqueue(
                  clientActionId: const Uuid().v4(),
                  actionType: 'incident.create',
                  payload: {'project_id': projectId, 'description': descCtrl.text, 'severity': 'minor'},
                );
                if (context.mounted) Navigator.pop(context);
              },
              child: const Text('Submit Incident (Offline-First)'),
            ),
          ],
        ),
      ),
    );
  }
}

class DocumentsScreen extends StatelessWidget {
  final int projectId;

  const DocumentsScreen({super.key, required this.projectId});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Project Documents')),
      body: Center(child: Text('Offline cached documents for Project #$projectId')),
    );
  }
}
