#!/usr/bin/env bash
# Runs the README examples in a clean Composer consumer project and compares their output with
# the documented expected output.
#
#   tests/bin/run-examples.sh [consumer-directory]
#
# The consumer requires offline-agency/php-shapefile from this checkout through a path repository
# (symlink disabled, so the installed copy is what Composer would ship), then runs every
# examples/*.php file from the consumer root.
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
CONSUMER="${1:-$(mktemp -d)}"
PHP="${PHP_BINARY:-php}"
COMPOSER="${COMPOSER_BINARY:-composer}"

mkdir -p "$CONSUMER"
cat > "$CONSUMER/composer.json" <<JSON
{
    "name": "example/consumer",
    "type": "project",
    "repositories": [
        {"type": "path", "url": "$REPO", "options": {"symlink": false, "versions": {"offline-agency/php-shapefile": "4.0.0"}}}
    ],
    "require": {"offline-agency/php-shapefile": "^4.0"},
    "config": {"optimize-autoloader": true}
}
JSON
(cd "$CONSUMER" && "$COMPOSER" update --no-interaction --no-progress --no-dev)

cp -R "$REPO/examples/fixtures" "$CONSUMER/"
status=0
for example in "$REPO"/examples/*.php; do
    name="$(basename "$example" .php)"
    cp "$example" "$CONSUMER/$name.php"
    actual="$(cd "$CONSUMER" && "$PHP" "$name.php")"
    expected="$(cat "$REPO/examples/$name.expected.txt")"
    if [ "$actual" == "$expected" ]; then
        echo "ok   $name"
    else
        echo "FAIL $name"
        diff <(echo "$expected") <(echo "$actual") || true
        status=1
    fi
done
exit $status
