import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../location.dart';
import '../theme.dart';
import '../widgets.dart';
import 'account_screens.dart';
import 'partner_widgets.dart';
import 'session.dart';

/// In-app verification (KYC): the server describes the steps (`GET /verification`), the app renders
/// them, saves details, uploads document photos and submits. Read-only once sent for review.
class VerificationScreen extends StatefulWidget {
  const VerificationScreen({super.key, this.embedded = false});

  /// Shown as the signed-in home for unapproved accounts (no back button, has sign out).
  final bool embedded;

  @override
  State<VerificationScreen> createState() => _VerificationScreenState();
}

class _VerificationScreenState extends State<VerificationScreen> {
  Map<String, dynamic>? _data;
  String? _error;
  bool _agree = false;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final data = await context.read<PartnerSession>().call('GET', '/verification');
      if (mounted) setState(() => (_data = data, _error = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _refreshAll() async {
    await _load();
    if (mounted) await context.read<PartnerSession>().refreshProfile();
  }

  void _open(int index) async {
    final updated = await Navigator.of(context).push<Map<String, dynamic>>(
      MaterialPageRoute(builder: (_) => _SectionScreen(data: _data!, index: index)),
    );
    if (updated != null && mounted) setState(() => _data = updated);
  }

  Future<void> _submit() async {
    setState(() => _submitting = true);
    final session = context.read<PartnerSession>();
    try {
      final data = await session.call('POST', '/verification/submit', body: {'agreement': _agree});
      if (!mounted) return;
      setState(() => _data = data);
      await session.refreshProfile();
      if (mounted) showMessage(context, 'Sent for review. We will text you when you are approved.');
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<PartnerSession>();
    final d = _data;

    Widget body;
    if (d == null) {
      body = _error != null
          ? MessageView(icon: Icons.wifi_off_rounded, title: _error!, actionLabel: 'Try again', onAction: _load)
          : const Center(child: CircularProgressIndicator());
    } else {
      final status = '${d['status']}';
      final values = (d['values'] as Map).cast<String, dynamic>();
      final sections = (d['sections'] as List).cast<Map<String, dynamic>>();
      final canSubmit = d['can_submit'] == true;
      final missingFields = ((d['missing_fields'] as List?) ?? []).map((e) => '$e').toList();
      final missingDocs = ((d['missing_documents'] as List?) ?? []).map((e) => '$e').toList();
      final ready = missingFields.isEmpty && missingDocs.isEmpty;

      final (title, message) = switch (status) {
        'draft' => ('Get verified', 'Complete each step, then send it for review. You can save and come back any time.'),
        'needs_changes' => ('Some details need fixing', 'Update the items marked below, then send them again.'),
        'submitted' || 'under_review' => ('We are checking your details', 'This usually takes one working day. We will text you when you are approved.'),
        'approved' => ('You are verified', 'Your details and documents. Documents close to expiry can be renewed here.'),
        'rejected' => ('Your application was not approved', 'Contact DarkStore if you think this is a mistake.'),
        'suspended' => ('Your account is paused', 'Contact DarkStore to get it active again.'),
        _ => ('Verification', ''),
      };

      body = RefreshIndicator(
        onRefresh: _refreshAll,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 32),
          children: [
            if (widget.embedded) ...[
              const SizedBox(height: 16),
              const Align(alignment: Alignment.centerLeft, child: PartnerMark(size: 44)),
              const SizedBox(height: 20),
              Text('Hi ${session.name.split(' ').first}', style: AppText.small),
              const SizedBox(height: 4),
            ],
            Text(title, style: AppText.display),
            const SizedBox(height: 8),
            Text(message, style: AppText.body.copyWith(color: AppColors.inkMuted)),
            const SizedBox(height: 12),
            KeyValueRow('Status', '${d['status_label']}', emphasis: true),
            if ((d['rejection_reason'] ?? '').toString().isNotEmpty) ...[
              const SizedBox(height: 8),
              _Notice('${d['rejection_reason']}', error: true),
            ],
            const SizedBox(height: 16),
            for (var i = 0; i < sections.length; i++)
              _StepTile(
                number: i + 1,
                section: sections[i],
                values: values,
                missingFields: missingFields,
                onTap: () => _open(i),
              ),
            if (canSubmit) ...[
              const SizedBox(height: 24),
              if (!ready)
                _Notice([
                  'Still to do:',
                  if (missingFields.isNotEmpty) '${missingFields.length} detail${missingFields.length == 1 ? '' : 's'}',
                  if (missingFields.isNotEmpty && missingDocs.isNotEmpty) 'and',
                  if (missingDocs.isNotEmpty) '${missingDocs.length} document${missingDocs.length == 1 ? '' : 's'}',
                  '. Open the steps above that are not ticked.',
                ].join(' ').replaceAll(' .', '.')),
              const SizedBox(height: 16),
              Text('Agreement', style: AppText.heading),
              const SizedBox(height: 6),
              Text('${d['agreement']}', style: AppText.small.copyWith(height: 1.45)),
              CheckboxListTile(
                value: _agree,
                onChanged: (v) => setState(() => _agree = v ?? false),
                controlAffinity: ListTileControlAffinity.leading,
                contentPadding: EdgeInsets.zero,
                title: const Text('I have read and agree to the terms above', style: TextStyle(fontSize: 14)),
              ),
              FilledButton(
                onPressed: !_agree || !ready || _submitting ? null : _submit,
                child: _submitting
                    ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Text('Send for review'),
              ),
            ],
            if (widget.embedded) ...[
              const SizedBox(height: 24),
              if (!canSubmit)
                OutlinedButton(onPressed: _refreshAll, child: const Text('Check again')),
              const SizedBox(height: 8),
              TextButton(onPressed: () => const SupportSheet().show(context), child: const Text('Contact DarkStore')),
              TextButton(onPressed: session.logout, child: const Text('Sign out')),
            ],
          ],
        ),
      );
    }

    return Scaffold(
      appBar: widget.embedded ? null : AppBar(title: const Text('Verification & documents')),
      body: SafeArea(top: widget.embedded, child: body),
    );
  }
}

class _Notice extends StatelessWidget {
  const _Notice(this.text, {this.error = false});

  final String text;
  final bool error;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: error ? const Color(0xFFFDE8E7) : AppColors.field, borderRadius: BorderRadius.circular(14)),
      child: Text(text, style: AppText.body.copyWith(color: error ? AppColors.error : AppColors.ink, fontSize: 14)),
    );
  }
}

bool _visible(Map<String, dynamic> item, Map<String, dynamic> values) {
  final cond = item['show_if'];
  if (cond is! Map) return true;
  final current = values[cond['key']];
  return (cond['in'] as List).any((v) => v == current || '$v' == '$current');
}

class _StepTile extends StatelessWidget {
  const _StepTile({required this.number, required this.section, required this.values, required this.missingFields, required this.onTap});

  final int number;
  final Map<String, dynamic> section;
  final Map<String, dynamic> values;
  final List<String> missingFields;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final title = '${section['title']}';
    final items = (section['items'] as List).cast<Map<String, dynamic>>().where((i) => _visible(i, values)).toList();
    final fieldsLeft = missingFields.where((m) => m.startsWith('$title:')).length;
    final docs = items.where((i) => i['kind'] == 'document').toList();
    final docsLeft = docs.where((dd) {
      final status = (dd['uploaded'] as Map?)?['status'];
      return dd['required'] == true && status != 'pending' && status != 'approved';
    }).length;
    final rejected = docs.any((dd) => (dd['uploaded'] as Map?)?['status'] == 'rejected' || (dd['uploaded'] as Map?)?['status'] == 'expired');
    final left = fieldsLeft + docsLeft;
    final done = left == 0 && !rejected;

    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 14),
        child: Row(
          children: [
            Container(
              width: 32,
              height: 32,
              alignment: Alignment.center,
              decoration: BoxDecoration(shape: BoxShape.circle, color: done ? AppColors.ink : AppColors.field),
              child: done
                  ? const Icon(Icons.check, size: 18, color: Colors.white)
                  : Text('$number', style: const TextStyle(fontWeight: FontWeight.w600)),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 2),
                  Text(
                    rejected ? 'A document needs replacing' : (done ? 'Complete' : '$left item${left == 1 ? '' : 's'} left'),
                    style: AppText.small.copyWith(color: rejected ? AppColors.error : AppColors.inkMuted),
                  ),
                ],
              ),
            ),
            const Icon(Icons.chevron_right, color: AppColors.inkMuted),
          ],
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ one step

class _SectionScreen extends StatefulWidget {
  const _SectionScreen({required this.data, required this.index});

  final Map<String, dynamic> data;
  final int index;

  @override
  State<_SectionScreen> createState() => _SectionScreenState();
}

class _SectionScreenState extends State<_SectionScreen> {
  late Map<String, dynamic> _data = widget.data;
  late Map<String, dynamic> _values = Map.of((widget.data['values'] as Map).cast<String, dynamic>());
  final Map<String, TextEditingController> _text = {};
  ApiException? _error;
  bool _saving = false;
  bool _locating = false;

  Map<String, dynamic> get _section => (_data['sections'] as List).cast<Map<String, dynamic>>()[widget.index];
  bool get _editable => _data['profile_editable'] == true;

  @override
  void dispose() {
    for (final c in _text.values) {
      c.dispose();
    }
    super.dispose();
  }

  TextEditingController _ctl(String key) => _text.putIfAbsent(key, () => TextEditingController(text: _values[key] == null ? '' : '${_values[key]}'));

  Iterable<Map<String, dynamic>> get _fieldItems =>
      (_section['items'] as List).cast<Map<String, dynamic>>().where((i) => i['kind'] == 'field');

  Map<String, dynamic> _collect() {
    final out = <String, dynamic>{};
    for (final f in _fieldItems) {
      final key = '${f['key']}';
      switch (f['type']) {
        case 'latlng':
          out['${key}_latitude'] = _values['${key}_latitude'];
          out['${key}_longitude'] = _values['${key}_longitude'];
        case 'text' || 'int' || 'number' || 'phone':
          final t = _ctl(key).text.trim();
          out[key] = t.isEmpty ? null : (f['type'] == 'int' && key != 'pan_number' ? int.tryParse(t) ?? t : t);
        default:
          out[key] = _values[key];
      }
    }
    return out;
  }

  Future<bool> _save({bool quiet = false}) async {
    if (!_editable || _fieldItems.isEmpty) return true;
    FocusScope.of(context).unfocus();
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final data = await context.read<PartnerSession>().call('PUT', '/verification/profile', body: _collect());
      if (!mounted) return false;
      setState(() {
        _data = data;
        _values = {..._values, ...(data['values'] as Map).cast<String, dynamic>(), 'identity_document': _values['identity_document']};
      });
      if (!quiet) showMessage(context, 'Saved.');
      return true;
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
      if (mounted) showMessage(context, e.fieldErrors.isEmpty ? e.message : 'Check the highlighted fields.');
      return false;
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _useLocation(String key) async {
    setState(() => _locating = true);
    try {
      final pin = await currentLocation();
      setState(() {
        _values['${key}_latitude'] = double.parse(pin.latitude.toStringAsFixed(7));
        _values['${key}_longitude'] = double.parse(pin.longitude.toStringAsFixed(7));
      });
    } on LocationProblem catch (p) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(p.message),
          action: p.fix == LocationFix.none ? null : SnackBarAction(label: 'Fix', onPressed: () => openFix(p.fix)),
        ));
      }
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  Future<void> _openDocument(Map<String, dynamic> doc) async {
    if (_editable && !await _save(quiet: true)) return; // PAN / registration numbers are copied onto documents
    if (!mounted) return;
    final updated = await Navigator.of(context).push<Map<String, dynamic>>(MaterialPageRoute(builder: (_) => _DocumentScreen(doc: doc)));
    if (updated != null && mounted) {
      setState(() {
        _data = updated;
        _values = {..._values, ...(updated['values'] as Map).cast<String, dynamic>(), 'identity_document': _values['identity_document']};
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final items = (_section['items'] as List).cast<Map<String, dynamic>>();
    final hasFields = _fieldItems.isNotEmpty;

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        final ok = !_editable || !hasFields || await _save(quiet: true);
        if (ok && context.mounted) Navigator.of(context).pop(_data);
      },
      child: Scaffold(
        appBar: AppBar(title: Text('${_section['title']}')),
        body: ListView(
          padding: const EdgeInsets.fromLTRB(20, 4, 20, 32),
          children: [
            if (_section['description'] != null) ...[
              Text('${_section['description']}', style: AppText.small),
              const SizedBox(height: 12),
            ],
            if (hasFields && !_editable)
              const Padding(
                padding: EdgeInsets.only(bottom: 12),
                child: _Notice('These details are locked after you send them for review. Contact DarkStore to change them.'),
              ),
            for (final item in items)
              if (_visible(item, _values)) _item(item),
            if (hasFields && _editable) ...[
              const SizedBox(height: 20),
              FilledButton(
                onPressed: _saving
                    ? null
                    : () async {
                        if (await _save(quiet: true) && context.mounted) Navigator.of(context).pop(_data);
                      },
                child: _saving
                    ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Text('Save'),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _item(Map<String, dynamic> item) {
    switch (item['kind']) {
      case 'heading':
        return Padding(padding: const EdgeInsets.fromLTRB(0, 16, 0, 10), child: Text('${item['label']}', style: AppText.heading));
      case 'choice':
        return Padding(
          padding: const EdgeInsets.only(top: 8, bottom: 4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('${item['label']}', style: AppText.heading),
              RadioGroup<String>(
                groupValue: '${_values[item['key']]}',
                onChanged: (v) => setState(() => _values[item['key']] = v),
                child: Column(
                  children: [
                    for (final o in (item['options'] as List).cast<Map<String, dynamic>>())
                      RadioListTile<String>(
                        value: '${o['value']}',
                        contentPadding: EdgeInsets.zero,
                        title: Text('${o['label']}', style: const TextStyle(fontSize: 15)),
                      ),
                  ],
                ),
              ),
            ],
          ),
        );
      case 'document':
        return _DocumentTile(doc: item, onTap: () => _openDocument(item));
      default:
        return _field(item);
    }
  }

  Widget _field(Map<String, dynamic> f) {
    final key = '${f['key']}';
    final label = '${f['label']}${f['required'] == true ? '' : ' (optional)'}';
    final err = _error?.fieldError(key);
    final hint = f['hint']?.toString();
    final enabled = _editable;
    Widget w;

    switch (f['type']) {
      case 'select' || 'district':
        final options = f['type'] == 'district'
            ? [for (final d in ((_data['districts'] as Map)[_values[f['depends_on']]] as List? ?? [])) {'value': '$d', 'label': '$d'}]
            : (f['options'] as List).cast<Map<String, dynamic>>();
        final current = _values[key] == null ? null : '${_values[key]}';
        w = DropdownButtonFormField<String>(
          key: ValueKey('$key-${_values[f['depends_on']]}'),
          initialValue: options.any((o) => '${o['value']}' == current) ? current : null,
          isExpanded: true,
          decoration: InputDecoration(labelText: label, errorText: err, helperText: hint, helperMaxLines: 3),
          items: [for (final o in options) DropdownMenuItem(value: '${o['value']}', child: Text('${o['label']}', overflow: TextOverflow.ellipsis))],
          onChanged: enabled
              ? (v) => setState(() {
                  _values[key] = key == 'home_warehouse_id' ? int.tryParse(v ?? '') : v;
                  // Picking a new province clears the district that belonged to the old one.
                  for (final other in _fieldItems) {
                    if (other['depends_on'] == key) _values['${other['key']}'] = null;
                  }
                })
              : null,
        );
      case 'toggle':
        w = SwitchListTile(
          value: _values[key] == true,
          onChanged: enabled ? (v) => setState(() => _values[key] = v) : null,
          contentPadding: EdgeInsets.zero,
          title: Text('${f['label']}', style: const TextStyle(fontSize: 15)),
          subtitle: err == null ? null : Text(err, style: const TextStyle(color: AppColors.error)),
        );
      case 'date':
        final current = _values[key]?.toString();
        w = InkWell(
          onTap: !enabled
              ? null
              : () async {
                  final now = DateTime.now();
                  final picked = await showDatePicker(
                    context: context,
                    initialDate: DateTime.tryParse(current ?? '') ?? DateTime(now.year - 25),
                    firstDate: DateTime(1940),
                    lastDate: now,
                  );
                  if (picked != null) setState(() => _values[key] = _iso(picked));
                },
          child: InputDecorator(
            decoration: InputDecoration(labelText: label, errorText: err, helperText: hint, enabled: enabled),
            child: Text(current ?? 'Choose a date', style: TextStyle(color: current == null ? AppColors.inkMuted : AppColors.ink)),
          ),
        );
      case 'latlng':
        final lat = _values['${key}_latitude'];
        final lng = _values['${key}_longitude'];
        final err2 = err ?? _error?.fieldError('${key}_latitude') ?? _error?.fieldError('${key}_longitude');
        w = Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(color: AppColors.field, borderRadius: BorderRadius.circular(14)),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: AppText.heading),
              const SizedBox(height: 4),
              Text(lat == null ? 'Not set yet' : '$lat, $lng', style: AppText.body),
              if (hint != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(hint, style: AppText.small)),
              if (err2 != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(err2, style: const TextStyle(color: AppColors.error, fontSize: 13))),
              if (enabled) ...[
                const SizedBox(height: 10),
                OutlinedButton.icon(
                  onPressed: _locating ? null : () => _useLocation(key),
                  icon: const Icon(Icons.my_location, size: 18),
                  label: Text(_locating ? 'Finding you…' : 'Use my location'),
                ),
              ],
            ],
          ),
        );
      default:
        w = TextField(
          controller: _ctl(key),
          enabled: enabled,
          keyboardType: switch (f['type']) {
            'int' => TextInputType.number,
            'number' => const TextInputType.numberWithOptions(decimal: true),
            'phone' => TextInputType.phone,
            _ => TextInputType.text,
          },
          textCapitalization: f['type'] == 'text' ? TextCapitalization.words : TextCapitalization.none,
          decoration: InputDecoration(labelText: label, errorText: err, errorMaxLines: 3, helperText: hint, helperMaxLines: 3),
        );
    }
    return Padding(padding: const EdgeInsets.only(bottom: 12), child: w);
  }
}

String _iso(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

class _DocumentTile extends StatelessWidget {
  const _DocumentTile({required this.doc, required this.onTap});

  final Map<String, dynamic> doc;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final up = (doc['uploaded'] as Map?)?.cast<String, dynamic>();
    final status = up?['status']?.toString();
    final editable = doc['editable'] == true;
    final (label, color) = switch (status) {
      'approved' => ('Approved', AppColors.success),
      'pending' => ('Waiting for review', AppColors.warning),
      'rejected' => ('Rejected: ${up?['rejection_reason'] ?? 'please upload again'}', AppColors.error),
      'expired' => ('Expired: upload a new one', AppColors.error),
      _ => (doc['required'] == true ? 'Not uploaded' : 'Optional', AppColors.inkMuted),
    };

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(border: Border.all(color: AppColors.line), borderRadius: BorderRadius.circular(16)),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            children: [
              Icon(status == null ? Icons.upload_file_outlined : Icons.description_outlined, color: AppColors.ink),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${doc['label']}', style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 2),
                    Text(label, style: TextStyle(fontSize: 13, color: color)),
                  ],
                ),
              ),
              Text(editable ? (status == null ? 'Upload' : 'Replace') : 'View', style: const TextStyle(fontWeight: FontWeight.w600)),
            ],
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ one document

class _DocumentScreen extends StatefulWidget {
  const _DocumentScreen({required this.doc});

  final Map<String, dynamic> doc;

  @override
  State<_DocumentScreen> createState() => _DocumentScreenState();
}

class _DocumentScreenState extends State<_DocumentScreen> {
  String? _front;
  String? _back;
  final _number = TextEditingController();
  final Map<String, dynamic> _extra = {};
  final Map<String, TextEditingController> _extraText = {};
  String? _expires;
  bool _uploading = false;
  ApiException? _error;

  Map<String, dynamic> get d => widget.doc;
  bool get _editable => d['editable'] == true;
  Map<String, dynamic>? get _up => (d['uploaded'] as Map?)?.cast<String, dynamic>();

  @override
  void initState() {
    super.initState();
    _expires = _up?['expires_on']?.toString();
    final meta = (_up?['meta'] as Map?)?.cast<String, dynamic>() ?? {};
    for (final e in ((d['extra'] as List?) ?? []).cast<Map<String, dynamic>>()) {
      final key = '${e['key']}';
      _extra[key] = meta[key] ?? _up?[key];
    }
  }

  @override
  void dispose() {
    _number.dispose();
    for (final c in _extraText.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _pick(bool front) async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(contentPadding: const EdgeInsets.symmetric(horizontal: 24), leading: const Icon(Icons.photo_camera_outlined), title: const Text('Take a photo'), onTap: () => Navigator.pop(context, ImageSource.camera)),
            ListTile(contentPadding: const EdgeInsets.symmetric(horizontal: 24), leading: const Icon(Icons.photo_library_outlined), title: const Text('Choose from gallery'), onTap: () => Navigator.pop(context, ImageSource.gallery)),
          ],
        ),
      ),
    );
    if (source == null) return;
    // Keep photos readable but well under the 5 MB limit.
    final file = await ImagePicker().pickImage(source: source, maxWidth: 2000, maxHeight: 2000, imageQuality: 82);
    if (file != null) setState(() => front ? _front = file.path : _back = file.path);
  }

  Future<void> _upload() async {
    setState(() {
      _uploading = true;
      _error = null;
    });
    final fields = <String, String>{
      if (_number.text.trim().isNotEmpty) 'document_number': _number.text.trim(),
      'expires_on': ?_expires,
      for (final e in _extra.entries)
        if (e.value != null && '${e.value}'.isNotEmpty) e.key: '${e.value}',
      for (final e in _extraText.entries)
        if (e.value.text.trim().isNotEmpty) e.key: e.value.text.trim(),
    };
    try {
      final data = await context.read<PartnerSession>().upload('/verification/documents/${d['type']}', fields, {
        'file_front': ?_front,
        'file_back': ?_back,
      });
      if (!mounted) return;
      showMessage(context, 'Uploaded. We will review it.');
      Navigator.of(context).pop(data);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
      if (mounted && e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final needsBack = d['needs_back'] == true;
    final numberLabel = d['number_label']?.toString();
    final ready = _front != null && (!needsBack || _back != null);

    return Scaffold(
      appBar: AppBar(title: Text(_editable ? (_up == null ? 'Upload document' : 'Replace document') : 'Document')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 4, 20, 32),
        children: [
          Text('${d['label']}', style: AppText.title),
          if (d['description'] != null) ...[
            const SizedBox(height: 6),
            Text('${d['description']}', style: AppText.small),
          ],
          if (_up != null) ...[
            const SizedBox(height: 16),
            const Text('Sent so far', style: AppText.heading),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(child: _Uploaded(type: '${d['type']}', side: 'front', pdf: _up!['front_is_pdf'] == true)),
                if (_up!['has_back'] == true) ...[
                  const SizedBox(width: 10),
                  Expanded(child: _Uploaded(type: '${d['type']}', side: 'back', pdf: _up!['back_is_pdf'] == true)),
                ],
              ],
            ),
            if (_up!['number_hint'] != null) KeyValueRow('Number', '${_up!['number_hint']}'),
            if (_up!['expires_on'] != null) KeyValueRow('Valid until', '${_up!['expires_on']}'),
          ],
          if (_editable) ...[
            const SizedBox(height: 20),
            Text(_up == null ? 'Add photos' : 'New photos', style: AppText.heading),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(child: _PickBox(label: needsBack ? 'Front side' : 'Photo', path: _front, onTap: () => _pick(true), error: _error?.fieldError('file_front'))),
                if (needsBack) ...[
                  const SizedBox(width: 10),
                  Expanded(child: _PickBox(label: 'Back side', path: _back, onTap: () => _pick(false), error: _error?.fieldError('file_back'))),
                ],
              ],
            ),
            const SizedBox(height: 16),
            if (numberLabel != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: TextField(
                  controller: _number,
                  decoration: InputDecoration(labelText: numberLabel, errorText: _error?.fieldError('document_number')),
                ),
              ),
            if (d['needs_expiry'] == true)
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: InkWell(
                  onTap: () async {
                    final now = DateTime.now();
                    final picked = await showDatePicker(context: context, initialDate: now.add(const Duration(days: 365)), firstDate: now, lastDate: DateTime(now.year + 20));
                    if (picked != null) setState(() => _expires = _iso(picked));
                  },
                  child: InputDecorator(
                    decoration: InputDecoration(
                      labelText: 'Valid until (AD date)',
                      helperText: 'Convert the BS date printed on the document to AD.',
                      errorText: _error?.fieldError('expires_on'),
                    ),
                    child: Text(_expires ?? 'Choose a date', style: TextStyle(color: _expires == null ? AppColors.inkMuted : AppColors.ink)),
                  ),
                ),
              ),
            for (final e in ((d['extra'] as List?) ?? []).cast<Map<String, dynamic>>()) _extraField(e),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: !ready || _uploading ? null : _upload,
              child: _uploading
                  ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Text('Upload'),
            ),
          ] else if (_up == null)
            const Padding(padding: EdgeInsets.only(top: 20), child: Text('Nothing uploaded.', style: AppText.small)),
        ],
      ),
    );
  }

  Widget _extraField(Map<String, dynamic> e) {
    final key = '${e['key']}';
    final label = '${e['label']}${e['required'] == true ? '' : ' (optional)'}';
    final err = _error?.fieldError(key);
    Widget w;
    if (e['options'] != null) {
      final options = (e['options'] as List).cast<Map<String, dynamic>>();
      final current = _extra[key]?.toString();
      w = DropdownButtonFormField<String>(
        initialValue: options.any((o) => '${o['value']}' == current) ? current : null,
        isExpanded: true,
        decoration: InputDecoration(labelText: label, errorText: err),
        items: [for (final o in options) DropdownMenuItem(value: '${o['value']}', child: Text('${o['label']}'))],
        onChanged: (v) => setState(() => _extra[key] = v),
      );
    } else if (e['type'] == 'date') {
      final current = _extra[key]?.toString();
      w = InkWell(
        onTap: () async {
          final now = DateTime.now();
          final picked = await showDatePicker(context: context, initialDate: now, firstDate: DateTime(1960), lastDate: now);
          if (picked != null) setState(() => _extra[key] = _iso(picked));
        },
        child: InputDecorator(
          decoration: InputDecoration(labelText: label, errorText: err),
          child: Text(current ?? 'Choose a date', style: TextStyle(color: current == null ? AppColors.inkMuted : AppColors.ink)),
        ),
      );
    } else {
      _extra.remove(key);
      final c = _extraText.putIfAbsent(key, () => TextEditingController(text: (widget.doc['uploaded'] as Map?)?['meta']?[key]?.toString() ?? ''));
      w = TextField(controller: c, decoration: InputDecoration(labelText: label, errorText: err));
    }
    return Padding(padding: const EdgeInsets.only(bottom: 12), child: w);
  }
}

class _PickBox extends StatelessWidget {
  const _PickBox({required this.label, required this.path, required this.onTap, this.error});

  final String label;
  final String? path;
  final VoidCallback onTap;
  final String? error;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(14),
          child: Container(
            height: 130,
            width: double.infinity,
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(
              color: AppColors.field,
              borderRadius: BorderRadius.circular(14),
              border: error == null ? null : Border.all(color: AppColors.error),
            ),
            child: path == null
                ? Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      const Icon(Icons.add_a_photo_outlined, color: AppColors.inkMuted),
                      const SizedBox(height: 6),
                      Text(label, style: AppText.small),
                    ],
                  )
                : Image.file(File(path!), fit: BoxFit.cover, cacheWidth: 600),
          ),
        ),
        if (error != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(error!, style: const TextStyle(color: AppColors.error, fontSize: 12))),
      ],
    );
  }
}

/// Shows a document the account already sent (authenticated image request).
class _Uploaded extends StatelessWidget {
  const _Uploaded({required this.type, required this.side, required this.pdf});

  final String type;
  final String side;
  final bool pdf;

  @override
  Widget build(BuildContext context) {
    final session = context.read<PartnerSession>();
    return Container(
      height: 130,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(color: AppColors.field, borderRadius: BorderRadius.circular(14)),
      child: pdf
          ? const Center(child: Column(mainAxisSize: MainAxisSize.min, children: [Icon(Icons.picture_as_pdf_outlined), SizedBox(height: 4), Text('PDF', style: AppText.small)]))
          : Image.network(
              session.url('/verification/documents/$type/$side'),
              headers: session.authHeaders,
              fit: BoxFit.cover,
              errorBuilder: (_, _, _) => const Center(child: Icon(Icons.broken_image_outlined, color: AppColors.inkMuted)),
            ),
    );
  }
}
