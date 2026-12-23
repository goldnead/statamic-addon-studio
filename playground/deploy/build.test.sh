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
unset GIT_DIR GIT_WORK_TREE GIT_INDEX_FILE # sonst traefe ein Aufruf aus einem Git-Hook das echte Repo
export HOME="$T" GIT_CONFIG_NOSYSTEM=1
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t

rot() { echo "ROT: $1" >&2; exit 1; }
sichern() { git -C "$1" init -q --template= && git -C "$1" add -A && git -C "$1" commit -qm stand; }
soll() { [ "$(cat "$2" 2>/dev/null)" = "$3" ] || rot "$1 (erwartet „$3“ in $2)"; }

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
    mkdir -p "$addon"
    echo '{}' > "$addon/composer.json"
    echo tag > "$addon/stand" && sichern "$addon" && git -C "$addon" tag v1.0.0
    echo commit > "$addon/stand" && sichern "$addon"
    echo arbeitsstand > "$addon/stand"
    ln -s "$addon" "$addon/statamic-$n"
    ln -s "../../../../statamic-$n/" "$PG/vendor/goldnead/statamic-$n"
done
printf 'vendor\n' > "$PG/.gitignore"
sichern "$T/projects/studio"

"$PG/deploy/build.sh" "$T/ziel" > "$T/log" 2>&1 || rot "build.sh bricht ab: $(tail -c 400 "$T/log")"

soll "Addon aus tags.conf kommt aus dem Tag" "$T/ziel/vendor/goldnead/statamic-mit-tag/stand" tag
soll "jedes andere kommt aus dem letzten Commit" "$T/ziel/vendor/goldnead/statamic-ohne-tag/stand" commit
soll "fremde Pakete kommen mit" "$T/ziel/vendor/fremd/paket/datei" fremd
soll "Version ist gestempelt" <(jq -r '.packages[0].version' "$T/ziel/vendor/composer/installed.json") 1.0.0
schleife=$(find "$T/ziel" -path '*/statamic-*/statamic-*' -print -quit)
[ -z "$schleife" ] || rot "Addon steckt in sich selbst: $schleife"

# Ohne Umbruch am Ende liest `while read` die letzte Zeile nicht. Das Addon darf
# dann nicht still fehlen, rollout.sh wuerde es auf dem Server loeschen.
printf 'statamic-mit-tag v1.0.0' > "$PG/deploy/tags.conf"
if "$PG/deploy/build.sh" "$T/ziel" > "$T/log" 2>&1; then rot "fehlendes Addon faellt nicht auf"; fi

echo "GRUEN: build.sh"
