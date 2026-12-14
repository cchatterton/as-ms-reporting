<?php

if (!defined('ABSPATH')) {
    exit;
}

function asms_normalized_role_map($map) {
    $roles = [];
    foreach ($map as $name => $role) {
        if (is_string($role) && $role !== '') {
            $roles[as_ms_normalize_name((string) $name)] = $role;
        }
    }
    return $roles;
}

function asms_role_job_targets($previous, $next, $pending = []) {
    $previous = asms_normalized_role_map($previous);
    $next = asms_normalized_role_map($next);
    $targets = $pending;
    foreach (array_unique(array_merge(array_keys($previous), array_keys($next))) as $name) {
        if (($previous[$name] ?? '') !== ($next[$name] ?? '')) {
            $targets[$name] = $next[$name] ?? 'Other';
        }
    }
    return $targets;
}

function asms_role_job_weeks($rows, $targets, DateTimeImmutable $start) {
    $from = $start->format('Y-m-d');
    $until = $start->modify('+12 months')->format('Y-m-d');
    $weeks = [];
    foreach ($rows as $row) {
        $name = as_ms_normalize_name((string) ($row['name'] ?? ''));
        $date = $row['date'];
        if (isset($targets[$name]) && $targets[$name] !== ($row['role'] ?? '')
            && $date >= $from && $date < $until) {
            $weeks[$start->modify($date)->modify('monday this week')->format('Y-m-d')] = true;
        }
    }
    ksort($weeks);
    return array_keys($weeks);
}

function asms_role_job_lock($id) {
    global $wpdb;
    $lock = 'asms_role_' . md5(asms_entries_table() . ':' . $id);
    return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) === 1 ? $lock : '';
}

function asms_role_job_unlock($lock) {
    global $wpdb;
    $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
}

function asms_save_account_roles($id, $map) {
    $previous = as_ms_get_role_map($id);
    if (asms_normalized_role_map($previous) === asms_normalized_role_map($map)) {
        update_post_meta($id, 'ms_role_map_json', wp_slash(wp_json_encode((object) $map)));
        return true;
    }
    $lock = asms_role_job_lock($id);
    if ($lock === '') {
        return false;
    }
    try {
        $previous = as_ms_get_role_map($id);
        $pending = get_post_meta($id, '_asms_role_job', true);
        $targets = asms_role_job_targets($previous, $map, $pending['targets'] ?? []);
        if (!asms_migrate_report_entries($id) || ($rows = asms_read_entry_rows($id)) === null) {
            return false;
        }
        $start = asms_report_start_month($rows, current_datetime(), $id);
        $weeks = asms_role_job_weeks($rows, $targets, $start);
        if ($weeks) {
            $job = [
                'id' => wp_generate_uuid4(), 'targets' => $targets, 'weeks' => $weeks, 'done' => 0,
                'terms' => asms_terms(),
                'from' => $start->format('Y-m-d'), 'until' => $start->modify('+12 months')->format('Y-m-d'),
            ];
            if (!update_post_meta($id, '_asms_role_job', wp_slash($job))) {
                return false;
            }
        }
        $saved = update_post_meta($id, 'ms_role_map_json', wp_slash(wp_json_encode((object) $map)));
        if ($saved === false && as_ms_get_role_map($id) !== $map) {
            if ($pending) {
                update_post_meta($id, '_asms_role_job', wp_slash($pending));
            } else {
                delete_post_meta($id, '_asms_role_job');
            }
            return false;
        }
        if (!$weeks && $pending) {
            delete_post_meta($id, '_asms_role_job');
        }
        return true;
    } finally {
        asms_role_job_unlock($lock);
    }
}

/** Classify one week, saving nothing until all its chunks succeed. */
function asms_process_role_job_week($id, $job) {
    $week = $job['weeks'][$job['done']];
    $end = (new DateTimeImmutable($week))->modify('+7 days')->format('Y-m-d');
    $previous = asms_read_entry_rows($id);
    if ($previous === null) {
        return new WP_Error('asms_read_week', 'The report entries could not be loaded. Retry this week.');
    }
    $changes = [];
    foreach ($previous as $index => $row) {
        $name = as_ms_normalize_name((string) ($row['name'] ?? ''));
        $role = $job['targets'][$name] ?? null;
        if ($role !== null && $role !== ($row['role'] ?? '')
            && $row['date'] >= max($week, $job['from']) && $row['date'] < min($end, $job['until'])) {
            $row['role'] = $role;
            $changes[$index] = $row;
        }
    }
    $next = $previous;
    foreach (array_chunk($changes, 25, true) as $chunk) {
        $classified = as_ms_classify_data(array_values($chunk), $job['terms'] ?? null);
        if (is_wp_error($classified)) {
            return new WP_Error('asms_classify_week', 'AI classification did not finish. Retry this week.');
        }
        foreach (array_keys($chunk) as $offset => $index) {
            $next[$index] = $classified[$offset];
        }
    }
    if ($changes && !asms_write_report_delta($id, $previous, $next)) {
        return new WP_Error('asms_save_week', 'The report changed or the week could not be saved. Retry this week.');
    }
    if ($changes) {
        asms_store_last_ai_request($id, 'Weekly role reprocessing');
    }
    return true;
}

add_action('wp_ajax_asms_process_role_week', static function () {
    $id = isset($_POST['account']) && is_string($_POST['account']) ? absint($_POST['account']) : 0;
    if (get_post_type($id) !== 'ms_account' || !current_user_can('edit_post', $id)
        || !check_ajax_referer('asms_role_job_' . $id, 'nonce', false)) {
        wp_send_json_error(['message' => 'Reload the account and sign in again if prompted.'], 403);
    }
    $requested = isset($_POST['job']) && is_string($_POST['job']) ? sanitize_text_field(wp_unslash($_POST['job'])) : '';
    $expected = isset($_POST['week']) && is_string($_POST['week']) ? absint($_POST['week']) : -1;
    $lock = asms_role_job_lock($id);
    if ($lock === '') {
        wp_send_json_error(['message' => 'This account is already being processed. Retry in a moment.'], 409);
    }
    $result = null;
    try {
        $job = get_post_meta($id, '_asms_role_job', true);
        if (!is_array($job) || $job['id'] !== $requested) {
            $result = new WP_Error('asms_job_changed', 'The role assignments changed. Reload the account to continue.');
        } elseif ($job['done'] === $expected && $job['done'] < count($job['weeks'])) {
            $result = asms_process_role_job_week($id, $job);
            if (!is_wp_error($result)) {
                $job['done']++;
                if (!update_post_meta($id, '_asms_role_job', wp_slash($job))) {
                    $result = new WP_Error('asms_job_progress', 'Progress could not be saved. Retry this week.');
                }
            }
        }
    } finally {
        asms_role_job_unlock($lock);
    }
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success(['done' => $job['done']]);
});

add_action('admin_footer-post.php', static function () {
    global $post;
    if (!$post || $post->post_type !== 'ms_account' || !current_user_can('edit_post', $post->ID)) {
        return;
    }
    $job = get_post_meta($post->ID, '_asms_role_job', true);
    if (!is_array($job) || $job['done'] >= count($job['weeks'])) {
        return;
    }
    $labels = array_map(static function ($week) {
        $start = new DateTimeImmutable($week, wp_timezone());
        return wp_date('j M Y', $start->getTimestamp()) . ' – ' . wp_date('j M Y', $start->modify('+6 days')->getTimestamp());
    }, $job['weeks']);
    $config = ['account' => $post->ID, 'job' => $job['id'], 'done' => $job['done'], 'weeks' => $labels,
        'nonce' => wp_create_nonce('asms_role_job_' . $post->ID), 'url' => admin_url('admin-ajax.php')];
    echo '<dialog id="asms-role-progress" aria-labelledby="asms-role-progress-title" data-job="' . esc_attr(wp_json_encode($config)) . '">'
        . '<h2 id="asms-role-progress-title">Reprocessing role assignments</h2>'
        . '<p>' . esc_html(sprintf(_n('This client has %d affected week.', 'This client has %d affected weeks.', count($labels), 'as-ms-reporting'), count($labels))) . '</p>'
        . '<div class="asms-week-progress" aria-hidden="true"></div><p class="asms-week-status" role="status" aria-live="polite"></p>'
        . '<div class="asms-week-actions" hidden><button class="button button-primary" type="button">Retry this week</button>'
        . ' <button class="button" type="button">Resume later</button></div></dialog>'
        . '<button hidden id="asms-resume-role-job" class="button" type="button">Resume role reprocessing</button>';
});
