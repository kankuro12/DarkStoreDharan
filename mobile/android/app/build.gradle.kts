plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

android {
    namespace = "com.darkstorenepal.darkstore"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // TODO: Specify your own unique Application ID (https://developer.android.com/studio/build/application-id.html).
        applicationId = "com.darkstorenepal.darkstore"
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

    // Two flavor dimensions, combined as --flavor <app><Env>, e.g. customerProd, vendorDev, riderProd.
    //   app: customer / vendor / rider  -> three separate Play Store apps, each with its own application id
    //   env: dev  -> LAN server, plain http allowed, installs beside the live app with a " Dev" name
    //        prod -> https://darkstorenepal.com
    // The API address for each env lives in lib/config.dart; the default flavor is in pubspec.yaml.
    buildFeatures {
        resValues = true // per-variant app_name below
    }

    flavorDimensions += listOf("app", "env")
    productFlavors {
        create("customer") {
            dimension = "app" // com.darkstorenepal.darkstore (the existing store listing)
        }
        create("vendor") {
            dimension = "app"
            applicationIdSuffix = ".vendor"
        }
        create("rider") {
            dimension = "app"
            applicationIdSuffix = ".rider"
        }
        create("dev") {
            dimension = "env"
            applicationIdSuffix = ".dev"
            versionNameSuffix = "-dev"
        }
        create("prod") {
            dimension = "env"
        }
    }

    buildTypes {
        release {
            // TODO: Add your own signing config for the release build.
            // Signing with the debug keys for now, so `flutter run --release` works.
            signingConfig = signingConfigs.getByName("debug")
        }
    }
}

// Launcher name per app, with " Dev" on LAN builds so they're easy to tell apart on the phone.
androidComponents {
    onVariants { variant ->
        val flavors = variant.productFlavors.toMap()
        val base = when (flavors["app"]) {
            "vendor" -> "DarkStore Vendor"
            "rider" -> "DarkStore Rider"
            else -> "DarkStore"
        }
        val name = if (flavors["env"] == "dev") "$base Dev" else base
        variant.resValues.put(variant.makeResValueKey("string", "app_name"), com.android.build.api.variant.ResValue(name, null))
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
