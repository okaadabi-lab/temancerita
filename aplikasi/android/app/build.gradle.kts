import java.util.Properties
import java.io.FileInputStream

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
    id("com.google.gms.google-services")
}

val kunciProps = Properties()
// Kunci tanda tangan TIDAK ikut di repo. Taruh key.properties di folder android/
// (sudah di-.gitignore) atau arahkan variabel TC_KEYSTORE ke berkasnya.
val kunciFile = listOf(System.getenv("TC_KEYSTORE"), "/home/claude/app/kunci/keystore.properties")
    .filterNotNull().map { file(it) }.firstOrNull { it.exists() } ?: rootProject.file("key.properties")
if (kunciFile.exists()) { kunciProps.load(FileInputStream(kunciFile)) }

android {
    namespace = "com.temanceritaa.temancerita"
    compileSdk = 37
    ndkVersion = flutter.ndkVersion

    buildFeatures {
        resValues = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        // TODO: Specify your own unique Application ID (https://developer.android.com/studio/build/application-id.html).
        applicationId = "com.temanceritaa.app"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName

        /* Facebook Login (15 Des 2026). Nilainya publik (App ID dan Client
           Token memang tertanam di setiap aplikasi yang memakai Facebook
           Login), tapi tetap diisi dari GitHub, bukan ditulis di repo.
           Kosong: SDK Facebook tidak aktif dan tombolnya disembunyikan. */
        val fbId = (System.getenv("TC_FB_APP_ID") ?: "").trim()
        val fbToken = (System.getenv("TC_FB_CLIENT_TOKEN") ?: "").trim()
        resValue("string", "facebook_app_id", fbId)
        resValue("string", "facebook_client_token", fbToken)
        resValue("string", "fb_login_protocol_scheme", if (fbId.isEmpty()) "fbtidakaktif" else "fb$fbId")
    }

    signingConfigs {
        if (kunciProps.isNotEmpty()) create("release") {
            storeFile = file(kunciProps["storeFile"] as String)
            storePassword = kunciProps["storePassword"] as String
            keyAlias = kunciProps["keyAlias"] as String
            keyPassword = kunciProps["keyPassword"] as String
        }
    }

    /* Ekstensi Agora yang tidak dipakai (bibir, wajah, latar virtual, AV1,
       audio spasial, dll). Menurut dokumentasi Agora semuanya opsional;
       membuangnya memangkas puluhan MB dari ukuran aplikasi. */
    packaging {
        jniLibs {
            excludes += listOf(
                "**/libagora_lip_sync_extension.so",
                "**/libagora_clear_vision_extension.so",
                "**/libagora_spatial_audio_extension.so",
                "**/libagora_face_capture_extension.so",
                "**/libagora_face_detection_extension.so",
                "**/libagora_segmentation_extension.so",
                "**/libagora_audio_beauty_extension.so",
                "**/libagora_content_inspect_extension.so",
                "**/libagora_video_quality_analyzer_extension.so",
                "**/libagora_video_av1_encoder_extension.so",
                "**/libagora_screen_capture_extension.so",
            )
        }
    }

    /* Dua varian (11 Des 2026):
       asli  com.temanceritaa.app      "TemanCerita"      -> temanceritaa.com
       uji   com.temanceritaa.app.uji  "TemanCerita UJI"  -> uji.temanceritaa.com
       ID berbeda membuat keduanya bisa terpasang bersamaan di satu HP dengan
       data (login, kunci, cache) yang terpisah. Alamat server dipaksa sesuai
       varian di lib/api.dart dan diperiksa lagi oleh workflow build. */
    flavorDimensions += "server"
    productFlavors {
        create("asli") {
            dimension = "server"
            resValue("string", "app_name", "TemanCerita")
        }
        create("uji") {
            dimension = "server"
            applicationIdSuffix = ".uji"
            versionNameSuffix = "-uji"
            resValue("string", "app_name", "TemanCerita UJI")
        }
    }

    buildTypes {
        release {
            signingConfig = signingConfigs.findByName("release") ?: signingConfigs.getByName("debug")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

/* Firebase varian uji WAJIB dari proyek Firebase staging sendiri
   (android/app/src/uji/google-services.json, diisi workflow dari secret
   TC_UJI_GOOGLE_SERVICES). Konfigurasi produksi tidak pernah dipakai untuk
   varian uji. Kalau berkasnya belum ada, langkah google-services varian uji
   dilewati: aplikasi uji tetap jalan, hanya push notifikasinya mati. */
val firebaseUji = file("src/uji/google-services.json").exists()
tasks.configureEach {
    if (!firebaseUji && name.startsWith("process") && name.contains("Uji") && name.endsWith("GoogleServices")) {
        enabled = false
    }
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.5")
}
