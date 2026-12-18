#!/usr/bin/env sh
# Turns on core library desugaring in a generated Android app (flutter_local_notifications
# needs it) and compiles against Android API 37 or later (the notification and permission
# plugins require it; targetSdk and minSdk are unchanged). The build file itself comes from `flutter create`, so it always matches the
# installed Flutter and Android Gradle Plugin. Safe to run twice.
# Usage: tool/android-desugar.sh apps/driver
set -eu
file="$1/android/app/build.gradle.kts"
[ -f "$file" ] || { echo "missing $file: run 'melos run platforms' first" >&2; exit 1; }

if ! grep -q "isCoreLibraryDesugaringEnabled" "$file"; then
  grep -q "targetCompatibility" "$file" || { echo "no compileOptions block in $file" >&2; exit 1; }
  sed -i 's/^\(\s*\)targetCompatibility\(.*\)$/\1targetCompatibility\2\n\1isCoreLibraryDesugaringEnabled = true/' "$file"
fi

if grep -q "compileSdk = flutter.compileSdkVersion" "$file"; then
  sed -i 's/compileSdk = flutter.compileSdkVersion/compileSdk = maxOf(flutter.compileSdkVersion, 37)/' "$file"
fi

if ! grep -q "desugar_jdk_libs" "$file"; then
  printf '\ndependencies {\n    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")\n}\n' >> "$file"
fi

grep -n "compileSdk\|isCoreLibraryDesugaringEnabled\|desugar_jdk_libs" "$file"
