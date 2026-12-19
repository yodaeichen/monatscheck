#!/usr/bin/env bash
# Syntax, Version und PDF-Erzeugung prüfen.
set -Eeuo pipefail
cd "$(dirname "$0")/.."
bash -n install.sh
for f in app/*.php web/*.php; do php -l "$f" >/dev/null; done
grep -q "^## $(cat VERSION)\$" CHANGELOG.md
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
FP_DATEN="$T" php tests/test.php "$T"
