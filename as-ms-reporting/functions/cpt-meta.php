<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==========================
// POST TYPE
// ==========================

add_action('init', function() {
    register_post_type('ms_account', [
        'label' => 'MS Accounts',
        'public' => true,
        'show_ui' => true,
        'supports' => ['title'],
    ]);
});


// ==========================
// META BOXES
// ==========================

function asms_editor_report_months($account_id, DateTimeImmutable $today, array $rows) {
    $month = asms_report_start_month($account_id, $today, $rows);
    $months = [];
    for ($index = 0; $index < 12; $index++) {
        $months[$month->format('Y-m')] = wp_date('M Y', $month->getTimestamp());
        $month = $month->modify('+1 month');
    }
    return $months;
}

function asms_editor_selected_month($months, DateTimeImmutable $today, $prefer_current) {
    $requested = isset($_GET['asms_entry_month']) && is_string($_GET['asms_entry_month'])
        ? wp_unslash($_GET['asms_entry_month']) : '';
    if (isset($months[$requested])) {
        return $requested;
    }
    $current = $today->format('Y-m');
    $previous = $today->modify('first day of this month')->modify('-1 month')->format('Y-m');
    if (isset($months[$current]) && ($prefer_current || !isset($months[$previous]))) {
        return $current;
    }
    return isset($months[$previous]) ? $previous : array_key_first($months);
}

function asms_render_monthly_summary_tabs($post) {
    $rows = as_ms_get_report_data($post->ID);
    $today = current_datetime();
    $months = asms_editor_report_months($post->ID, $today, $rows);
    $current = $today->format('Y-m');
    $previous = $today->modify('first day of this month')->modify('-1 month')->format('Y-m');
    $previous_summary = asms_last_month_summary($post->ID, $rows, $today);
    $summaries = [];

    foreach ($months as $key => $label) {
        $summary = '';
        if ($key < $current) {
            $summary = $key === $previous ? $previous_summary : get_post_meta($post->ID, '_asms_summary_' . $key, true);
        } elseif ($key === $current) {
            $notes = asms_month_to_date_notes($rows, $today->format('Y-m-d'));
            if ($notes !== '') {
                $summary = asms_live_month_summary($post->ID, $notes, '', false);
            }
        }
        $summaries[$key] = [
            'label' => $label,
            'summary' => $summary,
        ];
    }

    $selected = asms_editor_selected_month($months, $today, !empty($summaries[$current]['summary']));
    echo '<div class="asms-monthly-summaries" data-selected="' . esc_attr($selected)
        . '" data-account="' . esc_attr($post->ID) . '" data-account-title="' . esc_attr($post->post_title)
        . '" data-ajax-url="' . esc_url(admin_url('admin-ajax.php'))
        . '" data-delete-nonce="' . esc_attr(wp_create_nonce('asms_delete_report_month_' . $post->ID)) . '">';
    echo '<div class="asms-summary-tabs asms-month-controls" aria-label="Report months" hidden>';
    foreach ($summaries as $key => $item) {
        echo '<button type="button" class="button" id="asms-tab-' . esc_attr($key)
            . '" aria-controls="asms-panel-' . esc_attr($key) . '">' . esc_html($item['label']) . '</button>';
    }
    echo '</div>';
    foreach ($summaries as $key => $item) {
        echo '<section id="asms-panel-' . esc_attr($key) . '" aria-labelledby="asms-tab-' . esc_attr($key) . '">';
        echo '<h3>' . esc_html($item['label']) . '</h3>';
        echo '<div class="asms-summary-content">';
        echo $item['summary'] !== '' ? wpautop(esc_html($item['summary'])) : '<p>No summary for this month.</p>';
        echo '</div>';
        echo '</section>';
    }
    $legacy = get_post_meta($post->ID, 'ms_current_month_ai_summary', true);
    echo '<details><summary>Legacy manual summary</summary>'
        . '<textarea class="ms-meta-field" name="ms_current_month_ai_summary" aria-label="Legacy manual summary">'
        . esc_textarea($legacy) . '</textarea></details>';
    echo '<p class="asms-month-actions" hidden><button type="button" class="button-link button-link-delete asms-delete-month">Delete month</button>'
        . ' <span class="asms-delete-month-status" role="status"></span></p></div>';
}

add_action('wp_ajax_asms_delete_report_month', function () {
    $id = (int) ($_POST['account'] ?? 0);
    if (get_post_type($id) !== 'ms_account' || !current_user_can('edit_post', $id)
        || !check_ajax_referer('asms_delete_report_month_' . $id, 'nonce', false)) {
        wp_send_json_error('You do not have permission to delete this month.', 403);
    }
    $month = $_POST['month'] ?? '';
    if (!is_string($month) || !preg_match('/^[0-9]{4}-[0-9]{2}$/D', $month)
        || asms_parse_report_date($month . '-01') !== $month . '-01') {
        wp_send_json_error('Select a valid report month.', 400);
    }
    $lock = asms_role_job_lock($id);
    if ($lock === '') {
        wp_send_json_error('This account is being updated. Try again in a moment.', 409);
    }
    try {
        $start = asms_report_start_month($id, current_datetime(), as_ms_get_report_data($id));
        $in_report = $month >= $start->format('Y-m') && $month < $start->modify('+12 months')->format('Y-m');
        $deleted = $in_report ? asms_delete_report_month($id, $month) : false;
    } finally {
        asms_role_job_unlock($lock);
    }
    if (!$in_report) {
        wp_send_json_error('Select one of the months in this report.', 400);
    }
    if ($deleted === false) {
        wp_send_json_error('The month could not be deleted. Try again in a moment.', 500);
    }
    wp_send_json_success();
});

function asms_reporting_roles() {
    return array_keys(asms_active_terms('roles'));
}

function asms_render_role_row($name, $role, $needs_review = false) {
    $roles = asms_reporting_roles();
    if ($role !== '' && !in_array($role, $roles, true)) {
        $roles[] = $role;
    }
    echo '<div class="asms-role-row' . ($needs_review ? ' asms-role-row--review' : '') . '">'
        . '<label><span>Name</span><input type="text" name="asms_role_name[]" value="' . esc_attr($name) . '"></label>';
    echo '<label><span>Role</span><select name="asms_role_value[]">';
    foreach ($roles as $option) {
        echo '<option value="' . esc_attr($option) . '"' . selected($option, $role, false) . '>' . esc_html(asms_term_label('roles', $option)) . '</option>';
    }
    echo '</select></label><button type="button" class="button-link-delete asms-remove-role" aria-label="'
        . esc_attr($name !== '' ? 'Remove ' . $name : 'Remove person') . '">Remove</button>';
    if ($needs_review) {
        echo '<span class="asms-role-review">New from import · review role</span>';
    }
    echo '</div>';
}

function asms_role_map_from_rows($names, $roles, $existing) {
    $map = [];
    foreach ($names as $index => $name) {
        if (!is_string($name)) {
            continue;
        }
        $name = trim(sanitize_text_field($name));
        $key = as_ms_normalize_name($name);
        $role = $roles[$index] ?? '';
        if ($key !== '' && is_string($role)
            && (in_array($role, asms_reporting_roles(), true) || ($role !== '' && ($existing[$name] ?? null) === $role))) {
            $map[$key] = [$name, $role];
        }
    }
    return array_column($map, 1, 0);
}

function asms_render_variation_row($months, $date = '', $amount = '', $comment = '') {
    echo '<div class="asms-role-row"><label><span>Month</span>'
        . '<select name="asms_variation_date[]"><option value="">Select month</option>';
    foreach ($months as $month => $label) {
        // Keep the original day when an existing variation stays in its saved month.
        $selected = substr($date, 0, 7) === $month;
        echo '<option value="' . esc_attr($selected ? $date : $month . '-01') . '"'
            . selected($selected, true, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select></label>'
        . '<label><span>Amount</span><input type="number" step="any" name="asms_variation_amount[]" value="'
        . esc_attr($amount) . '"></label>'
        . '<label><span>Comment</span><input type="text" name="asms_variation_comment[]" value="'
        . esc_attr($comment) . '"></label>'
        . '<button type="button" class="button-link-delete asms-remove-role" aria-label="Remove variation">Remove</button></div>';
}

function asms_variations_from_rows($dates, $amounts, $comments = null) {
    if (!is_array($dates) || !is_array($amounts) || array_keys($dates) !== array_keys($amounts)
        || ($comments !== null && (!is_array($comments) || array_keys($dates) !== array_keys($comments)))) {
        return null;
    }
    $rows = [];
    foreach ($dates as $index => $date) {
        $amount = $amounts[$index];
        $comment = $comments[$index] ?? '';
        if (!is_string($comment)) {
            return null;
        }
        $comment = sanitize_text_field($comment);
        // Only the default option in a new row submits a month without a day.
        $default_month = is_string($date) && strlen($date) === 7
            && asms_parse_report_date($date . '-01') === $date . '-01';
        if (($date === '' || $default_month) && $amount === '' && $comment === '') {
            continue;
        }
        if ($default_month) {
            $date .= '-01';
        }
        if (!is_string($date) || $date === '' || asms_parse_report_date($date) !== $date
            || !is_string($amount) || !is_numeric($amount) || !is_finite((float) $amount)) {
            return null;
        }
        $row = ['date' => $date, 'amount' => (float) $amount];
        if ($comment !== '') {
            $row['comment'] = $comment;
        }
        $rows[] = $row;
    }
    return $rows;
}

add_action('add_meta_boxes', function() {
    
    add_meta_box('ms_csv_import', 'CSV Import', function($p){

        $csv = get_post_meta($p->ID,'ms_csv_import',true);

        echo '<p><label for="asms-harvest-export">Harvest CSV export</label></p>'
            . '<input type="file" id="asms-harvest-export" name="asms_harvest_export" accept=".csv,text/csv">'
            . '<p class="description">Save the account to import the export. Only new entries are added. You can also paste data below.</p>';
        $status = get_post_meta($p->ID, 'asms_import_status', true);
        if ($status) {
            echo '<p>' . esc_html($status) . '</p>';
        }
        echo '<textarea class="ms-meta-field" name="ms_csv_import" aria-label="Paste report data">'
            . esc_textarea($csv)
            . '</textarea>';

    }, 'ms_account');


    add_meta_box('ms_role_map', 'People and Roles', function($p){

        wp_nonce_field('ms_save_meta', 'ms_meta_nonce');
        $role_error = get_post_meta($p->ID, 'asms_roles_save_error', true);
        if ($role_error) {
            echo '<div class="notice notice-error inline"><p>' . esc_html($role_error) . '</p></div>';
        }
        $map = as_ms_get_role_map($p->ID);
        $missing = json_decode(get_post_meta($p->ID, 'ms_missing_names', true), true);
        $missing = is_array($missing) ? $missing : [];
        if ($missing) {
            echo '<div class="notice notice-warning inline"><p>Import paused. Review the new people below. Leave a person as Other if that is their role. Save to retry the retained upload, or choose the CSV again and save.</p></div>';
        }
        echo '<div class="asms-role-map asms-people-repeater"><div class="asms-role-headings" aria-hidden="true"><span>Name</span><span>Role</span></div><div class="asms-role-rows">';
        foreach ($map + $missing as $name => $role) {
            if (is_string($role)) {
                asms_render_role_row((string) $name, $role ?: 'Other', isset($missing[$name]));
            }
        }
        echo '</div><template class="asms-role-template">';
        asms_render_role_row('', 'Other');
        echo '</template><div class="asms-role-actions"><button type="button" class="button asms-add-role">Add person</button>'
            . ' <button type="button" class="button asms-export-people">Export JSON</button>'
            . ' <button type="button" class="button asms-import-people">Import JSON</button>'
            . '<input type="file" accept=".json,application/json" class="asms-people-file" hidden></div>'
            . '<p class="asms-people-status description" role="status"></p>'
            . '<input type="hidden" name="asms_role_map_complete" value="1"></div>';

    }, 'ms_account');
    
    add_meta_box('ms_current_month_ai_summary', 'Monthly AI Summaries', 'asms_render_monthly_summary_tabs', 'ms_account');


    add_meta_box('ms_report_data', 'Report Entries', function($p){

        if ($p->post_status === 'auto-draft') {
            echo '<p>Save the account before reviewing imported entries.</p>';
            return;
        }
        $classification_error = get_post_meta($p->ID, 'ms_classification_error', true);

        if ($classification_error) {
            echo '<p class="notice notice-error inline"><strong>AI classification error:</strong> '
                . esc_html($classification_error)
                . ' Save the account to retry.</p>';
        }

        if (!asms_migrate_report_entries($p->ID)) {
            echo '<div class="notice notice-error inline"><p>The report entries could not be migrated. The original report data is still available and the import can be retried after the issue is resolved.</p></div>';
            return;
        }
        $today = current_datetime();
        $report_rows = as_ms_get_report_data($p->ID);
        $months = asms_editor_report_months($p->ID, $today, $report_rows);
        $current_notes = asms_month_to_date_notes($report_rows, $today->format('Y-m-d'));
        $current_summary = asms_live_month_summary($p->ID, $current_notes, '', false);
        $month = asms_editor_selected_month($months, $today, $current_summary !== '');
        $page = isset($_GET['asms_entry_page']) && is_scalar($_GET['asms_entry_page'])
            ? min(1000000, max(1, absint($_GET['asms_entry_page']))) : 1;
        $base = get_edit_post_link($p->ID, 'raw');
        $month_start = $month . '-01';
        $month_end = (new DateTimeImmutable($month_start))->format('Y-m-t');
        $rows = asms_read_entry_rows($p->ID, $month_start, $month_end, 26, ($page - 1) * 25);
        echo '<nav class="asms-month-controls asms-entry-months" aria-label="Filter report entries by month">';
        foreach ($months as $available => $label) {
            $url = add_query_arg('asms_entry_month', $available, $base) . '#ms_report_data';
            echo '<a class="button" href="' . esc_url($url) . '"' . ($month === $available ? ' aria-current="true"' : '') . '>'
                . esc_html($label) . '</a>';
        }
        echo '</nav>';
        if (!$rows) {
            echo $rows === null ? '<p>Report entries could not be loaded.</p>' : '<p>No entries for these dates.</p>';
        } else {
            echo '<div class="asms-report-entry-list"><table class="widefat striped"><thead><tr>';
            foreach (['Date', 'Person', 'Task', 'Category', 'Amount'] as $heading) {
                echo '<th scope="col">' . esc_html($heading) . '</th>';
            }
            echo '</tr></thead><tbody>';
            foreach (array_slice($rows, 0, 25) as $row) {
                echo '<tr>';
                foreach ([$row['date'], $row['name'] ?? '', $row['title'] ?? '', asms_term_label('classifications', $row['type'] ?? ''), number_format_i18n($row['amount'], 2)] as $cell) {
                    echo '<td>' . esc_html($cell) . '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        }
        $page_url = add_query_arg('asms_entry_month', $month, $base);
        if ($page > 1) {
            echo '<p><a href="' . esc_url(add_query_arg('asms_entry_page', $page - 1, $page_url) . '#ms_report_data') . '">Previous entries</a></p>';
        }
        if (count($rows ?? []) > 25) {
            echo '<p><a href="' . esc_url(add_query_arg('asms_entry_page', $page + 1, $page_url) . '#ms_report_data') . '">Next entries</a></p>';
        }

    }, 'ms_account');


    add_meta_box('ms_variations', 'Variations', function($p){
        $raw = get_post_meta($p->ID, 'ms_variations_json', true);
        echo '<input type="hidden" name="asms_variations_revision" value="' . esc_attr(hash('sha256', $raw)) . '">';
        $variations = $raw === '' ? [] : json_decode($raw, true);
        $dates = $amounts = $comments = [];
        $editable = is_array($variations);
        foreach ($editable ? $variations : [] as $row) {
            if (!is_array($row) || !is_string($row['date'] ?? null) || !is_numeric($row['amount'] ?? null)) {
                $editable = false;
                break;
            }
            $dates[] = asms_parse_report_date($row['date']);
            $amounts[] = (string) $row['amount'];
            $comments[] = $row['comment'] ?? '';
        }
        if (!$editable || count(asms_variations_from_rows($dates, $amounts, $comments) ?? []) !== count($dates)) {
            echo '<p>Review the existing variation data before using the row editor.</p>'
                . '<textarea class="ms-meta-field" name="ms_variations_json" aria-label="Legacy variations">'
                . esc_textarea($raw) . '</textarea>';
            return;
        }
        if (get_post_meta($p->ID, 'asms_variations_error', true)) {
            echo '<div class="notice notice-error inline"><p>Variations were kept unchanged. Review the current rows and select a month and enter a valid amount before saving again.</p></div>';
        }
        $today = current_datetime();
        $month = asms_report_start_month($p->ID, $today, as_ms_get_report_data($p->ID));
        $duration = asms_agreement_duration($p->ID);
        $months = [];
        for ($index = 0; $index < $duration; $index++) {
            $months[$month->format('Y-m')] = wp_date('F Y', $month->getTimestamp());
            $month = $month->modify('+1 month');
        }
        $closing_month = $month->format('Y-m');
        // Include saved months outside the current report window for older agreements.
        foreach ($dates as $date) {
            $saved = $today->modify(substr($date, 0, 7) . '-01');
            $months[$saved->format('Y-m')] = wp_date('F Y', $saved->getTimestamp());
        }
        $current_month = $today->format('Y-m');
        $months[$current_month] = wp_date('F Y', $today->getTimestamp());
        $months[$closing_month] = wp_date('F Y', $month->getTimestamp()) . ' (Month ' . ($duration + 1) . ' · Closing transfer)';
        ksort($months);
        echo '<div class="asms-role-map asms-variations"><div class="asms-role-headings" aria-hidden="true"><span>Month</span><span>Amount</span><span>Comment</span></div><div class="asms-role-rows">';
        foreach ($dates as $index => $date) {
            asms_render_variation_row($months, $date, $amounts[$index], $comments[$index]);
        }
        echo '</div><template class="asms-role-template">';
        asms_render_variation_row($months, $current_month);
        echo '</template><div class="asms-role-actions"><button type="button" class="button asms-add-role">Add variation</button></div>'
            . '<input type="hidden" name="asms_variations_complete" value="1"></div>';
    }, 'ms_account');


    add_meta_box('ms_related_users', 'Related Users', function($p){

        $selected_users = get_post_meta($p->ID, 'ms_related_users', true);
        $selected_users = is_array($selected_users)
            ? array_values(array_unique(array_filter(array_map('absint', $selected_users))))
            : [];

        // Query the site directory once, including subscribers.
        $users = get_users([
            'orderby' => 'display_name',
            'order'   => 'ASC',
            'fields'  => ['ID', 'display_name', 'user_email'],
        ]);
        $labels = [];
        foreach ($users as $user) {
            $labels[$user->ID] = $user->display_name . ($user->user_email !== '' ? ' (' . $user->user_email . ')' : '');
        }

        echo '<input type="hidden" name="ms_related_users_present" value="1">';
        echo '<ul class="ms-related-users-rows">';
        foreach ($selected_users as $user_id) {
            $label = $labels[$user_id] ?? get_userdata($user_id)->display_name ?? ('User #' . $user_id);
            echo '<li class="ms-related-user-row"><span>' . esc_html($label) . '</span>'
                . '<input type="hidden" name="ms_related_users[]" value="' . esc_attr($user_id) . '">'
                . '<button type="button" class="button ms-remove-related-user" aria-label="'
                . esc_attr('Remove ' . $label) . '">Remove</button></li>';
        }
        echo '</ul>';
        echo '<p class="ms-related-users-empty"' . ($selected_users ? ' hidden' : '') . '>No related users.</p>';
        echo '<div class="ms-related-user-picker" hidden>'
            . '<label for="ms-related-user-search">Search by name or email domain</label>'
            . '<input type="search" id="ms-related-user-search" class="ms-meta-field" autocomplete="off">'
            . '<p class="ms-related-users-no-results" role="status" hidden>No matching users.</p>'
            . '<ul class="ms-related-user-results" aria-label="Matching users" hidden>';
        foreach ($labels as $user_id => $label) {
            echo '<li><label><input type="checkbox" value="' . esc_attr($user_id) . '"> <span>'
                . esc_html($label) . '</span></label></li>';
        }
        echo '</ul><div class="ms-related-user-actions">'
            . '<button type="button" class="button ms-add-related-user" disabled>Add selected users</button>'
            . '<span class="ms-related-user-status" role="status"></span></div>'
            . '<p class="description">Update the account to save changes to related users.</p></div>';
        echo '<template class="ms-related-user-template"><li class="ms-related-user-row"><span></span>'
            . '<input type="hidden" name="ms_related_users[]">'
            . '<button type="button" class="button ms-remove-related-user">Remove</button></li></template>';

    }, 'ms_account');


    add_meta_box('ms_finance', 'Finance', function($p){

        $plan = get_post_meta($p->ID, 'ms_monthly_plan', true);
        $status = get_post_meta($p->ID, 'ms_agreement_status', true);
        echo '<p><label>Agreement status <select name="ms_agreement_status">';
        foreach (['' => 'Automatic', 'open' => 'Open', 'closed' => 'Closed'] as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . selected($status, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label></p>';

        $duration = asms_agreement_duration($p->ID);
        echo '<p><label>Agreement duration <select name="ms_agreement_duration">';
        for ($months = 1; $months <= 12; $months++) {
            echo '<option value="' . esc_attr($months) . '"' . selected($duration, $months, false) . '>'
                . esc_html($months . ($months === 1 ? ' month' : ' months')) . '</option>';
        }
        echo '</select></label></p>';

        echo '<p>Monthly Plan ($)</p>';
        echo '<div>';
        echo '<input class="ms-meta-field" name="ms_monthly_plan" value="'.esc_attr($plan).'">';
        echo '</div>';

        // ==========================
        // NEW: MONTH OVERRIDES
        // ==========================
        echo '<hr><strong>Monthly Overrides (Column-based)</strong>';
        echo '<div>';

        for ($i = 1; $i <= 12; $i++) {
            $val = get_post_meta($p->ID, "ms_month_override_$i", true);
            echo "<p>Month $i: <input name='ms_month_override_$i' value='".esc_attr($val)."'></p>";
        }
        echo '</div>';

        // ==========================
        // NEW: CATEGORY OVERRIDE
        // ==========================
        echo '<hr><strong>Onboarding/Documentation % Override (Months 1–3)</strong>';
        echo '<div>';

        for ($i = 1; $i <= 3; $i++) {
            $val = get_post_meta($p->ID, "ms_onboarding_training_pct_$i", true);
            echo "<p>Month $i: <input name='ms_onboarding_training_pct_$i' value='".esc_attr($val)."'>%</p>";
        }
        echo '</div>';

    }, 'ms_account');

    add_meta_box('ms_ai_api_usage', 'Last AI API Used', function($p){
        $usage = get_post_meta($p->ID, '_asms_last_ai_request', true);

        if (!is_array($usage) || empty($usage['provider_name'])) {
            echo '<p>No successful AI request has been recorded for this account yet.</p>';
            return;
        }

        $timestamp = !empty($usage['timestamp'])
            ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $usage['timestamp'])
            : '';

        echo '<table class="widefat striped ms-ai-usage-table"><tbody>';
        echo '<tr><th scope="row">API</th><td><strong>' . esc_html($usage['provider_name']) . '</strong></td></tr>';
        echo '<tr><th scope="row">Model</th><td><code>' . esc_html($usage['model'] ?? '') . '</code></td></tr>';
        echo '<tr><th scope="row">Operation</th><td>' . esc_html($usage['operation'] ?? '') . '</td></tr>';
        echo '<tr><th scope="row">Routing</th><td>' . esc_html($usage['route'] ?? '') . '</td></tr>';
        echo '<tr><th scope="row">Completed</th><td>' . esc_html($timestamp) . '</td></tr>';
        echo '</tbody></table>';

        if (!empty($usage['used_fallback'])) {
            echo '<p class="description"><strong>OpenAI fallback:</strong> rAIven was attempted first but did not complete this request successfully.</p>';
        }
    }, 'ms_account', 'advanced', 'low');


});


// ==========================
// SAVE
// ==========================

add_action('post_edit_form_tag', function ($post) {
    if ($post->post_type === 'ms_account') {
        echo ' enctype="multipart/form-data"';
    }
});

add_action('save_post', function($id){

    if (get_post_type($id) !== 'ms_account') return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if ( wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) return;

    if (!isset($_POST['ms_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_meta_nonce'])), 'ms_save_meta')) {
        return;
    }

    // ==========================
    // SAVE STANDARD FIELDS
    // ==========================

    $textarea_fields = [
        'ms_current_month_notes',
        'ms_current_month_ai_summary',
    ];

    $previous_notes = get_post_meta($id, 'ms_current_month_notes', true);
    foreach ( $textarea_fields as $key ) {
        if ( isset( $_POST[ $key ] ) ) {
            update_post_meta( $id, $key, sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) );
        }
    }
    if (isset($_POST['asms_variations_complete']) || isset($_POST['ms_variations_json'])) {
        $previous = get_post_meta($id, 'ms_variations_json', true);
        $revision = isset($_POST['asms_variations_revision']) && is_string($_POST['asms_variations_revision'])
            ? $_POST['asms_variations_revision'] : '';
        $variations = asms_variations_from_rows(
            wp_unslash($_POST['asms_variation_date'] ?? []),
            wp_unslash($_POST['asms_variation_amount'] ?? []),
            isset($_POST['asms_variation_comment']) ? wp_unslash($_POST['asms_variation_comment']) : null
        );
        $next = isset($_POST['asms_variations_complete'])
            ? ($variations === null ? false : wp_json_encode($variations))
            : (is_string($_POST['ms_variations_json']) ? wp_unslash($_POST['ms_variations_json']) : false);
        if ($next === false || ($next !== '' && !is_array(json_decode($next, true)))
            || !hash_equals(hash('sha256', $previous), $revision)
            || ($next !== $previous && !update_post_meta($id, 'ms_variations_json', wp_slash($next), $previous))) {
            update_post_meta($id, 'asms_variations_error', true);
        } else {
            delete_post_meta($id, 'asms_variations_error');
        }
    }
    if (isset($_POST['asms_role_map_complete'])) {
        $names = wp_unslash($_POST['asms_role_name'] ?? []);
        $roles = wp_unslash($_POST['asms_role_value'] ?? []);
        if (is_array($names) && is_array($roles) && array_keys($names) === array_keys($roles)) {
            $map = asms_role_map_from_rows($names, $roles, as_ms_get_role_map($id));
            if (!asms_save_account_roles($id, $map)) {
                update_post_meta($id, 'asms_roles_save_error', 'Role changes could not be saved. Finish any running reprocessing and try saving the assignments again.');
                return;
            }
            delete_post_meta($id, 'asms_roles_save_error');
        }
    } elseif (isset($_POST['ms_role_map_json']) && is_string($_POST['ms_role_map_json'])) {
        $legacy_map = wp_unslash($_POST['ms_role_map_json']);
        if (is_array(json_decode($legacy_map, true))) {
            if (!asms_save_account_roles($id, json_decode($legacy_map, true))) {
                update_post_meta($id, 'asms_roles_save_error', 'Role changes could not be saved. Try saving the assignments again.');
                return;
            }
            delete_post_meta($id, 'asms_roles_save_error');
        }
    }


    if ( isset( $_POST['ms_monthly_plan'] ) ) {
        update_post_meta( $id, 'ms_monthly_plan', sanitize_text_field( wp_unslash( $_POST['ms_monthly_plan'] ) ) );
    }
    if (isset($_POST['ms_agreement_status']) && is_string($_POST['ms_agreement_status'])) {
        $status = wp_unslash($_POST['ms_agreement_status']);
        if (in_array($status, ['', 'open', 'closed'], true)) {
            update_post_meta($id, 'ms_agreement_status', $status);
        }
    }

    if (isset($_POST['ms_agreement_duration']) && is_string($_POST['ms_agreement_duration'])
        && preg_match('/^(?:[1-9]|1[0-2])$/D', $_POST['ms_agreement_duration'])) {
        update_post_meta($id, 'ms_agreement_duration', (int) $_POST['ms_agreement_duration']);
    }

    // Store related users as an array of unique, valid WordPress user IDs.
    if (isset($_POST['ms_related_users_present'])) {
        $related_users = isset($_POST['ms_related_users']) && is_array($_POST['ms_related_users'])
            ? array_map('absint', wp_unslash($_POST['ms_related_users']))
            : [];

        $related_users = array_values(array_unique(array_filter(
            $related_users,
            function($user_id) {
                return get_userdata($user_id) !== false;
            }
        )));

        if ($related_users) {
            update_post_meta($id, 'ms_related_users', $related_users);
        } else {
            delete_post_meta($id, 'ms_related_users');
        }
    }

    // ==========================
    // NEW: SAVE MONTH OVERRIDES
    // ==========================
    for ($i = 1; $i <= 12; $i++) {
        if (isset($_POST["ms_month_override_$i"])) {
            update_post_meta($id, "ms_month_override_$i", sanitize_text_field(wp_unslash($_POST["ms_month_override_$i"])));
        }
    }

    // ==========================
    // NEW: SAVE CATEGORY OVERRIDES
    // ==========================
    for ($i = 1; $i <= 3; $i++) {
        if (isset($_POST["ms_onboarding_training_pct_$i"])) {
            update_post_meta($id, "ms_onboarding_training_pct_$i", sanitize_text_field(wp_unslash($_POST["ms_onboarding_training_pct_$i"])));
        }
    }
    
    if (!empty($_POST['ms_current_month_notes']) && empty($_FILES['asms_harvest_export']['name'])
        && !in_array(true, array_map(static function ($row) { return isset($row['notes']); }, as_ms_get_report_data($id)), true)) {

        $notes = trim(sanitize_textarea_field(wp_unslash($_POST['ms_current_month_notes'])));
    
        if ($notes !== '' && ($notes !== $previous_notes || get_post_meta($id, 'ms_current_month_ai_summary', true) === '')) {
            $summary = as_ms_summarise_notes($notes);
    
            if ($summary !== '') {
                update_post_meta($id, 'ms_current_month_ai_summary', $summary);
                asms_store_last_ai_request($id, 'Monthly summary');
            }
        }
    }


    // ==========================
    // CSV IMPORT
    // ==========================

    $csv = isset($_POST['ms_csv_import']) && is_string($_POST['ms_csv_import']) ? trim(wp_unslash($_POST['ms_csv_import'])) : '';
    $file = $_FILES['asms_harvest_export'] ?? [];
    if (!empty($file['name'])) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file($file['tmp_name'])
            || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv'
            || $file['size'] > 5 * MB_IN_BYTES) {
            update_post_meta($id, 'asms_import_status', 'Choose a valid CSV export up to 5 MB and try again.');
            return;
        }
        $csv = file_get_contents($file['tmp_name']);
        if ($csv === false || trim($csv) === '') {
            update_post_meta($id, 'asms_import_status', 'The uploaded CSV was empty or could not be read.');
            return;
        }
    }

    if ($csv !== '') {

        update_post_meta($id, 'ms_csv_import', wp_slash($csv));
        delete_post_meta($id, 'asms_import_status');

        $parsed = as_ms_parse_csv($csv, $id);

        if (empty($parsed)) {
            delete_post_meta($id, 'ms_missing_names');
            update_post_meta($id, 'asms_import_status', 'Could not read any report entries. Check the export columns and try again.');
            return;
        }

        if (!asms_migrate_report_entries($id) || ($existing = asms_read_entry_rows($id)) === null) {
            update_post_meta($id, 'asms_import_status', 'The report entry table could not be prepared. The CSV was retained for retry.');
            return;
        }
        [$matched, $delta] = asms_report_import_delta($existing, $parsed);
        $missing = [];
        foreach ($delta as $row) {
            if (empty($row['role']) && !empty($row['name'])) {
                $missing[$row['name']] = 'Other';
            }
        }
        if ($missing) {
            $map = as_ms_get_role_map($id);
            // Replace blank mappings for this upload without touching other people.
            foreach ($map as $name => $role) {
                $key = as_ms_normalize_name((string) $name);
                if (isset($missing[$key])) {
                    unset($map[$name]);
                }
            }
            update_post_meta($id, 'ms_role_map_json', wp_slash(wp_json_encode((object) ($map + $missing))));
            update_post_meta($id, 'ms_missing_names', wp_slash(wp_json_encode($missing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)));
            update_post_meta($id, 'asms_import_status', 'Import paused. Review the new people in People and Roles, then save to retry or select the CSV again.');
            return;
        }

        delete_post_meta($id, 'ms_missing_names');

        $classified = as_ms_classify_data($delta);

        if (is_wp_error($classified)) {
            update_post_meta($id, 'ms_classification_error', $classified->get_error_message());
            return;
        }

        $merged = array_merge($matched, $classified);
        if ($merged !== $existing) {
            if (!asms_write_report_delta($id, $existing, $merged)) {
                update_post_meta($id, 'asms_import_status', 'The report changed during import or could not be saved. Reload and retry the import.');
                return;
            }
        }
        delete_post_meta($id, 'ms_classification_error');
        if ($classified) {
            asms_store_last_ai_request($id, 'Report classification');
        }
        update_post_meta($id, 'asms_import_status', sprintf(
            'Added %d entries. Matched %d already in this account.',
            count($classified),
            count($parsed) - count($classified)
        ));

        delete_post_meta($id,'ms_csv_import');
        delete_post_meta($id,'ms_missing_names');
        return;
    }

    // Repair rows previously saved without a valid category. This runs when an
    // editor saves the account, so no AI request is made from the front end.
    $role_job = get_post_meta($id, '_asms_role_job', true);
    if (is_array($role_job) && $role_job['done'] < count($role_job['weeks'])) {
        return;
    }
    $reclassified = asms_reclassify_uncategorized_report_data($id);

    if (is_wp_error($reclassified)) {
        update_post_meta($id, 'ms_classification_error', $reclassified->get_error_message());
    } else {
        delete_post_meta($id, 'ms_classification_error');
    }

});


// ==========================
// HELPERS
// ==========================

function as_ms_get_variations($id){
    return json_decode(get_post_meta($id,'ms_variations_json',true),true) ?: [];
}

function as_ms_get_role_map($id){
    $map = json_decode(get_post_meta($id,'ms_role_map_json',true),true);
    return is_array($map) ? $map : [];
}
