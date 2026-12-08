import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../config.dart';
import '../location.dart';
import '../theme.dart';
import '../widgets.dart';
import 'partner_widgets.dart';
import 'session.dart';

// ------------------------------------------------------------------ forgot password

/// Reset by texted code, no email or website needed.
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final _phone = TextEditingController();
  final _code = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _sent = false;
  bool _busy = false;
  int _wait = 0;
  Timer? _timer;
  ApiException? _error;

  @override
  void dispose() {
    _timer?.cancel();
    for (final c in [_phone, _code, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _send() async {
    setState(() => (_busy = true, _error = null));
    try {
      final msg = await context.read<PartnerSession>().sendPasswordCode(_phone.text);
      if (!mounted) return;
      setState(() => _sent = true);
      _countdown();
      showMessage(context, msg);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
      if (mounted && e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _countdown() {
    _timer?.cancel();
    setState(() => _wait = 45);
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted || _wait <= 1) {
        t.cancel();
        if (mounted) setState(() => _wait = 0);
      } else {
        setState(() => _wait--);
      }
    });
  }

  Future<void> _reset() async {
    setState(() => (_busy = true, _error = null));
    try {
      final msg = await context.read<PartnerSession>().resetPassword({
        'phone': _phone.text.trim(),
        'otp_code': _code.text.trim(),
        'password': _password.text,
        'password_confirmation': _confirm.text,
      });
      if (!mounted) return;
      showMessage(context, msg);
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
      if (mounted && e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(24, 0, 24, 32),
        children: [
          const Text('Reset your password', style: AppText.display),
          const SizedBox(height: 8),
          Text('We will text a code to the mobile number on your account.', style: AppText.body.copyWith(color: AppColors.inkMuted)),
          const SizedBox(height: 24),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: TextField(
                  controller: _phone,
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(labelText: 'Mobile number', errorText: _error?.fieldError('phone')),
                ),
              ),
              const SizedBox(width: 8),
              SizedBox(
                height: 56,
                child: OutlinedButton(
                  onPressed: _busy || _wait > 0 ? null : _send,
                  style: OutlinedButton.styleFrom(shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
                  child: Text(_wait > 0 ? 'Resend in ${_wait}s' : (_sent ? 'Resend' : 'Send code')),
                ),
              ),
            ],
          ),
          if (_sent) ...[
            const SizedBox(height: 12),
            TextField(controller: _code, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: 'Code', errorText: _error?.fieldError('otp_code'))),
            const SizedBox(height: 12),
            TextField(controller: _password, obscureText: true, decoration: InputDecoration(labelText: 'New password', errorText: _error?.fieldError('password'), errorMaxLines: 3)),
            const SizedBox(height: 12),
            TextField(controller: _confirm, obscureText: true, decoration: const InputDecoration(labelText: 'Confirm new password')),
            const SizedBox(height: 24),
            FilledButton(onPressed: _busy ? null : _reset, child: const Text('Change password')),
          ],
        ],
      ),
    );
  }
}

// ------------------------------------------------------------------ change password

class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key});

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final _current = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;
  ApiException? _error;

  @override
  void dispose() {
    for (final c in [_current, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    setState(() => (_busy = true, _error = null));
    try {
      await context.read<PartnerSession>().call('POST', '/password/change', body: {
        'current_password': _current.text,
        'password': _password.text,
        'password_confirmation': _confirm.text,
      });
      if (!mounted) return;
      showMessage(context, 'Password changed. Other phones were signed out.');
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
      if (mounted && e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Change password')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 8, 20, 32),
        children: [
          TextField(controller: _current, obscureText: true, decoration: InputDecoration(labelText: 'Current password', errorText: _error?.fieldError('current_password'))),
          const SizedBox(height: 12),
          TextField(controller: _password, obscureText: true, decoration: InputDecoration(labelText: 'New password', errorText: _error?.fieldError('password'), errorMaxLines: 3)),
          const SizedBox(height: 12),
          TextField(controller: _confirm, obscureText: true, decoration: const InputDecoration(labelText: 'Confirm new password')),
          const SizedBox(height: 24),
          FilledButton(onPressed: _busy ? null : _save, child: const Text('Save')),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------------ location change

/// Approved riders move hub / base; approved vendors move their pickup point. DarkStore approves.
class LocationChangeScreen extends StatefulWidget {
  const LocationChangeScreen({super.key});

  @override
  State<LocationChangeScreen> createState() => _LocationChangeScreenState();
}

class _LocationChangeScreenState extends State<LocationChangeScreen> {
  bool get _rider => AppConfig.app == AppKind.rider;
  String get _prefix => _rider ? 'base' : 'pickup';

  Map<String, dynamic>? _data;
  String? _loadError;
  final Map<String, dynamic> _v = {};
  final _municipality = TextEditingController();
  final _ward = TextEditingController();
  final _tole = TextEditingController();
  final _reason = TextEditingController();
  bool _busy = false;
  bool _locating = false;
  ApiException? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    for (final c in [_municipality, _ward, _tole, _reason]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final data = await context.read<PartnerSession>().call('GET', '/location');
      final current = (data['current'] as Map).cast<String, dynamic>();
      _v.addAll(current);
      _municipality.text = '${current['pickup_municipality'] ?? ''}';
      _ward.text = '${current['pickup_ward'] ?? ''}';
      _tole.text = '${current['pickup_tole'] ?? ''}';
      if (mounted) setState(() => (_data = data, _loadError = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _loadError = e.message);
    }
  }

  Future<void> _locate() async {
    setState(() => _locating = true);
    try {
      final pin = await currentLocation();
      setState(() {
        _v['${_prefix}_latitude'] = double.parse(pin.latitude.toStringAsFixed(7));
        _v['${_prefix}_longitude'] = double.parse(pin.longitude.toStringAsFixed(7));
      });
    } on LocationProblem catch (p) {
      if (mounted) showMessage(context, p.message);
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  Future<void> _send() async {
    setState(() => (_busy = true, _error = null));
    final body = <String, dynamic>{
      'city_id': _v['city_id'],
      'reason': _reason.text.trim(),
      if (_rider) ...{
        'home_warehouse_id': _v['home_warehouse_id'],
        'base_latitude': _v['base_latitude'],
        'base_longitude': _v['base_longitude'],
      } else ...{
        'pickup_province': _v['pickup_province'],
        'pickup_district': _v['pickup_district'],
        'pickup_municipality': _municipality.text.trim(),
        'pickup_ward': int.tryParse(_ward.text.trim()),
        'pickup_tole': _tole.text.trim(),
        'pickup_latitude': _v['pickup_latitude'],
        'pickup_longitude': _v['pickup_longitude'],
      },
    };
    try {
      final res = await context.read<PartnerSession>().call('POST', '/location', body: body);
      if (!mounted) return;
      showMessage(context, '${res['message']}');
      _reason.clear();
      await _load();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
      if (mounted && e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final d = _data;
    return Scaffold(
      appBar: AppBar(title: Text(_rider ? 'Change hub or base' : 'Change pickup location')),
      body: d == null
          ? (_loadError != null
                ? MessageView(icon: Icons.wifi_off_rounded, title: _loadError!, actionLabel: 'Try again', onAction: _load)
                : const Center(child: CircularProgressIndicator()))
          : ListView(
              padding: const EdgeInsets.fromLTRB(20, 4, 20, 32),
              children: [
                for (final r in ((d['requests'] as List?) ?? []).cast<Map<String, dynamic>>().take(3))
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: KeyValueRow('Request ${shortTime(r['created_at']?.toString())}', humanize('${r['status']}'),
                        valueColor: r['status'] == 'approved' ? AppColors.success : (r['status'] == 'rejected' ? AppColors.error : AppColors.warning)),
                  ),
                if (d['can_request'] != true)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 12),
                    child: Text('You can send a new request once DarkStore answers the pending one (and only after your account is approved).', style: AppText.small),
                  )
                else ...[
                  const SizedBox(height: 8),
                  Text('Your request goes to DarkStore for approval. Nothing changes until then.', style: AppText.small),
                  const SizedBox(height: 16),
                  _select('City', 'city_id', [for (final c in (d['cities'] as List).cast<Map<String, dynamic>>()) (c['id'], '${c['name']}')]),
                  if (_rider)
                    _select('Home hub', 'home_warehouse_id', [
                      for (final h in (d['hubs'] as List).cast<Map<String, dynamic>>())
                        if ((h['city_ids'] as List).contains(_v['city_id'])) (h['id'], '${h['name']}'),
                    ])
                  else ...[
                    _select('Province', 'pickup_province', [for (final p in (d['provinces'] as List)) (p, '$p')], clears: 'pickup_district'),
                    _select('District', 'pickup_district', [for (final x in ((d['districts'] as Map)[_v['pickup_province']] as List? ?? [])) (x, '$x')]),
                    _text(_municipality, 'Municipality', 'pickup_municipality'),
                    _text(_ward, 'Ward no.', 'pickup_ward', number: true),
                    _text(_tole, 'Tole / Street (optional)', 'pickup_tole'),
                  ],
                  Container(
                    padding: const EdgeInsets.all(14),
                    margin: const EdgeInsets.only(bottom: 12),
                    decoration: BoxDecoration(color: AppColors.field, borderRadius: BorderRadius.circular(14)),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(_rider ? 'New base point' : 'New pickup point', style: AppText.heading),
                        const SizedBox(height: 4),
                        Text(_v['${_prefix}_latitude'] == null ? 'Not set' : '${_v['${_prefix}_latitude']}, ${_v['${_prefix}_longitude']}', style: AppText.body),
                        const SizedBox(height: 8),
                        OutlinedButton.icon(
                          onPressed: _locating ? null : _locate,
                          icon: const Icon(Icons.my_location, size: 18),
                          label: Text(_locating ? 'Finding you…' : 'Use my location'),
                        ),
                      ],
                    ),
                  ),
                  _text(_reason, 'Why are you moving?', 'reason', lines: 3),
                  const SizedBox(height: 12),
                  FilledButton(onPressed: _busy ? null : _send, child: const Text('Send request')),
                ],
              ],
            ),
    );
  }

  Widget _select(String label, String key, List<(Object?, String)> options, {String? clears}) {
    final current = _v[key];
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<Object>(
        key: ValueKey('$key-${options.length}-${options.isEmpty ? '' : options.first.$1}'),
        initialValue: options.any((o) => o.$1 == current) ? current : null,
        isExpanded: true,
        decoration: InputDecoration(labelText: label, errorText: _error?.fieldError(key)),
        items: [for (final o in options) DropdownMenuItem(value: o.$1, child: Text(o.$2))],
        onChanged: (v) => setState(() {
          _v[key] = v;
          if (clears != null) _v[clears] = null;
          if (key == 'city_id') _v['home_warehouse_id'] = null;
        }),
      ),
    );
  }

  Widget _text(TextEditingController c, String label, String key, {bool number = false, int lines = 1}) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: TextField(
      controller: c,
      minLines: lines,
      maxLines: lines,
      keyboardType: number ? TextInputType.number : TextInputType.text,
      decoration: InputDecoration(labelText: label, errorText: _error?.fieldError(key)),
    ),
  );
}

// ------------------------------------------------------------------ contact

class SupportSheet extends StatelessWidget {
  const SupportSheet({super.key});

  Future<void> show(BuildContext context) => showModalBottomSheet(context: context, showDragHandle: true, builder: (_) => this);

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<Map<String, dynamic>>(
      future: context.read<PartnerSession>().call('GET', '/support'),
      builder: (context, snap) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(24, 0, 24, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('Contact DarkStore', style: AppText.title),
              const SizedBox(height: 12),
              if (snap.hasData)
                SelectableText('${snap.data!['contact']}', style: AppText.body)
              else if (snap.hasError)
                const Text('Could not load contact details. Check your connection.', style: AppText.small)
              else
                const Padding(padding: EdgeInsets.all(12), child: Center(child: CircularProgressIndicator())),
            ],
          ),
        ),
      ),
    );
  }
}
