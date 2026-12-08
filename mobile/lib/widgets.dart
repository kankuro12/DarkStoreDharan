import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'models.dart';
import 'screens/cart_screen.dart';
import 'screens/product_screen.dart';
import 'state.dart';
import 'theme.dart';

class NetImage extends StatelessWidget {
  const NetImage(this.url, {super.key, this.fit = BoxFit.cover, this.radius = 16});

  final String? url;
  final BoxFit fit;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final placeholder = Container(color: AppColors.field);
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: (url == null || url!.isEmpty)
          ? placeholder
          : CachedNetworkImage(
              imageUrl: url!,
              fit: fit,
              placeholder: (_, _) => placeholder,
              errorWidget: (_, _, _) => placeholder,
              fadeInDuration: const Duration(milliseconds: 120),
            ),
    );
  }
}

/// Round "+" that becomes a − qty + pill once the variant is in the bag.
class AddToCartButton extends StatelessWidget {
  const AddToCartButton({super.key, required this.product, this.variant, this.large = false});

  final Product product;
  final Variant? variant;
  final bool large;

  @override
  Widget build(BuildContext context) {
    final store = context.read<StoreState>();
    final cart = context.watch<CartState>();
    final hasChoice = variant == null && product.variants.where((v) => v.isAvailable).length > 1;
    final v = variant ?? product.primaryVariant;
    final size = large ? 52.0 : 34.0;

    if (v == null || !product.isAvailable || !v.isAvailable || v.maxQuantity < 1) {
      return SizedBox(
        height: size,
        child: const Center(child: Text('Sold out', style: AppText.small)),
      );
    }

    final qty = hasChoice ? product.variants.fold<int>(0, (s, x) => s + cart.quantityOf(x.id)) : cart.quantityOf(v.id);

    void add() {
      if (hasChoice) {
        showVariantPicker(context, product);
        return;
      }
      if (!cart.add(product, v, store.city!.id)) {
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text('Only ${v.maxQuantity} left right now.')));
      }
    }

    if (qty == 0) {
      if (large) {
        return SizedBox(
          height: size,
          child: FilledButton(
            onPressed: add,
            style: FilledButton.styleFrom(minimumSize: Size(150, size)),
            child: const Text('Add to bag'),
          ),
        );
      }
      return _RoundIcon(icon: Icons.add, size: size, onTap: add, filled: false, semantic: 'Add ${product.name}');
    }

    return Container(
      height: size,
      decoration: BoxDecoration(color: AppColors.ink, borderRadius: BorderRadius.circular(size)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          _RoundIcon(
            icon: Icons.remove,
            size: size,
            onTap: hasChoice ? () => showVariantPicker(context, product) : () => cart.decrement(v.id),
            semantic: 'Remove one',
          ),
          ConstrainedBox(
            constraints: BoxConstraints(minWidth: large ? 36 : 18),
            child: Text(
              '$qty',
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: large ? 17 : 14),
            ),
          ),
          _RoundIcon(icon: Icons.add, size: size, onTap: add, semantic: 'Add one'),
        ],
      ),
    );
  }
}

class _RoundIcon extends StatelessWidget {
  const _RoundIcon({required this.icon, required this.size, required this.onTap, this.filled = true, required this.semantic});

  final IconData icon;
  final double size;
  final VoidCallback onTap;
  final bool filled;
  final String semantic;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: semantic,
      child: Material(
        color: filled ? Colors.transparent : AppColors.paper,
        shape: CircleBorder(side: filled ? BorderSide.none : const BorderSide(color: AppColors.line, width: 1.2)),
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onTap,
          child: SizedBox(
            width: size,
            height: size,
            child: Icon(icon, size: size * 0.5, color: filled ? Colors.white : AppColors.ink),
          ),
        ),
      ),
    );
  }
}

Future<void> showVariantPicker(BuildContext context, Product product) {
  return showModalBottomSheet(
    context: context,
    showDragHandle: true,
    builder: (ctx) => SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(24, 0, 24, 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(product.name, style: AppText.title),
            const SizedBox(height: 16),
            for (final v in product.variants)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 8),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(v.name, style: AppText.heading),
                          PriceText(price: v.price, regular: v.regularPrice, isSale: v.isSale),
                        ],
                      ),
                    ),
                    AddToCartButton(product: product, variant: v),
                  ],
                ),
              ),
          ],
        ),
      ),
    ),
  );
}

class PriceText extends StatelessWidget {
  const PriceText({super.key, required this.price, required this.regular, required this.isSale, this.big = false});

  final double price;
  final double regular;
  final bool isSale;
  final bool big;

  @override
  Widget build(BuildContext context) {
    final showStrike = isSale && regular > price;
    return Wrap(
      crossAxisAlignment: WrapCrossAlignment.end,
      spacing: 6,
      children: [
        Text(rs(price), style: big ? AppText.title : AppText.price),
        if (showStrike)
          Text(
            rs(regular),
            style: TextStyle(color: AppColors.inkMuted, decoration: TextDecoration.lineThrough, fontSize: big ? 15 : 13),
          ),
      ],
    );
  }
}

/// Flat product tile: grey image well, name, size, price and a round "+".
class ProductCard extends StatelessWidget {
  const ProductCard({super.key, required this.product});

  final Product product;

  @override
  Widget build(BuildContext context) {
    final v = product.primaryVariant;
    return InkWell(
      borderRadius: BorderRadius.circular(16),
      onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ProductScreen(product: product))),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            // Full tile width whatever the source image's size.
            child: SizedBox(width: double.infinity, child: Hero(tag: 'p${product.id}', child: NetImage(product.image))),
          ),
          const SizedBox(height: 10),
          Text(product.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 14, height: 1.3)),
          const SizedBox(height: 2),
          Text(
            product.variants.length > 1 ? '${product.variants.length} sizes' : (v?.name ?? ''),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.small,
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: v == null ? const SizedBox() : PriceText(price: v.price, regular: v.regularPrice, isSale: v.isSale),
              ),
              AddToCartButton(product: product),
            ],
          ),
        ],
      ),
    );
  }
}

class ProductGrid extends StatelessWidget {
  const ProductGrid({super.key, required this.products});

  final List<Product> products;

  @override
  Widget build(BuildContext context) {
    final width = MediaQuery.sizeOf(context).width;
    final columns = width > 900 ? 4 : (width > 600 ? 3 : 2);
    return SliverPadding(
      padding: const EdgeInsets.symmetric(horizontal: 20),
      sliver: SliverGrid(
        gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
          crossAxisCount: columns,
          mainAxisSpacing: 28,
          crossAxisSpacing: 16,
          mainAxisExtent: 286,
        ),
        delegate: SliverChildBuilderDelegate((context, i) => ProductCard(product: products[i]), childCount: products.length),
      ),
    );
  }
}

/// Slim bag bar shown while the bag has items. The count is the one amber accent outside the logo.
class CartBar extends StatelessWidget {
  const CartBar({super.key});

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartState>();
    if (cart.isEmpty) return const SizedBox.shrink();
    return SafeArea(
      top: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
        child: Material(
          color: AppColors.ink,
          borderRadius: BorderRadius.circular(100),
          child: InkWell(
            borderRadius: BorderRadius.circular(100),
            onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CartScreen())),
            child: Padding(
              padding: const EdgeInsets.fromLTRB(8, 8, 20, 8),
              child: Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    alignment: Alignment.center,
                    decoration: const BoxDecoration(color: AppColors.amber, shape: BoxShape.circle),
                    child: Text(
                      '${cart.itemCount}',
                      style: const TextStyle(color: AppColors.ink, fontWeight: FontWeight.w700),
                    ),
                  ),
                  const SizedBox(width: 12),
                  const Expanded(
                    child: Text(
                      'View bag',
                      style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 15),
                    ),
                  ),
                  Text(
                    rs(cart.estimatedSubtotal),
                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 15),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class MessageView extends StatelessWidget {
  const MessageView({super.key, required this.icon, required this.title, this.message, this.actionLabel, this.onAction});

  final IconData icon;
  final String title;
  final String? message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(40),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 40, color: AppColors.inkMuted),
            const SizedBox(height: 16),
            Text(title, textAlign: TextAlign.center, style: AppText.heading),
            if (message != null) ...[
              const SizedBox(height: 6),
              Text(message!, textAlign: TextAlign.center, style: AppText.small.copyWith(height: 1.4)),
            ],
            if (actionLabel != null) ...[
              const SizedBox(height: 24),
              FilledButton(
                onPressed: onAction,
                child: Padding(padding: const EdgeInsets.symmetric(horizontal: 12), child: Text(actionLabel!)),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.title, {super.key, this.trailing, this.padding = const EdgeInsets.fromLTRB(20, 28, 20, 16)});

  final String title;
  final Widget? trailing;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: padding,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Expanded(child: Text(title, style: AppText.heading)),
          ?trailing,
        ],
      ),
    );
  }
}

/// Label/value row used in bills and summaries.
class KeyValueRow extends StatelessWidget {
  const KeyValueRow(this.label, this.value, {super.key, this.valueColor, this.emphasis = false});

  final String label;
  final String value;
  final Color? valueColor;
  final bool emphasis;

  @override
  Widget build(BuildContext context) {
    final style = emphasis ? AppText.heading : const TextStyle(fontSize: 14, color: AppColors.ink);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        children: [
          Expanded(
            child: Text(label, style: emphasis ? style : style.copyWith(color: AppColors.inkMuted)),
          ),
          Text(value, style: style.copyWith(color: valueColor)),
        ],
      ),
    );
  }
}
