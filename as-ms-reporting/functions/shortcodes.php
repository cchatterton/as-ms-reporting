<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Display MS Accounts related to the current user.
 *
 * Usage: [ms_related_accounts]
 */
 
/**
 * Redirect logged-out visitors when [ms_require_login]
 * is present on the current page.
 */
function ms_require_login_redirect() {

    // Never redirect someone who is already logged in.
    if (is_user_logged_in()) {
        return;
    }

    if (!is_singular() || is_page('login-pin')) {
        return;
    }

    $post = get_queried_object();

    if (
        $post instanceof WP_Post
        && has_shortcode($post->post_content, 'ms_require_login')
    ) {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        nocache_headers();
        wp_safe_redirect(home_url('/login-pin/'));
        exit;
    }
}

add_action('template_redirect', 'ms_require_login_redirect', 1);


/**
 * The shortcode has no visible output.
 */
function ms_require_login_shortcode() {
    return '';
}

add_shortcode('ms_require_login', 'ms_require_login_shortcode');
 
function asms_related_accounts_for_user($user_id) {
    return get_posts([
        'post_type'      => 'ms_account',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
        'meta_query'     => [
            [
                'key'     => 'ms_related_users',
                'value'   => 'i:' . $user_id . ';',
                'compare' => 'LIKE',
            ],
        ],
    ]);
}

function asms_portfolio_accounts() {
    return get_posts([
        'post_type'      => 'ms_account',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'ID',
        'order'          => 'ASC',
    ]);
}

function asms_single_related_report_url($accounts) {
    return count($accounts) === 1 ? (string) get_permalink(reset($accounts)) : '';
}

add_action('template_redirect', static function () {
    if (!is_user_logged_in() || !is_singular() || is_singular('ms_account') || is_preview() || is_feed()) {
        return;
    }
    $page = get_queried_object();
    if (!$page instanceof WP_Post || !has_shortcode($page->post_content, 'ms_related_accounts')) {
        return;
    }
    $url = asms_single_related_report_url(asms_related_accounts_for_user(get_current_user_id()));
    if ($url !== '' && wp_safe_redirect($url, 302)) {
        exit;
    }
}, 20);

function ms_related_accounts_shortcode() {

    if (!is_user_logged_in()) {
        return '<p>Please log in to view your accounts.</p>';
    }

    $accounts = asms_related_accounts_for_user(get_current_user_id());
    $can_filter = asms_current_user_can_view_account_totals();

    if (!$accounts && !$can_filter) {
        return '<p>No accounts found.</p>';
    }

    // Stored builder content may render the shortcode after template_redirect.
    if (!is_singular('ms_account') && !is_preview() && !is_feed()) {
        $report_url = asms_single_related_report_url($accounts);
        if ($report_url !== '' && wp_validate_redirect($report_url, '') !== '') {
            wp_enqueue_script('asms-agreement-filter', ASMS_PLUGIN_URL . 'scripts/asms-agreement-filter.js', [], ASMS_VERSION, true);
            return '<p class="ms-single-report"><a href="' . esc_url($report_url) . '">Open report</a></p>';
        }
    }

    $grouped_accounts = [];
    $card_data_by_id = [];

    foreach ($accounts as $account) {
        $card_data = asms_get_account_card_data($account->ID);
        $card_data_by_id[$account->ID] = $card_data;
        $group_key = $card_data['latest_month'] ?: 'no-data';

        if (!isset($grouped_accounts[$group_key])) {
            $grouped_accounts[$group_key] = [];
        }

        $grouped_accounts[$group_key][] = [
            'account' => $account,
            'data'    => $card_data,
        ];
    }

    uksort($grouped_accounts, function($first, $second) {
        if ('no-data' === $first) {
            return 1;
        }

        if ('no-data' === $second) {
            return -1;
        }

        return strcmp($second, $first);
    });

    $output = '<div class="ms-related-accounts">';
    if ($can_filter) {
        wp_enqueue_script('asms-agreement-filter', ASMS_PLUGIN_URL . 'scripts/asms-agreement-filter.js', [], ASMS_VERSION, true);
        $portfolio = [];
        foreach (asms_portfolio_accounts() as $account) {
            $portfolio[] = ['data' => $card_data_by_id[$account->ID] ?? asms_get_account_card_data($account->ID)];
        }
        $usage_month = isset($_GET['ms_usage_month']) && is_string($_GET['ms_usage_month'])
            ? sanitize_text_field(wp_unslash($_GET['ms_usage_month'])) : '';
        $committed_only = ($_GET['ms_committed_only'] ?? '') === '1';
        $summary = asms_get_accounts_summary([$portfolio], $usage_month, $committed_only);
        $output .= '<section class="ms-account-group ms-account-totals-group"><div class="ms-analytics-grid">';
        $output .= asms_render_accounts_total_card($summary);
        $output .= asms_render_accounts_pace_card($summary, $usage_month, $committed_only);
        $output .= '</div>';
        if ($summary['open_count'] === 0) {
            $output .= '<p>No open agreements.</p>';
        }
        $output .= asms_render_accounts_heatmaps($summary) . '</section>';
        if ($accounts) {
            $search_id = wp_unique_id('ms-client-search-');
            $output .= '<div class="ms-client-search" hidden><h2 class="ms-account-group-title"><label for="'
                . esc_attr($search_id) . '">Search clients</label></h2><input type="search" id="'
                . esc_attr($search_id) . '" class="ms-client-search-input" placeholder="Client name"></div>'
                . '<div class="ms-agreement-filter-status" hidden><p role="status"></p>'
                . '<button type="button" class="ms-clear-agreement-filter">Show all agreements</button></div>';
        } else {
            $output .= '<p>No client reports assigned to you.</p>';
        }
    }

    foreach ($grouped_accounts as $month => $group_accounts) {
        $month_label = 'no-data' === $month
            ? 'No data available'
            : 'Report Month: ' . wp_date('F Y', strtotime($month . '-01'));

        $output .= '<section class="ms-account-group" data-ms-agreement-group>';
        $output .= '<h2 class="ms-account-group-title">' . esc_html($month_label) . '</h2>';
        $output .= '<div class="ms-account-card-grid">';

        foreach ($group_accounts as $group_account) {
            $output .= '<div class="ms-agreement-card-slot" data-ms-agreement-age="'
                . esc_attr(asms_account_agreement_age($group_account['data'])) . '" data-ms-pace-guidance="'
                . esc_attr($group_account['data']['guidance']) . '" data-ms-client-name="'
                . esc_attr(get_the_title($group_account['account'])) . '"';
            if ($can_filter) {
                $output .= ' data-ms-variation-months="' . esc_attr(implode(' ', $group_account['data']['variation_months'])) . '"';
            }
            $output .= '>';
            $output .= asms_render_account_card(
                $group_account['account'],
                $group_account['data']
            );
            $output .= '</div>';
        }

        $output .= '</div></section>';
    }

    $output .= '</div>';

    return $output;
}

/**
 * Check whether the current user can see portfolio-wide account totals.
 *
 * @return bool
 */
function asms_current_user_can_view_account_totals() {
    $user = wp_get_current_user();

    if (!$user || !$user->exists()) {
        return false;
    }

    return asms_is_alphasys_email($user->user_email);
}

function asms_is_alphasys_email($email) {
    $email = trim((string) $email);
    $separator = strrpos($email, '@');
    return $separator !== false && $separator > 0
        && strcasecmp(substr($email, $separator + 1), 'alphasys.com.au') === 0;
}

/**
 * Aggregate all account cards into portfolio totals.
 *
 * @param array<string, array<int, array<string, mixed>>> $grouped_accounts Grouped cards.
 * @return array<string, mixed>
 */
function asms_account_agreement_age($data) {
    $duration = $data['agreement_duration'] ?? 12;
    $month = min($duration, max(0, absint($data['months_delivered'])));
    return $month === $duration && !asms_account_is_open($data) ? 0 : $month;
}

function asms_account_is_open($data) {
    if (($data['agreement_status'] ?? '') === 'open') {
        return true;
    }
    if (($data['agreement_status'] ?? '') === 'closed') {
        return false;
    }
    return ($data['guidance'] ?? '') !== 'Closed';
}

function asms_get_accounts_summary($grouped_accounts, $usage_month = '', $committed_only = false) {
    $usage_months = asms_completed_usage_months();
    $usage_month = isset($usage_months[$usage_month]) ? $usage_month : array_key_first($usage_months);
    $period_start = new DateTimeImmutable($usage_month . '-01', wp_timezone());
    $summary = [
        'current_tcv'       => 0,
        'actual_to_date'    => 0,
        'remaining_balance' => 0,
        'suggested_pace'    => 0,
        'monthly_run_rate'  => 0.0,
        'annual_revenue'    => 0.0,
        'open_count'       => 0,
        'months_delivered'  => array_fill(0, 13, 0),
        'month_actuals'     => array_fill(-12, 12, null),
        'month_variations'  => array_fill(-12, 12, 0.0),
        'guidance'          => [
            'Increase Pace'   => 0,
            'Stay the Course' => 0,
            'Decrease Pace'   => 0,
            'Closed'          => 0,
        ],
    ];

    foreach ($grouped_accounts as $group_accounts) {
        foreach ($group_accounts as $group_account) {
            $data = $group_account['data'];
            // Historical usage and variations include closed agreements.
            $monthly_actuals = isset($data['monthly_actuals_by_month'])
                && is_array($data['monthly_actuals_by_month'])
                ? $data['monthly_actuals_by_month']
                : [];

            foreach ($monthly_actuals as $actual_month => $actual_value) {
                $relative_month = asms_get_relative_report_month($actual_month);

                if ($relative_month !== null && array_key_exists($relative_month, $summary['month_actuals']) && $actual_value !== null) {
                    $summary['month_actuals'][$relative_month] = ($summary['month_actuals'][$relative_month] ?? 0.0) + (float) $actual_value;
                }
            }
            foreach ($data['monthly_variations_by_month'] ?? [] as $month => $amount) {
                $offset = asms_get_relative_report_month($month);
                if ($offset !== null && isset($summary['month_variations'][$offset])) {
                    $summary['month_variations'][$offset] += $amount;
                }
            }
            if (!asms_account_is_open($data)) {
                continue;
            }
            $months_delivered = asms_account_agreement_age($data);
            $summary['current_tcv'] += (float) $data['current_tcv'];
            $start = new DateTimeImmutable(($data['start_month'] ?? $usage_month) . '-01', wp_timezone());
            $duration = $data['agreement_duration'] ?? 12;
            $offset = 12 * ((int) $period_start->format('Y') - (int) $start->format('Y'))
                + (int) $period_start->format('n') - (int) $start->format('n');
            $monthly_revenue = (float) $data['current_tcv'] / $duration;
            if ($offset >= 0 && (!$committed_only || $offset < $duration)) {
                $summary['monthly_run_rate'] += $monthly_revenue;
            }
            // Count the overlap with the forecast, extending the current rate past term end in renewal mode.
            $forecast_end = $offset + 12;
            $revenue_end = $committed_only ? min($duration, $forecast_end) : $forecast_end;
            $revenue_months = max(0, $revenue_end - max(0, $offset));
            $summary['annual_revenue'] += $monthly_revenue * $revenue_months;
            $summary['actual_to_date'] += (float) $data['actual_to_date'];
            $summary['remaining_balance'] += (float) $data['remaining_balance'];
            $summary['open_count']++;
            $summary['suggested_pace'] += (float) $data['suggested_pace'];
            if ($months_delivered > 0) {
                $summary['months_delivered'][$months_delivered]++;
            }
            if (isset($summary['guidance'][$data['guidance']])) {
                $summary['guidance'][$data['guidance']]++;
            }
        }
    }

    return $summary;
}

/**
 * Return a report month's offset from the current calendar month.
 *
 * For example, the previous calendar month is -1.
 *
 * @param string $report_month Month formatted as Y-m.
 * @return int|null
 */
function asms_get_relative_report_month($report_month) {
    if (!is_string($report_month) || !preg_match('/^(\d{4})-(\d{2})$/', $report_month, $matches)) {
        return null;
    }

    $report_year = (int) $matches[1];
    $report_month_number = (int) $matches[2];

    if ($report_month_number < 1 || $report_month_number > 12) {
        return null;
    }

    $current_year = (int) wp_date('Y');
    $current_month_number = (int) wp_date('n');

    return (($report_year * 12) + $report_month_number)
        - (($current_year * 12) + $current_month_number);
}

/**
 * Render the AlphaSys-only portfolio totals card.
 *
 * @param array<string, mixed> $summary Aggregated card data.
 * @return string
 */
function asms_render_accounts_total_card($summary) {
    $rows = [
        'Total TCV'                    => asms_card_money($summary['current_tcv']),
        'TCV Used'                     => asms_card_money($summary['actual_to_date']),
        'TCV Remaining'                => asms_card_money($summary['remaining_balance']),
        'MS Accounts'                  => number_format($summary['open_count']),
    ];

    $output = '<section class="ms-analytics-section"><h2 class="ms-account-group-title">Portfolio</h2>'
        . '<div class="ms-summary-card ms-analytics-panel">';
    $output .= '<div class="ms-analytics-scroll"><table class="ms-analytics-table ms-portfolio-table">'
        . '<thead><tr>'
        . '<th scope="col">Measure</th>'
        . '<th scope="col">Value</th>'
        . '</tr></thead><tbody>';

    foreach ($rows as $label => $value) {
        $classes = [];

        if ('TCV Remaining' === $label && $summary['remaining_balance'] < 0) {
            $classes[] = 'ms-negative';
        }

        $class_attribute = $classes
            ? ' class="' . esc_attr(implode(' ', $classes)) . '"'
            : '';

        $output .= '<tr><th scope="row">' . esc_html($label) . '</th><td' . $class_attribute . '>'
            . esc_html($value) . '</td></tr>';
    }

    $output .= '</tbody></table></div></div></section>';

    return $output;
}

function asms_pace_period_values($monthly) {
    return $monthly === null ? [null, null, null] : [
        $monthly * 12 / 52, $monthly, $monthly * 12,
    ];
}

function asms_completed_usage_months() {
    $months = [];
    $start = new DateTimeImmutable(wp_date('Y-m-01'), wp_timezone());
    for ($offset = -1; $offset >= -12; $offset--) {
        $date = $start->modify($offset . ' months');
        $months[$date->format('Y-m')] = $offset;
    }
    return $months;
}

function asms_usage_rate_display($monthly) {
    return array_map(static function ($value) {
        return $value === null ? 'No data' : asms_card_money($value);
    }, asms_pace_period_values($monthly));
}

add_action('wp_ajax_asms_usage_rate', static function () {
    if (!check_ajax_referer('asms_usage_rate', 'nonce', false) || !asms_current_user_can_view_account_totals()) {
        wp_send_json_error(['message' => 'Reload the report and try again.'], 403);
    }
    $month = isset($_POST['month']) && is_string($_POST['month']) ? sanitize_text_field(wp_unslash($_POST['month'])) : '';
    $months = asms_completed_usage_months();
    if (!isset($months[$month])) {
        wp_send_json_error(['message' => 'Choose a completed usage month.'], 400);
    }
    $portfolio = [];
    foreach (asms_portfolio_accounts() as $account) {
        $portfolio[] = ['data' => asms_get_account_card_data($account->ID)];
    }
    $committed_only = ($_POST['committed_only'] ?? '') === '1';
    $summary = asms_get_accounts_summary([$portfolio], $month, $committed_only);
    wp_send_json_success([
        'values' => asms_usage_rate_display($summary['month_actuals'][$months[$month]]),
        'revenue' => asms_revenue_rate_display($summary),
    ]);
});

function asms_revenue_rate_display($summary) {
    $values = asms_usage_rate_display($summary['monthly_run_rate']);
    $values[2] = asms_card_money($summary['annual_revenue']);
    return $values;
}

function asms_render_accounts_pace_card($summary, $usage_month = '', $committed_only = false) {
    $months = asms_completed_usage_months();
    $usage_month = isset($months[$usage_month]) ? $usage_month : array_key_first($months);
    $rows = [
        'Revenue Run Rate' => asms_revenue_rate_display($summary),
        'Usage Run Rate' => asms_usage_rate_display($summary['month_actuals'][$months[$usage_month]]),
        'Suggested Delivery Pace' => asms_usage_rate_display($summary['suggested_pace']),
    ];
    $output = '<section class="ms-analytics-section"><h2 class="ms-account-group-title">Pace</h2>'
        . '<div class="ms-summary-card ms-analytics-panel">'
        . '<div class="ms-analytics-scroll"><table class="ms-analytics-table"><thead><tr>'
        . '<th scope="col">Measure</th><th scope="col">Week</th><th scope="col">Month</th><th scope="col">Year</th>'
        . '</tr></thead><tbody>';
    foreach ($rows as $label => $values) {
        $is_usage = $label === 'Usage Run Rate';
        $attribute = $is_usage ? ' data-ms-usage-rate' : ($label === 'Revenue Run Rate' ? ' data-ms-revenue-rate' : '');
        $output .= '<tr' . $attribute . '><th scope="row">'
            . esc_html($label . ($is_usage ? '*' : '')) . '</th>';
        foreach ($values as $value) {
            $output .= '<td>' . esc_html($value) . '</td>';
        }
        $output .= '</tr>';
    }
    $output .= '</tbody></table></div><div class="ms-pace-controls">'
        . '<p class="ms-usage-note">* Numbers based on the Usage Month. Week usage is average from that month.</p>';
    $output .= '<div class="ms-pace-options">'
        . '<div class="ms-pace-commitment"><label><input type="checkbox" class="ms-committed-only"' . checked($committed_only, true, false)
        . '> Committed only</label><span class="ms-pace-spinner" aria-hidden="true"></span>'
        . '<span class="ms-pace-loading" role="status"></span></div>'
        . '<label>Usage month <select class="ms-usage-month" data-ms-ajax-url="' . esc_url(admin_url('admin-ajax.php'))
        . '" data-ms-nonce="' . esc_attr(wp_create_nonce('asms_usage_rate')) . '">';
    foreach ($months as $month => $offset) {
        $output .= '<option value="' . esc_attr($month) . '"' . ($month === $usage_month ? ' selected' : '') . '>'
            . esc_html($month) . '</option>';
    }
    return $output . '</select></label></div><span class="ms-usage-status" role="status"></span></div></div></section>';
}

/**
 * Render the AlphaSys-only agreement-age, report-recency and pace heatmaps.
 *
 * @param array<string, mixed> $summary Aggregated card data.
 * @return string
 */
function asms_render_accounts_heatmaps($summary) {
    $month_counts = [];

    for ($month = 1; $month <= 12; $month++) {
        $month_counts['Month ' . $month] = $summary['months_delivered'][$month] ?? 0;
    }

    $month_actual_totals = [];
    $month_variation_totals = [];
    $variation_months = [];
    foreach (array_reverse(asms_completed_usage_months(), true) as $month => $offset) {
        $date = new DateTimeImmutable($month . '-01', wp_timezone());
        $label = wp_date('M ’y', $date->getTimestamp());
        $month_actual_totals[$label] = $summary['month_actuals'][$offset];
        $month_variation_totals[$label] = $summary['month_variations'][$offset];
        $variation_months[$label] = $month;
    }

    $guidance_counts = [
        'Increase Pace'   => $summary['guidance']['Increase Pace'] ?? 0,
        'Stay the Course' => $summary['guidance']['Stay the Course'] ?? 0,
        'Decrease Pace'   => $summary['guidance']['Decrease Pace'] ?? 0,
    ];

    $output = '<div class="ms-portfolio-heatmaps">';
    $output .= asms_render_accounts_heatmap_table(
        'MS Agreement Age',
        $month_counts,
        'number',
        'age'
    );
    $output .= asms_render_accounts_heatmap_table(
        'Recent Monthly Usage',
        $month_actual_totals,
        'money'
    );
    $output .= asms_render_accounts_heatmap_table(
        'Recent Monthly Variations',
        $month_variation_totals,
        'money',
        'variation-month',
        $variation_months
    );
    $output .= asms_render_accounts_heatmap_table(
        'Pace Guidance',
        $guidance_counts,
        'number',
        'pace'
    );
    $output .= '</div>';

    return $output;
}

/**
 * Render a single-row portfolio heatmap table.
 *
 * @param string                   $title  Table title.
 * @param array<string, int|float|null> $values Labelled values.
 * @param string $format Value format: number or money.
 * @param string $filter Filter to attach to the cells.
 * @param array<string, string> $filter_values Optional filter values keyed by column label.
 * @return string
 */
function asms_render_accounts_heatmap_table($title, $values, $format = 'number', $filter = '', $filter_values = []) {
    $magnitudes = array_map(static function ($value) { return abs((float) $value); }, $values);
    $maximum = $magnitudes ? max($magnitudes) : 0;
    $classes = [
        'ms-portfolio-heatmap',
        'ms-portfolio-heatmap-' . sanitize_html_class(sanitize_title($title)),
    ];

    if (3 === count($values)) {
        $classes[] = 'ms-portfolio-heatmap-compact';
    }
    if ($format === 'money' && count($values) === 12) {
        $classes[] = 'ms-portfolio-heatmap-history';
    }

    $output = '<section class="' . esc_attr(implode(' ', $classes)) . '">';
    $output .= '<h3>' . esc_html($title) . '</h3>';
    $output .= '<div class="ms-analytics-scroll"><table><thead><tr>';

    $attribute = 'data-ms-filter-' . $filter;
    $filterable_header = $filter === 'age' || $filter === 'pace';
    $month = 0;
    foreach (array_keys($values) as $label) {
        $month++;
        $output .= $filterable_header ? '<th scope="col" class="ms-heatmap-filter-cell">' : '<th scope="col">';
        if ($filterable_header) {
            $output .= '<button type="button" class="ms-agreement-filter-button" ' . $attribute . '="' . esc_attr($filter === 'age' ? $month : $label)
                . '" aria-pressed="false" disabled>' . esc_html($label) . '</button>';
        } else {
            $output .= esc_html($label);
        }
        $output .= '</th>';
    }

    $output .= '</tr></thead><tbody><tr>';

    $month = 0;
    foreach ($values as $label => $value) {
        $month++;
        $alpha = $maximum > 0 ? abs((float) $value) / $maximum : 0;
        $colour = $value < 0 ? '180, 35, 45' : '0, 128, 0';
        $background = 'rgba(' . $colour . ', ' . number_format($alpha, 3, '.', '') . ')';
        $display_value = $value === null ? 'No data' : ('money' === $format
            ? ($value < 0 ? '−' . asms_card_money(abs($value)) : asms_card_money($value)) : $value);

        $output .= '<td class="ms-heat-cell' . ($filter !== '' ? ' ms-heatmap-filter-cell' : '') . '" style="background-color: '
            . esc_attr($background) . '">';
        if ($filter !== '') {
            $filter_value = $filter_values[$label] ?? ($filter === 'age' ? $month : $label);
            $description = $filter === 'variation-month' ? 'Agreements with variations in ' . $label : 'Filter ' . $label . ' agreements';
            $output .= '<button type="button" class="ms-agreement-filter-button" ' . $attribute . '="' . esc_attr($filter_value)
                . '" aria-label="' . esc_attr($description . ': ' . $display_value)
                . '" aria-pressed="false" disabled>' . esc_html($display_value) . '</button>';
        } else {
            $output .= esc_html($display_value);
        }
        $output .= '</td>';
    }

    $output .= '</tr></tbody></table></div></section>';

    return $output;
}

/**
 * Calculate the pace data shown on an account card.
 *
 * @param int $account_id Account post ID.
 * @param array|null $data Report entries, if already loaded.
 * @return array<string, mixed>
 */
function asms_get_account_card_data($account_id, $data = null) {
    $data = $data ?? as_ms_get_report_data($account_id);
    $plan = (float) get_post_meta($account_id, 'ms_monthly_plan', true);
    $vars = json_decode(get_post_meta($account_id, 'ms_variations_json', true), true);
    $vars = is_array($vars) ? $vars : [];

    $dated_rows = array_filter($data, function($row) {
        return !empty($row['date']) && false !== strtotime($row['date']);
    });

    $timestamps = array_map(function($row) {
        return strtotime($row['date']);
    }, $dated_rows);

    $latest_timestamp = $timestamps ? max($timestamps) : null;
    $latest_month = $latest_timestamp ? wp_date('Y-m', $latest_timestamp) : '';

    $start = asms_report_start_month($account_id, current_datetime(), $dated_rows);

    $duration = asms_agreement_duration($account_id);
    $start_month = $start->format('Y-m');
    $closing_month = $start->modify('+' . $duration . ' months')->format('Y-m');
    $months = [];

    // Keep recorded usage and overrides in portfolio history after a term is shortened.
    for ($index = 1; $index <= 12; $index++) {
        $month_key = $start->format('Y-m');
        $months[$month_key] = [
            'actual'    => 0,
            'recorded'  => false,
            'variation' => 0,
            'override'  => get_post_meta($account_id, 'ms_month_override_' . $index, true),
        ];
        $start = $start->modify('+1 month');
    }

    foreach ($dated_rows as $row) {
        $month_key = wp_date('Y-m', strtotime($row['date']));

        if (isset($months[$month_key])) {
            $months[$month_key]['actual'] += (float) ($row['amount'] ?? 0);
            $months[$month_key]['recorded'] = true;
        }
    }

    $monthly_variations_by_month = [];
    $variation_months = [];
    foreach ($vars as $variation) {
        if (empty($variation['date']) || false === strtotime($variation['date'])) {
            continue;
        }

        $month_key = wp_date('Y-m', strtotime($variation['date']));
        $amount = (float) ($variation['amount'] ?? 0);
        if ($amount != 0.0) {
            $variation_months[$month_key] = true;
        }
        $monthly_variations_by_month[$month_key] = ($monthly_variations_by_month[$month_key] ?? 0.0) + $amount;

        if (isset($months[$month_key])) {
            $months[$month_key]['variation'] += $amount;
        }
    }

    $actual_to_date = 0;
    $months_delivered = 0;
    $total_variations = 0;
    $monthly_actuals = [];
    $monthly_actuals_by_month = [];

    foreach ($months as $month_key => $month) {
        $has_override = '' !== $month['override'] && null !== $month['override'];
        $actual = $has_override
            ? (float) str_replace(',', '', (string) $month['override'])
            : $month['actual'];

        $monthly_actuals[] = $actual;
        if ($has_override || $month['recorded']) {
            $monthly_actuals_by_month[$month_key] = $actual;
        }

        if ($month_key >= $closing_month) {
            continue;
        }

        if ($actual > 0) {
            $actual_to_date += $actual;
            $months_delivered++;
        }

        $total_variations += $month['variation'];
    }

    // The month after the service term accepts closing variations only.
    $closing_variation = $monthly_variations_by_month[$closing_month] ?? 0.0;
    $current_tcv = ($plan * $duration) + $total_variations + $closing_variation;
    $remaining_balance = $current_tcv - $actual_to_date;
    if ($closing_variation != 0.0) {
        $remaining_balance = round($remaining_balance, 2);
    }
    $months_remaining = max($duration - $months_delivered, 0);
    $suggested_pace = $months_remaining ? $remaining_balance / $months_remaining : 0;
    $current_rolling_average = $months_delivered ? $actual_to_date / $months_delivered : 0;
    $guidance = 'Stay the Course';

    $agreement_status = get_post_meta($account_id, 'ms_agreement_status', true);
    $settled = $closing_variation != 0.0 && $remaining_balance == 0.0;
    if ($agreement_status === 'closed' || ($agreement_status !== 'open' && $settled)) {
        $guidance = 'Closed';
        $suggested_pace = 0;
    } elseif ($remaining_balance < 0) {
        $guidance = 'Decrease Pace';
    } elseif ($months_remaining <= 0 && $agreement_status !== 'open' && $closing_variation == 0.0) {
        $guidance = 'Closed';
    } elseif ($suggested_pace <= 0) {
        $guidance = 'Decrease Pace';
    } elseif ($current_rolling_average > ($suggested_pace * 1.1)) {
        $guidance = 'Decrease Pace';
    } elseif ($current_rolling_average < ($suggested_pace * 0.9)) {
        $guidance = 'Increase Pace';
    }

    return [
        'latest_month'           => $latest_month,
        'current_tcv'            => $current_tcv,
        'closing_month'          => $closing_month,
        'closing_variation'      => $closing_variation,
        'actual_to_date'         => $actual_to_date,
        'remaining_balance'      => $remaining_balance,
        'months_delivered'       => $months_delivered,
        'suggested_pace'         => $suggested_pace,
        'current_rolling_average' => $current_rolling_average,
        'guidance'               => $guidance,
        'agreement_status'       => $agreement_status,
        'monthly_plan'           => $plan,
        'agreement_duration'    => $duration,
        'start_month'           => $start_month,
        'monthly_actuals'        => array_slice($monthly_actuals, 0, $duration),
        'monthly_actuals_by_month' => $monthly_actuals_by_month,
        'monthly_variations_by_month' => $monthly_variations_by_month,
        'variation_months'       => array_keys($variation_months),
        'related_users'          => asms_get_external_related_users($account_id),
    ];
}

/**
 * Return related users whose email address is not an AlphaSys address.
 *
 * @param int $account_id Account post ID.
 * @return WP_User[]
 */
function asms_get_external_related_users($account_id) {
    $user_ids = get_post_meta($account_id, 'ms_related_users', true);

    if (!is_array($user_ids)) {
        return [];
    }

    $users = [];

    foreach (array_unique(array_map('absint', $user_ids)) as $user_id) {
        $user = get_userdata($user_id);

        if (!$user || asms_is_alphasys_email($user->user_email)) {
            continue;
        }

        $users[] = $user;
    }

    usort($users, function($first, $second) {
        return strcasecmp($first->display_name, $second->display_name);
    });

    return $users;
}

/**
 * Format a monetary value for the account card.
 *
 * @param float $value Monetary value.
 * @return string
 */
function asms_card_money($value) {
    return '$' . number_format((float) $value, 0);
}

/**
 * Render the compact agreement delivery chart shown on an account card.
 *
 * @param array<string, mixed> $data Calculated card data.
 * @return string
 */
function asms_render_account_mini_chart($data) {
    $actuals = isset($data['monthly_actuals']) && is_array($data['monthly_actuals'])
        ? array_values(array_map('floatval', $data['monthly_actuals']))
        : [];
    $duration = $data['agreement_duration'] ?? 12;
    $actuals = array_slice(array_pad($actuals, $duration, 0), 0, $duration);
    $column_width = 1200 / $duration;
    $plan = max(0, (float) ($data['monthly_plan'] ?? 0));
    $maximum = max(array_merge([$plan, 1], $actuals));
    $accessible_values = [];
    $plot_height = 92;
    $baseline = 96;

    $output = '<div class="ms-account-mini-chart" role="img" aria-label="';

    foreach ($actuals as $index => $actual) {
        $accessible_values[] = sprintf(
            'Month %d %s',
            $index + 1,
            asms_card_money($actual)
        );
    }

    $output .= esc_attr('Monthly actuals: ' . implode(', ', $accessible_values)) . '">';
    $output .= '<svg viewBox="0 0 1200 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">';
    $output .= '<line class="ms-account-mini-chart-grid" x1="4" y1="32" x2="1196" y2="32" />';
    $output .= '<line class="ms-account-mini-chart-grid" x1="4" y1="64" x2="1196" y2="64" />';
    $output .= '<line class="ms-account-mini-chart-baseline" x1="4" y1="96" x2="1196" y2="96" />';

    foreach ($actuals as $index => $actual) {
        $actual = max(0, $actual);
        $base = min($actual, $plan);
        $over = max($actual - $plan, 0);
        $base_height = ($base / $maximum) * $plot_height;
        $over_height = ($over / $maximum) * $plot_height;
        $x = ($index * $column_width) + 4;
        $base_y = $baseline - $base_height;
        $over_y = $base_y - $over_height;

        $output .= '<rect class="ms-account-mini-chart-empty" x="' . esc_attr($x)
            . '" y="94" width="' . esc_attr($column_width - 8) . '" height="2" />';

        if ($base_height > 0) {
            $output .= '<rect class="ms-account-mini-chart-base" x="' . esc_attr($x)
                . '" y="' . esc_attr(number_format($base_y, 3, '.', ''))
                . '" width="' . esc_attr($column_width - 8) . '" height="' . esc_attr(number_format($base_height, 3, '.', '')) . '" />';
        }

        if ($over_height > 0) {
            $output .= '<rect class="ms-account-mini-chart-over" x="' . esc_attr($x)
                . '" y="' . esc_attr(number_format($over_y, 3, '.', ''))
                . '" width="' . esc_attr($column_width - 8) . '" height="' . esc_attr(number_format($over_height, 3, '.', '')) . '" />';
        }
    }

    $output .= '</svg></div>';

    return $output;
}

/**
 * Render a single account pace card.
 *
 * @param WP_Post              $account Account post.
 * @param array<string, mixed> $data    Calculated card data.
 * @return string
 */
function asms_render_account_card($account, $data) {
    $rows = [
        'Current TCV'             => asms_card_money($data['current_tcv']),
    ];
    if ($data['closing_variation'] != 0.0) {
        $rows['Balanced Transfered'] = asms_card_money($data['closing_variation']);
    }
    $rows += [
        'Actual to Date'          => asms_card_money($data['actual_to_date']),
        'Remaining Balance'       => asms_card_money($data['remaining_balance']),
        'Suggested Monthly Pace'  => asms_card_money($data['suggested_pace']),
        'Current Rolling Average' => asms_card_money($data['current_rolling_average']),
        'Guidance'                => $data['guidance'],
    ];

    $output = '<article class="ms-summary-card ms-account-card">';

    if (asms_current_user_can_view_account_totals() && current_user_can('edit_post', $account->ID)) {
        $edit_url = get_edit_post_link($account->ID, '');

        if ($edit_url) {
            $edit_label = sprintf(
                'Edit %s',
                get_the_title($account->ID)
            );
            $output .= '<a class="ms-account-edit" href="' . esc_url($edit_url)
                . '" target="_blank" rel="noopener noreferrer" aria-label="'
                . esc_attr($edit_label) . '" title="' . esc_attr($edit_label) . '">';
            $output .= '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
                . '<path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zm17.71-10.04a1.003 1.003 0 0 0 0-1.42l-2.5-2.5a1.003 1.003 0 0 0-1.42 0l-1.96 1.96 3.75 3.75 2.13-1.79z"/>'
                . '</svg></a>';
        }
    }

    $output .= sprintf(
        '<h2><a href="%s">%s</a></h2>',
        esc_url(get_permalink($account->ID)),
        esc_html(get_the_title($account->ID))
    );
    $output .= '<table class="ms-guidance-table"><tbody>';

    foreach ($rows as $label => $value) {
        $classes = [];

        if ('Remaining Balance' === $label && $data['remaining_balance'] < 0) {
            $classes[] = 'ms-negative';
        }

        if ('Guidance' === $label) {
            $classes[] = 'ms-guidance-result ' . $value;
        }

        $class_attribute = $classes
            ? ' class="' . esc_attr(implode(' ', $classes)) . '"'
            : '';

        $output .= '<tr><td>' . esc_html($label) . '</td><td' . $class_attribute . '>'
            . esc_html($value) . '</td></tr>';
    }

    $output .= '</tbody></table>';
    $output .= asms_render_account_mini_chart($data);
    $output .= '<div class="ms-account-users">';

    if ($data['related_users']) {
        $output .= '<ul>';

        foreach ($data['related_users'] as $user) {
            $label = $user->display_name;

            // if ($user->user_email) {
            //     $label .= ' (' . $user->user_email . ')';
            // }

            $output .= '<li>' . esc_html($label) . '</li>';
        }

        $output .= '</ul>';
    } else {
        $output .= '<p class="ms-empty">No external related users.</p>';
    }

    $output .= '</div></article>';

    return $output;
}

add_shortcode(
    'ms_related_accounts',
    'ms_related_accounts_shortcode'
);
