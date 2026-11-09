#!/usr/bin/env python3
"""Fake "Private server (purchase code)" update server.

Every request (manifest and packages) must carry "Authorization: Bearer <purchase code>".

Codes:
  --codes a,b,c      accepted codes (default TEST-VALID-CODE)
  TEST-EXPIRED-CODE  always answers 403 (valid format, license expired)
  TEST-RATELIMIT     always answers 429
  anything else      answers 401

Run:  python3 app.py --port 8081 --codes TEST-VALID-CODE
"""

import argparse
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, "..", "_shared"))

from fake_update_server import add_common_arguments, run  # noqa: E402

EXPIRED_CODE = "TEST-EXPIRED-CODE"
RATELIMIT_CODE = "TEST-RATELIMIT"


def make_auth(valid_codes, required_site):
    def auth(headers, scenario, resource):
        header = headers.get("Authorization", "")
        if not header.lower().startswith("bearer ") or not header[7:].strip():
            return 401, "Missing purchase code."

        code = header[7:].strip()

        if code == RATELIMIT_CODE:
            return 429, "Too many requests."
        if code == EXPIRED_CODE:
            return 403, "Purchase code expired."
        if code not in valid_codes:
            return 401, "Invalid purchase code."

        site = headers.get("X-Site-Url", "")
        if required_site and site.rstrip("/") != required_site.rstrip("/"):
            return 403, "This purchase code is bound to another site (got '%s')." % site

        return None

    return auth


def main():
    parser = argparse.ArgumentParser(description="Fake purchase-code update server for custom_update tests")
    add_common_arguments(parser, 8081)
    parser.add_argument("--codes", default="TEST-VALID-CODE", help="Comma separated accepted purchase codes")
    parser.add_argument("--require-site", default="", help="Reject requests whose X-Site-Url header differs from this CRM URL")
    args = parser.parse_args()

    codes = {c.strip() for c in args.codes.split(",") if c.strip()}
    help_text = "Accepted codes: %s | %s -> 403 | %s -> 429 | others -> 401%s" % (
        ", ".join(sorted(codes)), EXPIRED_CODE, RATELIMIT_CODE,
        " | X-Site-Url must be " + args.require_site if args.require_site else "")

    run(args, HERE, "purchase-code server", make_auth(codes, args.require_site), help_text)


if __name__ == "__main__":
    main()
