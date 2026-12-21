plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

android {
    namespace = "com.i9computech.guardiao"
    compileSdk = 34

    defaultConfig {
        applicationId = "com.i9computech.guardiao"
        minSdk = 26
        targetSdk = 34
        versionCode = 13
        versionName = "3.1"
    }

    signingConfigs {
        create("release") {
            // Chave fixa para que as atualizações instalem por cima da versão anterior.
            // Mantenha o repositório PRIVADO ou troque a chave (veja LEIA-ME).
            storeFile = file("guardiao.jks")
            storePassword = "guardiao123"
            keyAlias = "guardiao"
            keyPassword = "guardiao123"
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = signingConfigs.getByName("release")
        }
        debug {
            signingConfig = signingConfigs.getByName("release")
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    lint {
        abortOnError = false
        checkReleaseBuilds = false
    }
    kotlinOptions {
        jvmTarget = "17"
    }
}

dependencies {
    // Sem bibliotecas externas: só a API do Android.
}
