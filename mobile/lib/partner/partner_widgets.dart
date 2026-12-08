import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../config.dart';
import '../main.dart' show BrandSplash;
import '../theme.dart';
import '../widgets.dart';
import 'account_screens.dart';
import 'session.dart';
import 'signup_screen.dart';
import 'verification_screen.dart';

/// The app's mark, matching its launcher icon: the DarkStore logo with a box (vendor) or pin (rider) badge.
class PartnerMark extends StatelessWidget {
  const PartnerMark({super.key, this.size = 40});

  final double size;

  @override
  Widget build(BuildContext context) => Image.asset(
    AppConfig.app == AppKind.vendor ? 'assets/brand/logo_vendor.png' : 'assets/brand/logo_rider.png',
    width: size,
    height: size,
    filterQuality: FilterQuality.medium,
  );
}

void showMessage(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));
}

Future<bool> confirm(BuildContext context, String title, {String? message, String action = 'Confirm'}) async {
  final ok = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title, style: AppText.title),
      content: message == null ? null : Text(message, style: AppText.body),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
        FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(action)),
      ],
    ),
  );
  return ok ?? false;
}

class PartnerSplash extends StatelessWidget {
  const PartnerSplash({super.key});

  @override
  Widget build(BuildContext context) => BrandSplash(caption: AppConfig.app == AppKind.vendor ? 'VENDOR' : 'RIDER');
}

/// Phone-or-email + password sign-in, the same account as the website panel.
class PartnerLoginScreen extends StatefulWidget {
  const PartnerLoginScreen({super.key, required this.tagline});

  final String tagline;

  @override
  State<PartnerLoginScreen> createState() => _PartnerLoginScreenState();
}

class _PartnerLoginScreenState extends State<PartnerLoginScreen> {
  final _login = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _hide = true;
  String? _error;

  @override
  void dispose() {
    _login.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_login.text.trim().isEmpty || _password.text.isEmpty) {
      setState(() => _error = 'Enter your phone or email and your password.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.read<PartnerSession>().login(_login.text, _password.text);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(24, 48, 24, 24),
          children: [
            const Align(alignment: Alignment.centerLeft, child: PartnerMark(size: 56)),
            const SizedBox(height: 28),
            Text(AppConfig.appName, style: AppText.display),
            const SizedBox(height: 8),
            Text(widget.tagline, style: AppText.body.copyWith(color: AppColors.inkMuted)),
            const SizedBox(height: 32),
            TextField(
              controller: _login,
              keyboardType: TextInputType.emailAddress,
              autofillHints: const [AutofillHints.username],
              textInputAction: TextInputAction.next,
              decoration: const InputDecoration(labelText: 'Phone or email'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _password,
              obscureText: _hide,
              autofillHints: const [AutofillHints.password],
              onSubmitted: (_) => _submit(),
              decoration: InputDecoration(
                labelText: 'Password',
                suffixIcon: IconButton(
                  icon: Icon(_hide ? Icons.visibility_outlined : Icons.visibility_off_outlined, color: AppColors.inkMuted),
                  onPressed: () => setState(() => _hide = !_hide),
                ),
              ),
            ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: const TextStyle(color: AppColors.error, fontSize: 14)),
            ],
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: _busy
                  ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Text('Sign in'),
            ),
            const SizedBox(height: 8),
            TextButton(
              onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ForgotPasswordScreen())),
              child: const Text('Forgot password?'),
            ),
            const SizedBox(height: 24),
            const Divider(),
            const SizedBox(height: 16),
            Text('New here?', textAlign: TextAlign.center, style: AppText.small),
            OutlinedButton(
              onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const PartnerSignupScreen())),
              child: const Text('Create an account'),
            ),
            if (AppConfig.isDev) ...[
              const SizedBox(height: 16),
              Text('Dev build: ${AppConfig.apiBase}', textAlign: TextAlign.center, style: AppText.small),
            ],
          ],
        ),
      ),
    );
  }
}

/// Profile and sign-out tab shared by both apps. Everything about the account stays in the app.
class PartnerAccountScreen extends StatelessWidget {
  const PartnerAccountScreen({super.key, this.extraRows = const []});

  final List<(String, String)> extraRows;

  @override
  Widget build(BuildContext context) {
    final session = context.watch<PartnerSession>();
    final p = session.profile ?? {};
    final rider = AppConfig.app == AppKind.rider;
    void push(Widget screen) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));

    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
          children: [
            const Text('Account', style: AppText.display),
            const SizedBox(height: 24),
            Text(session.name, style: AppText.title),
            const SizedBox(height: 4),
            Text([p['phone'], p['email']].where((v) => v != null && '$v'.isNotEmpty).join('  ·  '), style: AppText.small),
            const SizedBox(height: 20),
            KeyValueRow('City', p['city']?.toString() ?? '—'),
            KeyValueRow('Verification', p['verification_label']?.toString() ?? '—'),
            for (final row in extraRows) KeyValueRow(row.$1, row.$2),
            const SizedBox(height: 16),
            const Divider(),
            _link('Verification, documents and payout', () => push(const VerificationScreen())),
            const Divider(),
            if (session.approved) ...[
              _link(rider ? 'Change hub or base location' : 'Change pickup location', () => push(const LocationChangeScreen())),
              const Divider(),
            ],
            _link('Change password', () => push(const ChangePasswordScreen())),
            const Divider(),
            _link('Contact DarkStore', () => const SupportSheet().show(context)),
            const Divider(),
            const SizedBox(height: 24),
            OutlinedButton(
              onPressed: () async {
                if (await confirm(context, 'Sign out?', action: 'Sign out')) await session.logout();
              },
              child: const Text('Sign out'),
            ),
            const SizedBox(height: 32),
            Center(
              child: Text(
                AppConfig.isDev ? '${AppConfig.appName} 1.0.0\nDev build: ${AppConfig.apiBase}' : '${AppConfig.appName} 1.0.0',
                textAlign: TextAlign.center,
                style: AppText.small,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _link(String title, VoidCallback onTap) => InkWell(
    onTap: onTap,
    child: Padding(
      padding: const EdgeInsets.symmetric(vertical: 18),
      child: Row(
        children: [
          Expanded(child: Text(title, style: const TextStyle(fontSize: 16))),
          const Icon(Icons.chevron_right, size: 20, color: AppColors.inkMuted),
        ],
      ),
    ),
  );
}

/// A tab screen the shell refreshes each time the tab is opened.
abstract interface class Reloadable {
  Future<void> reload();
}

/// Small figure + label, used for today's numbers.
class StatTile extends StatelessWidget {
  const StatTile(this.value, this.label, {super.key, this.highlight = false});

  final String value;
  final String label;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.fromLTRB(14, 14, 14, 12),
        decoration: BoxDecoration(
          color: highlight ? AppColors.ink : AppColors.field,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            FittedBox(
              fit: BoxFit.scaleDown,
              alignment: Alignment.centerLeft,
              child: Text(
                value,
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: highlight ? Colors.white : AppColors.ink),
              ),
            ),
            const SizedBox(height: 2),
            Text(label, style: AppText.small.copyWith(color: highlight ? Colors.white70 : AppColors.inkMuted, fontSize: 12)),
          ],
        ),
      ),
    );
  }
}

String shortTime(String? iso) {
  if (iso == null) return '';
  final t = DateTime.tryParse(iso)?.toLocal();
  if (t == null) return '';
  final now = DateTime.now();
  final hh = t.hour % 12 == 0 ? 12 : t.hour % 12;
  final mm = t.minute.toString().padLeft(2, '0');
  final ampm = t.hour < 12 ? 'am' : 'pm';
  final sameDay = t.year == now.year && t.month == now.month && t.day == now.day;
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  return sameDay ? '$hh:$mm $ampm' : '${t.day} ${months[t.month - 1]}, $hh:$mm $ampm';
}

double asDouble(Object? v) => v is num ? v.toDouble() : double.tryParse('$v') ?? 0;
