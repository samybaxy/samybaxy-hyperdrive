#!/bin/bash
# Lints every PHP file, then runs the whole test suite.
#
#   tests/run.sh                          Local's bundled PHP 8.2 (or `php` on PATH if Local is not installed)
#   PHP=/path/to/php tests/run.sh         another PHP 8.2+ binary
#   tests/run.sh --group baseline         extra arguments go to PHPUnit
#   SHYPDR_LOADER=/path/to/loader.php …   run the loader tests against another copy of the MU-loader
set -u
ROOT=$(cd "$(dirname "$0")/.." && pwd)

if [ -z "${PHP:-}" ]; then
    PHP=$HOME/.config/Local/lightning-services/php-8.2.29+0/bin/linux/bin/php
    [ -x "$PHP" ] || PHP=$(command -v php) || { echo "No PHP found. Set PHP=/path/to/php" >&2; exit 2; }
fi
LIBS=$(dirname "$(dirname "$PHP")")/shared-libs
[ -d "$LIBS" ] && export LD_LIBRARY_PATH=$LIBS${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}

"$PHP" -r 'echo "PHP ", PHP_VERSION, "\n";' || exit 2

echo "== php -l"
FILES=$(find "$ROOT" \( -name .git -o -name vendor -o -name node_modules \) -prune -o -name '*.php' -print | sort)
# php -l prints one "No syntax errors" line per good file; anything else is a problem.
BAD=$(printf '%s\n' "$FILES" | xargs -d '\n' -P 8 -n 1 "$PHP" -l 2>&1 | grep -v '^No syntax errors' | grep .)
[ -z "$BAD" ] || { echo "$BAD"; echo "Lint failed"; exit 1; }
echo "$(printf '%s\n' "$FILES" | wc -l) files, no syntax errors"

PHAR=$ROOT/tests/bin/phpunit.phar
VERSION=11.5.58
SHA256=9d488cd5e62b8eea20dd50ea1e2b65ff6e3837183922f152c7264407f82c368e
if [ ! -f "$PHAR" ]; then
    echo "== downloading PHPUnit $VERSION"
    mkdir -p "$ROOT/tests/bin"
    curl -fsSL -m 60 -o "$PHAR.part" "https://phar.phpunit.de/phpunit-$VERSION.phar" || exit 2
    echo "$SHA256  $PHAR.part" | sha256sum -c - >/dev/null || { echo "PHPUnit checksum mismatch" >&2; rm -f "$PHAR.part"; exit 2; }
    mv "$PHAR.part" "$PHAR"
fi

echo "== phpunit"
cd "$ROOT" && exec "$PHP" "$PHAR" -c phpunit.xml.dist "$@"
