import java.util.Properties

plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.android)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.kotlin.serialization)
}

// The ERP server the app talks to. Set it in ims-app/local.properties or with
// -PimsApiBaseUrl=https://.../ ; it is not hard-coded so no domain lives in git.
val imsApiBaseUrl: String = (project.findProperty("imsApiBaseUrl") as String?)
    ?: run {
        val f = rootProject.file("local.properties")
        if (f.exists()) {
            f.readLines().firstOrNull { it.startsWith("imsApiBaseUrl=") }?.substringAfter("=")?.trim()
        } else null
    }
    ?: ""

// Release signing: the key and passwords live ONLY on the owner's PC, never in git.
// First choice: environment variables KEYSTORE_PATH, KEYSTORE_PASSWORD, KEY_ALIAS, KEY_PASSWORD
// (release.ps1 loads them from ims-app/release.env). Fallback: ims-app/keystore.properties.
// With neither, release builds are unsigned.
val keystoreProps = Properties()
rootProject.file("keystore.properties").takeIf { it.exists() }?.inputStream()?.use { keystoreProps.load(it) }
val envKeystorePath: String? = System.getenv("KEYSTORE_PATH")?.takeIf { it.isNotBlank() }

// versionCode comes from VERSION_CODE (set by release.ps1 to the next GitHub release number); 1 otherwise.
val envVersionCode: Int = System.getenv("VERSION_CODE")?.toIntOrNull() ?: 1

// The GitHub repository whose latest release the in-app updater checks ("owner/name").
// A public repository that holds only the APKs (the ERP repository is private, and phones cannot read
// a private repository's releases). UPDATE_REPO (env or -PupdateRepo) overrides it.
val updateRepo: String = System.getenv("UPDATE_REPO")?.takeIf { it.isNotBlank() }
    ?: (project.findProperty("updateRepo") as String?)
    ?: "bhd4232/zamzam-one-releases"

android {
    namespace = "com.zamzamint.ims"
    compileSdk = 36

    defaultConfig {
        // Owner decision 2026-12-09 (CONTEXT.md §6): universal company package for ZamZam International.
        applicationId = "com.zamzamint.app"
        minSdk = 26
        targetSdk = 35
        versionCode = envVersionCode
        versionName = "0.1.0"
        buildConfigField("String", "API_BASE_URL", "\"$imsApiBaseUrl\"")
        buildConfigField("String", "UPDATE_REPO", "\"$updateRepo\"")
    }

    signingConfigs {
        if (envKeystorePath != null) {
            create("release") {
                storeFile = file(envKeystorePath)
                storePassword = System.getenv("KEYSTORE_PASSWORD")
                keyAlias = System.getenv("KEY_ALIAS")
                keyPassword = System.getenv("KEY_PASSWORD")
            }
        } else if (keystoreProps.containsKey("storeFile")) {
            create("release") {
                storeFile = rootProject.file(keystoreProps.getProperty("storeFile"))
                storePassword = keystoreProps.getProperty("storePassword")
                keyAlias = keystoreProps.getProperty("keyAlias")
                keyPassword = keystoreProps.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        debug {
            // Debug builds only: lets the team look at the screens with sample numbers before the API exists.
            buildConfigField("boolean", "SAMPLE_MODE", "true")
        }
        release {
            buildConfigField("boolean", "SAMPLE_MODE", "false")
            signingConfigs.findByName("release")?.let { signingConfig = it }
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

kotlin {
    // Builds with whatever JDK runs Gradle (21 here) and emits Java 17 bytecode.
    compilerOptions { jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17) }
}

dependencies {
    implementation(platform(libs.firebase.bom))
    implementation(libs.firebase.messaging)
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.activity.compose)
    implementation(libs.androidx.navigation.compose)
    implementation(libs.androidx.datastore.preferences)
    implementation(libs.androidx.lifecycle.viewmodel.compose)
    implementation(libs.androidx.lifecycle.runtime.compose)

    implementation(platform(libs.compose.bom))
    implementation(libs.compose.ui)
    implementation(libs.compose.foundation)
    implementation(libs.compose.material3)
    implementation(libs.compose.material.icons)
    implementation(libs.compose.ui.tooling.preview)
    debugImplementation(libs.compose.ui.tooling)

    implementation(libs.kotlinx.coroutines.android)
    implementation(libs.kotlinx.serialization.json)
    implementation(libs.retrofit.core)
    implementation(libs.retrofit.converter.kotlinx)
    implementation(libs.okhttp)
    implementation(libs.mlkit.document.scanner)

    testImplementation("junit:junit:4.13.2")
}

// Firebase starts only when the owner's google-services.json (same Firebase project as the ERP app) is in ims-app/app/.
// It is git-ignored; without it the app builds and runs, just without push.
if (file("google-services.json").exists()) apply(plugin = "com.google.gms.google-services")
