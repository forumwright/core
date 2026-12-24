#!/usr/bin/env bash
# Builds the scripts and styles in public/build from the sources here. Needs Node, PHP and Composer, and writes only to that folder.
# (The sources expect the folders they're developed in, so those are put together in a temporary one first.)
set -euo pipefail
core="$(cd "$(dirname "$0")/.." && pwd)"
[ -f "$core/frontend/vite.config.js" ] || { echo "Run it from forumwright/core on GitHub." >&2; exit 1; }
work="$(mktemp -d "${TMPDIR:-/tmp}/fw-build.XXXXXX")"
case "$work" in */fw-build.*) ;; *) exit 1;; esac
trap 'rm -rf -- "$work"' EXIT
cp -R "$core/frontend/." "$work/"
mkdir -p "$work/packages/core" "$work/public"
for f in config routes resources src; do cp -R "$core/$f" "$work/packages/core/"; done
printf '/vendor\n/node_modules\n' > "$work/.gitignore" # Tailwind reads everything else for the names of styles
# Laravel's page numbers have styles too.
composer require laravel/framework:^13.17 --working-dir="$work" --no-interaction --no-progress --no-scripts --ignore-platform-reqs --quiet
cd "$work"
npm ci --silent --ignore-scripts --no-audit --no-fund
npm run build --silent
mkdir -p "$core/public"
[ ! -d "$core/public/build" ] || mv "$core/public/build" "$work/old-build"
cp -R public/build "$core/public/build"
echo "Built: $core/public/build"
