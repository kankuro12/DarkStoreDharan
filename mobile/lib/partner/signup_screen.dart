import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../config.dart';
import '../theme.dart';
import '../widgets.dart';
import 'partner_widgets.dart';
import 'session.dart';

/// In-app account creation for vendors and riders. Same checks as the website's register page:
/// a Nepali mobile confirmed with a texted code. The new account then goes through verification.
class PartnerSignupScreen extends StatefulWidget {
  const PartnerSignupScreen({super.key});

  @override
  State<PartnerSignupScreen> createState() => _PartnerSignupScreenState();
}

class _PartnerSignupScreenState extends State<PartnerSignupScreen> {
  bool get _vendor => AppConfig.app == AppKind.vendor;

  final _name = TextEditingController(); // rider full name / vendor registered business name
  final _pan = TextEditingController();
  final _phone = TextEditingController();
  final _code = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();

  List<Map<String, dynamic>> _cities = [];
  List<Map<String, dynamic>> _types = []; // vehicles for riders, business types for vendors
  int? _cityId;
  String? _type;

  bool _loading = true;
  String? _loadError;
  bool _sending = false;
  int _resendIn = 0;
  Timer? _resendTimer;
  bool _codeSent = false;
  bool _saving = false;
  bool _hide = true;
  ApiException? _error;

  @override
  void initState() {
    super.initState();
    _loadOptions();
  }

  @override
  void dispose() {
    _resendTimer?.cancel();
    for (final c in [_name, _pan, _phone, _code, _email, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _loadOptions() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      final body = await context.read<PartnerSession>().signupOptions();
      _cities = ((body['cities'] as List?) ?? []).cast<Map<String, dynamic>>();
      _types = ((body[_vendor ? 'business_types' : 'vehicles'] as List?) ?? []).cast<Map<String, dynamic>>();
      if (_cities.length == 1) _cityId = _cities.first['id'] as int;
    } on ApiException catch (e) {
      _loadError = e.message;
    }
    if (mounted) setState(() => _loading = false);
  }

  void _startResendCountdown(int seconds) {
    _resendTimer?.cancel();
    setState(() => _resendIn = seconds);
    _resendTimer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted || _resendIn <= 1) {
        t.cancel();
        if (mounted) setState(() => _resendIn = 0);
        return;
      }
      setState(() => _resendIn--);
    });
  }

  Future<void> _sendCode() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final message = await context.read<PartnerSession>().sendSignupCode(_phone.text);
      if (!mounted) return;
      setState(() => _codeSent = true);
      _startResendCountdown(45);
      showMessage(context, message);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e);
      if (e.statusCode == 429) _startResendCountdown(45);
      if (e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _saving = true;
      _error = null;
    });
    final fields = <String, dynamic>{
      if (_vendor) ...{
        'legal_name': _name.text.trim(),
        'business_type': _type,
        'pan_number': _pan.text.trim(),
      } else ...{
        'name': _name.text.trim(),
        'vehicle_type': _type,
      },
      'phone': _phone.text.trim(),
      'otp_code': _code.text.trim(),
      if (_email.text.trim().isNotEmpty) 'email': _email.text.trim(),
      'password': _password.text,
      'password_confirmation': _confirm.text,
      'city_id': _cityId,
    };
    try {
      await context.read<PartnerSession>().signup(fields);
      if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e);
      if (e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  String? _err(String field) => _error?.fieldError(field);

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _loadError != null
          ? MessageView(icon: Icons.wifi_off_rounded, title: _loadError!, actionLabel: 'Try again', onAction: _loadOptions)
          : ListView(
              padding: const EdgeInsets.fromLTRB(24, 0, 24, 32),
              children: [
                Text(_vendor ? 'Supply to DarkStore' : 'Become a DarkStore rider', style: AppText.display),
                const SizedBox(height: 8),
                Text(
                  _vendor
                      ? 'Create your supplier account. Next you will add your documents and bank details so we can approve you.'
                      : 'Create your account. Next you will add your documents so we can approve you for deliveries.',
                  style: AppText.body.copyWith(color: AppColors.inkMuted),
                ),
                const SizedBox(height: 28),
                if (_vendor) ...[
                  _field(_name, 'Registered business name', 'legal_name', caps: TextCapitalization.words),
                  _dropdown('Business type', 'business_type'),
                  _field(_pan, 'PAN (9 digits)', 'pan_number', keyboard: TextInputType.number),
                ] else ...[
                  _field(_name, 'Full name (as on citizenship)', 'name', caps: TextCapitalization.words),
                ],
                _phoneRow(),
                if (_codeSent || _err('otp_code') != null)
                  _field(_code, 'Verification code', 'otp_code', keyboard: TextInputType.number, helper: 'Enter the 6-digit code we texted you.'),
                _field(_email, _vendor ? 'Business email' : 'Email (optional)', 'email', keyboard: TextInputType.emailAddress),
                _field(_password, 'Password', 'password', obscure: true),
                _field(_confirm, 'Confirm password', 'password_confirmation', obscure: true),
                _cityDropdown(),
                if (!_vendor) _dropdown('Vehicle', 'vehicle_type'),
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: _saving || !_codeSent ? null : _submit,
                  child: _saving
                      ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Text('Create account'),
                ),
                if (!_codeSent)
                  const Padding(
                    padding: EdgeInsets.only(top: 10),
                    child: Text('Send a code to your mobile first.', textAlign: TextAlign.center, style: AppText.small),
                  ),
                const SizedBox(height: 16),
                TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('I already have an account')),
              ],
            ),
    );
  }

  Widget _field(
    TextEditingController c,
    String label,
    String key, {
    TextInputType? keyboard,
    TextCapitalization caps = TextCapitalization.none,
    bool obscure = false,
    String? helper,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextField(
        controller: c,
        keyboardType: keyboard,
        textCapitalization: caps,
        obscureText: obscure && _hide,
        decoration: InputDecoration(
          labelText: label,
          helperText: helper,
          errorText: _err(key),
          errorMaxLines: 3,
          suffixIcon: obscure
              ? IconButton(
                  icon: Icon(_hide ? Icons.visibility_outlined : Icons.visibility_off_outlined, color: AppColors.inkMuted),
                  onPressed: () => setState(() => _hide = !_hide),
                )
              : null,
        ),
      ),
    );
  }

  Widget _phoneRow() {
    final label = _sending
        ? 'Sending…'
        : _resendIn > 0
        ? 'Resend in ${_resendIn}s'
        : (_codeSent ? 'Resend code' : 'Send code');
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: TextField(
              controller: _phone,
              keyboardType: TextInputType.phone,
              decoration: InputDecoration(labelText: 'Mobile number', hintText: '98XXXXXXXX', errorText: _err('phone'), errorMaxLines: 3),
            ),
          ),
          const SizedBox(width: 8),
          SizedBox(
            height: 56,
            child: OutlinedButton(
              onPressed: _sending || _resendIn > 0 ? null : _sendCode,
              style: OutlinedButton.styleFrom(shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
              child: Text(label),
            ),
          ),
        ],
      ),
    );
  }

  Widget _dropdown(String label, String key) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<String>(
        initialValue: _type,
        isExpanded: true,
        decoration: InputDecoration(labelText: label, errorText: _err(key)),
        items: [for (final t in _types) DropdownMenuItem(value: '${t['value']}', child: Text('${t['label']}'))],
        onChanged: (v) => setState(() => _type = v),
      ),
    );
  }

  Widget _cityDropdown() {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<int>(
        initialValue: _cityId,
        isExpanded: true,
        decoration: InputDecoration(labelText: _vendor ? 'City of your pickup location' : 'City you will deliver in', errorText: _err('city_id')),
        items: [for (final c in _cities) DropdownMenuItem(value: c['id'] as int, child: Text('${c['name']}'))],
        onChanged: (v) => setState(() => _cityId = v),
      ),
    );
  }
}
