"""python -m unittest discover -s tool -p "*_test.py" """

import os
import tempfile
import unittest

import apk_resources

DUMP = """Binary APK
Package name=com.multibrand.driver id=7f
  type drawable id=02 entryCount=1
    resource 0x7f020000 drawable/ic_stat_sufra
      () (file) res/aB.xml type=XML
  type raw id=05 entryCount=1
    resource 0x7f050000 raw/offer
      () (file) res/Qo.wav
  type string id=06 entryCount=1
    resource 0x7f060000 string/app_name
      () "Sufra"
"""
SOUND = b"RIFF" + b"\x01" * 400
ICON = b"\x03" * 900


class ApkResourcesTest(unittest.TestCase):
    def check(self, files, content):
        wanted = {"raw/offer": SOUND, "drawable/ic_stat_sufra": None}
        return apk_resources.problems(wanted, files, content.__getitem__)

    def test_reads_the_resource_table(self):
        self.assertEqual(
            apk_resources.table(DUMP),
            {"drawable/ic_stat_sufra": "res/aB.xml", "raw/offer": "res/Qo.wav"},
        )

    def test_a_complete_apk_passes(self):
        files = apk_resources.table(DUMP)
        self.assertEqual(self.check(files, {"res/Qo.wav": SOUND, "res/aB.xml": ICON}), [])

    def test_a_removed_sound_is_reported(self):
        self.assertEqual(
            self.check({"drawable/ic_stat_sufra": "res/aB.xml"}, {"res/aB.xml": ICON}),
            ["raw/offer was removed from the APK"],
        )

    def test_empty_stand_ins_are_reported(self):
        files = apk_resources.table(DUMP)
        self.assertEqual(
            self.check(files, {"res/Qo.wav": b"", "res/aB.xml": b"\x03" * 104}),
            [
                "raw/offer in the APK is not the file the app ships",
                "drawable/ic_stat_sufra in the APK is an empty stand-in",
            ],
        )

    def test_nothing_to_look_for_is_a_problem(self):
        self.assertEqual(len(apk_resources.problems({}, {}, {}.__getitem__)), 1)

    def test_the_app_folder_says_what_to_look_for(self):
        with tempfile.TemporaryDirectory() as app:
            res = os.path.join(app, "android/app/src/main/res")
            for name in ("raw/offer.wav", "raw/keep.xml", "drawable/ic_stat_sufra.xml", "drawable/launch_background.xml"):
                os.makedirs(os.path.dirname(os.path.join(res, name)), exist_ok=True)
                with open(os.path.join(res, name), "wb") as file:
                    file.write(SOUND)
            self.assertEqual(
                apk_resources.expected(app),
                {"raw/offer": SOUND, "drawable/ic_stat_sufra": None},
            )


if __name__ == "__main__":
    unittest.main()
