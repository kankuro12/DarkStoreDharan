import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'config.dart';
import 'partner/session.dart';
import 'rider/rider_app.dart';
import 'screens/city_screen.dart';
import 'screens/shell.dart';
import 'state.dart';
import 'theme.dart';
import 'vendor/vendor_app.dart';
import 'widgets.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setSystemUIOverlayStyle(
    const SystemUiOverlayStyle(statusBarColor: Colors.transparent, statusBarIconBrightness: Brightness.dark),
  );
  final prefs = await SharedPreferences.getInstance();
  final api = Api();

  // One codebase, three store apps: the flavor (customer/vendor/rider) decides which one runs.
  switch (AppConfig.app) {
    case AppKind.vendor:
      runApp(_partner(api, prefs, 'vendor', const VendorApp()));
      return;
    case AppKind.rider:
      runApp(_partner(api, prefs, 'rider', const RiderApp()));
      return;
    case AppKind.customer:
      break;
  }

  runApp(
    MultiProvider(
      providers: [
        Provider<Api>.value(value: api),
        ChangeNotifierProvider(create: (_) => StoreState(api, prefs)..init()),
        ChangeNotifierProvider(create: (_) => CartState(prefs)),
        ChangeNotifierProvider(create: (_) => OrdersState(prefs)),
      ],
      child: const DarkStoreApp(),
    ),
  );
}

Widget _partner(Api api, SharedPreferences prefs, String kind, Widget app) => MultiProvider(
  providers: [
    Provider<Api>.value(value: api),
    ChangeNotifierProvider(create: (_) => PartnerSession(api, prefs, kind)..init()),
  ],
  child: app,
);

class DarkStoreApp extends StatelessWidget {
  const DarkStoreApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(title: AppConfig.appName, debugShowCheckedModeBanner: false, theme: buildTheme(), home: const _Gate());
  }
}

class _Gate extends StatelessWidget {
  const _Gate();

  @override
  Widget build(BuildContext context) {
    final store = context.watch<StoreState>();

    if (store.initializing) return const _Splash();

    if (store.initError != null) {
      return Scaffold(
        body: MessageView(
          icon: Icons.wifi_off_rounded,
          title: 'Can\'t reach DarkStore',
          message: store.initError,
          actionLabel: 'Try again',
          onAction: store.init,
        ),
      );
    }

    if (store.city == null) return const CityScreen(firstRun: true);

    return const Shell();
  }
}

class _Splash extends StatelessWidget {
  const _Splash();

  @override
  Widget build(BuildContext context) => const BrandSplash();
}

/// Navy screen with the full DarkStore Nepal logo, matching the Android launch screen.
class BrandSplash extends StatelessWidget {
  const BrandSplash({super.key, this.caption});

  /// Shown under the logo, e.g. "Vendor" or "Rider".
  final String? caption;

  static const navy = Color(0xFF101729);

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: navy,
      body: Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Image.asset('assets/brand/logo_full.png', width: 260),
            if (caption != null)
              Text(
                caption!,
                style: const TextStyle(color: Colors.white70, fontSize: 16, fontWeight: FontWeight.w600, letterSpacing: 4),
              ),
          ],
        ),
      ),
    );
  }
}

/// The DarkStore logo tile, same as the launcher icon.
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 40});

  final double size;

  @override
  Widget build(BuildContext context) =>
      Image.asset('assets/brand/logo_customer.png', width: size, height: size, filterQuality: FilterQuality.medium);
}
