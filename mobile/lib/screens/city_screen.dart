import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../models.dart';
import '../state.dart';
import '../theme.dart';

/// City picker. Shown on first launch (no default city, matching the storefront) and from the home header.
class CityScreen extends StatelessWidget {
  const CityScreen({super.key, this.firstRun = false});

  final bool firstRun;

  Future<void> _choose(BuildContext context, City city) async {
    final store = context.read<StoreState>();
    final cart = context.read<CartState>();
    final navigator = Navigator.of(context);

    if (!cart.isEmpty && cart.cityId != null && cart.cityId != city.id) {
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text('Switch to ${city.name}?'),
          content: const Text('Prices and stock differ by city, so your bag will be emptied.'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Stay')),
            FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Switch city')),
          ],
        ),
      );
      if (ok != true) return;
    }

    cart.ensureCity(city.id);
    await store.selectCity(city);
    if (!firstRun && navigator.canPop()) navigator.pop();
  }

  @override
  Widget build(BuildContext context) {
    final store = context.watch<StoreState>();
    return Scaffold(
      appBar: firstRun ? null : AppBar(),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
          children: [
            const Text('Where should we deliver?', style: AppText.display),
            const SizedBox(height: 8),
            const Text('Stock and prices depend on your city.', style: AppText.small),
            const SizedBox(height: 28),
            for (final c in store.cities) ...[
              InkWell(
                onTap: () => _choose(context, c),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 18),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(c.name, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w500)),
                            const SizedBox(height: 2),
                            Text('About ${c.estimatedMinutes} minutes', style: AppText.small),
                          ],
                        ),
                      ),
                      if (store.city?.id == c.id) const Icon(Icons.check, color: AppColors.ink),
                    ],
                  ),
                ),
              ),
              const Divider(),
            ],
            if (store.cities.isEmpty)
              const Padding(
                padding: EdgeInsets.only(top: 40),
                child: Text('No cities are open for delivery yet.', textAlign: TextAlign.center, style: AppText.small),
              ),
          ],
        ),
      ),
    );
  }
}
