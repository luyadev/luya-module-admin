#!/usr/bin/env bash
# A coordinated release tests the exact CMS commit before either module is tagged.
set -euo pipefail
cms=$(git log -1 --format='%(trailers:key=Test-CMS,valueonly)')
if [[ -n "$cms" ]]; then
    [[ "$cms" =~ ^[0-9a-f]{40}$ ]]
    if jq -e '.repository.private == true' "$GITHUB_EVENT_PATH" >/dev/null; then
        # The rehearsal has its own copy. No cross-repository credentials.
        git fetch --depth=1 --no-tags origin "refs/luya-ci/cms/$cms"
    else
        git fetch --depth=1 --no-tags https://github.com/luyadev/luya-module-cms.git "$cms"
    fi
    [[ "$(git rev-parse FETCH_HEAD)" == "$cms" ]]
    temp=$(mktemp -d)
    mkdir "$temp/cms"
    git archive "$cms" | tar -x -C "$temp/cms"
    cp composer.json "$temp/original"
    trap 'cp "$temp/original" composer.json && rm -rf "$temp"' EXIT
    composer config repositories.cms "$(jq -nc --arg url "$temp/cms" \
        '{type:"path",url:$url,options:{symlink:false,versions:{"luyadev/luya-module-cms":"5.1.3"}}}')"
fi
composer install "$@"
