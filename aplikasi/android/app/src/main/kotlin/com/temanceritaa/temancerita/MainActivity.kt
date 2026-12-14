package com.temanceritaa.temancerita

import android.app.PictureInPictureParams
import android.content.res.Configuration
import android.os.Build
import android.util.Rational
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

/**
 * Jendela untuk layar panggilan (14 Des 2026):
 *  - "jendelaKecil": masuk ke picture-in-picture, video call tetap jalan
 *    di jendela kecil yang bisa digeser di atas aplikasi apa pun.
 *  - "otomatis": selama video call, tombol Home / pindah aplikasi langsung
 *    mengecilkan panggilan, bukan menyembunyikannya.
 *  - "layarKunci": tampil di atas layar kunci dan menyalakan layar, hanya
 *    selama layar panggilan terbuka, supaya chat tidak pernah terlihat
 *    tanpa membuka kunci HP.
 * Perubahan keadaan jendela kecil dikabarkan ke Flutter lewat "berubah".
 */
class MainActivity : FlutterActivity() {
    private var saluran: MethodChannel? = null
    private var otomatis = false
    private var rasio = Rational(9, 16)

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        val ch = MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "temancerita/jendela")
        saluran = ch
        ch.setMethodCallHandler { call, result ->
            when (call.method) {
                "bisa" -> result.success(Build.VERSION.SDK_INT >= Build.VERSION_CODES.O &&
                    packageManager.hasSystemFeature("android.software.picture_in_picture"))
                "jendelaKecil" -> {
                    aturRasio(call.argument<Int>("lebar"), call.argument<Int>("tinggi"))
                    result.success(masukJendelaKecil())
                }
                "otomatis" -> {
                    otomatis = call.argument<Boolean>("nyala") == true
                    aturRasio(call.argument<Int>("lebar"), call.argument<Int>("tinggi"))
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                        try { setPictureInPictureParams(parameter()) } catch (e: Exception) {}
                    }
                    result.success(true)
                }
                "layarKunci" -> {
                    val nyala = call.argument<Boolean>("nyala") == true
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
                        setShowWhenLocked(nyala)
                        setTurnScreenOn(nyala)
                    }
                    result.success(true)
                }
                else -> result.notImplemented()
            }
        }
    }

    private fun aturRasio(lebar: Int?, tinggi: Int?) {
        if (lebar != null && tinggi != null && lebar > 0 && tinggi > 0) {
            // Android membatasi rasio jendela kecil antara 1:2.39 dan 2.39:1.
            val r = lebar.toDouble() / tinggi.toDouble()
            rasio = when {
                r < 0.42 -> Rational(42, 100)
                r > 2.39 -> Rational(239, 100)
                else -> Rational(lebar, tinggi)
            }
        }
    }

    private fun parameter(): PictureInPictureParams {
        val b = PictureInPictureParams.Builder().setAspectRatio(rasio)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            b.setAutoEnterEnabled(otomatis)
            b.setSeamlessResizeEnabled(true)
        }
        return b.build()
    }

    private fun masukJendelaKecil(): Boolean {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return false
        return try { enterPictureInPictureMode(parameter()) } catch (e: Exception) { false }
    }

    /** Android 8-11 belum punya auto-enter, jadi tombol Home ditangkap di sini. */
    override fun onUserLeaveHint() {
        super.onUserLeaveHint()
        if (otomatis && Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && Build.VERSION.SDK_INT < Build.VERSION_CODES.S) {
            masukJendelaKecil()
        }
    }

    override fun onPictureInPictureModeChanged(isInPictureInPictureMode: Boolean, newConfig: Configuration) {
        super.onPictureInPictureModeChanged(isInPictureInPictureMode, newConfig)
        saluran?.invokeMethod("berubah", isInPictureInPictureMode)
    }
}
