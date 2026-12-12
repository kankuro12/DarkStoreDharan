import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../location.dart';
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';
import 'cart_screen.dart';
import 'order_screen.dart';

class CheckoutScreen extends StatefulWidget {
  const CheckoutScreen({super.key, required this.quote});

  final CheckoutQuote quote;

  @override
  State<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends State<CheckoutScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _street = TextEditingController();
  final _landmark = TextEditingController();
  final _deliveryNotes = TextEditingController();
  int? _zoneId;
  bool _placing = false;
  String? _error;

  PinnedLocation? _pin;
  bool _locating = false;
  bool _areasLoading = true;

  @override
  void initState() {
    super.initState();
    final last = context.read<OrdersState>().lastAddress;
    final city = context.read<StoreState>().city!;
    _name.text = last['full_name'] ?? '';
    _phone.text = last['phone'] ?? '';
    if (last['city_id'] == city.id) {
      _street.text = last['street'] ?? '';
      _landmark.text = last['landmark'] ?? '';
      final z = last['delivery_zone_id'];
      if (z is int && city.zones.any((zone) => zone.id == z)) _zoneId = z;
    }
    _refreshAreas();
  }

  /// Areas are managed in the admin panel; fetch the current list every time checkout opens.
  Future<void> _refreshAreas() async {
    final store = context.read<StoreState>();
    try {
      await store.refreshCities();
    } catch (_) {
      // Fall back to the list loaded at launch.
    }
    if (!mounted) return;
    final zones = store.city!.zones;
    setState(() {
      _areasLoading = false;
      if (_zoneId != null && !zones.any((z) => z.id == _zoneId)) _zoneId = null;
    });
  }

  @override
  void dispose() {
    for (final c in [_name, _phone, _street, _landmark, _deliveryNotes]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _useLocation() async {
    setState(() => _locating = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final pin = await currentLocation();
      if (!mounted) return;
      setState(() {
        _pin = pin;
        if (_street.text.trim().isEmpty && pin.street != null) _street.text = pin.street!;
      });
    } on LocationProblem catch (e) {
      messenger.showSnackBar(
        SnackBar(
          content: Text(e.message),
          action: e.fix == LocationFix.none
              ? null
              : SnackBarAction(label: e.fix == LocationFix.turnOnGps ? 'Turn on' : 'Settings', textColor: AppColors.amber, onPressed: () => openFix(e.fix)),
        ),
      );
    } finally {
      if (mounted) setState(() => _locating = false);
    }
  }

  Future<void> _placeOrder() async {
    setState(() => _error = null);
    if (!_form.currentState!.validate()) return;
    if (!widget.quote.canPlace || _zoneId == null) return;

    final city = context.read<StoreState>().city!;
    final cart = context.read<CartState>();
    final orders = context.read<OrdersState>();
    final api = context.read<Api>();
    final navigator = Navigator.of(context);

    final address = <String, dynamic>{
      'full_name': _name.text.trim(),
      'phone': _phone.text.trim(),
      'street': _street.text.trim(),
      'delivery_zone_id': _zoneId,
      if (_landmark.text.trim().isNotEmpty) 'landmark': _landmark.text.trim(),
      if (_deliveryNotes.text.trim().isNotEmpty) 'delivery_notes': _deliveryNotes.text.trim(),
      if (_pin != null) 'latitude': double.parse(_pin!.latitude.toStringAsFixed(6)),
      if (_pin != null) 'longitude': double.parse(_pin!.longitude.toStringAsFixed(6)),
    };

    setState(() => _placing = true);
    try {
      final placed = await api.placeOrder(
        cityId: city.id,
        lines: cart.lines,
        address: address,
        paymentMethod: widget.quote.paymentMethod,
        couponCode: cart.couponCode,
      );
      orders.add(placed.orderNumber);
      orders.saveAddress({
        'city_id': city.id,
        'full_name': _name.text.trim(),
        'phone': _phone.text.trim(),
        'delivery_zone_id': _zoneId,
        'street': _street.text.trim(),
        'landmark': _landmark.text.trim(),
      });
      cart.clear();
      navigator.popUntil((r) => r.isFirst);
      navigator.push(MaterialPageRoute(builder: (_) => OrderScreen(orderNumber: placed.orderNumber, justPlaced: true)));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _placing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final city = context.watch<StoreState>().city!;
    final quote = widget.quote;
    final zones = city.zones;

    return Scaffold(
      appBar: AppBar(),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 4, 20, 32),
          children: [
            const Text('Checkout', style: AppText.display),
            const SectionTitle('Deliver to', padding: EdgeInsets.fromLTRB(0, 28, 0, 12)),
            _LocationButton(pin: _pin, loading: _locating, onTap: _useLocation, onClear: () => setState(() => _pin = null)),
            const SizedBox(height: 12),
            _field(_name, 'Full name', textCapitalization: TextCapitalization.words, validator: _required('Enter your name')),
            _field(
              _phone,
              'Mobile number',
              keyboardType: TextInputType.phone,
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9+]')), LengthLimitingTextInputFormatter(15)],
              validator: (v) {
                final digits = (v ?? '').replaceAll(RegExp(r'\D'), '');
                if (digits.length < 10) return 'Enter a 10-digit mobile number';
                return null;
              },
              helper: 'The rider calls this number when they arrive.',
            ),
            _AreaPicker(
              loading: _areasLoading,
              cityName: city.name,
              zones: zones,
              value: _zoneId,
              onChanged: (v) => setState(() => _zoneId = v),
              showFees: !quote.isWeightBased,
            ),
            _field(_street, 'House, street or tole', textCapitalization: TextCapitalization.sentences, validator: _required('Enter your house or street')),
            _field(_landmark, 'Landmark (optional)', textCapitalization: TextCapitalization.sentences),
            _field(_deliveryNotes, 'Note for the rider (optional)', maxLines: 2, textCapitalization: TextCapitalization.sentences),
            const SectionTitle('Payment', padding: EdgeInsets.fromLTRB(0, 20, 0, 8)),
            if (quote.postpayment)
              RadioGroup<String>(
                groupValue: 'manual_transfer',
                onChanged: (_) {},
                child: const RadioListTile<String>(
                  value: 'manual_transfer',
                  contentPadding: EdgeInsets.zero,
                  title: Text('Pay after ordering'),
                  subtitle: Text('Place your order, then pay by QR or bank transfer. Write your order number in the payment remarks.', style: AppText.small),
                ),
              )
            else ...[
              RadioGroup<String>(
                groupValue: quote.codAvailable ? 'cod' : null,
                onChanged: (_) {},
                child: RadioListTile<String>(
                  value: 'cod',
                  enabled: quote.codAvailable,
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Cash on delivery'),
                  subtitle: Text(
                    quote.codAvailable ? 'Pay cash or scan the rider\'s QR at the door.' : 'Unavailable: ${quote.codDisabledReasons.join(' ')}',
                    style: AppText.small,
                  ),
                ),
              ),
              const Padding(
                padding: EdgeInsets.only(left: 4),
                child: Text('eSewa, Khalti and Fonepay are on the website for now.', style: AppText.small),
              ),
            ],
            const SectionTitle('Summary', padding: EdgeInsets.fromLTRB(0, 28, 0, 8)),
            for (final i in quote.items)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(width: 28, child: Text('${i.quantity}×', style: AppText.small)),
                    Expanded(child: Text(i.name, style: const TextStyle(fontSize: 14))),
                    const SizedBox(width: 12),
                    Text(rs(i.total), style: const TextStyle(fontSize: 14)),
                  ],
                ),
              ),
            const SizedBox(height: 12),
            BillSummary(
              subtotal: quote.subtotal,
              discount: quote.discount,
              deliveryFee: quote.deliveryFee,
              total: quote.total,
              weightKg: quote.isWeightBased ? quote.cartWeightKg : null,
            ),
            if (!quote.isWeightBased && zones.any((z) => z.deliveryFee > 0))
              const Padding(
                padding: EdgeInsets.only(top: 6),
                child: Text('The delivery fee for your area is confirmed when you place the order.', style: AppText.small),
              ),
            if (_error != null) ...[
              const SizedBox(height: 20),
              Text(
                _error!,
                style: const TextStyle(color: AppColors.error, fontWeight: FontWeight.w500),
              ),
            ],
          ],
        ),
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 12),
          child: FilledButton(
            onPressed: _placing || !quote.canPlace || _areasLoading || zones.isEmpty ? null : _placeOrder,
            child: _placing
                ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.2, color: Colors.white))
                : Text('Place order, ${rs(quote.total)}'),
          ),
        ),
      ),
    );
  }

  FormFieldValidator<String> _required(String message) =>
      (v) => (v ?? '').trim().isEmpty ? message : null;

  Widget _field(
    TextEditingController c,
    String label, {
    TextInputType? keyboardType,
    List<TextInputFormatter>? inputFormatters,
    FormFieldValidator<String>? validator,
    TextCapitalization textCapitalization = TextCapitalization.none,
    int maxLines = 1,
    String? helper,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: c,
        keyboardType: keyboardType,
        inputFormatters: inputFormatters,
        validator: validator,
        maxLines: maxLines,
        textCapitalization: textCapitalization,
        textInputAction: maxLines > 1 ? TextInputAction.newline : TextInputAction.next,
        decoration: InputDecoration(labelText: label, helperText: helper),
      ),
    );
  }
}

/// "Use my current location": pins GPS coordinates to the order so the rider can navigate to the door.
class _LocationButton extends StatelessWidget {
  const _LocationButton({required this.pin, required this.loading, required this.onTap, required this.onClear});

  final PinnedLocation? pin;
  final bool loading;
  final VoidCallback onTap;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    final pinned = pin != null;
    return Material(
      color: pinned ? const Color(0xFFEFF6F1) : AppColors.paper,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: BorderSide(color: pinned ? const Color(0xFFCFE5D7) : AppColors.line),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: loading ? null : onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 8, 14),
          child: Row(
            children: [
              SizedBox(
                width: 22,
                height: 22,
                child: loading
                    ? const CircularProgressIndicator(strokeWidth: 2)
                    : Icon(pinned ? Icons.location_on : Icons.my_location, size: 22, color: pinned ? AppColors.success : AppColors.ink),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      loading ? 'Finding you…' : (pinned ? 'Location pinned' : 'Use my current location'),
                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
                    ),
                    const SizedBox(height: 2),
                    Text(pinned ? 'The rider gets a map pin to your door.' : 'Helps the rider find your door.', style: AppText.small),
                  ],
                ),
              ),
              if (pinned)
                IconButton(tooltip: 'Remove pin', onPressed: onClear, icon: const Icon(Icons.close, size: 20))
              else
                const Icon(Icons.chevron_right, color: AppColors.inkMuted),
            ],
          ),
        ),
      ),
    );
  }
}

/// Area, chowk or ward: chosen only from the list the admin manages (Admin, Delivery zones). No free text.
class _AreaPicker extends StatelessWidget {
  const _AreaPicker({required this.loading, required this.cityName, required this.zones, required this.value, required this.onChanged, this.showFees = true});

  final bool loading;
  final String cityName;
  final List<DeliveryZone> zones;

  /// False when delivery is charged by weight: area fees don't apply then.
  final bool showFees;
  final int? value;
  final ValueChanged<int?> onChanged;

  @override
  Widget build(BuildContext context) {
    if (loading && zones.isEmpty) {
      return const Padding(
        padding: EdgeInsets.only(bottom: 12),
        child: InputDecorator(
          decoration: InputDecoration(labelText: 'Area, chowk or ward'),
          child: Text('Loading areas…', style: AppText.small),
        ),
      );
    }
    if (zones.isEmpty) {
      return Container(
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(color: AppColors.field, borderRadius: BorderRadius.circular(14)),
        child: Text(
          "We haven't listed delivery areas for $cityName yet, so orders can't be placed in the app right now. Please check back soon.",
          style: const TextStyle(fontSize: 14, height: 1.4),
        ),
      );
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<int>(
        initialValue: value,
        isExpanded: true,
        decoration: const InputDecoration(labelText: 'Area, chowk or ward'),
        items: [
          for (final z in zones)
            DropdownMenuItem(
              value: z.id,
              child: Text(showFees && z.deliveryFee > 0 ? '${z.name} (delivery ${rs(z.deliveryFee)})' : z.name, overflow: TextOverflow.ellipsis),
            ),
        ],
        onChanged: onChanged,
        validator: (v) => v == null ? 'Choose your area, chowk or ward' : null,
      ),
    );
  }
}
