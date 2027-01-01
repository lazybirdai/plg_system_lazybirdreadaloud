#!/bin/sh
# Builds dist/plg_system_lazybirdreadaloud_vX.zip and prints its SHA-256 for update.xml.
set -e
cd "$(dirname "$0")"
version=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' plugin/lazybirdreadaloud.xml)
mkdir -p dist
zip="$PWD/dist/plg_system_lazybirdreadaloud_v$version.zip"
rm -f "$zip"
(cd plugin && find . -type f | sort | TZ=UTC zip -qX "$zip" -@)
sha256sum "$zip"
