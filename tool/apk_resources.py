"""Checks that a built APK still holds the sounds and icons the app names from Dart.

    python3 tool/apk_resources.py apps/driver apps/driver/build/driver.apk

Android's release build removes resources it thinks are unused, and it cannot
see names used in Dart. A notification whose sound is gone is refused by the
phone without a word: no new-order alarm, no delivery offer. So every file in
res/raw and every status-bar icon (res/drawable/ic_stat_*) must be in the APK.
"""

import glob
import os
import re
import subprocess
import sys
import zipfile

# The build replaces what it removes with an empty stand-in of about 100 bytes.
SMALLEST_ICON = 200


def expected(app_dir):
    """{'raw/offer': its bytes, 'drawable/ic_stat_sufra': None}"""
    res = os.path.join(app_dir, "android/app/src/main/res")
    wanted = {}
    for path in sorted(glob.glob(f"{res}/raw/*")):
        name = os.path.splitext(os.path.basename(path))[0]
        if name != "keep":
            with open(path, "rb") as file:
                wanted[f"raw/{name}"] = file.read()
    for path in sorted(glob.glob(f"{res}/drawable/ic_stat_*")):
        wanted[f"drawable/{os.path.splitext(os.path.basename(path))[0]}"] = None
    return wanted


def table(dump):
    """{'raw/offer': 'res/aB.wav'} from `aapt2 dump resources`."""
    files, name = {}, None
    for line in dump.splitlines():
        found = re.match(r"\s*resource 0x[0-9a-f]+ (\S+)", line)
        if found:
            name = found.group(1)
            continue
        found = re.search(r"\(file\) (\S+)", line)
        if found and name:
            files.setdefault(name, found.group(1))
    return files


def problems(wanted, files, read):
    """What is wrong, one line each. `read` gives a file of the APK by path."""
    if not wanted:
        return ["no sounds or status-bar icons found in the app's Android project"]
    wrong = []
    for name, source in wanted.items():
        if name not in files:
            wrong.append(f"{name} was removed from the APK")
            continue
        content = read(files[name])
        if source is not None and content != source:
            wrong.append(f"{name} in the APK is not the file the app ships")
        elif source is None and len(content) < SMALLEST_ICON:
            wrong.append(f"{name} in the APK is an empty stand-in")
    return wrong


def aapt2():
    sdk = os.environ.get("ANDROID_HOME") or os.environ.get("ANDROID_SDK_ROOT") or ""
    found = glob.glob(os.path.join(sdk, "build-tools", "*", "aapt2*"))
    if not found:
        sys.exit("aapt2 not found: set ANDROID_HOME to the Android SDK")
    return max(found, key=lambda path: [int(n) for n in re.findall(r"\d+", path.split("build-tools")[1])])


def main(app_dir, apk):
    dump = subprocess.run(
        [aapt2(), "dump", "resources", apk],
        check=True, capture_output=True, text=True, encoding="utf-8",
    ).stdout
    wanted = expected(app_dir)
    with zipfile.ZipFile(apk) as archive:
        wrong = problems(wanted, table(dump), archive.read)
    for line in wrong:
        print(f"::error::{line}. Name it in {app_dir}/android/app/src/main/res/raw/keep.xml")
    if not wrong:
        print(f"In the APK: {', '.join(wanted)}")
    return 1 if wrong else 0


if __name__ == "__main__":
    sys.exit(main(*sys.argv[1:3]))
