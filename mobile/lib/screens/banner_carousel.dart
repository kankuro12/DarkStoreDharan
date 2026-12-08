import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api.dart';
import '../config.dart';
import '../models.dart';
import '../state.dart';
import '../theme.dart';
import '../widgets.dart';
import 'product_screen.dart';

/// City homepage banners (admin: Cities, Homepage Banners). Auto-slides every 4s when there is more than one.
class BannerCarousel extends StatefulWidget {
  const BannerCarousel({super.key, required this.banners});

  final List<PromoBanner> banners;

  @override
  State<BannerCarousel> createState() => _BannerCarouselState();
}

class _BannerCarouselState extends State<BannerCarousel> {
  final _controller = PageController();
  Timer? _timer;
  int _page = 0;

  @override
  void initState() {
    super.initState();
    _startTimer();
  }

  @override
  void didUpdateWidget(BannerCarousel old) {
    super.didUpdateWidget(old);
    if (old.banners.length != widget.banners.length) {
      _page = 0;
      _startTimer();
    }
  }

  void _startTimer() {
    _timer?.cancel();
    if (widget.banners.length < 2) return;
    _timer = Timer.periodic(const Duration(seconds: 4), (_) {
      if (!_controller.hasClients) return;
      final next = (_page + 1) % widget.banners.length;
      _controller.animateToPage(next, duration: const Duration(milliseconds: 450), curve: Curves.easeInOut);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _controller.dispose();
    super.dispose();
  }

  Future<void> _open(PromoBanner banner) async {
    final link = banner.linkUrl;
    if (link == null) return;

    // Links to a product open it in the app; anything else opens in the browser.
    final productMatch = RegExp(r'/products/([^/?#]+)').firstMatch(link);
    if (productMatch != null) {
      final city = context.read<StoreState>().city!;
      final navigator = Navigator.of(context);
      try {
        final product = await context.read<Api>().product(productMatch.group(1)!, city.id);
        navigator.push(MaterialPageRoute(builder: (_) => ProductScreen(product: product)));
        return;
      } catch (_) {
        // Fall through to the browser.
      }
    }
    final uri = link.startsWith('http') ? Uri.parse(link) : Uri.parse(AppConfig.webUrl(link.startsWith('/') ? link : '/$link'));
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  @override
  Widget build(BuildContext context) {
    final banners = widget.banners;
    return Column(
      children: [
        AspectRatio(
          aspectRatio: 2.2,
          child: PageView.builder(
            controller: _controller,
            itemCount: banners.length,
            onPageChanged: (i) {
              setState(() => _page = i);
              _startTimer(); // a manual swipe restarts the 4s wait
            },
            itemBuilder: (_, i) => Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: GestureDetector(
                onTap: () => _open(banners[i]),
                child: Semantics(
                  button: banners[i].linkUrl != null,
                  label: 'Banner ${i + 1} of ${banners.length}',
                  child: NetImage(banners[i].imageUrl, radius: 18),
                ),
              ),
            ),
          ),
        ),
        if (banners.length > 1)
          Padding(
            padding: const EdgeInsets.only(top: 10),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                for (var i = 0; i < banners.length; i++)
                  AnimatedContainer(
                    duration: const Duration(milliseconds: 200),
                    margin: const EdgeInsets.symmetric(horizontal: 3),
                    width: i == _page ? 16 : 6,
                    height: 6,
                    decoration: BoxDecoration(color: i == _page ? AppColors.ink : AppColors.line, borderRadius: BorderRadius.circular(3)),
                  ),
              ],
            ),
          ),
      ],
    );
  }
}
