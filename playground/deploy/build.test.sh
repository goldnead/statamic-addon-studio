#!/usr/bin/env bash
# Prueft build.sh an einem Wegwerf-Studio. Aufruf: ./playground/deploy/build.test.sh
#
# Der Fall: am 23.12.2026 lag in 35 Addon-Repos ein Link auf das Repo selbst.
# build.sh folgte ihm, schrieb jedes Addon bis zu 40-mal ineinander und fuellte
# die Platte in vier Minuten.
set -euo pipefail

HIER=$(cd "$(dirname "$0")" && pwd)
T=$(mktemp -d)
trap 'rm -rf "$T"' EXIT
export HOME="$T" GIT_CONFIG_NOSYSTEM=1
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t

repo() { git -C "$1" init -q --template= && git -C "$1" add -A && git -C "$1" commit -qm start; }
soll() { [ "$(cat "$2" 2>/dev/null)" = "$3" ] || { echo "ROT: $1 (erwartet „$3“ in $2)" >&2; exit 1; }; }

PG="$T/projects/studio/playground"
mkdir -p "$PG"/{deploy,public/vendor,public/build,vendor/composer,vendor/fremd/paket,vendor/goldnead}
cp "$HIER/build.sh" "$PG/deploy/"
echo 'statamic-mit-tag v1.0.0' > "$PG/deploy/tags.conf"
echo '{}' > "$PG/composer.lock"
echo '<?php' > "$PG/public/index.php"
echo fremd > "$PG/vendor/fremd/paket/datei"
echo '{"packages":[{"name":"goldnead/statamic-mit-tag","version":"dev-main"},{"name":"goldnead/statamic-ohne-tag","version":"dev-main"}]}' \
    > "$PG/vendor/composer/installed.json"
for n in mit-tag ohne-tag; do
    addon="$T/projects/statamic-$n"
    mkdir -p "$addon/src"
    echo freigegeben > "$addon/src/stand"
    repo "$addon"
    git -C "$addon" tag v1.0.0
    echo arbeitsstand > "$addon/src/stand"
    ln -s "$addon" "$addon/statamic-$n"
    ln -s "../../../../statamic-$n/" "$PG/vendor/goldnead/statamic-$n"
done
printf 'vendor\n' > "$PG/.gitignore"
repo "$T/projects/studio"

"$PG/deploy/build.sh" "$T/ziel" > "$T/log" 2>&1 || { echo "ROT: build.sh bricht ab" >&2; tail -c 400 "$T/log" >&2; exit 1; }

soll "Addon mit Tag kommt aus dem Tag" "$T/ziel/vendor/goldnead/statamic-mit-tag/src/stand" freigegeben
soll "Addon ohne Tag kommt aus dem letzten Commit" "$T/ziel/vendor/goldnead/statamic-ohne-tag/src/stand" freigegeben
soll "fremde Pakete kommen mit" "$T/ziel/vendor/fremd/paket/datei" fremd
soll "Version ist gestempelt" <(jq -r '.packages[0].version' "$T/ziel/vendor/composer/installed.json") 1.0.0
schleife=$(find "$T/ziel" -path '*/statamic-*/statamic-*' -print -quit)
[ -z "$schleife" ] || { echo "ROT: Addon steckt in sich selbst: $schleife" >&2; exit 1; }

echo "GRUEN: build.sh"
