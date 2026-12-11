import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';
import 'checkout_screen.dart';

class CartScreen extends StatefulWidget {
  const CartScreen({super.key});

  @override
  State<CartScreen> createState() => _CartScreenState();
}

class _CartScreenState extends State<CartScreen> {
  CheckoutQuote? _quote;
  String? _quoteError;
  bool _quoting = false;
  Timer? _debounce;
  int _seq = 0;
  late CartState _cart;
  final _couponController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _cart = context.read<CartState>();
    _couponController.text = _cart.couponCode ?? '';
    _cart.addListener(_scheduleQuote);
    _fetchQuote();
  }

  @override
  void dispose() {
    _cart.removeListener(_scheduleQuote);
    _debounce?.cancel();
    _couponController.dispose();
    super.dispose();
  }

  void _scheduleQuote() {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), _fetchQuote);
  }

  Future<void> _fetchQuote() async {
    if (_cart.isEmpty) {
      if (mounted) setState(() => _quote = null);
      return;
    }
    final seq = ++_seq;
    final sent = _cart.lines;
    setState(() {
      _quoting = true;
      _quoteError = null;
    });
    try {
      final q = await context.read<Api>().quote(cityId: context.read<StoreState>().city!.id, lines: sent, couponCode: _cart.couponCode);
      if (!mounted || seq != _seq) return;
      setState(() => _quote = q);
    } on ApiException catch (e) {
      if (!mounted || seq != _seq) return;
      // `items.N.variant_id` invalid: that product isn't sold any more. Remove it and re-price the rest.
      final stale = <int>{
        for (final key in e.fieldErrors.keys)
          if (RegExp(r'^items\.(\d+)\.variant_id$').firstMatch(key) case final m?)
            if (int.parse(m.group(1)!) < sent.length) sent[int.parse(m.group(1)!)].variantId,
      };
      if (stale.isNotEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              'Removed ${stale.length} item${stale.length == 1 ? '' : 's'} that ${stale.length == 1 ? 'is' : 'are'} no longer sold.',
            ),
          ),
        );
        _cart.removeVariants(stale); // triggers a fresh quote via the cart listener
        return;
      }
      setState(() => _quoteError = e.message);
    } catch (e) {
      if (!mounted || seq != _seq) return;
      setState(() => _quoteError = e.toString());
    } finally {
      if (mounted && seq == _seq) setState(() => _quoting = false);
    }
  }

  void _applyCoupon() {
    FocusScope.of(context).unfocus();
    _cart.setCoupon(_couponController.text);
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartState>();
    final city = context.watch<StoreState>().city!;
    final quote = _quote;
    final unavailable = {
      for (final i in quote?.items ?? <QuoteItem>[])
        if (!i.available) i.variantId: i,
    };

    if (cart.isEmpty) {
      return Scaffold(
        appBar: AppBar(),
        body: MessageView(
          icon: Icons.shopping_bag_outlined,
          title: 'Your bag is empty',
          message: 'Add something and it can be at your door in about ${city.estimatedMinutes} minutes.',
          actionLabel: 'Browse products',
          onAction: () => Navigator.of(context).pop(),
        ),
      );
    }

    final freeGap = city.freeDeliveryMinimum - (quote?.subtotal ?? cart.estimatedSubtotal);

    return Scaffold(
      appBar: AppBar(
        actions: [
          TextButton(
            onPressed: () async {
              final ok = await showDialog<bool>(
                context: context,
                builder: (ctx) => AlertDialog(
                  title: const Text('Empty your bag?'),
                  actions: [
                    TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Keep items')),
                    FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Empty bag')),
                  ],
                ),
              );
              if (ok == true) cart.clear();
            },
            child: const Text(
              'Empty bag',
              style: TextStyle(color: AppColors.inkMuted, fontWeight: FontWeight.w500),
            ),
          ),
          const SizedBox(width: 8),
        ],
        bottom: PreferredSize(
          preferredSize: const Size.fromHeight(2),
          child: _quoting ? const LinearProgressIndicator(minHeight: 2) : const SizedBox(height: 2),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 4, 20, 24),
        children: [
          const Text('Bag', style: AppText.display),
          const SizedBox(height: 6),
          Text(
            freeGap > 0 && city.freeDeliveryMinimum > 0
                ? 'Arrives in about ${city.estimatedMinutes} minutes. Add ${rs(freeGap)} more for free delivery.'
                : 'Arrives in about ${city.estimatedMinutes} minutes.',
            style: AppText.small,
          ),
          const SizedBox(height: 20),
          for (final line in cart.lines) ...[_CartLineTile(line: line, problem: unavailable[line.variantId]), const Divider()],
          const SizedBox(height: 20),
          TextField(
            controller: _couponController,
            textCapitalization: TextCapitalization.characters,
            onSubmitted: (_) => _applyCoupon(),
            decoration: InputDecoration(
              hintText: 'Coupon code',
              suffixIcon: Padding(
                padding: const EdgeInsets.only(right: 6),
                child: cart.couponCode != null
                    ? TextButton(
                        onPressed: () {
                          _couponController.clear();
                          cart.setCoupon(null);
                        },
                        child: const Text('Remove'),
                      )
                    : TextButton(onPressed: _applyCoupon, child: const Text('Apply')),
              ),
            ),
          ),
          if (cart.couponCode != null && quote != null && !_quoting) _CouponStatus(code: cart.couponCode!, quote: quote),
          const SizedBox(height: 24),
          if (quote != null)
            BillSummary(subtotal: quote.subtotal, discount: quote.discount, deliveryFee: quote.deliveryFee, total: quote.total, weightKg: quote.isWeightBased ? quote.cartWeightKg : null)
          else if (_quoteError == null)
            const Padding(
              padding: EdgeInsets.all(16),
              child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
            ),
          if (_quoteError != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Row(
                children: [
                  Expanded(
                    child: Text(_quoteError!, style: const TextStyle(color: AppColors.error)),
                  ),
                  TextButton(onPressed: _fetchQuote, child: const Text('Try again')),
                ],
              ),
            ),
        ],
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 12),
          child: FilledButton(
            onPressed: quote == null || _quoting || !quote.valid
                ? null
                : () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => CheckoutScreen(quote: quote))),
            child: Text(
              quote != null && !quote.valid
                  ? 'Fix the items marked in red'
                  : quote == null
                  ? 'Checkout'
                  : 'Checkout, ${rs(quote.total)}',
            ),
          ),
        ),
      ),
    );
  }
}

class _CouponStatus extends StatelessWidget {
  const _CouponStatus({required this.code, required this.quote});

  final String code;
  final CheckoutQuote quote;

  @override
  Widget build(BuildContext context) {
    final String text;
    final Color color;
    if (!quote.serverReportsCoupon) {
      text = quote.discount > 0 ? '$code saves you ${rs(quote.discount)}.' : '$code will be checked when you place the order.';
      color = quote.discount > 0 ? AppColors.success : AppColors.inkMuted;
    } else if ((quote.couponCode ?? '').isNotEmpty) {
      text = '$code saves you ${rs(quote.discount)}.';
      color = AppColors.success;
    } else {
      text = '$code doesn\'t apply to this order. It may have expired or need a bigger order.';
      color = AppColors.error;
    }
    return Padding(
      padding: const EdgeInsets.only(top: 8, left: 4),
      child: Text(text, style: TextStyle(color: color, fontSize: 13)),
    );
  }
}

class _CartLineTile extends StatelessWidget {
  const _CartLineTile({required this.line, this.problem});

  final CartLine line;
  final QuoteItem? problem;

  @override
  Widget build(BuildContext context) {
    final cart = context.read<CartState>();
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 56, height: 56, child: NetImage(line.image, radius: 12)),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(line.productName, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 14.5)),
                const SizedBox(height: 2),
                Text(line.variantName, style: AppText.small),
                const SizedBox(height: 6),
                Text(rs(line.price * line.quantity), style: AppText.price),
                if (problem != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text(
                      problem!.availableQuantity <= 0 ? 'Sold out. Remove it to continue.' : 'Only ${problem!.availableQuantity} left.',
                      style: const TextStyle(color: AppColors.error, fontSize: 13),
                    ),
                  ),
                if (problem != null && problem!.availableQuantity > 0)
                  TextButton(
                    style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(0, 32)),
                    onPressed: () => cart.setQuantity(line.variantId, problem!.availableQuantity),
                    child: Text('Change to ${problem!.availableQuantity}'),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          _QtyControl(line: line),
        ],
      ),
    );
  }
}

class _QtyControl extends StatelessWidget {
  const _QtyControl({required this.line});

  final CartLine line;

  @override
  Widget build(BuildContext context) {
    final cart = context.read<CartState>();
    Widget btn(IconData icon, VoidCallback? onTap, String label) =>
        IconButton(tooltip: label, visualDensity: VisualDensity.compact, iconSize: 18, onPressed: onTap, icon: Icon(icon));
    return Container(
      decoration: BoxDecoration(
        border: Border.all(color: AppColors.line),
        borderRadius: BorderRadius.circular(100),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          btn(line.quantity == 1 ? Icons.delete_outline : Icons.remove, () => cart.decrement(line.variantId), 'Remove one'),
          Text('${line.quantity}', style: const TextStyle(fontWeight: FontWeight.w600)),
          btn(Icons.add, line.quantity >= line.maxQuantity ? null : () => cart.increment(line.variantId), 'Add one'),
        ],
      ),
    );
  }
}

class BillSummary extends StatelessWidget {
  const BillSummary({super.key, required this.subtotal, required this.discount, required this.deliveryFee, required this.total, this.weightKg});

  final double subtotal;
  final double discount;
  final double deliveryFee;
  final double total;

  /// Cart weight, shown next to the fee when delivery is charged by weight.
  final double? weightKg;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        KeyValueRow('Items', rs(subtotal)),
        if (discount > 0) KeyValueRow('Coupon', '−${rs(discount)}', valueColor: AppColors.success),
        KeyValueRow(weightKg != null && weightKg! > 0 ? 'Delivery (${formatKg(weightKg!)})' : 'Delivery', deliveryFee <= 0 ? 'Free' : rs(deliveryFee)),
        const Padding(padding: EdgeInsets.symmetric(vertical: 8), child: Divider()),
        KeyValueRow('Total', rs(total), emphasis: true),
      ],
    );
  }
}

/// 3 → '3 kg', 2.5 → '2.5 kg', 0.75 → '0.75 kg'.
String formatKg(double kg) {
  final s = kg.toStringAsFixed(2).replaceFirst(RegExp(r'\.?0+$'), '');
  return '$s kg';
}
