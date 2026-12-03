#!/usr/bin/env bash
# Copies the editor's browser build from npm into resources/dist/.
#
#   bin/sync-assets.sh 0.2.0-alpha.1    an exact version
#   bin/sync-assets.sh alpha            a dist-tag, resolved to its exact version
#
# Run it for each editor release and commit the result. Needs Node/npm on the host
# (npm verifies the tarball's integrity). resources/dist/manifest.json records the
# version and file hashes; the package reads the pinned version from it.
set -euo pipefail

PACKAGE=wysio
FILES=(wysio.iife.js wysio.full.iife.js style.css prose.css)

spec="${1:-}"
if [ -z "$spec" ]; then
    sed -n '2,9p' "$0"
    exit 1
fi

root="$(cd "$(dirname "$0")/.." && pwd)"
dist="$root/resources/dist"

version="$(npm view "${PACKAGE}@${spec}" version)"
if [ -z "$version" ] || [ "$(wc -l <<<"$version")" -ne 1 ]; then
    echo "\"$spec\" must resolve to exactly one version of $PACKAGE (got: ${version:-none})." >&2
    exit 1
fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
mkdir "$work/pack" "$work/unpacked"

echo "Downloading ${PACKAGE}@${version}"
integrity="$(cd "$work/pack" && npm pack "${PACKAGE}@${version}" --json --silent \
    | node -e '
        // npm <= 10 prints an array, npm 11 an object keyed by package name.
        const out = JSON.parse(require("fs").readFileSync(0, "utf8"));
        const packed = Array.isArray(out) ? out[0] : Object.values(out)[0];
        if (!packed || !packed.integrity) {
            // e.g. a tarball that is not on the registry yet right after publishing
            console.error("npm pack failed: " + (out.error ? out.error.summary : JSON.stringify(out)));
            process.exit(1);
        }
        process.stdout.write(packed.integrity);
    ')"

members=()
for file in "${FILES[@]}"; do members+=("package/dist/$file"); done
tar -xzf "$work/pack/"*.tgz -C "$work/unpacked" --no-same-owner "${members[@]}" package/LICENSE

mkdir -p "$dist"
for file in "${FILES[@]}"; do
    cp "$work/unpacked/package/dist/$file" "$dist/$file"
done
cp "$work/unpacked/package/LICENSE" "$dist/LICENSE"

node - "$dist" "$PACKAGE" "$version" "$integrity" "${FILES[@]}" <<'JS'
const fs = require('fs');
const crypto = require('crypto');
const [dist, name, version, integrity, ...files] = process.argv.slice(2);
const hash = (file) =>
  'sha384-' + crypto.createHash('sha384').update(fs.readFileSync(`${dist}/${file}`)).digest('base64');
const manifest = {
  package: name,
  version,
  integrity,
  files: Object.fromEntries(files.map((file) => [file, hash(file)])),
};
fs.writeFileSync(`${dist}/manifest.json`, JSON.stringify(manifest, null, 4) + '\n');
JS

echo "resources/dist now holds ${PACKAGE}@${version}:"
ls -l "$dist"
