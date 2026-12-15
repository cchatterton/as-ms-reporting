<?php

define('ABSPATH', __DIR__);
define('ASMS_OPENAI_MODEL', 'openai-test-model');

class WP_Error {
    private $message;

    public function __construct($code, $message) {
        $this->message = $message;
    }

    public function get_error_message() {
        return $this->message;
    }
}

function is_wp_error($value) {
    return $value instanceof WP_Error;
}

function wp_json_encode($value) {
    return json_encode($value);
}

$asms_test_raiven_key = 'configured-key';
$asms_test_raiven_model = 'gpt-4';
$asms_test_raiven_models = ['raiven-test-model'];
$asms_test_results = [];
$asms_test_attempts = [];
$asms_test_post_meta = [];

function as329_rai_get_settings() {
    global $asms_test_raiven_model;

    return ['model' => $asms_test_raiven_model];
}

function as329_rai_register_ai_provider() {
}

function as329_rai_get_api_key() {
    global $asms_test_raiven_key;

    return $asms_test_raiven_key;
}

function as329_rai_get_model_ids() {
    global $asms_test_raiven_models;

    return $asms_test_raiven_models;
}

class ASMS_Test_AI_Builder {
    private $instructions = '';
    private $provider = '';
    private $model_preference = [];
    private $structured = false;

    public function using_system_instruction($instructions) {
        $this->instructions = $instructions;

        return $this;
    }

    public function using_model_preference($model_preference) {
        $this->model_preference = $model_preference;

        return $this;
    }

    public function using_provider($provider) {
        $this->provider = $provider;

        return $this;
    }

    public function as_json_response($schema) {
        $this->structured = true;

        return $this;
    }

    public function generate_text() {
        global $asms_test_attempts, $asms_test_results;

        $provider = $this->provider;
        $asms_test_attempts[] = [
            'provider'     => $provider,
            'instructions' => $this->instructions,
            'model'        => $this->model_preference,
            'structured'   => $this->structured,
        ];

        return $asms_test_results[$provider] ?? new WP_Error('missing_result', 'No test result.');
    }
}

function wp_ai_client_prompt($input) {
    return new ASMS_Test_AI_Builder();
}

function sanitize_text_field($value) {
    return trim((string) $value);
}

function current_time($type) {
    return '2026-09-17 10:30:00';
}

function update_post_meta($post_id, $key, $value) {
    global $asms_test_post_meta;

    $asms_test_post_meta[$post_id][$key] = $value;

    return true;
}

require dirname(__DIR__) . '/as-ms-reporting/functions/ms-data-pipeline.php';

function asms_test_assert($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function asms_test_reset($results) {
    global $asms_test_attempts, $asms_test_results;

    $asms_test_attempts = [];
    $asms_test_results = $results;
}

asms_test_reset([
    'raiven' => 'rAIven summary',
    'openai' => 'OpenAI summary',
]);
$result = asms_generate_ai_text('Input', 'Instructions');
asms_test_assert('rAIven summary' === $result, 'Configured rAIven should be preferred.');
asms_test_assert(['raiven'] === array_column($asms_test_attempts, 'provider'), 'OpenAI should not run after rAIven succeeds.');
asms_test_assert(
    ['raiven', 'qwen3.8-flash-next-nvfp4'] === $asms_test_attempts[0]['model'],
    'The verified rAIven model should be selected instead of a stale connector model.'
);
$usage = asms_get_last_ai_request();
asms_test_assert('raiven' === $usage['provider_id'] && !$usage['used_fallback'], 'Successful rAIven usage should be recorded.');
asms_test_assert(asms_store_last_ai_request(42, 'Monthly summary'), 'Successful usage should be persisted to account meta.');
asms_test_assert(
    'Monthly summary' === $asms_test_post_meta[42]['_asms_last_ai_request']['operation'],
    'Persisted usage should include the operation label.'
);

asms_test_reset([
    'raiven' => new WP_Error('raiven_failed', 'rAIven failed.'),
    'openai' => 'OpenAI fallback',
]);
$result = asms_generate_ai_text('Input', 'Instructions');
asms_test_assert('OpenAI fallback' === $result, 'OpenAI should run when rAIven generation fails.');
asms_test_assert(['raiven', 'openai'] === array_column($asms_test_attempts, 'provider'), 'Fallback order should be rAIven then OpenAI.');
$usage = asms_get_last_ai_request();
asms_test_assert('openai' === $usage['provider_id'] && $usage['used_fallback'], 'OpenAI fallback usage should be recorded.');

$schema = [
    'type'                 => 'object',
    'properties'           => [
        'answer' => [
            'type' => 'string',
            'enum' => ['ok'],
        ],
    ],
    'required'             => ['answer'],
    'additionalProperties' => false,
];

asms_test_reset([
    'raiven' => "```json\n{\"answer\":\"ok\"}\n```",
    'openai' => '{"answer":"ok"}',
]);
$result = asms_generate_ai_text('Input', 'Instructions', $schema);
asms_test_assert('{"answer":"ok"}' === $result, 'Valid fenced rAIven JSON should be normalized and accepted.');
asms_test_assert(false === $asms_test_attempts[0]['structured'], 'rAIven must not receive unsupported native structured-output options.');
asms_test_assert(false !== strpos($asms_test_attempts[0]['instructions'], 'Return only valid JSON'), 'rAIven should receive JSON-only instructions.');

asms_test_reset([
    'raiven' => '{"answer":"unsupported"}',
    'openai' => '{"answer":"ok"}',
]);
$result = asms_generate_ai_text('Input', 'Instructions', $schema);
asms_test_assert('{"answer":"ok"}' === $result, 'Invalid rAIven structured data should fall back to OpenAI.');
asms_test_assert(true === $asms_test_attempts[1]['structured'], 'OpenAI should use native structured output.');

$fixed_length_schema = [
    'type'     => 'array',
    'minItems' => 2,
    'maxItems' => 2,
    'items'    => ['type' => 'string'],
];
asms_test_assert(
    !asms_ai_json_matches_schema('["one"]', $fixed_length_schema),
    'Incomplete classification arrays should fail validation and permit fallback.'
);
asms_test_assert(
    asms_ai_json_matches_schema('["one","two"]', $fixed_length_schema),
    'Complete fixed-length classification arrays should pass validation.'
);

$asms_test_raiven_key = '';
asms_test_reset([
    'raiven' => 'Native connector success',
    'openai' => 'Unexpected',
]);
$result = asms_generate_ai_text('Input', 'Instructions');
asms_test_assert(
    'Native connector success' === $result,
    'The native rAIven provider should be tried even when its legacy key helper cannot read the WordPress connector key.'
);
asms_test_assert(['raiven'] === array_column($asms_test_attempts, 'provider'), 'The native rAIven provider should remain authoritative.');
$usage = asms_get_last_ai_request();
asms_test_assert(
    'raiven' === $usage['provider_id'],
    'Successful native rAIven usage should be recorded even when the legacy key helper is empty.'
);

$asms_test_raiven_model = '';
asms_test_reset([
    'raiven' => 'Explicit model success',
    'openai' => 'Unexpected',
]);
$result = asms_generate_ai_text('Input', 'Instructions');
$usage = asms_get_last_ai_request();
asms_test_assert('Explicit model success' === $result, 'rAIven should use its explicitly selected native model.');
asms_test_assert(
    ['raiven', 'qwen3.8-flash-next-nvfp4'] === $asms_test_attempts[0]['model'],
    'Legacy empty model settings must not remove the explicit rAIven model preference.'
);
asms_test_assert(
    'qwen3.8-flash-next-nvfp4' === $usage['model'],
    'The selected rAIven model should be identified in the usage panel.'
);

define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);
function get_transient($key) { return $GLOBALS['asms_test_transients'][$key] ?? false; }
function set_transient($key, $value, $duration) { $GLOBALS['asms_test_transients'][$key] = $value; }
function get_post_meta($id, $key, $single) { return $GLOBALS['asms_test_post_meta'][$id][$key] ?? ''; }
function wp_slash($value) { return addslashes($value); }
function add_post_meta($id, $key, $value, $unique) {
    if (!isset($GLOBALS['asms_test_post_meta'][$id][$key])) {
        $GLOBALS['asms_test_post_meta'][$id][$key] = stripslashes($value);
    }
}
asms_test_reset(['raiven' => "November's saved summary"]);
$today = new DateTimeImmutable('2026-12-14', new DateTimeZone('Australia/Sydney'));
$rows = [['date' => '2026-11-24', 'notes' => 'November work'], ['date' => '2026-12-05', 'notes' => 'December work']];
function get_post_status($id) { return $id === 42 ? 'publish' : 'draft'; }
function get_post_datetime($id) { return new DateTimeImmutable('2026-10-31 23:55:00', new DateTimeZone('Australia/Sydney')); }
asms_test_assert('2026-10-01' === asms_report_start_month(42, $today, $rows)->format('Y-m-d'), 'Publication wins when it predates imported entries.');
asms_test_assert('2026-09-01' === asms_report_start_month(42, $today, array_merge($rows, [
    ['date' => 'invalid'], ['date' => '2026-09-20'],
]))->format('Y-m-d'), 'An earlier valid entry wins even if imported out of order.');
asms_test_assert('2026-10-01' === asms_report_start_month(42, $today, [])->format('Y-m-d'), 'An empty published account starts in its publication month.');
asms_test_assert('2026-11-01' === asms_report_start_month(43, $today, $rows)->format('Y-m-d'), 'A draft with entries starts in the first entry month.');
asms_test_assert('2026-12-01' === asms_report_start_month(43, $today, [])->format('Y-m-d'), 'An empty draft previews the current month before publication.');
asms_test_assert("November's saved summary" === asms_last_month_summary(42, $rows, $today), 'Last month is generated if missing.');
asms_test_assert("November's saved summary" === get_post_meta(42, '_asms_summary_2026-11', true), 'The completed-month summary is stored on the account.');
$GLOBALS['asms_test_transients'] = [];
asms_test_assert("November's saved summary" === asms_last_month_summary(42, [], $today), 'Saved summaries survive transient expiry.');
asms_test_assert(1 === count($asms_test_attempts), 'The saved summary does not trigger another AI call.');
asms_test_assert('' === asms_last_month_summary(43, array_slice($rows, 1), $today), 'A month with no notes does not generate a summary.');
asms_test_assert(1 === count($asms_test_attempts), 'No AI call is made without notes.');

function add_action(...$args) {}
function add_filter(...$args) {}
function get_option($key, $default) { return $GLOBALS['asms_test_terms'] ?? $default; }
function sanitize_textarea_field($value) { return trim($value); }
function wp_generate_uuid4() { return 'synthetic-term-id'; }
require dirname(__DIR__) . '/as-ms-reporting/functions/terms.php';
function asms_read_entry_rows($id) { return $GLOBALS['asms_week_rows']; }
function asms_write_report_delta($id, $previous, $next) {
    if ($GLOBALS['asms_week_rows'] !== $previous) {
        return false;
    }
    $GLOBALS['asms_week_rows'] = $next;
    return true;
}
require dirname(__DIR__) . '/as-ms-reporting/functions/role-reprocessing.php';

$targets = asms_role_job_targets(['Example User' => 'Other'], ['example user' => 'Director']);
asms_test_assert($targets === ['example user' => 'Director'], 'Role changes use the same normalized person key as imports.');
$row = ['name' => 'example user', 'role' => 'Other', 'date' => '2026-11-02', 'title' => 'Support', 'type' => 'Other', 'amount' => 50, 'notes' => 'Keep this'];
$next_week = array_replace($row, ['date' => '2026-11-09']);
$outside = array_replace($row, ['date' => '2027-11-01']);
$GLOBALS['asms_week_rows'] = [$row, $row, $next_week, $outside];
$weeks = asms_role_job_weeks($GLOBALS['asms_week_rows'], $targets, new DateTimeImmutable('2026-11-01'));
asms_test_assert($weeks === ['2026-11-02', '2026-11-09'], 'Segments count affected Monday-to-Sunday weeks inside the report window.');
$job = ['weeks' => $weeks, 'done' => 0, 'targets' => $targets, 'from' => '2026-11-01', 'until' => '2027-11-01'];
asms_test_reset([]);
asms_test_assert(is_wp_error(asms_process_role_job_week(42, $job)), 'A provider failure leaves a retryable week.');
asms_test_assert($GLOBALS['asms_week_rows'] === [$row, $row, $next_week, $outside], 'A failed week commits nothing.');
asms_test_reset(['raiven' => '{"classifications":[{"type":"Break/Fix"},{"type":"Break/Fix"}]}']);
asms_test_assert(asms_process_role_job_week(42, $job) === true, 'The same week can be retried.');
$updated = array_replace($row, ['role' => 'Director', 'type' => 'Break/Fix']);
asms_test_assert($GLOBALS['asms_week_rows'] === [$updated, $updated, $next_week, $outside], 'Only the affected week changes, without touching duplicate entries, amounts or notes.');

$defaults = asms_default_terms();
$submitted = [];
foreach ($defaults as $group => $list) {
    foreach (array_reverse($list, true) as $id => $term) {
        $submitted[$group][] = ['id' => $id, 'label' => $term['label'], 'definition' => $term['definition'], 'status' => 'active'];
    }
}
foreach ($submitted['classifications'] as &$term) {
    if ($term['id'] === 'Break/Fix') {
        $term['label'] = 'Incident Resolution';
        $term['definition'] = 'Resolve an incident or urgent defect.';
    } elseif ($term['id'] === 'Enhancements') {
        $term['status'] = 'retired';
    }
}
unset($term);
$submitted['classifications'][] = ['id' => '', 'label' => 'Client Enablement', 'definition' => 'Help clients adopt a workflow.', 'status' => 'active'];
$terms = asms_validate_terms($submitted, $defaults);
asms_test_assert(is_array($terms) && array_key_first($terms['classifications']) === 'Other', 'Terms are saved in the submitted order.');
asms_test_assert(asms_term_label('classifications', 'Break/Fix', $terms) === 'Incident Resolution', 'Renaming keeps the historical term ID.');
asms_test_assert(!isset(asms_active_terms('classifications', $terms)['Enhancements']), 'Retired terms are kept out of the AI choices.');
$GLOBALS['asms_test_terms'] = $terms;
asms_test_reset(['raiven' => '{"classifications":[{"type":"term-synthetic-term-id"}]}']);
$result = as_ms_classify_data([$row]);
asms_test_assert($result[0]['type'] === 'term-synthetic-term-id' && strpos($asms_test_attempts[0]['instructions'], 'Help clients adopt a workflow.') !== false, 'Saved definitions and IDs reach classification.');
asms_test_reset(['raiven' => '{"classifications":[{"type":"Enhancements"}]}']);
asms_test_assert(is_wp_error(as_ms_classify_data([$row])), 'Retired IDs cannot be returned for a new classification.');

echo "AI provider routing, monthly summaries, weekly reprocessing, and MS Terms tests passed.\n";
