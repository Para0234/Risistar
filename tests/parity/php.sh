#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
adapter=includes/libs/ronch/implementations/2Moons/1_7_2_injectionMode/calculateAttack.php
probe=$(mktemp)
trap 'rm -f "$probe"' EXIT
sed '/^    \$debAtt = \$report->getAttackerDebris();/i\    observeRound($report,$lastRound,$attackers,$defenders);' "../../$adapter" > "$probe"
grep -q 'observeRound(' "$probe"
nice -n 19 docker run --rm --cpus 1 --network none --read-only --memory 3g -i \
    -v "$(realpath ../../includes):/game/includes:ro" -v "$PWD:/test:ro" \
    -v "$probe:/game/$adapter:ro" -w /test php:8.4-cli \
    nice -n 19 php -d display_errors=stderr -d memory_limit=2G reference.php "$@"
