import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';
import 'order_screen.dart';

/// Orders placed from this device (guest checkout: the order number is the key, like the SMS tracking link).
class OrdersScreen extends StatelessWidget {
  const OrdersScreen({super.key});

  Future<void> _trackByNumber(BuildContext context) async {
    final controller = TextEditingController();
    final number = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Track an order'),
        content: TextField(
          controller: controller,
          autofocus: true,
          textCapitalization: TextCapitalization.characters,
          decoration: const InputDecoration(hintText: 'Order number from your SMS'),
          onSubmitted: (v) => Navigator.pop(ctx, v),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, controller.text), child: const Text('Track')),
        ],
      ),
    );
    final n = number?.trim().toUpperCase();
    if (n == null || n.isEmpty || !context.mounted) return;

    final messenger = ScaffoldMessenger.of(context);
    final orders = context.read<OrdersState>();
    final navigator = Navigator.of(context);
    try {
      await context.read<Api>().order(n);
      orders.add(n);
      navigator.push(MaterialPageRoute(builder: (_) => OrderScreen(orderNumber: n)));
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.statusCode == 404 ? 'No order found with number $n.' : e.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final numbers = context.watch<OrdersState>().orderNumbers;
    return Scaffold(
      body: SafeArea(
        child: numbers.isEmpty
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Padding(
                    padding: EdgeInsets.fromLTRB(20, 24, 20, 0),
                    child: Text('Orders', style: AppText.display),
                  ),
                  Expanded(
                    child: MessageView(
                      icon: Icons.receipt_long_outlined,
                      title: 'No orders yet',
                      message: 'Orders you place here show up on this screen. Ordered on the website? Track it by its number.',
                      actionLabel: 'Track an order',
                      onAction: () => _trackByNumber(context),
                    ),
                  ),
                ],
              )
            : ListView(
                padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
                children: [
                  Row(
                    children: [
                      const Expanded(child: Text('Orders', style: AppText.display)),
                      TextButton(onPressed: () => _trackByNumber(context), child: const Text('Track an order')),
                    ],
                  ),
                  const SizedBox(height: 16),
                  for (final n in numbers) ...[_OrderTile(orderNumber: n), const Divider()],
                  const SizedBox(height: 12),
                  const Text('Press and hold an order to remove it from this list.', style: AppText.small, textAlign: TextAlign.center),
                ],
              ),
      ),
    );
  }
}

class _OrderTile extends StatefulWidget {
  const _OrderTile({required this.orderNumber});

  final String orderNumber;

  @override
  State<_OrderTile> createState() => _OrderTileState();
}

class _OrderTileState extends State<_OrderTile> {
  late Future<OrderDetail> _future;

  @override
  void initState() {
    super.initState();
    _future = context.read<Api>().order(widget.orderNumber);
  }

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () async {
        await Navigator.of(context).push(MaterialPageRoute(builder: (_) => OrderScreen(orderNumber: widget.orderNumber)));
        if (mounted) setState(() => _future = context.read<Api>().order(widget.orderNumber));
      },
      onLongPress: () async {
        final orders = context.read<OrdersState>();
        final ok = await showDialog<bool>(
          context: context,
          builder: (ctx) => AlertDialog(
            title: const Text('Remove from this list?'),
            content: const Text('The order isn\'t cancelled. It just stops showing on this phone.'),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Keep')),
              FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Remove')),
            ],
          ),
        );
        if (ok == true) orders.remove(widget.orderNumber);
      },
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 16),
        child: FutureBuilder<OrderDetail>(
          future: _future,
          builder: (context, snap) {
            final o = snap.data;
            return Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(o?.placedAt != null ? formatOrderTime(o!.placedAt!) : widget.orderNumber, style: AppText.heading),
                      const SizedBox(height: 4),
                      if (o != null)
                        Text('${o.items.fold<int>(0, (s, i) => s + i.quantity)} items, ${rs(o.grandTotal)}', style: AppText.small)
                      else if (snap.hasError)
                        const Text('Didn\'t load. Tap to try again.', style: TextStyle(color: AppColors.error, fontSize: 13))
                      else
                        const Text('Loading…', style: AppText.small),
                    ],
                  ),
                ),
                if (o != null) StatusChip(status: o.orderStatus),
                const SizedBox(width: 4),
                const Icon(Icons.chevron_right, color: AppColors.inkMuted),
              ],
            );
          },
        ),
      ),
    );
  }
}
