#!/usr/bin/env python3
"""Fake "Private server (public access)" update server. No authentication.

Run:  python3 app.py --port 8080
"""

import argparse
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, "..", "_shared"))

from fake_update_server import add_common_arguments, run  # noqa: E402


def main():
    parser = argparse.ArgumentParser(description="Fake public-access update server for custom_update tests")
    add_common_arguments(parser, 8080)
    args = parser.parse_args()
    run(args, HERE, "public-access server")


if __name__ == "__main__":
    main()
