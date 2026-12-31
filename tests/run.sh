#!/bin/bash
# Lints every PHP file and runs the whole test suite, one PHPUnit process per test file, several at a time.
#
#   tests/run.sh                          Local's bundled PHP 8.2 (or `php` on PATH if Local is not installed)
#   PHP=/path/to/php tests/run.sh         another PHP 8.2+ binary
#   PHP="/path/a /path/b" tests/run.sh    several versions at the same time (a list needs paths without spaces)
#   JOBS=2 tests/run.sh                   how many processes at a time, over all versions; JOBS=1 is one after another
#   tests/run.sh --filter wc_api          extra arguments go to every PHPUnit process
#   SHYPDR_LOADER=/path/to/loader.php …   run the loader tests against another copy of the MU-loader
#
# Exits with 0 only if everything was run and passed. The output of whatever failed is shown in full.
set -u
ROOT=$(cd "$(dirname "$0")/.." && pwd)

if [ -z "${PHP:-}" ]; then
    PHP=$HOME/.config/Local/lightning-services/php-8.2.29+0/bin/linux/bin/php
    [ -x "$PHP" ] || PHP=$(command -v php) || { echo "No PHP found. Set PHP=/path/to/php" >&2; exit 2; }
fi
if [ -x "$PHP" ]; then BINARIES=("$PHP"); else read -ra BINARIES <<< "$PHP"; fi

# Many loader tests start processes of their own, so more jobs than this gain little.
JOBS=${JOBS:-$(nproc 2>/dev/null || echo 4)}
[[ $JOBS =~ ^[1-9][0-9]*$ ]] || { echo "JOBS must be a positive number" >&2; exit 2; }
[ "$JOBS" -le 8 ] || JOBS=8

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

OUT=$(mktemp -d) || exit 2
trap 'rm -rf "$OUT"' EXIT
trap 'exit 130' INT TERM

# One job: <number> <php binary> <"lint" or a test file> [PHPUnit arguments]. Leaves <number>.out and <number>.code.
job() {
    local number=$1 php=$2 what=$3 code libs bad
    shift 3
    libs=$(dirname "$(dirname "$php")")/shared-libs
    [ -d "$libs" ] && export LD_LIBRARY_PATH=$libs${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}
    if [ "$what" = lint ]; then
        # php -l prints one "No syntax errors" line per good file; anything else is a problem.
        bad=$(xargs -d '\n' -n 1 "$php" -l < "$OUT/files" 2>&1 | grep -v '^No syntax errors' | grep .)
        code=0
        [ -z "$bad" ] || code=1
        echo "${bad:-$(wc -l < "$OUT/files") files, no syntax errors}" > "$OUT/$number.out"
    else
        (cd "$ROOT" && "$php" "$PHAR" -c phpunit.xml.dist "$@" "$what") > "$OUT/$number.out" 2>&1
        code=$?
        # exit() inside a test ends PHPUnit without a verdict
        [ "$code" != 0 ] || grep -qE '^(OK|Tests:|No tests executed)|--list-' <<< "$(cat "$OUT/$number.out") $*" || code=254
    fi
    echo "$code" > "$OUT/$number.code"
}
export -f job
export ROOT PHAR OUT

find "$ROOT" \( -name .git -o -name vendor -o -name node_modules \) -prune -o -name '*.php' -print | sort > "$OUT/files"
# The same files that phpunit.xml.dist names. Largest first, so that no long one is left for the end.
mapfile -t TESTS < <(cd "$ROOT" && find tests/loader tests/unit -name '*Test.php' -printf '%s %p\n' | sort -rn | cut -d' ' -f2-)
[ ${#TESTS[@]} -gt 0 ] || { echo "No tests found" >&2; exit 2; }

LIST=()
for php in "${BINARIES[@]}"; do
    [ -x "$php" ] || { echo "Not a PHP binary: $php" >&2; exit 2; }
done
for what in "${TESTS[@]}" lint; do
    for php in "${BINARIES[@]}"; do
        LIST+=("$php" "$what")
    done
done

STARTED=$SECONDS
running=0
for ((i = 0; i < ${#LIST[@]}; i += 2)); do
    if [ "$running" -ge "$JOBS" ]; then
        wait -n
        running=$((running - 1))
    fi
    job "$((i / 2))" "${LIST[i]}" "${LIST[i + 1]}" "$@" &
    running=$((running + 1))
done
wait

FAILED=0
for php in "${BINARIES[@]}"; do
    libs=$(dirname "$(dirname "$php")")/shared-libs
    echo "== $(LD_LIBRARY_PATH=$libs${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH} "$php" -r 'echo "PHP ", PHP_VERSION;' 2>&1)"
    tests=0
    assertions=0
    for ((i = 0; i < ${#LIST[@]}; i += 2)); do
        [ "${LIST[i]}" = "$php" ] || continue
        out=$OUT/$((i / 2)).out
        # A job that left no exit code did not finish
        code=$(cat "$OUT/$((i / 2)).code" 2>/dev/null || echo 255)
        if [ "$code" != 0 ]; then
            FAILED=1
            printf -- '-- FAILED (exit code %s): %s\n' "$code" "${LIST[i + 1]}"
            cat "$out" 2>/dev/null
            continue
        fi
        if [ "${LIST[i + 1]}" = lint ]; then
            summary=$(cat "$out")
        else
            summary=$(grep -E '^(OK|Tests:|No tests)' "$out" | tail -1)
            numbers=($(grep -oE '[0-9]+' <<< "$summary"))
            tests=$((tests + ${numbers[0]:-0}))
            assertions=$((assertions + ${numbers[1]:-0}))
        fi
        printf '%-42s %s\n' "${LIST[i + 1]}" "${summary:-$(tail -1 "$out")}"
    done
    echo "$tests tests, $assertions assertions in the files that passed"
done
if [ "$FAILED" = 0 ]; then
    echo "== OK, $((SECONDS - STARTED)) s"
else
    echo "== FAILED, $((SECONDS - STARTED)) s"
fi
exit "$FAILED"
