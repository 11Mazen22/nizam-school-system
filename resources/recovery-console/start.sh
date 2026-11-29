#!/usr/bin/env sh
# Nizam - Account Recovery Console (Linux/macOS launcher)
set -eu

cd "$(dirname "$0")"

if [ -x "./runtime/php/bin/php" ]; then
  PHP_EXE="./runtime/php/bin/php"
elif [ -f "../runtime/php/php" ]; then
  PHP_EXE="../runtime/php/php"
elif command -v php >/dev/null 2>&1; then
  PHP_EXE="$(command -v php)"
else
  echo "PHP was not found. Install PHP 8.1+ or place a runtime beside this console." >&2
  exit 1
fi

if [ ! -f "./config.php" ]; then
  echo "config.php is missing. Copy config.example.php to config.php and fill it in." >&2
  echo "See README-EN.md or README-AR.md." >&2
  exit 1
fi

echo
echo "Starting the Recovery Console at http://127.0.0.1:8791/console.php"
echo "Keep this window open. Press Ctrl+C when you have finished."
echo

exec "$PHP_EXE" -d display_errors=0 -d log_errors=1 -S 127.0.0.1:8791 console.php
