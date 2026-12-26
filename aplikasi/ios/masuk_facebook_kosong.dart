/// Pengganti lib/masuk_facebook.dart di build iPhone (lihat ios/siapkan.sh):
/// SDK Facebook tidak ikut, jadi tidak ada data yang dikirim ke Meta dan
/// aplikasi tidak perlu menampilkan izin pelacakan.
const facebookDiBuild = false;

Future<String?> tokenFacebook() async => null;
