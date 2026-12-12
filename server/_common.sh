#!/usr/bin/env bash
# Shared launcher: start_server <folder-name> <default-port> [options...]

python_works() {
  local result
  result="$("$1" -c 'import sys; print("python-ok" if sys.version_info >= (3, 8) else "python-old")' 2>/dev/null)" \
    && [ "$result" = "python-ok" ]
}

start_server() {
  local name="$1" port="$2"
  shift 2

  local root dir py="" candidate path_entry domain="" public_url="" artifacts_dir="" help=0
  local use_ngrok=1 explicit_ngrok=0 no_ngrok=0 args=() candidates=() path_entries=()
  root="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
  dir="$root/$name"

  while [ $# -gt 0 ]; do
    case "$1" in
      --ngrok) use_ngrok=1; explicit_ngrok=1 ;;
      --no-ngrok) use_ngrok=0; no_ngrok=1 ;;
      --ngrok-domain|--port|--public-url|--artifacts-dir)
        if [ $# -lt 2 ] || [ -z "$2" ] || [[ "$2" == --* ]]; then
          echo "Missing value for $1." >&2
          return 2
        fi
        case "$1" in
          --ngrok-domain) domain="$2"; explicit_ngrok=1 ;;
          --port) port="$2" ;;
          --public-url) public_url="$2" ;;
          --artifacts-dir) artifacts_dir="$2" ;;
        esac
        shift
        ;;
      --artifacts-dir=*)
        artifacts_dir="${1#*=}"
        [ -n "$artifacts_dir" ] || { echo "Missing value for --artifacts-dir." >&2; return 2; }
        ;;
      -h|--help) help=1 ;;
      *) args+=("$1") ;;
    esac
    shift
  done

  if [ "$help" -eq 0 ]; then
    if [ "$explicit_ngrok" -eq 1 ] && { [ "$no_ngrok" -eq 1 ] || [ -n "$public_url" ]; }; then
      echo "Use --ngrok or --ngrok-domain without --no-ngrok or --public-url." >&2
      return 2
    fi
    if [ -n "$domain" ] && ! [[ "$domain" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$ ]]; then
      echo "Invalid ngrok domain; provide a hostname without a scheme or path." >&2
      return 2
    fi
    if [ -n "$public_url" ]; then
      use_ngrok=0
      args+=(--public-url "$public_url")
    fi
    if [ "$use_ngrok" -eq 1 ]; then
      for candidate in "${args[@]}"; do
        case "$candidate" in
          --generate-cert|--tls-cert|--tls-cert=*|--tls-key|--tls-key=*)
            echo "TLS options cannot be combined with an ngrok tunnel, which forwards plain HTTP to the server. Add --no-ngrok to serve HTTPS directly." >&2
            return 2
            ;;
        esac
      done
    fi
  fi

  if [ -n "${VIRTUAL_ENV:-}" ]; then
    candidates+=("$VIRTUAL_ENV/bin/python")
  fi
  candidates+=("$root/venv/bin/python")
  IFS=: read -r -a path_entries <<< "${PATH:-}"
  for path_entry in "${path_entries[@]}"; do
    candidates+=("${path_entry:-.}/python3")
  done
  for candidate in "${candidates[@]}"; do
    if [ -x "$candidate" ] && python_works "$candidate"; then
      py="$candidate"
      break
    fi
  done
  if [ -z "$py" ]; then
    echo "Python 3.8 or later is required; no working interpreter was found." >&2
    return 1
  fi
  if [ -e "$root/venv/bin/python" ] && [ "$py" != "$root/venv/bin/python" ] \
      && ! python_works "$root/venv/bin/python"; then
    echo "Warning: server/venv/bin/python is unusable; using $py instead." >&2
  fi

  if [ "$help" -eq 1 ]; then
    printf 'Launcher options:\n  --ngrok                 Start an ngrok tunnel (default)\n  --ngrok-domain HOST     Use a specific ngrok domain\n  --no-ngrok              Start only the local server\n\n'
    "$py" "$dir/app.py" --help
    return $?
  fi

  if [ -n "$artifacts_dir" ]; then
    mkdir -m 700 -p "$artifacts_dir" || return 1
    args+=(--artifacts-dir "$artifacts_dir")
  fi

  if [ "$use_ngrok" -eq 0 ]; then
    echo "Serving $name on port $port without an ngrok tunnel."
    exec "$py" "$dir/app.py" --port "$port" "${args[@]}"
  fi

  command -v ngrok >/dev/null || { echo "ngrok not found in PATH." >&2; return 1; }

  local ngrok_log app_pid="" ngrok_pid url="" i
  ngrok_log="$dir/ngrok.log"
  if [ -n "$artifacts_dir" ]; then
    ngrok_log="$(mktemp "$artifacts_dir/ngrok.log.XXXXXX")" || return 1
  else
    : > "$ngrok_log" || return 1
  fi

  if [ -n "$domain" ]; then
    ngrok http "$port" --url "https://$domain" --log=stdout --log-format=json > "$ngrok_log" 2>&1 &
  else
    ngrok http "$port" --log=stdout --log-format=json > "$ngrok_log" 2>&1 &
  fi
  ngrok_pid=$!
  trap "kill '$ngrok_pid' 2>/dev/null || true" EXIT
  trap 'exit 130' INT
  trap 'exit 143' TERM

  for i in $(seq 1 30); do
    url="$(grep -o '"url":"https://[^"]*"' "$ngrok_log" | head -1 | sed 's/"url":"//;s/"$//')"
    [ -n "$url" ] && break
    if ! kill -0 "$ngrok_pid" 2>/dev/null; then
      echo "ngrok exited (see $ngrok_log):" >&2
      tail -20 "$ngrok_log" >&2
      if grep -q 'ERR_NGROK_334' "$ngrok_log"; then
        echo "The requested endpoint is already online. Stop the existing tunnel or use a different domain." >&2
      fi
      return 1
    fi
    sleep 1
  done
  [ -n "$url" ] || { echo "Could not read the ngrok URL (see $ngrok_log)." >&2; return 1; }

  echo "ngrok tunnel: $url"
  echo "Channel URL:  $url/<scenario>   (e.g. $url/module-update)"

  "$py" "$dir/app.py" --port "$port" --public-url "$url" "${args[@]}" &
  app_pid=$!
  trap "kill '$ngrok_pid' '$app_pid' 2>/dev/null || true" EXIT
  wait "$app_pid"
}
