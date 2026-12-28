#!/bin/sh
# Puts the app's Sufra launcher icon and name into its generated Android
# project: android-brand/res is copied over android/app/src/main/res, and
# android-brand/label.txt (and label_ar.txt) become the app's name. When the app switches
# icons for events (android-brand/icons.txt), its MainActivity and one
# launcher alias per icon are added too. Pushes that Android shows by itself get
# the status-bar mark (drawable/ic_stat_sufra) in the brand colour, and go to
# the notification channel named in android-brand/channel.txt, which the app
# creates itself.
# Usage: sh tool/android-brand.sh apps/customer
set -eu
app_dir="$1"
brand="$app_dir/android-brand"
android="$app_dir/android/app/src/main"
[ -d "$brand" ] || { echo "no $brand, nothing to do"; exit 0; }
cp -R "$brand/res/." "$android/res/"
label=$(head -n 1 "$brand/label.txt")
mkdir -p "$android/res/values"
cat > "$android/res/values/app_name.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<resources>
    <string name="app_name">$label</string>
</resources>
XML
if [ -f "$brand/label_ar.txt" ]; then
  mkdir -p "$android/res/values-ar"
  label_ar=$(head -n 1 "$brand/label_ar.txt")
  cat > "$android/res/values-ar/app_name.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<resources>
    <string name="app_name">$label_ar</string>
</resources>
XML
fi
sed -i.bak 's#android:label="[^"]*"#android:label="@string/app_name"#' "$android/AndroidManifest.xml" && rm -f "$android/AndroidManifest.xml.bak"
if [ -f "$android/res/drawable/ic_stat_sufra.xml" ] && ! grep -q "default_notification_icon" "$android/AndroidManifest.xml"; then
  sed -i.bak 's#</application>#    <meta-data android:name="com.google.firebase.messaging.default_notification_icon" android:resource="@drawable/ic_stat_sufra" />\
        <meta-data android:name="com.google.firebase.messaging.default_notification_color" android:resource="@color/notification_accent" />\
    </application>#' "$android/AndroidManifest.xml" && rm -f "$android/AndroidManifest.xml.bak"
fi
if [ -f "$brand/channel.txt" ] && ! grep -q "default_notification_channel_id" "$android/AndroidManifest.xml"; then
  channel=$(head -n 1 "$brand/channel.txt" | tr -d '\r')
  sed -i.bak "s#</application>#    <meta-data android:name=\"com.google.firebase.messaging.default_notification_channel_id\" android:value=\"$channel\" />\\
    </application>#" "$android/AndroidManifest.xml" && rm -f "$android/AndroidManifest.xml.bak"
fi
if [ -f "$brand/icons.txt" ]; then
  activity=$(find "$android/kotlin" -name MainActivity.kt | head -n 1)
  cp "$brand/kotlin/MainActivity.kt" "$activity"
  python3 tool/android_icon_aliases.py "$app_dir"
fi
grep -n "android:label\|activity-alias\|default_notification" "$android/AndroidManifest.xml"
