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

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.5")
}
