import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../config.dart';
import '../partner/partner_widgets.dart';
import '../partner/session.dart';
import '../partner/verification_screen.dart';
import '../theme.dart';
import '../widgets.dart';

class RiderApp extends StatelessWidget {
  const RiderApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(title: AppConfig.appName, debugShowCheckedModeBanner: false, theme: buildTheme(), home: const _Gate());
  }
}

class _Gate extends StatelessWidget {
  const _Gate();

  @override
  Widget build(BuildContext context) {
    final session = context.watch<PartnerSession>();
    if (session.loading) return const PartnerSplash();
    if (session.startupError != null) {
      return Scaffold(
        body: MessageView(
          icon: Icons.wifi_off_rounded,
          title: "Can't reach DarkStore",
          message: session.startupError,
          actionLabel: 'Try again',
          onAction: session.init,
        ),
      );
    }
    if (!session.signedIn) {
      return const PartnerLoginScreen(tagline: 'Pick up nearby orders, deliver, and get paid per drop.');
    }
    // A suspended rider can still finish bags already in hand.
    if (!session.approved && session.profile?['has_in_flight_deliveries'] != true) {
      return const VerificationScreen(embedded: true);
    }
    return const _Shell();
  }
}

class _Shell extends StatefulWidget {
  const _Shell();

  @override
  State<_Shell> createState() => _ShellState();
}

class _ShellState extends State<_Shell> {
  int _tab = 0;
  final _offers = GlobalKey();
  final _deliveries = GlobalKey();
  final _earnings = GlobalKey();

  void _select(int i, List<GlobalKey?> keys) {
    setState(() => _tab = i);
    if (keys.isEmpty) return;
    // Fresh numbers every time a tab is opened (e.g. Earnings right after a delivery).
    final state = keys[i]?.currentState;
    if (state is Reloadable) (state as Reloadable).reload();
  }

  @override
  Widget build(BuildContext context) {
    final approved = context.watch<PartnerSession>().approved;
    final tabs = [
      if (approved) (OffersScreen(key: _offers), Icons.bolt_outlined, Icons.bolt, 'Offers', _offers),
      (
        DeliveriesScreen(key: _deliveries, onFindOffers: approved ? () => _select(0, [_offers]) : null),
        Icons.two_wheeler_outlined,
        Icons.two_wheeler,
        'Deliveries',
        _deliveries,
      ),
      if (approved) (EarningsScreen(key: _earnings), Icons.account_balance_wallet_outlined, Icons.account_balance_wallet, 'Earnings', _earnings),
      (const PartnerAccountScreen(), Icons.person_outline, Icons.person, 'Account', null),
    ];
    final keys = [for (final t in tabs) t.$5];
    final index = _tab.clamp(0, tabs.length - 1);

    return Scaffold(
      body: IndexedStack(index: index, children: [for (final t in tabs) t.$1]),
      bottomNavigationBar: DecoratedBox(
        decoration: const BoxDecoration(border: Border(top: BorderSide(color: AppColors.line))),
        child: NavigationBar(
          selectedIndex: index,
          onDestinationSelected: (i) => _select(i, keys),
          destinations: [
            for (final t in tabs) NavigationDestination(icon: Icon(t.$2), selectedIcon: Icon(t.$3), label: t.$4),
          ],
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------- Offers

class OffersScreen extends StatefulWidget {
  const OffersScreen({super.key});

  @override
  State<OffersScreen> createState() => _OffersScreenState();
}

class _OffersScreenState extends State<OffersScreen> implements Reloadable {
  @override
  Future<void> reload() => _load(quiet: true);

  Map<String, dynamic>? _data;
  String? _error;
  bool _toggling = false;
  final Set<int> _busy = {};
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    // Pay rises the longer an order waits, and other riders take offers: keep the board fresh.
    _timer = Timer.periodic(const Duration(seconds: 15), (_) => _load(quiet: true));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load({bool quiet = false}) async {
    try {
      final data = await context.read<PartnerSession>().call('GET', '/offers');
      if (mounted) setState(() => (_data = data, _error = null));
    } on ApiException catch (e) {
      if (mounted && !quiet) setState(() => _error = e.message);
    }
  }

  Future<void> _setOnline(bool online) async {
    setState(() => _toggling = true);
    final session = context.read<PartnerSession>();
    try {
      final body = await session.call('POST', '/availability', body: {'online': online});
      session.updateProfile((body['rider'] as Map).cast<String, dynamic>());
      await _load();
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _toggling = false);
    }
  }

  Future<void> _accept(Map<String, dynamic> offer) async {
    final id = offer['id'] as int;
    setState(() => _busy.add(id));
    try {
      await context.read<PartnerSession>().call('POST', '/offers/$id/accept');
      if (mounted) showMessage(context, 'Accepted. Head to ${offer['pickup'] ?? 'the dark store'} to pick it up.');
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    } finally {
      _busy.remove(id);
      await _load();
    }
  }

  Future<void> _decline(Map<String, dynamic> offer) async {
    final id = offer['id'] as int;
    setState(() => _busy.add(id));
    try {
      await context.read<PartnerSession>().call('POST', '/offers/$id/decline');
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    } finally {
      _busy.remove(id);
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final online = _data?['online'] == true || context.watch<PartnerSession>().profile?['online'] == true;
    final offers = ((_data?['offers'] as List?) ?? []).cast<Map<String, dynamic>>();
    final open = _data?['open_deliveries'] as int? ?? 0;
    final max = _data?['max_open_deliveries'] as int? ?? 2;

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
            children: [
              const Text('Offers', style: AppText.display),
              const SizedBox(height: 20),
              _OnlineSwitch(online: online, busy: _toggling, onChanged: _setOnline),
              const SizedBox(height: 8),
              if (online && _data != null)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Text('You are carrying $open of $max deliveries.', style: AppText.small),
                ),
              if (_error != null && _data == null)
                Padding(padding: const EdgeInsets.only(top: 40), child: MessageView(icon: Icons.wifi_off_rounded, title: _error!, actionLabel: 'Try again', onAction: _load))
              else if (_data == null)
                const Padding(padding: EdgeInsets.only(top: 60), child: Center(child: CircularProgressIndicator()))
              else if (!online)
                const Padding(
                  padding: EdgeInsets.only(top: 40),
                  child: MessageView(icon: Icons.nightlight_outlined, title: "You're offline", message: 'Go online to see orders waiting for a rider near you.'),
                )
              else if (offers.isEmpty)
                const Padding(
                  padding: EdgeInsets.only(top: 40),
                  child: MessageView(icon: Icons.hourglass_empty_rounded, title: 'No orders waiting', message: 'New orders appear here as soon as the dark store starts packing them. This list refreshes by itself.'),
                )
              else
                for (final offer in offers) _OfferCard(offer: offer, busy: _busy.contains(offer['id']), onAccept: () => _accept(offer), onDecline: () => _decline(offer)),
            ],
          ),
        ),
      ),
    );
  }
}

class _OnlineSwitch extends StatelessWidget {
  const _OnlineSwitch({required this.online, required this.busy, required this.onChanged});

  final bool online;
  final bool busy;
  final ValueChanged<bool> onChanged;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: online ? AppColors.ink : AppColors.field,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: busy ? null : () => onChanged(!online),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(18, 16, 12, 16),
          child: Row(
            children: [
              Container(
                width: 10,
                height: 10,
                decoration: BoxDecoration(shape: BoxShape.circle, color: online ? AppColors.amber : AppColors.inkMuted),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(online ? "You're online" : "You're offline",
                        style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: online ? Colors.white : AppColors.ink)),
                    const SizedBox(height: 2),
                    Text(online ? 'Receiving delivery offers' : 'Tap to start taking orders',
                        style: TextStyle(fontSize: 13, color: online ? Colors.white70 : AppColors.inkMuted)),
                  ],
                ),
              ),
              busy
                  ? Padding(
                      padding: const EdgeInsets.all(12),
                      child: SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: online ? Colors.white : AppColors.ink)),
                    )
                  : Switch(
                      value: online,
                      onChanged: onChanged,
                      activeThumbColor: AppColors.ink,
                      activeTrackColor: AppColors.amber,
                    ),
            ],
          ),
        ),
      ),
    );
  }
}

class _OfferCard extends StatelessWidget {
  const _OfferCard({required this.offer, required this.busy, required this.onAccept, required this.onDecline});

  final Map<String, dynamic> offer;
  final bool busy;
  final VoidCallback onAccept;
  final VoidCallback onDecline;

  @override
  Widget build(BuildContext context) {
    final cash = asDouble(offer['collect_cash']);
    final km = offer['distance_km'];
    final items = offer['item_count'] ?? 0;

    return Container(
      margin: const EdgeInsets.only(top: 12),
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(border: Border.all(color: AppColors.line), borderRadius: BorderRadius.circular(20)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text(rs(asDouble(offer['pay'])), style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w700, letterSpacing: -0.6)),
              const SizedBox(width: 8),
              const Padding(padding: EdgeInsets.only(bottom: 5), child: Text('for this drop', style: AppText.small)),
              const Spacer(),
              if (km != null) Padding(padding: const EdgeInsets.only(bottom: 5), child: Text('$km km', style: AppText.heading)),
            ],
          ),
          const SizedBox(height: 14),
          _line(Icons.storefront_outlined, 'Pick up', offer['pickup']?.toString() ?? 'Dark store'),
          _line(Icons.place_outlined, 'Drop', offer['area']?.toString() ?? 'Customer area'),
          _line(Icons.shopping_bag_outlined, 'Bag', '$items item${items == 1 ? '' : 's'}'),
          _line(Icons.payments_outlined, 'Payment', cash > 0 ? 'Collect ${rs(cash)} cash' : 'Already paid online'),
          const SizedBox(height: 16),
          Row(
            children: [
              TextButton(onPressed: busy ? null : onDecline, child: const Text('Skip')),
              const SizedBox(width: 8),
              Expanded(
                child: FilledButton(
                  onPressed: busy ? null : onAccept,
                  child: busy
                      ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Text('Accept'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _line(IconData icon, String label, String value) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 4),
    child: Row(
      children: [
        Icon(icon, size: 18, color: AppColors.inkMuted),
        const SizedBox(width: 10),
        SizedBox(width: 68, child: Text(label, style: AppText.small)),
        Expanded(child: Text(value, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w500))),
      ],
    ),
  );
}

// ---------------------------------------------------------------- Deliveries

class DeliveriesScreen extends StatefulWidget {
  const DeliveriesScreen({super.key, this.onFindOffers});

  final VoidCallback? onFindOffers;

  @override
  State<DeliveriesScreen> createState() => _DeliveriesScreenState();
}

class _DeliveriesScreenState extends State<DeliveriesScreen> implements Reloadable {
  @override
  Future<void> reload() => _load(quiet: true);

  Map<String, dynamic>? _data;
  String? _error;
  final Set<int> _busy = {};
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(seconds: 20), (_) => _load(quiet: true));
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load({bool quiet = false}) async {
    try {
      final data = await context.read<PartnerSession>().call('GET', '/deliveries');
      if (mounted) setState(() => (_data = data, _error = null));
    } on ApiException catch (e) {
      if (mounted && !quiet) setState(() => _error = e.message);
    }
  }

  static const _stepCopy = {
    'picked_up': ('Picked up the bag', null),
    'out_for_delivery': ('Start delivery', null),
    'delivered': ('Delivered', 'Confirm the customer received this order?'),
    'failed': ('Could not deliver', 'Mark this attempt as failed? You can retry it afterwards.'),
  };

  Future<void> _step(Map<String, dynamic> order, String step) async {
    final copy = _stepCopy[step]!;
    final cash = asDouble(order['collect_cash']);
    if (copy.$2 != null) {
      final message = step == 'delivered' && cash > 0 ? '${copy.$2}\n\nCollect ${rs(cash)} in cash first.' : copy.$2;
      if (!await confirm(context, copy.$1, message: message, action: copy.$1) || !mounted) return;
    }
    final id = order['id'] as int;
    setState(() => _busy.add(id));
    try {
      await context.read<PartnerSession>().call('POST', '/deliveries/$id/${step.replaceAll('_', '-')}');
      if (mounted && step == 'delivered') showMessage(context, 'Order ${order['order_number']} delivered.');
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    } finally {
      _busy.remove(id);
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final stats = (_data?['stats'] as Map?)?.cast<String, dynamic>() ?? {};
    final orders = ((_data?['orders'] as List?) ?? []).cast<Map<String, dynamic>>();

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
            children: [
              const Text('Deliveries', style: AppText.display),
              const SizedBox(height: 20),
              if (_data != null)
                Row(
                  children: [
                    StatTile(rs(asDouble(stats['earnedToday'])), 'Earned today', highlight: true),
                    const SizedBox(width: 8),
                    StatTile('${stats['deliveredToday'] ?? 0}', 'Delivered today'),
                    const SizedBox(width: 8),
                    StatTile(rs(asDouble(stats['cashToCollect'])), 'Cash to collect'),
                  ],
                ),
              if (_error != null && _data == null)
                Padding(padding: const EdgeInsets.only(top: 40), child: MessageView(icon: Icons.wifi_off_rounded, title: _error!, actionLabel: 'Try again', onAction: _load))
              else if (_data == null)
                const Padding(padding: EdgeInsets.only(top: 60), child: Center(child: CircularProgressIndicator()))
              else if (orders.isEmpty)
                Padding(
                  padding: const EdgeInsets.only(top: 40),
                  child: MessageView(
                    icon: Icons.two_wheeler_outlined,
                    title: 'No deliveries right now',
                    message: 'Orders you accept show up here with the customer’s address and phone.',
                    actionLabel: widget.onFindOffers == null ? null : 'Find offers',
                    onAction: widget.onFindOffers,
                  ),
                )
              else
                for (final order in orders)
                  _DeliveryCard(
                    order: order,
                    busy: _busy.contains(order['id']),
                    onStep: (step) => _step(order, step),
                    stepLabel: (step) => _stepCopy[step]?.$1 ?? humanize(step),
                  ),
            ],
          ),
        ),
      ),
    );
  }
}

class _DeliveryCard extends StatelessWidget {
  const _DeliveryCard({required this.order, required this.busy, required this.onStep, required this.stepLabel});

  final Map<String, dynamic> order;
  final bool busy;
  final ValueChanged<String> onStep;
  final String Function(String) stepLabel;

  @override
  Widget build(BuildContext context) {
    final customer = (order['customer'] as Map?)?.cast<String, dynamic>() ?? {};
    final pickup = (order['pickup'] as Map?)?.cast<String, dynamic>();
    final items = ((order['items'] as List?) ?? []).cast<Map<String, dynamic>>();
    final steps = ((order['next_steps'] as List?) ?? []).map((e) => '$e').toList();
    final cash = asDouble(order['collect_cash']);
    final status = order['delivery_status']?.toString() ?? '';
    final beforePickup = status == 'assigned' || status == 'pending';
    final phone = customer['phone']?.toString();
    final mapUrl = customer['map_url']?.toString();
    final note = order['note']?.toString();

    return Container(
      margin: const EdgeInsets.only(top: 16),
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(border: Border.all(color: AppColors.line), borderRadius: BorderRadius.circular(20)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text('${order['order_number']}', style: AppText.heading)),
              if (order['rider_pay'] != null) Text(rs(asDouble(order['rider_pay'])), style: AppText.heading),
            ],
          ),
          const SizedBox(height: 4),
          Text('${order['delivery_status_label']}', style: AppText.small.copyWith(color: status == 'failed' ? AppColors.error : AppColors.inkMuted)),
          const SizedBox(height: 14),
          if (beforePickup && pickup != null) ...[
            const Text('Pick up from', style: AppText.small),
            const SizedBox(height: 2),
            Text('${pickup['name']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            if ((pickup['address'] ?? '').toString().isNotEmpty) Text('${pickup['address']}', style: AppText.body),
            const SizedBox(height: 14),
          ],
          const Text('Deliver to', style: AppText.small),
          const SizedBox(height: 2),
          Text(customer['name']?.toString() ?? 'Customer', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
          Text(customer['address']?.toString() ?? customer['area']?.toString() ?? '', style: AppText.body),
          if (note != null && note.isNotEmpty) ...[
            const SizedBox(height: 8),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(color: AppColors.field, borderRadius: BorderRadius.circular(12)),
              child: Text('Note: $note', style: AppText.body),
            ),
          ],
          const SizedBox(height: 12),
          Row(
            children: [
              if (phone != null && phone.isNotEmpty)
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => launchUrl(Uri(scheme: 'tel', path: phone)),
                    icon: const Icon(Icons.call_outlined, size: 18),
                    label: const Text('Call'),
                  ),
                ),
              if (phone != null && phone.isNotEmpty && mapUrl != null) const SizedBox(width: 8),
              if (mapUrl != null)
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => launchUrl(Uri.parse(mapUrl), mode: LaunchMode.externalApplication),
                    icon: const Icon(Icons.map_outlined, size: 18),
                    label: const Text('Map'),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 14),
          const Divider(),
          const SizedBox(height: 10),
          for (final item in items)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Row(
                children: [
                  SizedBox(width: 32, child: Text('${item['quantity']}×', style: AppText.small)),
                  Expanded(child: Text('${item['name']}', style: const TextStyle(fontSize: 14))),
                ],
              ),
            ),
          const SizedBox(height: 10),
          KeyValueRow(cash > 0 ? 'Collect in cash' : 'Payment', cash > 0 ? rs(cash) : '${order['payment_label']} (paid)', emphasis: cash > 0),
          if (steps.isNotEmpty) ...[
            const SizedBox(height: 14),
            Row(
              children: [
                for (final step in steps.skip(1)) ...[
                  TextButton(onPressed: busy ? null : () => onStep(step), child: Text(stepLabel(step))),
                  const SizedBox(width: 8),
                ],
                Expanded(
                  child: FilledButton(
                    onPressed: busy ? null : () => onStep(steps.first),
                    child: busy
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                        : Text(status == 'failed' ? 'Retry delivery' : stepLabel(steps.first)),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

// ---------------------------------------------------------------- Earnings

class EarningsScreen extends StatefulWidget {
  const EarningsScreen({super.key});

  @override
  State<EarningsScreen> createState() => _EarningsScreenState();
}

class _EarningsScreenState extends State<EarningsScreen> implements Reloadable {
  @override
  Future<void> reload() => _load();

  Map<String, dynamic>? _data;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final data = await context.read<PartnerSession>().call('GET', '/history');
      if (mounted) setState(() => (_data = data, _error = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final orders = ((_data?['orders'] as List?) ?? []).cast<Map<String, dynamic>>();
    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
            children: [
              const Text('Earnings', style: AppText.display),
              const SizedBox(height: 20),
              if (_error != null && _data == null)
                MessageView(icon: Icons.wifi_off_rounded, title: _error!, actionLabel: 'Try again', onAction: _load)
              else if (_data == null)
                const Padding(padding: EdgeInsets.only(top: 60), child: Center(child: CircularProgressIndicator()))
              else ...[
                Row(
                  children: [
                    StatTile(rs(asDouble(_data!['earned_this_week'])), 'Earned this week', highlight: true),
                    const SizedBox(width: 8),
                    StatTile('${_data!['delivered_this_week'] ?? 0}', 'Drops this week'),
                  ],
                ),
                const SectionTitle('Recent drops', padding: EdgeInsets.fromLTRB(0, 28, 0, 8)),
                if (orders.isEmpty)
                  const Text('Your completed deliveries will be listed here.', style: AppText.small)
                else
                  for (final o in orders) ...[
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('${o['area'] ?? o['order_number']}', style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w500)),
                                const SizedBox(height: 2),
                                Text('${o['order_number']}  ·  ${shortTime(o['delivered_at']?.toString())}', style: AppText.small),
                              ],
                            ),
                          ),
                          Text(rs(asDouble(o['rider_pay'])), style: AppText.price),
                        ],
                      ),
                    ),
                    const Divider(),
                  ],
              ],
            ],
          ),
        ),
      ),
    );
  }
}
