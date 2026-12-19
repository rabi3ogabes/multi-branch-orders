#!/bin/sh
# Deploy hook: puts the latest customer web app build (published by the
# "Customer web app" workflow) into backend/public, where the Laravel shell
# serves it. Never fails the deploy: without a build, the site keeps its
# server-rendered pages.
url="${WEB_BUILD_URL:-https://github.com/rabi3ogabes/multi-branch-orders/releases/download/web-latest/customer-web.tar.gz}"
public="backend/public"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
if ! curl -fsSL --max-time 120 -o "$tmp/web.tar.gz" "$url"; then
  echo "no customer web build at $url yet; keeping the server-rendered pages"
  exit 0
fi
mkdir -p "$tmp/web"
if ! tar -xzf "$tmp/web.tar.gz" -C "$tmp/web"; then
  echo "the customer web build could not be unpacked; keeping what is there"
  exit 0
fi
rm -f "$tmp/web/index.html"
# Browsers (and Cloudflare's browser-cache default) may keep main.dart.js for
# hours, and its name is the same in every build. Give it the build's name so
# a new build always loads fresh; the shell versions flutter_bootstrap.js.
version=$(tr -cd 'a-zA-Z0-9' < "$tmp/web/build-commit.txt" 2>/dev/null)
if [ -n "$version" ] && [ -f "$tmp/web/main.dart.js" ]; then
  mv "$tmp/web/main.dart.js" "$tmp/web/main.$version.dart.js"
  sed -i "s/main\.dart\.js/main.$version.dart.js/g" "$tmp/web/flutter_bootstrap.js"
  rm -f "$public"/main.*.dart.js
fi
# The icon fonts are cut down to the icons each build uses, but keep the same
# names, so a browser holding the last build's font draws new icons as blanks.
# Give each font the build's name too; FontManifest.json is always re-checked.
manifest="$tmp/web/assets/FontManifest.json"
if [ -n "$version" ] && [ -f "$manifest" ]; then
  for asset in $(grep -o '"asset":"[^"]*"' "$manifest" | sed 's/^"asset":"//; s/"$//'); do
    [ -f "$tmp/web/assets/$asset" ] || continue
    stem="${asset%.*}"
    ext="${asset##*.}"
    mv "$tmp/web/assets/$asset" "$tmp/web/assets/$stem.$version.$ext"
    sed -i "s#\"asset\":\"$asset\"#\"asset\":\"$stem.$version.$ext\"#" "$manifest"
    rm -f "$public/assets/$stem".*."$ext"
  done
fi
cp -R "$tmp/web/." "$public/"
echo "customer web app in place (build $(cat "$public/build-commit.txt" 2>/dev/null || echo unknown))"
