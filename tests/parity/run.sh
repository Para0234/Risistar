#!/usr/bin/env bash
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
if (( $# > 2 )) || [[ $# == 2 && ! $2 =~ ^([2-9]|[1-9][0-9]+)$ ]]; then
    echo "Usage: $0 [cases.jsonl [seeds >= 2]]" >&2
    exit 2
fi
"$here/php.sh" "${2:-0}" < "${1:-$here/cases.jsonl}" | nice -n 19 node "$here/compare.cjs"
