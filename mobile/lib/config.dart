import 'package:flutter/services.dart' show appFlavor;

/// Which of the three apps this build is. Each is its own Play Store listing.
enum AppKind { customer, vendor, rider }

/// Build-time configuration, taken from the Android flavor `<app><Env>`:
///
///   flutter run --flavor customerDev       customer app against the LAN server
///   flutter run --flavor vendorDev         vendor app against the LAN server
///   flutter build apk --flavor riderProd   rider app against the live site
///
/// With no --flavor the build is customerProd (see `default-flavor` in pubspec.yaml).
/// For a one-off server without editing this file, add e.g. --dart-define=API_BASE=http://192.168.1.20:8000
class AppConfig {
  /// API address per env. Change the dev address here when your PC's LAN IP changes.
  static const Map<String, String> envApiBase = {
    'dev': 'http://192.168.254.12:8000',
    'prod': 'https://darkstorenepal.com',
  };

  static const String _override = String.fromEnvironment('API_BASE');

  /// The raw flavor, e.g. `vendorDev`.
  static String get flavor => appFlavor ?? 'customerProd';

  static AppKind get app {
    final f = flavor.toLowerCase();
    if (f.startsWith('vendor')) return AppKind.vendor;
    if (f.startsWith('rider')) return AppKind.rider;
    return AppKind.customer;
  }

  static String get env => flavor.toLowerCase().endsWith('dev') ? 'dev' : 'prod';

  static bool get isDev => env == 'dev';

  static String get apiBase => _override.isNotEmpty ? _override : envApiBase[env]!;

  static String get appName => switch (app) {
    AppKind.customer => 'DarkStore',
    AppKind.vendor => 'DarkStore Vendor',
    AppKind.rider => 'DarkStore Rider',
  };

  static String webUrl(String path) => '$apiBase$path';
}
