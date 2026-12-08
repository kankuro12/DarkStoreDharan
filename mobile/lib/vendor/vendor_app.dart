import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../config.dart';
import '../partner/partner_widgets.dart';
import '../partner/session.dart';
import '../partner/verification_screen.dart';
import '../theme.dart';
import '../widgets.dart';
import 'product_form_screen.dart';

class VendorApp extends StatelessWidget {
  const VendorApp({super.key});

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
      return const PartnerLoginScreen(tagline: 'Supply DarkStore: list your products, watch your stock, track what you are owed.');
    }
    if (!session.approved) return const VerificationScreen(embedded: true);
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
  final _productsKey = GlobalKey<_ProductsScreenState>();
  final _homeKey = GlobalKey<_HomeScreenState>();
  final _salesKey = GlobalKey<_SalesScreenState>();

  void _select(int i) {
    setState(() => _tab = i);
    switch (i) {
      case 0:
        _homeKey.currentState?._load();
      case 1:
        _productsKey.currentState?._load();
      case 2:
        _salesKey.currentState?._load();
    }
  }

  void _productsChanged() {
    _productsKey.currentState?._load();
    _homeKey.currentState?._load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: IndexedStack(
        index: _tab,
        children: [
          _HomeScreen(key: _homeKey, onOpenProducts: () => _select(1)),
          _ProductsScreen(key: _productsKey, onChanged: _productsChanged),
          _SalesScreen(key: _salesKey),
          PartnerAccountScreen(extraRows: [('Business', context.watch<PartnerSession>().profile?['legal_name']?.toString() ?? '—')]),
        ],
      ),
      bottomNavigationBar: DecoratedBox(
        decoration: const BoxDecoration(border: Border(top: BorderSide(color: AppColors.line))),
        child: NavigationBar(
          selectedIndex: _tab,
          onDestinationSelected: _select,
          destinations: const [
            NavigationDestination(icon: Icon(Icons.space_dashboard_outlined), selectedIcon: Icon(Icons.space_dashboard), label: 'Home'),
            NavigationDestination(icon: Icon(Icons.inventory_2_outlined), selectedIcon: Icon(Icons.inventory_2), label: 'Products'),
            NavigationDestination(icon: Icon(Icons.payments_outlined), selectedIcon: Icon(Icons.payments), label: 'Sales'),
            NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Account'),
          ],
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------- Home

class _HomeScreen extends StatefulWidget {
  const _HomeScreen({super.key, required this.onOpenProducts});

  final VoidCallback onOpenProducts;

  @override
  State<_HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<_HomeScreen> {
  Map<String, dynamic>? _data;
  String? _error;
  bool _lowOnly = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final data = await context.read<PartnerSession>().call('GET', '/dashboard');
      if (mounted) setState(() => (_data = data, _error = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<PartnerSession>();
    final month = (_data?['month'] as Map?)?.cast<String, dynamic>() ?? {};
    final counts = (_data?['products'] is Map) ? (_data!['products'] as Map).cast<String, dynamic>() : <String, dynamic>{};
    final stock = ((_data?['stock'] as List?) ?? []).cast<Map<String, dynamic>>();
    final shown = _lowOnly ? stock.where((s) => s['low'] == true).toList() : stock;
    final low = _data?['low_stock'] as int? ?? 0;

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
            children: [
              Row(
                children: [
                  const PartnerMark(size: 36),
                  const SizedBox(width: 12),
                  Expanded(child: Text(session.name, style: AppText.heading, overflow: TextOverflow.ellipsis)),
                ],
              ),
              const SizedBox(height: 24),
              if (_error != null && _data == null)
                MessageView(icon: Icons.wifi_off_rounded, title: _error!, actionLabel: 'Try again', onAction: _load)
              else if (_data == null)
                const Padding(padding: EdgeInsets.only(top: 60), child: Center(child: CircularProgressIndicator()))
              else ...[
                const Text('This month', style: AppText.small),
                const SizedBox(height: 4),
                Text(rs(asDouble(month['balance'])), style: AppText.display),
                const SizedBox(height: 4),
                Text('still to be paid to you, from ${rs(asDouble(month['payable']))} of goods delivered', style: AppText.small),
                const SizedBox(height: 20),
                Row(
                  children: [
                    StatTile('${counts['active'] ?? 0}', 'Live'),
                    const SizedBox(width: 8),
                    StatTile('${counts['pending_review'] ?? 0}', 'In review'),
                    const SizedBox(width: 8),
                    StatTile('${counts['draft'] ?? 0}', 'Need changes', highlight: (counts['draft'] ?? 0) != 0),
                  ],
                ),
                const SizedBox(height: 12),
                OutlinedButton(onPressed: widget.onOpenProducts, child: const Text('Manage products')),
                SectionTitle(
                  'Stock DarkStore holds for you',
                  padding: const EdgeInsets.fromLTRB(0, 28, 0, 8),
                  trailing: low == 0
                      ? null
                      : FilterChip(
                          label: Text('$low low'),
                          selected: _lowOnly,
                          onSelected: (v) => setState(() => _lowOnly = v),
                        ),
                ),
                if (shown.isEmpty)
                  Text(stock.isEmpty ? 'Once DarkStore receives your goods, stock levels show here.' : 'Nothing is running low.', style: AppText.small)
                else
                  for (final s in shown) ...[
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('${s['product']}', style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w500)),
                                const SizedBox(height: 2),
                                Text('${s['pack']}  ·  ${s['sku']}  ·  ${s['listing']}', style: AppText.small),
                              ],
                            ),
                          ),
                          Text(
                            '${s['available']}',
                            style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700, color: s['low'] == true ? AppColors.error : AppColors.ink),
                          ),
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

// ---------------------------------------------------------------- Products

class _ProductsScreen extends StatefulWidget {
  const _ProductsScreen({super.key, required this.onChanged});

  final VoidCallback onChanged;

  @override
  State<_ProductsScreen> createState() => _ProductsScreenState();
}

class _ProductsScreenState extends State<_ProductsScreen> {
  List<Map<String, dynamic>>? _products;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final body = await context.read<PartnerSession>().call('GET', '/products');
      if (mounted) setState(() => (_products = ((body['products'] as List?) ?? []).cast<Map<String, dynamic>>(), _error = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _open([int? id]) async {
    final saved = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => ProductFormScreen(productId: id)));
    if (saved == true) widget.onChanged();
  }

  @override
  Widget build(BuildContext context) {
    final products = _products ?? [];
    return Scaffold(
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _open(),
        backgroundColor: AppColors.ink,
        foregroundColor: Colors.white,
        elevation: 0,
        icon: const Icon(Icons.add),
        label: const Text('Submit a product'),
      ),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 96),
            children: [
              const Text('Products', style: AppText.display),
              const SizedBox(height: 8),
              const Text('You set your price to DarkStore. We set the shelf price, photos and stock, then put it live.', style: AppText.small),
              const SizedBox(height: 12),
              if (_error != null && _products == null)
                MessageView(icon: Icons.wifi_off_rounded, title: _error!, actionLabel: 'Try again', onAction: _load)
              else if (_products == null)
                const Padding(padding: EdgeInsets.only(top: 60), child: Center(child: CircularProgressIndicator()))
              else if (products.isEmpty)
                const Padding(
                  padding: EdgeInsets.only(top: 40),
                  child: MessageView(icon: Icons.inventory_2_outlined, title: 'No products yet', message: 'Submit your first product. We review it, usually within a day.'),
                )
              else
                for (final p in products) ...[
                  InkWell(
                    onTap: () => _open(p['id'] as int),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('${p['name']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w500)),
                                const SizedBox(height: 3),
                                Text(
                                  '${p['category'] ?? 'No category'}  ·  ${p['packs']} pack${p['packs'] == 1 ? '' : 's'}  ·  ${shortTime(p['updated_at']?.toString())}',
                                  style: AppText.small,
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 12),
                          StatusPill(status: '${p['status']}', label: '${p['status_label']}'),
                        ],
                      ),
                    ),
                  ),
                  const Divider(),
                ],
            ],
          ),
        ),
      ),
    );
  }
}

class StatusPill extends StatelessWidget {
  const StatusPill({super.key, required this.status, required this.label});

  final String status;
  final String label;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = switch (status) {
      'active' => (const Color(0xFFE7F3EC), AppColors.success),
      'pending_review' => (const Color(0xFFFFF4D6), AppColors.warning),
      'draft' => (const Color(0xFFFDE8E7), AppColors.error),
      _ => (AppColors.field, AppColors.inkMuted),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(100)),
      child: Text(label, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: fg)),
    );
  }
}

// ---------------------------------------------------------------- Sales

class _SalesScreen extends StatefulWidget {
  const _SalesScreen({super.key});

  @override
  State<_SalesScreen> createState() => _SalesScreenState();
}

class _SalesScreenState extends State<_SalesScreen> {
  late DateTimeRange _range;
  Map<String, dynamic>? _data;
  String? _error;
  bool _loading = false;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _range = DateTimeRange(start: DateTime(now.year, now.month), end: DateTime(now.year, now.month, now.day));
    _load();
  }

  String _iso(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  String _pretty(DateTime d) {
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return '${d.day} ${months[d.month - 1]} ${d.year}';
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final data = await context.read<PartnerSession>().call('GET', '/sales', query: {'from': _iso(_range.start), 'to': _iso(_range.end)});
      if (mounted) setState(() => (_data = data, _error = null));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _pick() async {
    final now = DateTime.now();
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(now.year - 3),
      lastDate: DateTime(now.year, now.month, now.day),
      initialDateRange: _range,
    );
    if (picked != null) {
      setState(() => _range = picked);
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final lines = ((_data?['lines'] as List?) ?? []).cast<Map<String, dynamic>>();
    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 32),
            children: [
              const Text('Sales', style: AppText.display),
              const SizedBox(height: 8),
              const Text('What you are owed for your goods in orders delivered to customers.', style: AppText.small),
              const SizedBox(height: 16),
              OutlinedButton.icon(
                onPressed: _pick,
                icon: const Icon(Icons.date_range_outlined, size: 18),
                label: Text('${_pretty(_range.start)} – ${_pretty(_range.end)}'),
              ),
              const SizedBox(height: 20),
              if (_error != null && _data == null)
                MessageView(icon: Icons.wifi_off_rounded, title: _error!, actionLabel: 'Try again', onAction: _load)
              else if (_data == null || (_loading && lines.isEmpty))
                const Padding(padding: EdgeInsets.only(top: 60), child: Center(child: CircularProgressIndicator()))
              else ...[
                Row(
                  children: [
                    StatTile(rs(asDouble(_data!['balance'])), 'Balance due', highlight: true),
                    const SizedBox(width: 8),
                    StatTile(rs(asDouble(_data!['payable'])), 'Goods sold'),
                    const SizedBox(width: 8),
                    StatTile(rs(asDouble(_data!['paid'])), 'Paid to you'),
                  ],
                ),
                const SectionTitle('By product', padding: EdgeInsets.fromLTRB(0, 28, 0, 8)),
                if (lines.isEmpty)
                  const Text('No delivered orders with your products in these dates.', style: AppText.small)
                else
                  for (final l in lines) ...[
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('${l['product_name']}', style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w500)),
                                const SizedBox(height: 2),
                                Text('${l['sku']}  ·  ${l['quantity']} × ${rs(asDouble(l['unit_supply_price']))}', style: AppText.small),
                              ],
                            ),
                          ),
                          Text(rs(asDouble(l['amount'])), style: AppText.price),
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
