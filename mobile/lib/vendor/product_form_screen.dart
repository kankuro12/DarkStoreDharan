import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../partner/partner_widgets.dart';
import '../partner/session.dart';
import '../theme.dart';
import '../widgets.dart';

/// Submit a new product, or view / edit one. Products in review or sent back for changes can be
/// edited (which sends them back to review); live and paused products are read-only here.
class ProductFormScreen extends StatefulWidget {
  const ProductFormScreen({super.key, this.productId});

  final int? productId;

  @override
  State<ProductFormScreen> createState() => _ProductFormScreenState();
}

class _Pack {
  _Pack({this.id, String name = '', String sku = '', String barcode = '', String weight = '', String price = ''})
    : name = TextEditingController(text: name),
      sku = TextEditingController(text: sku),
      barcode = TextEditingController(text: barcode),
      weight = TextEditingController(text: weight),
      price = TextEditingController(text: price);

  final int? id;
  final TextEditingController name, sku, barcode, weight, price;

  void dispose() {
    for (final c in [name, sku, barcode, weight, price]) {
      c.dispose();
    }
  }

  Map<String, dynamic> toJson() => {
    'id': ?id,
    'name': name.text.trim(),
    'sku': sku.text.trim(),
    if (barcode.text.trim().isNotEmpty) 'barcode': barcode.text.trim(),
    if (weight.text.trim().isNotEmpty) 'weight_kg': double.tryParse(weight.text.trim()),
    'supply_price': double.tryParse(price.text.trim()),
  };
}

class _ProductFormScreenState extends State<ProductFormScreen> {
  final _name = TextEditingController();
  final _description = TextEditingController();
  int? _categoryId;
  int? _brandId;
  final List<_Pack> _packs = [];

  List<Map<String, dynamic>> _categories = [];
  List<Map<String, dynamic>> _brands = [];
  bool _brandsEnabled = false;
  Map<String, dynamic>? _product;

  bool _loading = true;
  bool _saving = false;
  String? _loadError;
  ApiException? _saveError;

  bool get _isNew => widget.productId == null;
  bool get _editable => _isNew || _product?['editable'] == true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _name.dispose();
    _description.dispose();
    for (final p in _packs) {
      p.dispose();
    }
    super.dispose();
  }

  String _num(Object? v) {
    if (v == null) return '';
    final d = asDouble(v);
    return d == d.roundToDouble() ? d.round().toString() : d.toString();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    final session = context.read<PartnerSession>();
    try {
      final options = await session.call('GET', '/catalog-options');
      _categories = ((options['categories'] as List?) ?? []).cast<Map<String, dynamic>>();
      _brands = ((options['brands'] as List?) ?? []).cast<Map<String, dynamic>>();
      _brandsEnabled = options['brands_enabled'] is bool
          ? options['brands_enabled'] as bool
          : _brands.isNotEmpty;

      if (!_isNew) {
        final body = await session.call('GET', '/products/${widget.productId}');
        final p = (body['product'] as Map).cast<String, dynamic>();
        _product = p;
        _name.text = '${p['name'] ?? ''}';
        _description.text = '${p['description'] ?? ''}';
        _categoryId = p['category_id'] as int?;
        _brandId = p['brand_id'] as int?;
        for (final old in _packs) {
          old.dispose();
        }
        _packs
          ..clear()
          ..addAll([
            for (final v in ((p['variants'] as List?) ?? []).cast<Map<String, dynamic>>())
              _Pack(
                id: v['id'] as int?,
                name: '${v['name'] ?? ''}',
                sku: '${v['sku'] ?? ''}',
                barcode: '${v['barcode'] ?? ''}',
                weight: _num(v['weight_kg']),
                price: _num(v['supply_price']),
              ),
          ]);
      }
      if (_packs.isEmpty) _packs.add(_Pack());
    } on ApiException catch (e) {
      _loadError = e.message;
    }
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _save() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _saving = true;
      _saveError = null;
    });
    final payload = {
      'name': _name.text.trim(),
      'category_id': _categoryId,
      if (_brandsEnabled) 'brand_id': _brandId,
      'description': _description.text.trim(),
      'variants': [for (final p in _packs) p.toJson()],
    };
    try {
      await context.read<PartnerSession>().call(_isNew ? 'POST' : 'PUT', _isNew ? '/products' : '/products/${widget.productId}', body: payload);
      if (!mounted) return;
      showMessage(context, _isNew ? 'Submitted. We will review it shortly.' : 'Changes sent for review.');
      Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _saveError = e);
      if (mounted && e.fieldErrors.isEmpty) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  String? _err(String field) => _saveError?.fieldError(field);

  @override
  Widget build(BuildContext context) {
    final title = _isNew ? 'Submit a product' : (_editable ? 'Edit product' : 'Product');
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _loadError != null
          ? MessageView(icon: Icons.wifi_off_rounded, title: _loadError!, actionLabel: 'Try again', onAction: _load)
          : ListView(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 32),
              children: [
                if (!_isNew) ...[
                  _StatusNote(product: _product!),
                  const SizedBox(height: 20),
                ],
                TextField(
                  controller: _name,
                  enabled: _editable,
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(labelText: 'Product name', errorText: _err('name')),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<int>(
                  initialValue: _categories.any((c) => c['id'] == _categoryId) ? _categoryId : null,
                  isExpanded: true,
                  decoration: InputDecoration(labelText: 'Category', errorText: _err('category_id')),
                  items: [for (final c in _categories) DropdownMenuItem(value: c['id'] as int, child: Text('${c['name']}'))],
                  onChanged: _editable ? (v) => setState(() => _categoryId = v) : null,
                ),
                if (_brandsEnabled) ...[
                  const SizedBox(height: 12),
                  DropdownButtonFormField<int?>(
                    initialValue: _brands.any((b) => b['id'] == _brandId) ? _brandId : null,
                    isExpanded: true,
                    decoration: InputDecoration(labelText: 'Brand (optional)', errorText: _err('brand_id')),
                    items: [
                      const DropdownMenuItem<int?>(value: null, child: Text('No brand')),
                      for (final b in _brands) DropdownMenuItem<int?>(value: b['id'] as int, child: Text('${b['name']}')),
                    ],
                    onChanged: _editable ? (v) => setState(() => _brandId = v) : null,
                  ),
                ],
                const SizedBox(height: 12),
                TextField(
                  controller: _description,
                  enabled: _editable,
                  minLines: 3,
                  maxLines: 6,
                  textCapitalization: TextCapitalization.sentences,
                  decoration: InputDecoration(labelText: 'Description, ingredients, storage, origin', alignLabelWithHint: true, errorText: _err('description')),
                ),
                SectionTitle('Pack sizes', padding: const EdgeInsets.fromLTRB(0, 28, 0, 4), trailing: _err('variants') == null ? null : Text(_err('variants')!, style: const TextStyle(color: AppColors.error, fontSize: 13))),
                const Text('Your price is what DarkStore pays you per pack.', style: AppText.small),
                for (var i = 0; i < _packs.length; i++) _packCard(i),
                if (_editable) ...[
                  const SizedBox(height: 12),
                  OutlinedButton.icon(
                    onPressed: _packs.length >= 20 ? null : () => setState(() => _packs.add(_Pack())),
                    icon: const Icon(Icons.add, size: 18),
                    label: const Text('Add a pack size'),
                  ),
                  const SizedBox(height: 28),
                  FilledButton(
                    onPressed: _saving ? null : _save,
                    child: _saving
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : Text(_isNew ? 'Submit for review' : 'Save and send for review'),
                  ),
                ],
              ],
            ),
    );
  }

  Widget _packCard(int i) {
    final p = _packs[i];
    final enabled = _editable;
    return Container(
      margin: const EdgeInsets.only(top: 12),
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 14),
      decoration: BoxDecoration(border: Border.all(color: AppColors.line), borderRadius: BorderRadius.circular(16)),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(child: Text('Pack ${i + 1}', style: AppText.heading)),
              if (enabled && _packs.length > 1)
                IconButton(
                  tooltip: 'Remove pack',
                  icon: const Icon(Icons.close, size: 20, color: AppColors.inkMuted),
                  onPressed: () => setState(() => _packs.removeAt(i).dispose()),
                ),
            ],
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: p.name,
                  enabled: enabled,
                  decoration: InputDecoration(labelText: 'Pack', hintText: '500g', errorText: _err('variants.$i.name')),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: TextField(
                  controller: p.price,
                  enabled: enabled,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: 'Your price (Rs)', errorText: _err('variants.$i.supply_price')),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          TextField(
            controller: p.sku,
            enabled: enabled,
            textCapitalization: TextCapitalization.characters,
            decoration: InputDecoration(labelText: 'Your SKU', errorText: _err('variants.$i.sku')),
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: p.barcode,
                  enabled: enabled,
                  keyboardType: TextInputType.number,
                  decoration: InputDecoration(labelText: 'Barcode', errorText: _err('variants.$i.barcode')),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: TextField(
                  controller: p.weight,
                  enabled: enabled,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: 'Weight (kg)', errorText: _err('variants.$i.weight_kg')),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _StatusNote extends StatelessWidget {
  const _StatusNote({required this.product});

  final Map<String, dynamic> product;

  @override
  Widget build(BuildContext context) {
    final message = switch (product['status']) {
      'active' => 'This product is live in the store. To change it, contact DarkStore.',
      'inactive' => 'This product is paused. Contact DarkStore to bring it back.',
      'pending_review' => 'DarkStore is reviewing this product. You can still make changes.',
      _ => 'DarkStore asked for changes. Update the details and send it again.',
    };
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: AppColors.field, borderRadius: BorderRadius.circular(14)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('${product['status_label']}', style: AppText.heading),
          const SizedBox(height: 4),
          Text(message, style: AppText.body),
        ],
      ),
    );
  }
}
