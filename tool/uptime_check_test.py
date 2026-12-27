"""python -m unittest discover -s tool -p "*_test.py" """

import contextlib
import io
import json
import threading
import unittest
from http.server import BaseHTTPRequestHandler, HTTPServer

import uptime_check


CUT_OFF = '{"status":'


def report(database="ok", scheduler="ok"):
    return json.dumps({
        "status": "ok" if database == "ok" else "down",
        "checks": {"database": database, "cache": "ok"},
        "ops": {
            "status": "ok" if scheduler == "ok" else "degraded",
            "queue": {"status": "ok", "oldest_pending_seconds": None},
            "scheduler": {"status": scheduler, "last_run_minutes_ago": 0},
            "failed_jobs": {"status": "ok", "last_hour": 0},
        },
    })


class UptimeCheckTest(unittest.TestCase):
    def run_against(self, *answers, tries=3):
        """Serves the answers in turn, repeating the last; returns exit code and output."""
        served = []

        class Site(BaseHTTPRequestHandler):
            def do_GET(self):
                code, text = answers[min(len(served), len(answers) - 1)]
                served.append(code)
                self.send_response(code)
                if text == CUT_OFF:
                    self.send_header("Content-Length", "500")
                self.end_headers()
                self.wfile.write(text.encode())

            def log_message(self, *args):
                pass

        server = HTTPServer(("127.0.0.1", 0), Site)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        output = io.StringIO()
        try:
            with contextlib.redirect_stdout(output):
                code = uptime_check.check(f"http://127.0.0.1:{server.server_port}/", tries, 0)
        finally:
            server.shutdown()
            server.server_close()
        return code, output.getvalue(), len(served)

    def test_a_healthy_site_passes_on_the_first_try(self):
        code, output, asked = self.run_against((200, report()))
        self.assertEqual((code, asked), (0, 1))
        self.assertIn("the site is up", output)

    def test_one_bad_answer_is_not_an_outage(self):
        code, output, asked = self.run_against((502, "error code: 502"), (200, report()))
        self.assertEqual((code, asked), (0, 2))
        self.assertNotIn("::error", output)

    def test_an_outage_fails_after_every_try(self):
        code, output, asked = self.run_against((502, "error code: 502"))
        self.assertEqual((code, asked), (1, 3))
        self.assertIn("::error title=The live site needs attention::answered 502", output)

    def test_it_names_what_is_not_working(self):
        code, output, _ = self.run_against((503, report(database="fail")))
        self.assertEqual(code, 1)
        self.assertIn("not working: database (fail)", output)

        code, output, _ = self.run_against((503, report(scheduler="stale")))
        self.assertEqual(code, 1)
        self.assertIn("not working: scheduler (stale)", output)

    def test_a_page_that_is_not_the_health_report_is_a_problem(self):
        for text in ("<html>Just a moment...</html>", "{}", "[]", '{"checks": null, "ops": {}}'):
            code, output, _ = self.run_against((200, text), tries=1)
            self.assertEqual(code, 1, text)
            self.assertIn("without a health report", output)

    def test_an_answer_cut_off_half_way_is_tried_again(self):
        code, _, asked = self.run_against((200, CUT_OFF), (200, report()))
        self.assertEqual((code, asked), (0, 2))

    def test_no_answer_at_all_is_an_outage(self):
        output = io.StringIO()
        with contextlib.redirect_stdout(output):
            code = uptime_check.check("http://127.0.0.1:9/", 1, 0)
        self.assertEqual(code, 1)
        self.assertIn("no answer", output.getvalue())


if __name__ == "__main__":
    unittest.main()
