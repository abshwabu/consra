import 'package:flutter/material.dart';
import '../../data/network/api_client.dart';

class LoginScreen extends StatefulWidget {
  final ApiClient apiClient;
  final void Function(String token, List<String> roles) onLoggedIn;

  const LoginScreen({
    super.key,
    required this.apiClient,
    required this.onLoggedIn,
  });

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  bool _loading = false;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await widget.apiClient.login(_emailCtrl.text.trim(), _passwordCtrl.text);
      final token = data['token'] as String;
      widget.apiClient.setToken(token);
      final roles = List<String>.from((data['user']?['roles'] as List?) ?? ['Site Engineer']);
      widget.onLoggedIn(token, roles);
    } catch (e) {
      setState(() => _error = 'Login failed: $e');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Consra Site — Sign In')),
      body: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            TextField(controller: _emailCtrl, decoration: const InputDecoration(labelText: 'Email')),
            const SizedBox(height: 12),
            TextField(controller: _passwordCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Password')),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: const TextStyle(color: Colors.red)),
            ],
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _loading ? null : _submit,
              child: Text(_loading ? 'Signing in...' : 'Sign In'),
            ),
          ],
        ),
      ),
    );
  }
}
