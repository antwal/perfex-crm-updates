#!/usr/bin/env bash
# Usage: ./server/real-update.sh --github-release [launcher and server options...]
source "$(dirname "$0")/_common.sh"
start_server real-update 8083 "$@"
