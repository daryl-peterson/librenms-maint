#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
pandoc README.md --from=gfm --to=html5 --standalone --toc --toc-depth=2 \
    --metadata title="$(head -1 README.md | cut -c3-)" \
    --template=scripts/pages.html --wrap=none --output=index.html
