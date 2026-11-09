#!/usr/bin/env bash
# Usage: ./purchase-code.sh [--ngrok-domain HOST] [--no-ngrok] [app.py options, e.g. --codes A,B]
source "$(dirname "$0")/_common.sh"
start_server purchase-code 8081 "$@"
