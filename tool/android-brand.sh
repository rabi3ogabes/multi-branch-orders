#!/bin/sh
# Puts the app's Sufra launcher icon and name into its generated Android
# project: android-brand/res is copied over android/app/src/main/res, and
# android-brand/label.txt becomes android:label.
# Usage: sh tool/android-brand.sh apps/customer
set -eu
app_dir="$1"
brand="$app_dir/android-brand"
res="$app_dir/android/app/src/main/res"
manifest="$app_dir/android/app/src/main/AndroidManifest.xml"
[ -d "$brand" ] || { echo "no $brand, nothing to do"; exit 0; }
cp -R "$brand/res/." "$res/"
label=$(head -n 1 "$brand/label.txt")
sed -i.bak "s#android:label=\"[^\"]*\"#android:label=\"$label\"#" "$manifest" && rm -f "$manifest.bak"
grep -n "android:label" "$manifest"
