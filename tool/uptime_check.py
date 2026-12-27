"""Asks the live site how it is and fails when customers could not order.

Run by .github/workflows/uptime.yml, away from the server it watches:

    python tool/uptime_check.py <health address> [tries] [seconds between tries]

One slow answer is not an outage, so it fails only when every try does.
"""

import http.client
import json
import sys
import time
import urllib.error
import urllib.request

PLAYBOOK = 'docs/runbooks/incident-handling.md, "Site down"'


def ask(url, timeout=20):
    """The answer's code and text; code None when nothing answered."""
    request = urllib.request.Request(
        url, headers={"Accept": "application/json", "User-Agent": "sufra-uptime-check"}
    )
    try:
        try:
            answer = urllib.request.urlopen(request, timeout=timeout)
        except urllib.error.HTTPError as error:
            answer = error  # an answer too, only not a 200
        with answer:
            return answer.status, answer.read().decode("utf-8", "replace")
    # Refused, timed out, no such name, bad certificate, or cut off half-way.
    except (OSError, http.client.HTTPException) as error:
        return None, str(getattr(error, "reason", error)) or type(error).__name__


def problem(code, text):
    """What is wrong, in words; None when all is well."""
    if code is None:
        return f"no answer ({text})"
    try:
        report = json.loads(text)
        states = dict(report["checks"])
        states.update(
            (name, check["status"]) for name, check in report["ops"].items() if name != "status"
        )
    except (ValueError, KeyError, TypeError, AttributeError):
        return f"answered {code} without a health report"
    failing = [f"{name} ({state})" for name, state in states.items() if state != "ok"]
    if failing:
        return "not working: " + ", ".join(failing)
    return None if code == 200 else f"answered {code}"


def check(url, tries=3, pause=30):
    reason = None
    for attempt in range(1, tries + 1):
        reason = problem(*ask(url))
        now = time.strftime("%H:%M:%S", time.gmtime())
        if reason is None:
            print(f"{now} UTC: the site is up.")
            return 0
        print(f"{now} UTC: try {attempt} of {tries}, {reason}.", flush=True)
        if attempt < tries:
            time.sleep(pause)
    print(f"::error title=The live site needs attention::{reason}. What to do: {PLAYBOOK}.")
    return 1


if __name__ == "__main__":
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    sys.exit(check(sys.argv[1], *(int(value) for value in sys.argv[2:4])))
