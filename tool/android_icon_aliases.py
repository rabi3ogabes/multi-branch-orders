"""Gives an app one launcher entry per icon listed in android-brand/icons.txt.

MainActivity loses its own launcher filter; each icon becomes an activity
alias pointing at it ("IconDefault", "IconNationalDay"...). Only the default
is enabled at install; the app switches them at run time.
Usage: python3 tool/android_icon_aliases.py apps/customer
"""
import re
import sys
from pathlib import Path

app = Path(sys.argv[1])
icons = [line.strip() for line in (app / 'android-brand/icons.txt').read_text().splitlines() if line.strip()]
manifest = app / 'android/app/src/main/AndroidManifest.xml'
xml = manifest.read_text()

if 'android:name=".IconDefault"' in xml:
    print('aliases already there')
    sys.exit(0)

# Drop the launcher filter from MainActivity (the aliases carry it now).
launcher = re.compile(r'\s*<intent-filter>\s*<action android:name="android.intent.action.MAIN"\s*/>\s*'
                      r'<category android:name="android.intent.category.LAUNCHER"\s*/>\s*</intent-filter>')
xml, removed = launcher.subn('', xml, count=1)
if removed != 1:
    sys.exit('could not find the launcher intent filter in ' + str(manifest))


def alias_name(icon: str) -> str:
    return 'Icon' + ''.join(part.capitalize() for part in icon.split('_'))


aliases = ''.join(f'''
        <activity-alias
            android:name=".{alias_name(icon)}"
            android:targetActivity=".MainActivity"
            android:enabled="{'true' if icon == 'default' else 'false'}"
            android:exported="true"
            android:label="@string/app_name"
            android:icon="@mipmap/{'ic_launcher' if icon == 'default' else 'ic_launcher_' + icon}">
            <intent-filter>
                <action android:name="android.intent.action.MAIN"/>
                <category android:name="android.intent.category.LAUNCHER"/>
            </intent-filter>
        </activity-alias>''' for icon in icons)
xml = xml.replace('</application>', aliases + '\n    </application>', 1)
manifest.write_text(xml)
print('aliases:', ', '.join(alias_name(i) for i in icons))
