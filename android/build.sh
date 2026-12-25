#!/usr/bin/env bash
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export ANDROID_HOME="${ANDROID_HOME:-$HOME/Android/sdk}"
export JAVA_HOME="${JAVA_HOME:-/usr/lib/jvm/java-17-openjdk-amd64}"

[ -d "$ANDROID_HOME" ] || { echo "Android SDK not found. Set ANDROID_HOME." >&2; exit 1; }
[ -x "$JAVA_HOME/bin/java" ] || { echo "JDK 17 not found. Set JAVA_HOME." >&2; exit 1; }

cd "$here"
trap './gradlew --stop >/dev/null 2>&1 || true' EXIT
./gradlew :app:testDebugUnitTest :app:assembleRelease

mkdir -p dist
cp app/build/outputs/apk/release/app-release.apk dist/E-Skwela.apk
tools="$(ls -d "$ANDROID_HOME"/build-tools/* | sort -V | tail -1)"
"$tools/apksigner" verify --min-sdk-version 26 dist/E-Skwela.apk

echo "Built $here/dist/E-Skwela.apk"
stat -c '%s bytes' dist/E-Skwela.apk
sha256sum dist/E-Skwela.apk | cut -d' ' -f1
