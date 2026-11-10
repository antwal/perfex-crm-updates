#!/usr/bin/env python3
"""Fake GitHub Releases API for the "GitHub Releases" channel type.

Run:  python3 app.py --port 8082
"""

import argparse
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, "..", "_shared"))

from fake_update_server import add_common_arguments, run  # noqa: E402


def main():
    parser = argparse.ArgumentParser(description="Fake GitHub Releases API for custom_update tests")
    add_common_arguments(parser, 8082)
    args = parser.parse_args()
    run(args, HERE, "github-release server", github=True)


if __name__ == "__main__":
    main()
