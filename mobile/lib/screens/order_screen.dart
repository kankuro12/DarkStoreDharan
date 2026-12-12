import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../models.dart';
import '../theme.dart';
import '../widgets.dart';
import 'cart_screen.dart' show BillSummary;

/// Order detail + live tracking. Polls every 20s until the order is closed.
class OrderScreen extends StatefulWidget {
  const OrderScreen({super.key, required this.orderNumber, this.justPlaced = false});

  final String orderNumber;
  final bool justPlaced;

  @override
  State<OrderScreen> createState() => _OrderScreenState();
}

class _OrderScreenState extends State<OrderScreen> {
  OrderDetail? _order;
  OrderTracking? _tracking;
  String? _error;
  bool _loading = true;
  bool _cancelling = false;
  Timer? _poll;

  @override
  void initState() {
    super.initState();
    _load();
    _poll = Timer.periodic(const Duration(seconds: 20), (_) {
      if (_order != null && !_order!.isClosed) _load(silent: true);
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _load({bool silent = false}) async {
    if (!silent) setState(() => _loading = true);
    final api = context.read<Api>();
    try {
      final results = await Future.wait([api.order(widget.orderNumber), api.tracking(widget.orderNumber)]);
      if (!mounted) return;
      setState(() {
        _order = results[0] as OrderDetail;
        _tracking = results[1] as OrderTracking;
        _error = null;
      });
    } catch (e) {
      if (mounted && !silent) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _cancel() async {
    final reasonController = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Cancel this order?'),
        content: TextField(
          controller: reasonController,
          decoration: const InputDecoration(hintText: 'Reason (optional)'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Keep order')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.error),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Cancel order'),
          ),
        ],
      ),
    );
    final reason = reasonController.text.trim();
    if (ok != true || !mounted) return;

    setState(() => _cancelling = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final message = await context.read<Api>().cancelOrder(widget.orderNumber, reason: reason);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load(silent: true);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    } finally {
      if (mounted) setState(() => _cancelling = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final order = _order;
    final tracking = _tracking;

    Widget body;
    if (_loading && order == null) {
      body = const Center(child: CircularProgressIndicator(strokeWidth: 2));
    } else if (_error != null && order == null) {
      body = MessageView(
        icon: Icons.receipt_long_outlined,
        title: 'Order didn\'t load',
        message: _error,
        actionLabel: 'Try again',
        onAction: _load,
      );
    } else {
      final rider = tracking?.rider ?? order!.rider;
      body = RefreshIndicator(
        onRefresh: () => _load(silent: true),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 4, 20, 40),
          children: [
            if (widget.justPlaced && !order!.isClosed) ...[
              const Text(
                'Order placed',
                style: TextStyle(color: AppColors.success, fontWeight: FontWeight.w600),
              ),
              const SizedBox(height: 6),
            ],
            _Status(order: order!, tracking: tracking),
            if (order.paymentInstructions != null) ...[
              const SizedBox(height: 24),
              PaymentInstructionsCard(instructions: order.paymentInstructions!),
            ],
            if (rider != null) ...[const SizedBox(height: 28), _RiderRow(rider: rider)],
            const SectionTitle('Items', padding: EdgeInsets.fromLTRB(0, 32, 0, 8)),
            for (final i in order.items)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(width: 28, child: Text('${i.quantity}×', style: AppText.small)),
                    Expanded(child: Text(i.productName, style: const TextStyle(fontSize: 14))),
                    const SizedBox(width: 12),
                    Text(rs(i.total), style: const TextStyle(fontSize: 14)),
                  ],
                ),
              ),
            const SizedBox(height: 12),
            BillSummary(subtotal: order.subtotal, discount: order.discount, deliveryFee: order.deliveryFee, total: order.grandTotal),
            const SizedBox(height: 4),
            Text('${order.paymentMethodLabel}, ${humanize(order.paymentStatus).toLowerCase()}', style: AppText.small),
            if (order.addressText != null) ...[
              const SectionTitle('Deliver to', padding: EdgeInsets.fromLTRB(0, 32, 0, 8)),
              Text(order.addressName ?? '', style: const TextStyle(fontSize: 14.5)),
              const SizedBox(height: 2),
              Text(
                [order.addressText!, if (order.addressPhone != null) order.addressPhone!].join('\n'),
                style: AppText.small.copyWith(height: 1.45),
              ),
            ],
            if (tracking != null && tracking.timeline.isNotEmpty) ...[
              const SectionTitle('Updates', padding: EdgeInsets.fromLTRB(0, 32, 0, 8)),
              _Timeline(entries: tracking.timeline),
            ],
            if (order.canCancel) ...[
              const SizedBox(height: 32),
              Center(
                child: TextButton(
                  style: TextButton.styleFrom(foregroundColor: AppColors.error),
                  onPressed: _cancelling ? null : _cancel,
                  child: _cancelling
                      ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Text('Cancel order'),
                ),
              ),
            ],
          ],
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(title: Text(widget.orderNumber, style: AppText.small.copyWith(fontSize: 14))),
      body: body,
    );
  }
}

class _Status extends StatelessWidget {
  const _Status({required this.order, this.tracking});

  final OrderDetail order;
  final OrderTracking? tracking;

  @override
  Widget build(BuildContext context) {
    final cancelled = order.orderStatus == 'cancelled' || order.orderStatus == 'returned';
    final steps = tracking?.steps ?? {};
    final stages = <(String, bool)>[
      ('Placed', true),
      ('Confirmed', steps['confirmed'] ?? false),
      ('Packed', steps['packed'] ?? false),
      ('On the way', steps['dispatched'] ?? false),
      ('Delivered', steps['delivered'] ?? false),
    ];
    final current = stages.lastIndexWhere((s) => s.$2);

    final headline = cancelled
        ? humanize(order.orderStatus)
        : order.orderStatus == 'delivered'
        ? 'Delivered'
        : order.awaitingPayment
        ? 'Waiting for payment'
        : current == 0
        ? 'Waiting for the store'
        : stages[current].$1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(headline, style: AppText.display.copyWith(color: cancelled ? AppColors.error : AppColors.ink)),
        const SizedBox(height: 6),
        Text(
          cancelled
              ? 'This order won\'t be delivered.'
              : order.orderStatus == 'delivered'
              ? 'Thanks for ordering.'
              : order.awaitingPayment
              ? 'Your items are held for you. We start preparing the order once your payment is verified.'
              : 'Arriving in about ${tracking?.estimatedMinutes ?? 30} minutes.',
          style: AppText.small.copyWith(fontSize: 14),
        ),
        if (!cancelled) ...[
          const SizedBox(height: 24),
          Row(
            children: [
              for (var i = 0; i < stages.length; i++)
                Expanded(
                  child: Container(
                    height: 4,
                    margin: EdgeInsets.only(right: i == stages.length - 1 ? 0 : 4),
                    decoration: BoxDecoration(color: stages[i].$2 ? AppColors.ink : AppColors.line, borderRadius: BorderRadius.circular(2)),
                  ),
                ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              for (var i = 0; i < stages.length; i++)
                Expanded(
                  child: Text(
                    stages[i].$1,
                    style: TextStyle(
                      fontSize: 11,
                      color: i == current ? AppColors.ink : AppColors.inkMuted,
                      fontWeight: i == current ? FontWeight.w600 : FontWeight.w400,
                    ),
                  ),
                ),
            ],
          ),
        ],
        if (order.placedAt != null) ...[
          const SizedBox(height: 16),
          Text('Placed ${formatOrderTime(order.placedAt!)}', style: AppText.small),
        ],
      ],
    );
  }
}

class _RiderRow extends StatelessWidget {
  const _RiderRow({required this.rider});

  final Rider rider;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        const CircleAvatar(
          radius: 22,
          backgroundColor: AppColors.field,
          child: Icon(Icons.delivery_dining, color: AppColors.ink),
        ),
        const SizedBox(width: 14),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(rider.name, style: AppText.heading),
              const Text('Your rider', style: AppText.small),
            ],
          ),
        ),
        if (rider.phone != null)
          OutlinedButton.icon(
            onPressed: () => launchUrl(Uri(scheme: 'tel', path: rider.phone)),
            icon: const Icon(Icons.call_outlined, size: 18),
            label: const Text('Call'),
          ),
      ],
    );
  }
}

class _Timeline extends StatelessWidget {
  const _Timeline({required this.entries});

  final List<TimelineEntry> entries;

  @override
  Widget build(BuildContext context) {
    final sorted = [...entries]..sort((a, b) => (b.at ?? DateTime(0)).compareTo(a.at ?? DateTime(0)));
    return Column(
      children: [
        for (final e in sorted)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(width: 76, child: Text(e.at == null ? '' : formatOrderTime(e.at!), style: AppText.small)),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(humanize(e.status), style: const TextStyle(fontSize: 14)),
                      if ((e.reason ?? '').isNotEmpty) Text(e.reason!, style: AppText.small),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// Plain coloured status text; colour carries the meaning, no pill.
class StatusChip extends StatelessWidget {
  const StatusChip({super.key, required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final color = switch (status) {
      'delivered' => AppColors.success,
      'cancelled' || 'returned' => AppColors.error,
      _ => AppColors.ink,
    };
    return Text(
      humanize(status),
      style: TextStyle(color: color, fontWeight: FontWeight.w500, fontSize: 13),
    );
  }
}

String formatOrderTime(DateTime t) {
  final now = DateTime.now();
  final hh = t.hour % 12 == 0 ? 12 : t.hour % 12;
  final mm = t.minute.toString().padLeft(2, '0');
  final ampm = t.hour < 12 ? 'am' : 'pm';
  final sameDay = t.year == now.year && t.month == now.month && t.day == now.day;
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  return sameDay ? '$hh:$mm $ampm' : '${t.day} ${months[t.month - 1]}, $hh:$mm $ampm';
}

/// Post-payment orders: the amount, the order number to quote, and the city's QR codes / bank accounts.
class PaymentInstructionsCard extends StatelessWidget {
  const PaymentInstructionsCard({super.key, required this.instructions});

  final PaymentInstructions instructions;

  void _copy(BuildContext context, String value, String what) {
    Clipboard.setData(ClipboardData(text: value));
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$what copied')));
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: const Color(0xFFF59E0B), width: 1.5),
        color: const Color(0xFFFFFBEB),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Complete your payment', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
          const SizedBox(height: 6),
          Text(
            'Pay ${rs(instructions.amount)} to any account below and write this order number in the payment remarks:',
            style: AppText.small,
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Text(
                instructions.reference,
                style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800, fontFamily: 'monospace'),
              ),
              IconButton(
                tooltip: 'Copy order number',
                icon: const Icon(Icons.copy_rounded, size: 18),
                onPressed: () => _copy(context, instructions.reference, 'Order number'),
              ),
            ],
          ),
          const Text(
            'We check the payment against our bank statement, mark your order paid and then start preparing it.',
            style: AppText.small,
          ),
          if (instructions.accounts.isEmpty)
            const Padding(
              padding: EdgeInsets.only(top: 12),
              child: Text(
                'Payment details for your city aren\'t listed yet. Our team will contact you about payment.',
                style: AppText.small,
              ),
            ),
          for (final a in instructions.accounts) ...[
            const SizedBox(height: 16),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12)),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(a.title, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
                  if (a.qrImageUrl != null) ...[
                    const SizedBox(height: 10),
                    Center(
                      child: SizedBox(width: 220, height: 220, child: NetImage(a.qrImageUrl, fit: BoxFit.contain, radius: 8)),
                    ),
                  ],
                  if (a.bankName != null) _row('Bank', a.bankName!),
                  if (a.accountName != null) _row('Account name', a.accountName!),
                  if (a.accountNumber != null)
                    Row(
                      children: [
                        Expanded(child: _row('Account no.', a.accountNumber!)),
                        IconButton(
                          tooltip: 'Copy account number',
                          icon: const Icon(Icons.copy_rounded, size: 18),
                          onPressed: () => _copy(context, a.accountNumber!, 'Account number'),
                        ),
                      ],
                    ),
                  if (a.branch != null) _row('Branch', a.branch!),
                  if (a.instructions != null)
                    Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: Text(a.instructions!, style: AppText.small),
                    ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _row(String label, String value) => Padding(
    padding: const EdgeInsets.only(top: 6),
    child: Row(
      children: [
        SizedBox(width: 110, child: Text(label, style: AppText.small)),
        Expanded(
          child: Text(value, style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600)),
        ),
      ],
    ),
  );
}
