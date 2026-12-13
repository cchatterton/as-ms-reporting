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

function asms_render_monthly_summary_tabs($post) {
    $rows = as_ms_get_report_data($post->ID);
    $today = current_datetime();
    $month = asms_report_start_month($rows, $today);
    $current = $today->format('Y-m');
    $previous = $today->modify('first day of this month')->modify('-1 month')->format('Y-m');
    $previous_summary = asms_last_month_summary($post->ID, $rows, $today);
    $summaries = [];

    for ($index = 0; $index < 12; $index++) {
        $key = $month->format('Y-m');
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
            'label' => wp_date('M Y', $month->getTimestamp()),
            'summary' => $summary,
        ];
        $month = $month->modify('+1 month');
    }

    $selected = isset($summaries[$current]) && $summaries[$current]['summary'] !== '' ? $current : $previous;
    if (!isset($summaries[$selected])) {
        $selected = isset($summaries[$current]) ? $current : array_key_first($summaries);
    }
    echo '<div class="asms-monthly-summaries" data-selected="' . esc_attr($selected) . '">';
    echo '<div class="asms-summary-tabs" aria-label="Report months" hidden>';
    foreach ($summaries as $key => $item) {
        echo '<button type="button" class="button" id="asms-tab-' . esc_attr($key)
            . '" aria-controls="asms-panel-' . esc_attr($key) . '">' . esc_html($item['label']) . '</button>';
    }
    echo '</div>';
    foreach ($summaries as $key => $item) {
        echo '<section id="asms-panel-' . esc_attr($key) . '" aria-labelledby="asms-tab-' . esc_attr($key) . '">';
        echo '<h3>' . esc_html($item['label']) . '</h3>';
        echo $item['summary'] !== '' ? wpautop(esc_html($item['summary'])) : '<p>No summary for this month.</p>';
        echo '</section>';
    }
    echo '</div>';

    $legacy = get_post_meta($post->ID, 'ms_current_month_ai_summary', true);
    echo '<details><summary>Legacy manual summary</summary>'
        . '<textarea class="ms-meta-field" name="ms_current_month_ai_summary" aria-label="Legacy manual summary">'
        . esc_textarea($legacy) . '</textarea></details>';
}

function asms_reporting_roles() {
    return ['Platform Owner', 'Managed Services Lead', 'Director', 'FC/TDL', 'TechOps/Dev', 'Other'];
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
        echo '<option value="' . esc_attr($option) . '"' . selected($option, $role, false) . '>' . esc_html($option) . '</option>';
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

function asms_render_variation_row($date = '', $amount = '') {
    echo '<div class="asms-role-row"><label><span>Date</span>'
        . '<input type="date" name="asms_variation_date[]" value="' . esc_attr($date) . '"></label>'
        . '<label><span>Amount</span><input type="number" step="any" name="asms_variation_amount[]" value="'
        . esc_attr($amount) . '"></label>'
        . '<button type="button" class="button-link-delete asms-remove-role" aria-label="Remove variation">Remove</button></div>';
}

function asms_variations_from_rows($dates, $amounts) {
    if (!is_array($dates) || !is_array($amounts) || array_keys($dates) !== array_keys($amounts)) {
        return null;
    }
    $rows = [];
    foreach ($dates as $index => $date) {
        $amount = $amounts[$index];
        if ($date === '' && $amount === '') {
            continue;
        }
        if (!is_string($date) || $date === '' || asms_parse_report_date($date) !== $date
            || !is_string($amount) || !is_numeric($amount) || !is_finite((float) $amount)) {
            return null;
        }
        $rows[] = ['date' => $date, 'amount' => (float) $amount];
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
        $map = as_ms_get_role_map($p->ID);
        $missing = json_decode(get_post_meta($p->ID, 'ms_missing_names', true), true);
        $missing = is_array($missing) ? $missing : [];
        if ($missing) {
            echo '<div class="notice notice-warning inline"><p>Import paused. Review the new people below. Leave a person as Other if that is their role. Save to retry the retained upload, or choose the CSV again and save.</p></div>';
        }
        echo '<div class="asms-role-map"><div class="asms-role-headings" aria-hidden="true"><span>Name</span><span>Role</span></div><div class="asms-role-rows">';
        foreach ($map + $missing as $name => $role) {
            if (is_string($role)) {
                asms_render_role_row((string) $name, $role ?: 'Other', isset($missing[$name]));
            }
        }
        echo '</div><template class="asms-role-template">';
        asms_render_role_row('', 'Other');
        echo '</template><div class="asms-role-actions"><button type="button" class="button asms-add-role">Add person</button></div>'
            . '<input type="hidden" name="asms_role_map_complete" value="1"></div>';

    }, 'ms_account');
    
    add_meta_box('ms_current_month_ai_summary', 'Monthly AI Summaries', 'asms_render_monthly_summary_tabs', 'ms_account');


    add_meta_box('ms_report_data', 'Report Data (JSON)', function($p){

        $classification_error = get_post_meta($p->ID, 'ms_classification_error', true);

        if ($classification_error) {
            echo '<p class="notice notice-error inline"><strong>AI classification error:</strong> '
                . esc_html($classification_error)
                . ' Save the account to retry.</p>';
        }

        $report_json = get_post_meta($p->ID,'ms_report_data_json',true);
        echo '<input type="hidden" name="asms_report_data_hash" value="' . esc_attr(hash('sha256', $report_json)) . '">';
        echo '<textarea class="ms-meta-field" name="ms_report_data_json">'
            . esc_textarea($report_json)
            . '</textarea>';

    }, 'ms_account');


    add_meta_box('ms_variations', 'Variations', function($p){
        $raw = get_post_meta($p->ID, 'ms_variations_json', true);
        $variations = $raw === '' ? [] : json_decode($raw, true);
        $dates = $amounts = [];
        $editable = is_array($variations);
        foreach ($editable ? $variations : [] as $row) {
            if (!is_array($row) || !is_string($row['date'] ?? null) || !is_numeric($row['amount'] ?? null)) {
                $editable = false;
                break;
            }
            $dates[] = asms_parse_report_date($row['date']);
            $amounts[] = (string) $row['amount'];
        }
        if (!$editable || asms_variations_from_rows($dates, $amounts) === null) {
            echo '<p>Review the existing variation data before using the row editor.</p>'
                . '<textarea class="ms-meta-field" name="ms_variations_json" aria-label="Legacy variations">'
                . esc_textarea($raw) . '</textarea>';
            return;
        }
        if (get_post_meta($p->ID, 'asms_variations_error', true)) {
            echo '<div class="notice notice-error inline"><p>Variations were kept unchanged. Enter a valid date and amount for each row and save again.</p></div>';
        }
        echo '<div class="asms-role-map"><div class="asms-role-headings" aria-hidden="true"><span>Date</span><span>Amount</span></div><div class="asms-role-rows">';
        foreach ($dates as $index => $date) {
            asms_render_variation_row($date, $amounts[$index]);
        }
        echo '</div><template class="asms-role-template">';
        asms_render_variation_row();
        echo '</template><div class="asms-role-actions"><button type="button" class="button asms-add-role">Add variation</button></div>'
            . '<input type="hidden" name="asms_variations_complete" value="1"></div>';
    }, 'ms_account');


    add_meta_box('ms_access', 'Access (User IDs CSV)', function($p){

        echo '<input class="ms-meta-field" name="ms_access_users" value="'
            . esc_attr(get_post_meta($p->ID,'ms_access_users',true))
            . '">';

    }, 'ms_account');


    add_meta_box('ms_related_users', 'Related Users', function($p){

        $selected_users = get_post_meta($p->ID, 'ms_related_users', true);
        $selected_users = is_array($selected_users)
            ? array_values(array_unique(array_filter(array_map('absint', $selected_users))))
            : [];

        // No role filter: subscribers and users at every other level are included.
        $users = get_users([
            'orderby' => 'display_name',
            'order'   => 'ASC',
            'fields'  => ['ID', 'display_name', 'user_email'],
        ]);

        $user_select = function($selected_user_id = 0) use ($users) {
            echo '<select class="ms-meta-field" name="ms_related_users[]">';
            echo '<option value="">Select a user</option>';

            foreach ($users as $user) {
                $label = $user->display_name;

                if ($user->user_email !== '') {
                    $label .= ' (' . $user->user_email . ')';
                }

                echo '<option value="' . esc_attr($user->ID) . '" '
                    . selected($selected_user_id, $user->ID, false) . '>'
                    . esc_html($label)
                    . '</option>';
            }

            echo '</select>';
        };

        echo '<input type="hidden" name="ms_related_users_present" value="1">';
        echo '<div class="ms-related-users-rows">';

        if (empty($selected_users)) {
            $selected_users = [0];
        }

        foreach ($selected_users as $selected_user_id) {
            echo '<div class="ms-related-user-row">';
            $user_select($selected_user_id);
            echo '<button type="button" class="button ms-remove-related-user">Remove</button>';
            echo '</div>';
        }

        echo '</div>';
        echo '<button type="button" class="button ms-add-related-user">Add user</button>';

        echo '<template class="ms-related-user-template">';
        echo '<div class="ms-related-user-row">';
        $user_select();
        echo '<button type="button" class="button ms-remove-related-user">Remove</button>';
        echo '</div>';
        echo '</template>';

        ?>
        <?php

    }, 'ms_account');


    add_meta_box('ms_finance', 'Finance', function($p){

        $plan = get_post_meta($p->ID, 'ms_monthly_plan', true);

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
        'ms_variations_json',
        'ms_current_month_notes',
        'ms_current_month_ai_summary',
    ];

    $previous_notes = get_post_meta($id, 'ms_current_month_notes', true);
    foreach ( $textarea_fields as $key ) {
        if ( isset( $_POST[ $key ] ) ) {
            update_post_meta( $id, $key, sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) );
        }
    }
    if (isset($_POST['asms_variations_complete'])) {
        $variations = asms_variations_from_rows(
            wp_unslash($_POST['asms_variation_date'] ?? []),
            wp_unslash($_POST['asms_variation_amount'] ?? [])
        );
        if ($variations === null) {
            update_post_meta($id, 'asms_variations_error', true);
        } else {
            update_post_meta($id, 'ms_variations_json', wp_slash(wp_json_encode($variations)));
            delete_post_meta($id, 'asms_variations_error');
        }
    }
    if (isset($_POST['asms_role_map_complete'])) {
        $names = wp_unslash($_POST['asms_role_name'] ?? []);
        $roles = wp_unslash($_POST['asms_role_value'] ?? []);
        if (is_array($names) && is_array($roles) && array_keys($names) === array_keys($roles)) {
            $map = asms_role_map_from_rows($names, $roles, as_ms_get_role_map($id));
            update_post_meta($id, 'ms_role_map_json', wp_slash(wp_json_encode((object) $map)));
        }
    } elseif (isset($_POST['ms_role_map_json']) && is_string($_POST['ms_role_map_json'])) {
        $legacy_map = wp_unslash($_POST['ms_role_map_json']);
        if (is_array(json_decode($legacy_map, true))) {
            update_post_meta($id, 'ms_role_map_json', wp_slash($legacy_map));
        }
    }

    if (isset($_POST['ms_report_data_json']) && is_string($_POST['ms_report_data_json'])) {
        $submitted = wp_unslash($_POST['ms_report_data_json']);
        $previous = get_post_meta($id, 'ms_report_data_json', true);
        $hash = sanitize_text_field(wp_unslash($_POST['asms_report_data_hash'] ?? ''));
        if ($hash === hash('sha256', $previous) && hash('sha256', str_replace("\r\n", "\n", $submitted)) !== hash('sha256', str_replace("\r\n", "\n", $previous))) {
            $edited = json_decode($submitted, true);
            if ($submitted === '' || is_array($edited)) {
                update_post_meta($id, 'ms_report_data_json', wp_slash($submitted), $previous);
            }
        }
    }

    if ( isset( $_POST['ms_access_users'] ) ) {
        update_post_meta( $id, 'ms_access_users', sanitize_text_field( wp_unslash( $_POST['ms_access_users'] ) ) );
    }

    if ( isset( $_POST['ms_monthly_plan'] ) ) {
        update_post_meta( $id, 'ms_monthly_plan', sanitize_text_field( wp_unslash( $_POST['ms_monthly_plan'] ) ) );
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

        $previous = get_post_meta($id, 'ms_report_data_json', true);
        $existing = json_decode($previous, true);
        if ($previous !== '' && !is_array($existing)) {
            update_post_meta($id, 'asms_import_status', 'The existing report data is invalid. Repair the Report Data JSON before retrying.');
            return;
        }
        $existing = $existing ?: [];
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
            $json = wp_json_encode($merged);
            // An existing meta row allows conditional writes across simultaneous imports.
            $saved = $json !== false && update_post_meta($id, 'ms_report_data_json', wp_slash($json), $previous);
            if (!$saved) {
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

function as_ms_get_report_data($id){
    return json_decode(get_post_meta($id,'ms_report_data_json',true),true) ?: [];
}

function as_ms_get_variations($id){
    return json_decode(get_post_meta($id,'ms_variations_json',true),true) ?: [];
}

function as_ms_get_role_map($id){
    $map = json_decode(get_post_meta($id,'ms_role_map_json',true),true);
    return is_array($map) ? $map : [];
}
