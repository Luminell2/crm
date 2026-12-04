import 'package:flutter/material.dart';

/// Design tokens: "Frost and slate" palette (off-white ground, teal accent),
/// Onest for text and JetBrains Mono for ids, dates and counts. Both fonts
/// are bundled (OFL) so the app never reaches for a font CDN.
abstract final class AppFonts {
  static const sans = 'Onest';
  static const mono = 'JetBrainsMono';
}

/// Colours Material's ColorScheme has no slot for.
@immutable
class CrmColors extends ThemeExtension<CrmColors> {
  const CrmColors({
    required this.card,
    required this.border,
    required this.borderStrong,
    required this.muted,
    required this.success,
    required this.warning,
    required this.danger,
    required this.neutral,
  });

  final Color card;
  final Color border;
  final Color borderStrong;
  final Color muted;
  final Color success;
  final Color warning;
  final Color danger;
  final Color neutral;

  static const light = CrmColors(
    card: Color(0xFFFFFFFF),
    border: Color(0xFFDDE4E7),
    borderStrong: Color(0xFFB4C2C8),
    muted: Color(0xFF5B6E77),
    success: Color(0xFF2F7D4F),
    warning: Color(0xFFA35F00),
    danger: Color(0xFFC0392B),
    neutral: Color(0xFF6B7C85),
  );

  static const dark = CrmColors(
    card: Color(0xFF151D21),
    border: Color(0xFF26333A),
    borderStrong: Color(0xFF3C4E57),
    muted: Color(0xFF93A5AD),
    success: Color(0xFF5DBB84),
    warning: Color(0xFFE0A243),
    danger: Color(0xFFEF6F61),
    neutral: Color(0xFF93A5AD),
  );

  static CrmColors of(BuildContext context) => Theme.of(context).extension<CrmColors>()!;

  @override
  CrmColors copyWith() => this;

  @override
  CrmColors lerp(CrmColors? other, double t) {
    if (other == null) return this;
    Color l(Color a, Color b) => Color.lerp(a, b, t)!;
    return CrmColors(
      card: l(card, other.card),
      border: l(border, other.border),
      borderStrong: l(borderStrong, other.borderStrong),
      muted: l(muted, other.muted),
      success: l(success, other.success),
      warning: l(warning, other.warning),
      danger: l(danger, other.danger),
      neutral: l(neutral, other.neutral),
    );
  }
}

const _radius = 12.0;

ThemeData buildTheme(Brightness brightness) {
  final light = brightness == Brightness.light;
  final c = light ? CrmColors.light : CrmColors.dark;
  final ground = light ? const Color(0xFFF7F9FA) : const Color(0xFF0D1316);
  final surface = light ? const Color(0xFFECF0F2) : const Color(0xFF1B252A);
  final ink = light ? const Color(0xFF1F3038) : const Color(0xFFE5ECEF);
  final accent = light ? const Color(0xFF0D7480) : const Color(0xFF4DB6C1);

  final scheme = ColorScheme.fromSeed(seedColor: const Color(0xFF0D7480), brightness: brightness).copyWith(
    primary: accent,
    onPrimary: light ? Colors.white : const Color(0xFF00262B),
    primaryContainer: light ? const Color(0xFFD5ECEE) : const Color(0xFF0F3A40),
    onPrimaryContainer: light ? const Color(0xFF07434A) : const Color(0xFFBDE7EB),
    secondaryContainer: light ? const Color(0xFFD5ECEE) : const Color(0xFF0F3A40),
    onSecondaryContainer: light ? const Color(0xFF07434A) : const Color(0xFFBDE7EB),
    surface: ground,
    onSurface: ink,
    onSurfaceVariant: c.muted,
    surfaceContainerLowest: c.card,
    surfaceContainerLow: c.card,
    surfaceContainer: surface,
    surfaceContainerHigh: surface,
    surfaceContainerHighest: surface,
    outline: c.borderStrong,
    outlineVariant: c.border,
    error: c.danger,
  );

  final base = ThemeData(useMaterial3: true, colorScheme: scheme, fontFamily: AppFonts.sans, brightness: brightness);
  final text = base.textTheme.apply(bodyColor: ink, displayColor: ink);

  OutlineInputBorder border(Color color, [double width = 1]) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(10),
    borderSide: BorderSide(color: color, width: width),
  );

  // Buttons dip slightly while pressed; hover tints come from the overlay.
  final buttonShape = WidgetStatePropertyAll(RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)));
  const buttonPadding = WidgetStatePropertyAll(EdgeInsets.symmetric(horizontal: 18, vertical: 14));
  const buttonSize = WidgetStatePropertyAll(Size(64, 48));
  const buttonText = WidgetStatePropertyAll(
    TextStyle(fontFamily: AppFonts.sans, fontWeight: FontWeight.w500, fontSize: 15),
  );

  return base.copyWith(
    scaffoldBackgroundColor: ground,
    extensions: [c],
    textTheme: text.copyWith(
      headlineMedium: text.headlineMedium?.copyWith(fontWeight: FontWeight.w600, letterSpacing: -0.8, height: 1.15),
      headlineSmall: text.headlineSmall?.copyWith(fontWeight: FontWeight.w600, letterSpacing: -0.5, height: 1.2),
      titleLarge: text.titleLarge?.copyWith(fontWeight: FontWeight.w600, letterSpacing: -0.3),
      titleMedium: text.titleMedium?.copyWith(fontWeight: FontWeight.w600, letterSpacing: -0.1, height: 1.3),
      titleSmall: text.titleSmall?.copyWith(fontWeight: FontWeight.w600),
      bodyLarge: text.bodyLarge?.copyWith(height: 1.5),
      bodyMedium: text.bodyMedium?.copyWith(height: 1.45),
      bodySmall: text.bodySmall?.copyWith(color: c.muted, height: 1.4),
      labelLarge: text.labelLarge?.copyWith(fontWeight: FontWeight.w500),
      labelMedium: text.labelMedium?.copyWith(fontWeight: FontWeight.w500, color: c.muted),
    ),
    appBarTheme: AppBarTheme(
      backgroundColor: ground,
      surfaceTintColor: Colors.transparent,
      foregroundColor: ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleSpacing: 20,
      // Explicit size: the theme's text styles only get their sizes when localized.
      titleTextStyle: TextStyle(
        fontFamily: AppFonts.sans,
        fontSize: 21,
        fontWeight: FontWeight.w600,
        letterSpacing: -0.5,
        color: ink,
      ),
      shape: Border(bottom: BorderSide(color: c.border)),
    ),
    cardTheme: CardThemeData(
      color: c.card,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(_radius),
        side: BorderSide(color: c.border),
      ),
    ),
    dividerTheme: DividerThemeData(color: c.border, thickness: 1, space: 1),
    filledButtonTheme: FilledButtonThemeData(
      style: ButtonStyle(shape: buttonShape, padding: buttonPadding, textStyle: buttonText, minimumSize: buttonSize),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: ButtonStyle(
        shape: buttonShape,
        padding: buttonPadding,
        textStyle: buttonText,
        minimumSize: buttonSize,
        foregroundColor: WidgetStatePropertyAll(ink),
        side: WidgetStateProperty.resolveWith(
          (s) => BorderSide(color: s.contains(WidgetState.hovered) ? c.borderStrong : c.border),
        ),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: ButtonStyle(shape: buttonShape, textStyle: buttonText),
    ),
    segmentedButtonTheme: SegmentedButtonThemeData(
      style: ButtonStyle(
        shape: buttonShape,
        textStyle: const WidgetStatePropertyAll(
          TextStyle(fontFamily: AppFonts.sans, fontWeight: FontWeight.w500, fontSize: 14),
        ),
        side: WidgetStatePropertyAll(BorderSide(color: c.border)),
        backgroundColor: WidgetStateProperty.resolveWith(
          (s) => s.contains(WidgetState.selected) ? scheme.primaryContainer : c.card,
        ),
        foregroundColor: WidgetStateProperty.resolveWith(
          (s) => s.contains(WidgetState.selected) ? scheme.onPrimaryContainer : ink,
        ),
      ),
    ),
    chipTheme: ChipThemeData(
      backgroundColor: c.card,
      selectedColor: scheme.primaryContainer,
      side: BorderSide(color: c.border),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
      labelStyle: TextStyle(fontFamily: AppFonts.sans, fontWeight: FontWeight.w500, fontSize: 13, color: ink),
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
      showCheckmark: false,
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: c.card,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      border: border(c.border),
      enabledBorder: border(c.border),
      focusedBorder: border(accent, 1.5),
      errorBorder: border(c.danger),
      focusedErrorBorder: border(c.danger, 1.5),
      labelStyle: TextStyle(color: c.muted),
      hintStyle: TextStyle(color: c.muted),
    ),
    tabBarTheme: TabBarThemeData(
      labelColor: ink,
      unselectedLabelColor: c.muted,
      indicatorColor: accent,
      indicatorSize: TabBarIndicatorSize.label,
      dividerColor: Colors.transparent,
      labelStyle: const TextStyle(fontFamily: AppFonts.sans, fontWeight: FontWeight.w600, fontSize: 15),
      unselectedLabelStyle: const TextStyle(fontFamily: AppFonts.sans, fontWeight: FontWeight.w500, fontSize: 15),
      tabAlignment: TabAlignment.start,
      // The default grey hover block reads as a selected tab on desktop.
      overlayColor: const WidgetStatePropertyAll(Colors.transparent),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: c.card,
      surfaceTintColor: Colors.transparent,
      indicatorColor: scheme.primaryContainer,
      height: 68,
      labelTextStyle: WidgetStateProperty.resolveWith(
        (s) => TextStyle(
          fontFamily: AppFonts.sans,
          fontSize: 12,
          fontWeight: s.contains(WidgetState.selected) ? FontWeight.w600 : FontWeight.w500,
          color: s.contains(WidgetState.selected) ? ink : c.muted,
        ),
      ),
    ),
    navigationRailTheme: NavigationRailThemeData(
      backgroundColor: c.card,
      indicatorColor: scheme.primaryContainer,
      selectedLabelTextStyle: TextStyle(fontFamily: AppFonts.sans, fontWeight: FontWeight.w600, color: ink),
      unselectedLabelTextStyle: TextStyle(fontFamily: AppFonts.sans, fontWeight: FontWeight.w500, color: c.muted),
    ),
    floatingActionButtonTheme: FloatingActionButtonThemeData(
      backgroundColor: accent,
      foregroundColor: scheme.onPrimary,
      elevation: 2,
      hoverElevation: 4,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
    ),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: ink,
      contentTextStyle: TextStyle(fontFamily: AppFonts.sans, color: ground),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
    ),
    badgeTheme: BadgeThemeData(
      backgroundColor: c.danger,
      textStyle: const TextStyle(fontFamily: AppFonts.mono, fontSize: 10, fontWeight: FontWeight.w500),
    ),
    progressIndicatorTheme: ProgressIndicatorThemeData(color: accent, linearTrackColor: c.border),
    listTileTheme: ListTileThemeData(iconColor: c.muted),
    popupMenuTheme: PopupMenuThemeData(
      color: c.card,
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(10),
        side: BorderSide(color: c.border),
      ),
    ),
  );
}

/// Ids, dates and counters: tabular mono so columns of numbers line up.
TextStyle monoStyle(BuildContext context, {double size = 12.5, Color? color, FontWeight weight = FontWeight.w400}) =>
    TextStyle(
      fontFamily: AppFonts.mono,
      fontSize: size,
      fontWeight: weight,
      color: color ?? CrmColors.of(context).muted,
      letterSpacing: -0.2,
    );

/// Dates and times next to words: Onest with tabular figures, so Cyrillic
/// stays in the text face while digits still line up.
TextStyle metaStyle(BuildContext context, {double size = 13, Color? color, FontWeight weight = FontWeight.w400}) =>
    TextStyle(
      fontFamily: AppFonts.sans,
      fontSize: size,
      fontWeight: weight,
      color: color ?? CrmColors.of(context).muted,
      fontFeatures: const [FontFeature.tabularFigures()],
    );
