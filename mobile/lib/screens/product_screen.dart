import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../api.dart';
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';

class ProductScreen extends StatefulWidget {
  const ProductScreen({super.key, required this.product});

  final Product product;

  @override
  State<ProductScreen> createState() => _ProductScreenState();
}

class _ProductScreenState extends State<ProductScreen> {
  late Product _product = widget.product;
  late Variant? _variant = widget.product.primaryVariant;
  int _imageIndex = 0;
  int _qty = 1;

  @override
  void initState() {
    super.initState();
    _refresh();
  }

  /// The list payload is enough to render; the detail call adds gallery images and fresh stock.
  Future<void> _refresh() async {
    try {
      final city = context.read<StoreState>().city!;
      final fresh = await context.read<Api>().product(widget.product.slug, city.id);
      if (!mounted) return;
      setState(() {
        _product = fresh;
        _variant = fresh.variants.where((v) => v.id == _variant?.id).firstOrNull ?? fresh.primaryVariant;
      });
    } catch (_) {
      // Keep showing the list data; stock is re-checked at checkout anyway.
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = _product;
    final v = _variant;
    final images = p.gallery.isNotEmpty ? p.gallery : [if (p.image != null) p.image!];
    final city = context.watch<StoreState>().city!;

    return Scaffold(
      appBar: AppBar(),
      body: Stack(
        children: [
          ListView(
            padding: const EdgeInsets.only(bottom: 180),
            children: [
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                child: AspectRatio(
                  aspectRatio: 1,
                  child: Hero(
                    tag: 'p${p.id}',
                    child: images.length <= 1
                        ? NetImage(images.firstOrNull, radius: 24)
                        : PageView.builder(
                            itemCount: images.length,
                            onPageChanged: (i) => setState(() => _imageIndex = i),
                            itemBuilder: (_, i) => NetImage(images[i], radius: 24),
                          ),
                  ),
                ),
              ),
              if (images.length > 1)
                Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      for (var i = 0; i < images.length; i++)
                        Container(
                          margin: const EdgeInsets.symmetric(horizontal: 3),
                          width: 6,
                          height: 6,
                          decoration: BoxDecoration(color: i == _imageIndex ? AppColors.ink : AppColors.line, shape: BoxShape.circle),
                        ),
                    ],
                  ),
                ),
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 28, 20, 0),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (p.brandName != null) ...[Text(p.brandName!, style: AppText.small), const SizedBox(height: 4)],
                    Text(p.name, style: AppText.title.copyWith(fontSize: 24, height: 1.2)),
                    const SizedBox(height: 12),
                    if (v != null) PriceText(price: v.price, regular: v.regularPrice, isSale: v.isSale, big: true),
                    const SizedBox(height: 6),
                    Text(
                      [
                        if (p.variants.length <= 1 && v != null) v.name,
                        'Delivered in about ${p.estimatedMinutes > 0 ? p.estimatedMinutes : city.estimatedMinutes} minutes',
                      ].join(', '),
                      style: AppText.small,
                    ),
                    if (p.variants.length > 1) ...[
                      const SizedBox(height: 24),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          for (final option in p.variants)
                            ChoiceChip(
                              label: Text(option.name),
                              selected: option.id == v?.id,
                              onSelected: option.isAvailable
                                  ? (_) => setState(() {
                                      _variant = option;
                                      _qty = 1;
                                    })
                                  : null,
                            ),
                        ],
                      ),
                    ],
                    if (v != null && v.isAvailable && v.availableStock > 0 && v.availableStock <= 5) ...[
                      const SizedBox(height: 16),
                      Text(
                        'Only ${v.availableStock} left',
                        style: const TextStyle(color: AppColors.warning, fontWeight: FontWeight.w600),
                      ),
                    ],
                    if ((p.description ?? '').trim().isNotEmpty) ...[
                      const SizedBox(height: 28),
                      Text(p.description!.trim(), style: AppText.body.copyWith(color: const Color(0xFF4A4D52))),
                    ],
                  ],
                ),
              ),
            ],
          ),
          Align(
            alignment: Alignment.bottomCenter,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (v != null)
                  Container(
                    color: AppColors.paper,
                    padding: const EdgeInsets.fromLTRB(20, 12, 20, 12),
                    child: _BuyRow(product: p, variant: v, quantity: _qty, onQuantityChanged: (q) => setState(() => _qty = q)),
                  ),
                Consumer<CartState>(
                  builder: (_, cart, _) => cart.isEmpty ? const SafeArea(top: false, child: SizedBox()) : const CartBar(),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Before adding: pick a quantity, then "Add to bag". Once in the bag: the usual − qty + stepper.
class _BuyRow extends StatelessWidget {
  const _BuyRow({required this.product, required this.variant, required this.quantity, required this.onQuantityChanged});

  final Product product;
  final Variant variant;
  final int quantity;
  final ValueChanged<int> onQuantityChanged;

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartState>();
    final inBag = cart.quantityOf(variant.id);
    final max = variant.maxQuantity;

    if (!product.isAvailable || !variant.isAvailable || max < 1 || inBag > 0) {
      return Row(
        children: [
          Expanded(child: Text(inBag > 0 ? 'In your bag' : variant.name, style: AppText.small.copyWith(fontSize: 14))),
          AddToCartButton(product: product, variant: variant, large: true),
        ],
      );
    }

    final qty = quantity.clamp(1, max);
    return Row(
      children: [
        Container(
          height: 52,
          decoration: BoxDecoration(
            border: Border.all(color: AppColors.line),
            borderRadius: BorderRadius.circular(100),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              IconButton(
                tooltip: 'Fewer',
                onPressed: qty > 1 ? () => onQuantityChanged(qty - 1) : null,
                icon: const Icon(Icons.remove, size: 20),
              ),
              SizedBox(
                width: 28,
                child: Text('$qty', textAlign: TextAlign.center, style: AppText.heading),
              ),
              IconButton(
                tooltip: 'More',
                onPressed: qty < max ? () => onQuantityChanged(qty + 1) : null,
                icon: const Icon(Icons.add, size: 20),
              ),
            ],
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: FilledButton(
            onPressed: () {
              final store = context.read<StoreState>();
              cart.add(product, variant, store.city!.id, quantity: qty);
              onQuantityChanged(1);
            },
            child: Text('Add to bag, ${rs(variant.price * qty)}'),
          ),
        ),
      ],
    );
  }
}
