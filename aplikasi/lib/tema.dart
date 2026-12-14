import 'package:material_ui/material_ui.dart';
import 'package:intl/intl.dart';

/// Warna dan gaya TemanCerita. Satu sumber, dipakai semua layar.
class W {
  static const latar = Color(0xFF0B1330);
  static const permukaan = Color(0xFF152348);
  static const permukaan2 = Color(0xFF1C2C5A);
  static const garis = Color(0xFF2B3D69);
  static const navy = Color(0xFF0F2D8A);
  static const teks = Color(0xFFFFFFFF);
  static const teks2 = Color(0xFFC9D7F5);
  static const redup = Color(0xFF8396C2);
  static const aksen = Color(0xFF8FB6FF);
  static const emas = Color(0xFFF4C86A);
  static const pink = Color(0xFFFF8FAB);
  static const hijau = Color(0xFF5BE0A6);
  static const bahaya = Color(0xFFFF8A8A);
}

ThemeData temaTemanCerita() {
  const skema = ColorScheme.dark(
    primary: Colors.white,
    onPrimary: W.navy,
    secondary: W.aksen,
    surface: W.permukaan,
    onSurface: W.teks,
    error: W.bahaya,
  );
  final dasar = ThemeData(useMaterial3: true, colorScheme: skema, fontFamily: 'DMSans', scaffoldBackgroundColor: W.latar);
  return dasar.copyWith(
    appBarTheme: const AppBarTheme(
      backgroundColor: W.latar,
      foregroundColor: W.teks,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(fontFamily: 'DMSerif', fontSize: 24, color: W.teks),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: const Color(0xFF0E1838),
      indicatorColor: W.aksen.withValues(alpha: .22),
      height: 68,
      labelTextStyle: WidgetStateProperty.resolveWith((s) => TextStyle(
            fontSize: 11.5,
            fontWeight: FontWeight.w700,
            color: s.contains(WidgetState.selected) ? W.teks : W.redup,
          )),
      iconTheme: WidgetStateProperty.resolveWith((s) => IconThemeData(color: s.contains(WidgetState.selected) ? W.teks : W.redup, size: 24)),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: Colors.white,
        foregroundColor: W.navy,
        disabledBackgroundColor: Colors.white24,
        disabledForegroundColor: Colors.white60,
        minimumSize: const Size(48, 50),
        shape: const StadiumBorder(),
        textStyle: const TextStyle(fontFamily: 'DMSans', fontWeight: FontWeight.w800, fontSize: 15.5),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: W.teks,
        side: const BorderSide(color: W.garis, width: 1.2),
        minimumSize: const Size(48, 48),
        shape: const StadiumBorder(),
        textStyle: const TextStyle(fontFamily: 'DMSans', fontWeight: FontWeight.w700, fontSize: 15),
      ),
    ),
    textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(foregroundColor: W.aksen, textStyle: const TextStyle(fontFamily: 'DMSans', fontWeight: FontWeight.w700, fontSize: 14.5))),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: const Color(0xFF101B3F),
      hintStyle: const TextStyle(color: W.redup),
      labelStyle: const TextStyle(color: W.teks2),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: const BorderSide(color: W.garis)),
      enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: const BorderSide(color: W.garis)),
      focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: const BorderSide(color: W.aksen, width: 1.4)),
    ),
    chipTheme: ChipThemeData(
      backgroundColor: W.permukaan,
      selectedColor: Colors.white,
      side: const BorderSide(color: W.garis),
      shape: const StadiumBorder(),
      labelStyle: const TextStyle(fontFamily: 'DMSans', fontWeight: FontWeight.w700, fontSize: 13.5, color: W.teks2),
      secondaryLabelStyle: const TextStyle(fontFamily: 'DMSans', fontWeight: FontWeight.w800, fontSize: 13.5, color: W.navy),
      showCheckmark: false,
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
    ),
    snackBarTheme: const SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: Colors.white,
      contentTextStyle: TextStyle(color: W.navy, fontWeight: FontWeight.w700, fontFamily: 'DMSans'),
    ),
    bottomSheetTheme: const BottomSheetThemeData(backgroundColor: W.permukaan, showDragHandle: true, surfaceTintColor: Colors.transparent),
    dialogTheme: const DialogThemeData(backgroundColor: W.permukaan, surfaceTintColor: Colors.transparent),
    dividerTheme: const DividerThemeData(color: W.garis, space: 1),
  );
}

final _rp = NumberFormat.currency(locale: 'id_ID', symbol: 'Rp', decimalDigits: 0);
String rupiah(num n) => _rp.format(n);

const judul = TextStyle(fontFamily: 'DMSerif', fontSize: 26, color: W.teks, height: 1.15);
const subjudul = TextStyle(fontSize: 14, color: W.teks2, height: 1.5);
