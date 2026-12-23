#!/usr/bin/env bash
# workflow-kit-template: check/generic.sh v0.1.0 — weryfikacja pluginu PHP: lint wszystkich plików PHP
set -euo pipefail
cd "$(dirname "$0")/.."
echo "== php -l"
fail=0
while IFS= read -r -d '' f; do
  php -l "$f" >/dev/null || fail=1
done < <(git ls-files -z '*.php')
[ "$fail" -eq 0 ] || { echo "BŁĄD: php -l" >&2; exit 1; }
echo "== testy PHP"
php tests/HandlerTest.php
echo "== testy JS"
node tests/welcome.test.js
if command -v shellcheck >/dev/null && [ -n "$(git ls-files '*.sh')" ]; then
  echo "== shellcheck"
  git ls-files -z '*.sh' | xargs -0 shellcheck
fi
echo "OK"
