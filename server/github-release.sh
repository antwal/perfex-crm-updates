#!/usr/bin/env bash
# Usage: ./github-release.sh [--ngrok-domain HOST] [--no-ngrok] [app.py options...]
source "$(dirname "$0")/_common.sh"
start_server github-release 8082 "$@"
