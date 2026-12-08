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

android {
    namespace = "com.zamzamint.ims"
    compileSdk = 36

    defaultConfig {
        // Provisional id: the Play Store name and package are still the owner's decision (CONTEXT.md §5).
        applicationId = "com.zamzamint.invest"
        minSdk = 26
        targetSdk = 35
        versionCode = 1
        versionName = "0.1.0"
        buildConfigField("String", "API_BASE_URL", "\"$imsApiBaseUrl\"")
    }

    buildTypes {
        debug {
            // Debug builds only: lets the team look at the screens with sample numbers before the API exists.
            buildConfigField("boolean", "SAMPLE_MODE", "true")
        }
        release {
            buildConfigField("boolean", "SAMPLE_MODE", "false")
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
