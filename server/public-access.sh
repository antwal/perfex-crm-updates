#!/usr/bin/env bash
# Usage: ./public-access.sh [--ngrok-domain HOST] [--no-ngrok] [app.py options...]
source "$(dirname "$0")/_common.sh"
start_server public-access 8080 "$@"
