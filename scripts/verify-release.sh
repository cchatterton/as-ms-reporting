#!/usr/bin/env bash
set -euo pipefail

PLUGIN_SLUG="as-ms-reporting"
EXPECTED_VERSION="1.9.31"
REPOSITORY_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_DIR="$REPOSITORY_DIR/$PLUGIN_SLUG"
MAIN_FILE="$PLUGIN_DIR/$PLUGIN_SLUG.php"
ZIP_FILE="$REPOSITORY_DIR/$PLUGIN_SLUG.zip"

grep -q "^ \* Version: $EXPECTED_VERSION$" "$MAIN_FILE"
grep -q '^ \* Requires at least: 7.0$' "$MAIN_FILE"
grep -q "define( 'ASMS_VERSION', '$EXPECTED_VERSION' );" "$MAIN_FILE"
grep -q "^Stable tag: $EXPECTED_VERSION$" "$PLUGIN_DIR/readme.txt"
grep -Fq "\"version\": \"$EXPECTED_VERSION\"" "$REPOSITORY_DIR/update.json"
grep -q 'margin-block: 0 1rem !important;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'padding: 1rem;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'right: 0.875rem !important;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'left: auto !important;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'text-overflow: ellipsis;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'min-height: 2.5rem;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'margin-top: 0;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'viewBox="0 0 1200 100"' "$PLUGIN_DIR/functions/shortcodes.php"
grep -q 'flex: 0 0 3.75rem;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'width: calc(100% - 2rem);' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'border-top: 0;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'asms_render_account_mini_chart' "$PLUGIN_DIR/functions/shortcodes.php"
grep -q "'MS Agreement Age'" "$PLUGIN_DIR/functions/shortcodes.php"
grep -q "'Recent Monthly Usage'" "$PLUGIN_DIR/functions/shortcodes.php"
grep -q "'Revenue Run Rate'" "$PLUGIN_DIR/functions/shortcodes.php"
grep -q "'Suggested Delivery Pace'" "$PLUGIN_DIR/functions/shortcodes.php"
grep -q "'Pace Guidance'" "$PLUGIN_DIR/functions/shortcodes.php"
grep -q "'money'" "$PLUGIN_DIR/functions/shortcodes.php"
grep -q 'width: 25%;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'function asms_is_raiven_connector_available' "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -q 'function asms_get_raiven_model_id' "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -q "'qwen3.8-flash-next-nvfp4'" "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -Fq "'model_preference'        => ['raiven', asms_get_raiven_model_id()]" "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -q "'model_preference'        => \['openai'," "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -q -- "->using_provider(\$provider\['provider_id'\])" "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -q 'function asms_ai_json_matches_schema' "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -q 'function asms_store_last_ai_request' "$PLUGIN_DIR/functions/ms-data-pipeline.php"
grep -q "add_meta_box('ms_ai_api_usage', 'Last AI API Used'" "$PLUGIN_DIR/functions/cpt-meta.php"
grep -q "asms_store_last_ai_request(\$id, 'Monthly summary')" "$PLUGIN_DIR/functions/cpt-meta.php"
grep -q "asms_store_last_ai_request(\$id, 'Report classification')" "$PLUGIN_DIR/functions/cpt-meta.php"

if grep -Eq 'as329_rai_get_api_key|as329_rai_get_model_ids|as329_rai_get_settings' "$PLUGIN_DIR/functions/ms-data-pipeline.php"; then
    echo "Legacy rAIven credential, settings, or model-discovery checks are still present." >&2
    exit 1
fi

account_card_function="$(sed -n '/function asms_render_account_card(/,/add_shortcode(/p' "$PLUGIN_DIR/functions/shortcodes.php")"

if printf '%s\n' "$account_card_function" | grep -q "'Months Delivered'"; then
    echo "The redundant Months Delivered row is still present on account cards." >&2
    exit 1
fi

if grep -A5 'article.ms-summary-card.ms-account-card > h2' "$PLUGIN_DIR/styles/as-ms-reporting.css" | grep -q 'min-height'; then
    echo "The account-card title still has a minimum height." >&2
    exit 1
fi
grep -q '^ \* Update URI: https://github.com/cchatterton/as-ms-reporting$' "$MAIN_FILE"
grep -q 'width: 13.75rem;' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'width: calc(100% - 14.375rem);' "$PLUGIN_DIR/styles/as-ms-reporting.css"
grep -q 'margin-left: 14.375rem;' "$PLUGIN_DIR/styles/as-ms-reporting.css"

if grep -q '^ \* Plugin URI:' "$MAIN_FILE"; then
    echo "Plugin URI must not be declared." >&2
    exit 1
fi

if grep -REq 'sk-[A-Za-z0-9_-]{20,}' "$PLUGIN_DIR"; then
    echo "A likely API key was found in the plugin package." >&2
    exit 1
fi

if grep -REq 'ASMS_OPENAI_API_KEY|api\.openai\.com' "$PLUGIN_DIR" --include='*.php'; then
    echo "A direct OpenAI credential or endpoint reference was found in the plugin PHP." >&2
    exit 1
fi

test ! -f "$PLUGIN_DIR/functions/config.php"

while IFS= read -r php_file; do
    php -l "$php_file" >/dev/null
done < <(find "$PLUGIN_DIR" -type f -name '*.php' -print)

php "$REPOSITORY_DIR/tests/portfolio-summary.php" >/dev/null
php "$REPOSITORY_DIR/tests/ai-provider-routing.php" >/dev/null
php "$REPOSITORY_DIR/tests/harvest-import.php" >/dev/null

test -f "$PLUGIN_DIR/LICENSE"
test -f "$PLUGIN_DIR/readme.txt"
test -f "$ZIP_FILE"

zip_listing="$(unzip -Z1 "$ZIP_FILE")"

if printf '%s\n' "$zip_listing" | grep -Ev "^$PLUGIN_SLUG/" >/dev/null; then
    echo "The release ZIP contains files outside $PLUGIN_SLUG/." >&2
    exit 1
fi

if printf '%s\n' "$zip_listing" | grep -Eq '(^|/)(\.git|node_modules|\.DS_Store)(/|$)|\.zip$'; then
    echo "The release ZIP contains a prohibited development artifact." >&2
    exit 1
fi

echo "Release verification passed for $PLUGIN_SLUG $EXPECTED_VERSION."
