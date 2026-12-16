<?php

define('ABSPATH', __DIR__);

function add_action() {
}

function add_shortcode() {
}

function absint($value) {
    return abs((int) $value);
}

function wp_date($format, $timestamp = null) {
    $timestamp = null === $timestamp ? strtotime('2026-09-23 12:00:00 UTC') : $timestamp;

    return gmdate($format, $timestamp);
}

function wp_timezone() { return new DateTimeZone('UTC'); }
function get_permalink($account) { return 'https://example.test/report/' . $account->ID; }
function get_posts($args) { return $args; }
function admin_url($path) { return '/wp-admin/' . $path; }
function wp_create_nonce($action) { return 'test-nonce'; }
function checked($value, $expected, $echo) { return $value === $expected ? ' checked="checked"' : ''; }
function esc_url($value) { return esc_attr($value); }

function esc_attr($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function esc_html($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function sanitize_title($value) {
    return trim(strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string) $value)), '-');
}

function sanitize_html_class($value) {
    return preg_replace('/[^A-Za-z0-9_-]/', '', (string) $value);
}

require dirname(__DIR__) . '/as-ms-reporting/functions/shortcodes.php';

function asms_portfolio_assert($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$base_data = [
    'current_tcv'       => 100,
    'actual_to_date'    => 50,
    'remaining_balance' => 50,
    'suggested_pace'    => 10,
    'months_delivered'  => 4,
    'guidance'          => 'Stay the Course',
    'monthly_variations_by_month' => ['2026-08' => 100.0, '2026-07' => -25.0, '2026-09' => 900.0],
    'monthly_actuals_by_month' => [
        '2026-06' => 100,
        '2026-07' => 200,
        '2026-08' => 300,
    ],
];

$grouped_accounts = [
    '2026-08' => [
        ['data' => array_merge($base_data, ['latest_month' => '2026-08'])],
        ['data' => array_merge($base_data, [
            'latest_month' => '2026-08',
            'months_delivered' => 6,
            'guidance' => 'Increase Pace',
        ])],
    ],
    '2026-07' => [
        ['data' => array_merge($base_data, ['latest_month' => '2026-07', 'months_delivered' => 6])],
    ],
    '2026-06' => [
        ['data' => array_merge($base_data, ['latest_month' => '2026-06', 'months_delivered' => 12])],
    ],
    '2026-05' => [
        ['data' => array_merge($base_data, ['latest_month' => '2026-05', 'months_delivered' => 12, 'guidance' => 'Closed'])],
    ],
];

$summary = asms_get_accounts_summary($grouped_accounts);
asms_portfolio_assert(!isset(asms_portfolio_accounts()['meta_query']) && asms_portfolio_accounts()['post_status'] === 'publish', 'Portfolio reads all published accounts without viewer assignments.');
asms_portfolio_assert(asms_related_accounts_for_user(42)['meta_query'][0]['value'] === 'i:42;', 'Tile access continues to use the viewer assignment.');
asms_portfolio_assert(asms_is_alphasys_email('staff@AlphaSys.com.au'), 'AlphaSys email matching is case insensitive.');
asms_portfolio_assert(!asms_is_alphasys_email('staff@alphasys.com.au.example') && !asms_is_alphasys_email('alphasys.com.au@example.org'), 'Similar email strings do not get internal controls.');
$account = (object) ['ID' => 42];
asms_portfolio_assert(asms_single_related_report_url([$account]) === 'https://example.test/report/42', 'One report can be opened directly.');
asms_portfolio_assert(asms_single_related_report_url([]) === '' && asms_single_related_report_url([$account, $account]) === '', 'Zero and multiple reports should not redirect.');

asms_portfolio_assert(count($summary['month_actuals']) === 12 && $summary['month_actuals'][-12] === null, 'History should cover 12 completed months and distinguish missing data.');
asms_portfolio_assert(abs($summary['monthly_run_rate'] - 400 / 12) < 0.0001, 'Closed TCV should be excluded from the revenue run rate.');
asms_portfolio_assert($summary['current_tcv'] === 400.0 && $summary['open_count'] === 4, 'Portfolio Total TCV should be the same open TCV used for run rate.');
$trial = array_replace($base_data, ['current_tcv' => 300, 'agreement_duration' => 3]);
$mixed_terms = asms_get_accounts_summary([[['data' => $base_data], ['data' => $trial]]]);
asms_portfolio_assert(abs($mixed_terms['monthly_run_rate'] - (100 / 12 + 300 / 3)) < 0.0001, 'Revenue run rate should divide each agreement by its own duration.');
asms_portfolio_assert(asms_account_agreement_age($trial) === 3, 'Reported agreement age must stay within the configured term.');
asms_portfolio_assert($summary['actual_to_date'] === 200.0 && $summary['remaining_balance'] === 200.0, 'Portfolio used and remaining totals should use the same open agreements.');
asms_portfolio_assert(asms_account_is_open(['guidance' => 'Closed', 'agreement_status' => 'open']), 'An explicit open agreement should override automatic guidance.');
asms_portfolio_assert(!asms_account_is_open(['guidance' => 'Increase Pace', 'agreement_status' => 'closed']), 'An explicitly closed agreement should be excluded.');
asms_portfolio_assert($summary['suggested_pace'] === 40.0, 'Closed agreements should be excluded from delivery pace.');
asms_portfolio_assert(asms_pace_period_values(25000) === [300000 / 52, 25000, 300000], 'Week and Year derive from the monthly seed.');
$short_term = array_replace($base_data, ['current_tcv' => 900, 'agreement_duration' => 3, 'start_month' => '2026-05']);
$open_term = array_replace($base_data, ['current_tcv' => 1200, 'agreement_duration' => 12, 'start_month' => '2026-07']);
$accounts = [[['data' => $short_term], ['data' => $open_term]]];
$june = asms_get_accounts_summary($accounts, '2026-06', true);
$july = asms_get_accounts_summary($accounts, '2026-07', true);
$august = asms_get_accounts_summary($accounts, '2026-08', true);
asms_portfolio_assert($june['monthly_run_rate'] === 300.0 && $june['annual_revenue'] === 1700.0, 'June month should include the trial only and the year should include 11 months of the July contract.');
asms_portfolio_assert($july['monthly_run_rate'] === 400.0 && $july['annual_revenue'] === 1500.0, 'July should include both contracts and count only their remaining terms.');
asms_portfolio_assert($august['monthly_run_rate'] === 100.0 && $august['annual_revenue'] === 1100.0, 'An ended trial must drop out of August revenue.');
asms_portfolio_assert($july['current_tcv'] === 2100.0 && $july['current_tcv'] === $august['current_tcv'], 'Usage Month should not change current portfolio TCV.');
asms_portfolio_assert(asms_revenue_rate_display($july) === ['$92', '$400', '$1,500'], 'Revenue display should show the monthly pace and contracted year value.');
$future = array_replace($short_term, ['start_month' => '2027-05']);
$forecast = asms_get_accounts_summary([[['data' => $future]]], '2026-06');
asms_portfolio_assert($forecast['monthly_run_rate'] === 0.0 && $forecast['annual_revenue'] === 300.0, 'Only the first month of a future trial should fit in the forecast.');
$renewing = asms_get_accounts_summary($accounts, '2026-06');
asms_portfolio_assert($renewing['monthly_run_rate'] === 300.0 && $renewing['annual_revenue'] === 4700.0, 'The unchecked default should project renewals after term end without bringing future starts forward.');
$renewing_after_term = asms_get_accounts_summary($accounts, '2026-08', false);
asms_portfolio_assert($renewing_after_term['monthly_run_rate'] === 400.0 && $renewing_after_term['annual_revenue'] === 4800.0, 'The assumed renewal should contribute throughout the forecast after term end.');
asms_portfolio_assert($renewing['current_tcv'] === $june['current_tcv'] && $renewing['month_actuals'] === $june['month_actuals'], 'Renewal mode should only affect forecast revenue.');
$explicit_zero = asms_get_accounts_summary([[['data' => array_replace($base_data, ['monthly_actuals_by_month' => ['2026-08' => 0, '2026-09' => 1000]])]]]);
asms_portfolio_assert($explicit_zero['month_actuals'][-1] === 0.0 && !isset($explicit_zero['month_actuals'][0]), 'A recorded zero is retained and the incomplete month is excluded.');
$pace_html = asms_render_accounts_pace_card($summary);
asms_portfolio_assert(strpos($pace_html, 'Usage Run Rate') !== false && strpos($pace_html, '>$1,500</td>') !== false, 'Usage pace includes recorded delivery from closed agreements.');
asms_portfolio_assert(strpos($pace_html, 'Usage Run Rate*</th>') !== false && strpos($pace_html, '* Numbers based on the Usage Month. Week usage is average from that month') !== false, 'The usage measure should have a matching footnote.');
asms_portfolio_assert(strpos($pace_html, '<div class="ms-pace-controls"><p class="ms-usage-note">') !== false && strpos($pace_html, 'from that month.</p><div class="ms-pace-options">') !== false, 'The note and selector should share a row with the note first.');
asms_portfolio_assert(strpos($pace_html, 'class="ms-committed-only"> Committed only') !== false, 'Committed only starts unchecked.');
$selected_pace = asms_render_accounts_pace_card($summary, '2026-07', true);
asms_portfolio_assert(strpos($selected_pace, 'class="ms-committed-only" checked="checked"') !== false, 'An explicitly selected committed forecast should render checked.');
asms_portfolio_assert(strpos($selected_pace, '>$1,000</td>') !== false && strpos($selected_pace, '>$1,500</td>') === false, 'A selected completed month supplies the usage rate.');
asms_portfolio_assert(strpos($selected_pace, 'data-ms-usage-rate') !== false && strpos($selected_pace, 'data-ms-nonce="test-nonce"') !== false, 'The usage selector should expose only the authenticated AJAX configuration.');
asms_portfolio_assert(strpos($selected_pace, 'open agreements') === false, 'The Pace card should omit the open agreement summary.');
asms_portfolio_assert(strpos($pace_html, '<tr><th scope="row">Suggested Delivery Pace</th><td>$9</td><td>$40</td><td>$480</td></tr>') !== false, 'Yearly suggested pace should annualise the monthly value.');
$portfolio_html = asms_render_accounts_total_card($summary);
asms_portfolio_assert(strpos($portfolio_html, '<th scope="row">MS Accounts</th><td>4</td>') !== false, 'MS Accounts should show the portfolio-wide count of open agreements.');
asms_portfolio_assert(strpos($portfolio_html, '>Portfolio</h2><div class="ms-summary-card ms-analytics-panel">') !== false, 'Portfolio heading should precede its card.');
asms_portfolio_assert(strpos($pace_html, '>Pace</h2><div class="ms-summary-card ms-analytics-panel">') !== false, 'Pace heading should precede its card.');
asms_portfolio_assert(strpos($portfolio_html, '<thead><tr><th scope="col">Measure</th><th scope="col">Value</th>') !== false && strpos($pace_html, '<thead>') !== false, 'Both panels have a visible header row so their three measures align.');
asms_portfolio_assert(strpos($portfolio_html . $pace_html, 'ms-analytics-note') === false, 'The analytics panels should omit explanatory captions.');

asms_portfolio_assert(1 === $summary['months_delivered'][4], 'Agreement age should count cards by delivered month.');
asms_portfolio_assert(2 === $summary['months_delivered'][6], 'Repeated agreement ages should be aggregated.');
asms_portfolio_assert(1 === $summary['months_delivered'][12], 'Month 12 should include the open agreement only.');
asms_portfolio_assert(0 === asms_account_agreement_age(['months_delivered' => 12, 'guidance' => 'Closed']), 'Closed agreements must not match the Month 12 filter.');
asms_portfolio_assert(12 === asms_account_agreement_age(['months_delivered' => 12, 'guidance' => 'Decrease Pace']), 'Open Month 12 cards must match the filter.');
asms_portfolio_assert(0 === $summary['guidance']['Closed'], 'Closed agreements should not appear in current portfolio guidance.');
asms_portfolio_assert(1500.0 === $summary['month_actuals'][-1], 'August actuals should include closed agreements.');
asms_portfolio_assert(count($summary['month_variations']) === 12 && $summary['month_variations'][-1] === 500.0, 'Variation history includes closed agreements.');
asms_portfolio_assert($summary['month_variations'][-2] === -125.0 && $summary['month_variations'][-3] === 0.0 && !isset($summary['month_variations'][0]), 'Variation history preserves negatives and zeroes and excludes the current month.');
asms_portfolio_assert(1000.0 === $summary['month_actuals'][-2], 'July actuals should include closed agreements.');
asms_portfolio_assert(500.0 === $summary['month_actuals'][-3], 'June actuals should include closed agreements.');
asms_portfolio_assert(1 === $summary['guidance']['Increase Pace'], 'Increase Pace cards should remain in the pace summary.');
asms_portfolio_assert(3 === $summary['guidance']['Stay the Course'], 'Stay the Course cards should remain in the pace summary.');

$html = asms_render_accounts_heatmaps($summary);

asms_portfolio_assert(false !== strpos($html, '<h3>MS Agreement Age</h3>'), 'Agreement-age title should render.');
asms_portfolio_assert(substr_count($html, 'data-ms-filter-age="12"') === 2, 'Both the Month 12 label and count should filter the cards.');
asms_portfolio_assert(substr_count($html, 'data-ms-filter-pace="Stay the Course"') === 2, 'Both the pace label and count should filter the cards.');
asms_portfolio_assert(false !== strpos($html, '<h3>Recent Monthly Usage</h3>'), 'The history title should render.');
asms_portfolio_assert(substr_count($html, 'data-ms-filter-variation-month=') === 12, 'Each of the 12 variation totals should filter by calendar month.');
asms_portfolio_assert(strpos($html, 'data-ms-filter-variation-month="2026-07"') !== false, 'Variation filters should use an unambiguous year and month.');
asms_portfolio_assert(strpos($html, 'Recent Monthly Usage') < strpos($html, 'Recent Monthly Variations') && strpos($html, '−$125') !== false, 'Signed variations should render below usage.');
asms_portfolio_assert(false !== strpos($html, '<h3>Pace Guidance</h3>'), 'Pace-guidance title should render.');
asms_portfolio_assert(false !== strpos($html, '<th scope="col">Sep ’25</th>'), 'The first completed calendar month should render.');
asms_portfolio_assert(false !== strpos($html, '<th scope="col">Aug ’26</th>'), 'The last completed calendar month should render.');
asms_portfolio_assert(false !== strpos($html, '>No data</td>'), 'Missing months should be labelled.');
asms_portfolio_assert(false !== strpos($html, '>$1,500</td>'), 'Monthly usage should render portfolio totals as currency.');
asms_portfolio_assert(
    1 === substr_count($html, 'ms-portfolio-heatmap-compact'),
    'Only the Pace Guidance heatmap uses the compact layout.'
);

echo "Portfolio summary tests passed.\n";
