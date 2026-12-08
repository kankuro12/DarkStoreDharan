import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../main.dart' show BrandMark;
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';
import 'city_screen.dart';
import 'search_screen.dart';
import 'banner_carousel.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  int? _categoryId;

  @override
  Widget build(BuildContext context) {
    final store = context.watch<StoreState>();
    final city = store.city!;
    final top = store.topCategories.where((c) => store.productCount(c.id) > 0).toList();
    if (_categoryId != null && !top.any((c) => c.id == _categoryId)) _categoryId = null;
    final List<Product> visible = _categoryId == null ? store.products : store.productsInCategory(_categoryId!);

    return Scaffold(
      body: Stack(
        children: [
          SafeArea(
            bottom: false,
            child: RefreshIndicator(
              onRefresh: store.loadCatalog,
              child: CustomScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                slivers: [
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(20, 12, 12, 0),
                      child: Row(
                        children: [
                          const BrandMark(size: 30),
                          const Spacer(),
                          TextButton.icon(
                            onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CityScreen())),
                            iconAlignment: IconAlignment.end,
                            icon: const Icon(Icons.expand_more_rounded, size: 20),
                            label: Text(city.name, style: const TextStyle(fontSize: 15)),
                          ),
                        ],
                      ),
                    ),
                  ),
                  SliverPersistentHeader(
                    pinned: true,
                    delegate: _PinnedHeader(
                      height: 64,
                      showDivider: false,
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(20, 4, 20, 8),
                        child: _SearchBox(onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const SearchScreen()))),
                      ),
                    ),
                  ),
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(20, 12, 20, 16),
                      child: Text('Groceries in ${city.estimatedMinutes} minutes', style: AppText.title),
                    ),
                  ),
                  if (city.banners.isNotEmpty)
                    SliverToBoxAdapter(
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: 8),
                        child: BannerCarousel(banners: city.banners),
                      ),
                    ),
                  SliverPersistentHeader(
                    pinned: true,
                    delegate: _PinnedHeader(
                      height: 56,
                      child: ListView(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.symmetric(horizontal: 12),
                        children: [
                          _Tab(label: 'All', selected: _categoryId == null, onTap: () => setState(() => _categoryId = null)),
                          for (final c in top)
                            _Tab(label: c.name, selected: _categoryId == c.id, onTap: () => setState(() => _categoryId = c.id)),
                        ],
                      ),
                    ),
                  ),
                  const SliverToBoxAdapter(child: SizedBox(height: 12)),
                  if (store.catalogLoading && store.products.isEmpty)
                    const SliverFillRemaining(hasScrollBody: false, child: Center(child: CircularProgressIndicator(strokeWidth: 2)))
                  else if (store.catalogError != null && store.products.isEmpty)
                    SliverFillRemaining(
                      hasScrollBody: false,
                      child: MessageView(
                        icon: Icons.cloud_off_outlined,
                        title: 'Products didn\'t load',
                        message: store.catalogError,
                        actionLabel: 'Try again',
                        onAction: store.loadCatalog,
                      ),
                    )
                  else if (visible.isEmpty)
                    const SliverFillRemaining(
                      hasScrollBody: false,
                      child: MessageView(icon: Icons.inventory_2_outlined, title: 'Nothing in stock here yet'),
                    )
                  else
                    ProductGrid(products: visible),
                  if (city.freeDeliveryMinimum > 0 && visible.isNotEmpty)
                    SliverToBoxAdapter(
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(20, 32, 20, 0),
                        child: Text(
                          'Free delivery on orders over ${rs(city.freeDeliveryMinimum)}. Cash on delivery.',
                          style: AppText.small,
                          textAlign: TextAlign.center,
                        ),
                      ),
                    ),
                  const SliverToBoxAdapter(child: SizedBox(height: 110)),
                ],
              ),
            ),
          ),
          const Align(alignment: Alignment.bottomCenter, child: CartBar()),
        ],
      ),
    );
  }
}

class _PinnedHeader extends SliverPersistentHeaderDelegate {
  _PinnedHeader({required this.height, required this.child, this.showDivider = true});

  final double height;
  final Widget child;
  final bool showDivider;

  @override
  double get minExtent => height;

  @override
  double get maxExtent => height;

  @override
  Widget build(BuildContext context, double shrinkOffset, bool overlapsContent) {
    return Container(
      color: AppColors.paper,
      child: Column(
        children: [
          Expanded(child: child),
          if (showDivider && (overlapsContent || shrinkOffset > 0)) const Divider(),
        ],
      ),
    );
  }

  @override
  bool shouldRebuild(_PinnedHeader old) => true;
}

class _SearchBox extends StatelessWidget {
  const _SearchBox({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.field,
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: onTap,
        child: const SizedBox(
          height: 52,
          child: Row(
            children: [
              SizedBox(width: 16),
              Icon(Icons.search, color: AppColors.inkMuted, size: 22),
              SizedBox(width: 10),
              Text('Search', style: TextStyle(color: AppColors.inkMuted, fontSize: 15)),
            ],
          ),
        ),
      ),
    );
  }
}

/// Text tab with an ink underline when selected.
class _Tab extends StatelessWidget {
  const _Tab({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 8),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Text(
              label,
              style: TextStyle(
                fontSize: 15,
                fontWeight: selected ? FontWeight.w600 : FontWeight.w400,
                color: selected ? AppColors.ink : AppColors.inkMuted,
              ),
            ),
            const SizedBox(height: 6),
            AnimatedContainer(
              duration: const Duration(milliseconds: 160),
              height: 2,
              width: selected ? 20 : 0,
              decoration: BoxDecoration(color: AppColors.ink, borderRadius: BorderRadius.circular(2)),
            ),
          ],
        ),
      ),
    );
  }
}
