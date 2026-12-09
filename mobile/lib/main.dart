import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';

import 'data/local/app_database.dart';
import 'data/network/api_client.dart';
import 'data/sync/sync_engine.dart';
import 'services/media_and_location_service.dart';
import 'ui/screens/home_screen.dart';
import 'ui/screens/login_screen.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();

  final apiClient = ApiClient(baseUrl: const String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000'));
  final queueStore = SyncQueueStore();
  final syncEngine = SyncEngine(
    store: queueStore,
    transport: apiClient,
    isOnline: () async {
      final result = await Connectivity().checkConnectivity();
      return !result.contains(ConnectivityResult.none);
    },
  );
  final mediaService = MediaAndLocationService();

  runApp(ConsraSiteApp(
    apiClient: apiClient,
    syncEngine: syncEngine,
    mediaService: mediaService,
  ));
}

class ConsraSiteApp extends StatefulWidget {
  final ApiClient apiClient;
  final SyncEngine syncEngine;
  final MediaAndLocationService mediaService;

  const ConsraSiteApp({
    super.key,
    required this.apiClient,
    required this.syncEngine,
    required this.mediaService,
  });

  @override
  State<ConsraSiteApp> createState() => _ConsraSiteAppState();
}

class _ConsraSiteAppState extends State<ConsraSiteApp> {
  String? _token;
  List<String> _roles = [];

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Consra Site',
      theme: ThemeData(colorSchemeSeed: Colors.indigo, useMaterial3: true),
      home: _token == null
          ? LoginScreen(
              apiClient: widget.apiClient,
              onLoggedIn: (token, roles) {
                setState(() {
                  _token = token;
                  _roles = roles;
                });
                widget.syncEngine.syncNow();
              },
            )
          : HomeScreen(
              syncEngine: widget.syncEngine,
              mediaService: widget.mediaService,
              userRoles: _roles,
              projects: const [
                {'id': 1, 'code': 'PRJ-001', 'name': 'Active Site'},
              ],
            ),
    );
  }
}
