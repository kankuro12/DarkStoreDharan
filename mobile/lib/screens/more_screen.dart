import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../config.dart';
import '../state.dart';
import '../theme.dart';
import 'city_screen.dart';

class MoreScreen extends StatelessWidget {
  const MoreScreen({super.key});

  void _open(String path) => launchUrl(Uri.parse(AppConfig.webUrl(path)), mode: LaunchMode.externalApplication);

  @override
  Widget build(BuildContext context) {
    final city = context.watch<StoreState>().city;
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
          children: [
            const Text('More', style: AppText.display),
            const SizedBox(height: 24),
            _row(
              'Delivery city',
              trailing: city?.name,
              onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CityScreen())),
            ),
            const Divider(),
            _row('Help', onTap: () => _open('/help'), external: true),
            const Divider(),
            _row('Contact us', onTap: () => _open('/contact'), external: true),
            const Divider(),
            _row('Ride or supply with us', onTap: () => _open('/help'), external: true),
            const Divider(),
            _row('Privacy policy', onTap: () => _open('/privacy-policy'), external: true),
            const Divider(),
            _row('Terms of service', onTap: () => _open('/terms-of-service'), external: true),
            const Divider(),
            const SizedBox(height: 40),
            Center(
              child: Text(
                AppConfig.isDev ? 'darkstore.np, version 1.0.0\nDev build: ${AppConfig.apiBase}' : 'darkstore.np, version 1.0.0',
                style: AppText.small,
                textAlign: TextAlign.center,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _row(String title, {String? trailing, required VoidCallback onTap, bool external = false}) => InkWell(
    onTap: onTap,
    child: Padding(
      padding: const EdgeInsets.symmetric(vertical: 18),
      child: Row(
        children: [
          Expanded(child: Text(title, style: const TextStyle(fontSize: 16))),
          if (trailing != null) Text(trailing, style: const TextStyle(fontSize: 15, color: AppColors.inkMuted)),
          const SizedBox(width: 6),
          Icon(external ? Icons.north_east : Icons.chevron_right, size: 18, color: AppColors.inkMuted),
        ],
      ),
    ),
  );
}
