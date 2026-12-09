import 'package:flutter/material.dart';
import '../../data/sync/sync_engine.dart';
import '../../services/media_and_location_service.dart';
import '../widgets/sync_status_indicator.dart';
import 'my_tasks_screen.dart';
import 'site_actions_screens.dart';

class HomeScreen extends StatefulWidget {
  final SyncEngine syncEngine;
  final MediaAndLocationService mediaService;
  final List<String> userRoles;
  final List<Map<String, dynamic>> projects;

  const HomeScreen({
    super.key,
    required this.syncEngine,
    required this.mediaService,
    required this.userRoles,
    required this.projects,
  });

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  late int _selectedProjectId;

  @override
  void initState() {
    super.initState();
    _selectedProjectId = widget.projects.isNotEmpty ? widget.projects.first['id'] as int : 1;
  }

  bool _hasAnyRole(List<String> allowed) {
    if (widget.userRoles.contains('Owner') || widget.userRoles.contains('Project Manager')) {
      return true;
    }
    return widget.userRoles.any(allowed.contains);
  }

  @override
  Widget build(BuildContext context) {
    final tiles = <_RoleTile>[
      _RoleTile('My Tasks', Icons.check_circle_outline, true, () {
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => MyTasksScreen(
              projectId: _selectedProjectId,
              syncEngine: widget.syncEngine,
              mediaService: widget.mediaService,
            ),
          ),
        );
      }),
      _RoleTile('Daily Report', Icons.assignment, _hasAnyRole(['Site Engineer', 'Foreman']), () {
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => DailyReportScreen(projectId: _selectedProjectId, syncEngine: widget.syncEngine),
          ),
        );
      }),
      _RoleTile('Attendance (QR/GPS)', Icons.qr_code_scanner, _hasAnyRole(['Site Engineer', 'Foreman', 'HR']), () {
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => AttendanceScreen(
              projectId: _selectedProjectId,
              syncEngine: widget.syncEngine,
              mediaService: widget.mediaService,
            ),
          ),
        );
      }),
      _RoleTile('Materials', Icons.inventory_2_outlined, _hasAnyRole(['Storekeeper', 'Site Engineer', 'Foreman']), () {
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => MaterialActionScreen(projectId: _selectedProjectId, syncEngine: widget.syncEngine),
          ),
        );
      }),
      _RoleTile('Inspections & Snags', Icons.fact_check_outlined, _hasAnyRole(['Site Engineer', 'Quantity Surveyor']), () {
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => SnagReportScreen(projectId: _selectedProjectId, syncEngine: widget.syncEngine),
          ),
        );
      }),
      _RoleTile('Incident Report', Icons.health_and_safety_outlined, true, () {
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => IncidentReportScreen(projectId: _selectedProjectId, syncEngine: widget.syncEngine),
          ),
        );
      }),
      _RoleTile('Documents', Icons.folder_open, true, () {
        Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => DocumentsScreen(projectId: _selectedProjectId)),
        );
      }),
    ].where((t) => t.visible).toList();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Consra Site'),
        actions: [
          Padding(
            padding: const EdgeInsets.only(right: 12),
            child: SyncStatusIndicator(syncEngine: widget.syncEngine, activeProjectId: _selectedProjectId),
          ),
        ],
      ),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            DropdownButtonFormField<int>(
              value: _selectedProjectId,
              decoration: const InputDecoration(labelText: 'Active Project', border: OutlineInputBorder()),
              items: widget.projects
                  .map((p) => DropdownMenuItem<int>(value: p['id'] as int, child: Text('${p['code']} — ${p['name']}')))
                  .toList(),
              onChanged: (val) {
                if (val != null) setState(() => _selectedProjectId = val);
              },
            ),
            const SizedBox(height: 16),
            Expanded(
              child: GridView.count(
                crossAxisCount: 2,
                crossAxisSpacing: 12,
                mainAxisSpacing: 12,
                children: tiles
                    .map((t) => Card(
                          child: InkWell(
                            onTap: t.onTap,
                            child: Column(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                Icon(t.icon, size: 36),
                                const SizedBox(height: 8),
                                Text(t.title, textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w600)),
                              ],
                            ),
                          ),
                        ))
                    .toList(),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _RoleTile {
  final String title;
  final IconData icon;
  final bool visible;
  final VoidCallback onTap;

  _RoleTile(this.title, this.icon, this.visible, this.onTap);
}
