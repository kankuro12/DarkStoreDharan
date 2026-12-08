import 'package:flutter/material.dart';

/// Minimal palette: white paper, one ink, one grey for wells/fields, a hairline.
/// Amber is reserved for the bolt mark and the bag count — nowhere else.
class AppColors {
  static const ink = Color(0xFF1C1D1F);
  static const inkMuted = Color(0xFF8A8F98);
  static const paper = Colors.white;
  static const field = Color(0xFFF4F4F5);
  static const line = Color(0xFFEDEDF0);
  static const amber = Color(0xFFF2B200);
  static const success = Color(0xFF2E7D4F);
  static const warning = Color(0xFFB86E00);
  static const error = Color(0xFFD93025);

  // Aliases kept so call sites read naturally.
  static const bg = paper;
  static const surface = paper;
  static const border = line;
}

class AppText {
  static const display = TextStyle(fontSize: 30, fontWeight: FontWeight.w700, height: 1.1, letterSpacing: -0.8, color: AppColors.ink);
  static const title = TextStyle(fontSize: 20, fontWeight: FontWeight.w700, letterSpacing: -0.3, color: AppColors.ink);
  static const heading = TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: AppColors.ink);
  static const body = TextStyle(fontSize: 15, height: 1.45, color: AppColors.ink);
  static const small = TextStyle(fontSize: 13, color: AppColors.inkMuted);
  static const price = TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.ink);
}

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: AppColors.ink,
    primary: AppColors.ink,
    onPrimary: Colors.white,
    secondary: AppColors.ink,
    surface: AppColors.paper,
    error: AppColors.error,
  ).copyWith(surfaceTint: Colors.transparent);

  final base = ThemeData(useMaterial3: true, colorScheme: scheme, splashFactory: InkSparkle.splashFactory);
  final pill = RoundedRectangleBorder(borderRadius: BorderRadius.circular(100));

  return base.copyWith(
    scaffoldBackgroundColor: AppColors.paper,
    dividerTheme: const DividerThemeData(color: AppColors.line, thickness: 1, space: 1),
    appBarTheme: const AppBarTheme(
      backgroundColor: AppColors.paper,
      foregroundColor: AppColors.ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(color: AppColors.ink, fontSize: 17, fontWeight: FontWeight.w600),
    ),
    textTheme: base.textTheme.apply(bodyColor: AppColors.ink, displayColor: AppColors.ink),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: AppColors.ink,
        foregroundColor: Colors.white,
        disabledBackgroundColor: AppColors.field,
        disabledForegroundColor: AppColors.inkMuted,
        minimumSize: const Size(48, 54),
        elevation: 0,
        shape: pill,
        textStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: AppColors.ink,
        minimumSize: const Size(48, 50),
        side: const BorderSide(color: AppColors.line),
        shape: pill,
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: AppColors.ink,
        textStyle: const TextStyle(fontWeight: FontWeight.w600),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: AppColors.field,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      labelStyle: const TextStyle(color: AppColors.inkMuted),
      floatingLabelStyle: const TextStyle(color: AppColors.ink),
      hintStyle: const TextStyle(color: AppColors.inkMuted),
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide.none),
      enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide.none),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: AppColors.ink, width: 1.2),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: AppColors.error, width: 1.2),
      ),
      focusedErrorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: AppColors.error, width: 1.2),
      ),
    ),
    listTileTheme: const ListTileThemeData(contentPadding: EdgeInsets.zero, iconColor: AppColors.ink),
    chipTheme: base.chipTheme.copyWith(
      backgroundColor: AppColors.paper,
      selectedColor: AppColors.ink,
      side: const BorderSide(color: AppColors.line),
      shape: pill,
      labelStyle: const TextStyle(color: AppColors.ink, fontWeight: FontWeight.w500),
      secondaryLabelStyle: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600),
      showCheckmark: false,
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: AppColors.paper,
      elevation: 0,
      height: 64,
      indicatorColor: Colors.transparent,
      iconTheme: WidgetStateProperty.resolveWith(
        (s) => IconThemeData(color: s.contains(WidgetState.selected) ? AppColors.ink : AppColors.inkMuted, size: 24),
      ),
      labelTextStyle: WidgetStateProperty.resolveWith(
        (s) => TextStyle(
          fontSize: 12,
          fontWeight: s.contains(WidgetState.selected) ? FontWeight.w600 : FontWeight.w500,
          color: s.contains(WidgetState.selected) ? AppColors.ink : AppColors.inkMuted,
        ),
      ),
    ),
    radioTheme: RadioThemeData(fillColor: WidgetStateProperty.all(AppColors.ink)),
    progressIndicatorTheme: const ProgressIndicatorThemeData(color: AppColors.ink, linearTrackColor: AppColors.line),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: AppColors.ink,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: AppColors.paper,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
    ),
    bottomSheetTheme: const BottomSheetThemeData(backgroundColor: AppColors.paper, surfaceTintColor: Colors.transparent),
  );
}

String rs(num amount) {
  final whole = amount == amount.roundToDouble();
  final s = whole ? amount.round().toString() : amount.toStringAsFixed(2);
  final parts = s.split('.');
  final buf = StringBuffer();
  final digits = parts[0];
  for (var i = 0; i < digits.length; i++) {
    if (i > 0 && (digits.length - i) % 3 == 0 && digits[i - 1] != '-') buf.write(',');
    buf.write(digits[i]);
  }
  return 'Rs ${buf.toString()}${parts.length > 1 ? '.${parts[1]}' : ''}';
}

String humanize(String value) {
  if (value.isEmpty) return value;
  final s = value.replaceAll('_', ' ');
  return s[0].toUpperCase() + s.substring(1);
}
