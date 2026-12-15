<?php

if (!defined('ABSPATH')) {
    exit;
}

function asms_entries_table() {
    global $wpdb;
    return $wpdb->prefix . 'asms_report_entries';
}

function asms_install_entries_table() {
    if (get_option('asms_entries_schema') === '1') {
        return true;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = asms_entries_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        account_id bigint(20) unsigned NOT NULL,
        position bigint(20) unsigned NOT NULL,
        entry_date date DEFAULT NULL,
        person text,
        role_name text,
        task text,
        category text,
        amount double DEFAULT NULL,
        notes longtext,
        source text,
        PRIMARY KEY  (account_id,position),
        KEY account_date (account_id,entry_date,position)
    ) ENGINE=InnoDB $charset;");
    $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table));
    if (!$status || strcasecmp((string) $status->Engine, 'InnoDB') !== 0) {
        return false;
    }
    update_option('asms_entries_schema', '1', false);
    return true;
}

function asms_report_is_migrated($account_id) {
    global $wpdb;
    if (get_option('asms_entries_schema') !== '1') {
        return false;
    }
    $table = asms_entries_table();
    // Position zero marks a completed cutover, including accounts with no rows.
    return $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table WHERE account_id = %d AND position = 0", $account_id)) !== null;
}

function asms_read_entry_rows($account_id, $start = '', $end = '', $limit = 0, $offset = 0) {
    global $wpdb;
    $table = asms_entries_table();
    $sql = "SELECT entry_date, person, role_name, task, category, amount, notes, source FROM $table WHERE account_id = %d AND position > 0";
    $args = [$account_id];
    if ($start !== '') {
        $sql .= ' AND entry_date >= %s';
        $args[] = $start;
    }
    if ($end !== '') {
        $sql .= ' AND entry_date <= %s';
        $args[] = $end;
    }
    $sql .= $limit ? ' ORDER BY entry_date DESC, position LIMIT %d OFFSET %d' : ' ORDER BY position';
    if ($limit) {
        $args[] = $limit;
        $args[] = $offset;
    }
    $rows = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A);
    if ($wpdb->last_error) {
        return null;
    }
    return array_map(static function ($row) {
        return array_filter([
            'name' => $row['person'], 'role' => $row['role_name'], 'date' => $row['entry_date'],
            'amount' => (float) $row['amount'], 'title' => $row['task'], 'type' => $row['category'],
            'notes' => $row['notes'], 'source' => $row['source'],
        ], static function ($value) { return $value !== null; });
    }, $rows ?: []);
}

function as_ms_get_report_data($account_id) {
    if (asms_report_is_migrated($account_id)) {
        // Once writes begin, the original JSON is a snapshot, not a live mirror.
        return asms_read_entry_rows($account_id) ?? [];
    }
    $rows = json_decode(get_post_meta($account_id, 'ms_report_data_json', true), true);
    return is_array($rows) ? array_values($rows) : [];
}

function asms_entry_columns($row) {
    return [
        'entry_date' => $row['date'], 'person' => $row['name'] ?? null,
        'role_name' => $row['role'] ?? null, 'task' => $row['title'] ?? null,
        'category' => $row['type'] ?? null, 'amount' => (float) $row['amount'],
        'notes' => $row['notes'] ?? null, 'source' => $row['source'] ?? null,
    ];
}

function asms_entry_write_columns($columns) {
    // Pass an explicit round-trippable value to wpdb's string placeholder.
    $columns['amount'] = json_encode($columns['amount'], JSON_PRESERVE_ZERO_FRACTION);
    return $columns;
}

function asms_report_entry_months($account_id) {
    global $wpdb;
    $table = asms_entries_table();
    return $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT LEFT(entry_date, 7) AS month_key FROM $table WHERE account_id = %d AND entry_date IS NOT NULL ORDER BY month_key DESC",
        $account_id
    ));
}

function asms_migrate_report_entries($account_id) {
    global $wpdb;
    if (asms_report_is_migrated($account_id)) {
        return true;
    }
    if (!asms_install_entries_table()) {
        return false;
    }
    $raw = get_post_meta($account_id, 'ms_report_data_json', true);
    $rows = $raw === '' ? [] : json_decode($raw, true);
    if (!is_array($rows)) {
        return false;
    }
    $rows = array_values($rows);
    $expected = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !is_string($row['date'] ?? null) || $row['date'] === ''
            || asms_parse_report_date($row['date']) !== $row['date'] || !is_numeric($row['amount'] ?? null)
            || !is_finite((float) $row['amount'])) {
            return false;
        }
        $columns = asms_entry_columns($row);
        foreach ($columns as $key => $value) {
            if ($key !== 'amount' && $value !== null && !is_string($value)) {
                return false;
            }
        }
        $expected[] = $columns;
    }
    $table = asms_entries_table();
    if ($wpdb->query('START TRANSACTION') === false) {
        return false;
    }
    if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO $table (account_id, position) VALUES (%d, 0)", $account_id)) !== 1) {
        $wpdb->query('ROLLBACK');
        return asms_report_is_migrated($account_id);
    }
    foreach ($expected as $index => $columns) {
        if ($wpdb->insert($table, ['account_id' => $account_id, 'position' => $index + 1] + asms_entry_write_columns($columns)) !== 1) {
            $wpdb->query('ROLLBACK');
            return false;
        }
    }
    $stored = asms_read_entry_rows($account_id);
    // Compare every entry, in order, before making the table authoritative.
    if ($stored === null || array_map('asms_entry_columns', $stored) !== $expected
        || $wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    return true;
}

/** Update only changed entries and append the delta, with a per-account write lock. */
function asms_write_report_delta($account_id, $previous, $next) {
    global $wpdb;
    $table = asms_entries_table();
    if ($wpdb->query('START TRANSACTION') === false) {
        return false;
    }
    $locked = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table WHERE account_id = %d AND position = 0 FOR UPDATE", $account_id));
    if (!$locked || asms_read_entry_rows($account_id) !== $previous || count($next) < count($previous)) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    $positions = $wpdb->get_col($wpdb->prepare("SELECT position FROM $table WHERE account_id = %d AND position > 0 ORDER BY position", $account_id));
    if ($wpdb->last_error || count($positions) !== count($previous)) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    $last_position = $positions ? (int) end($positions) : 0;
    foreach ($next as $index => $row) {
        if (isset($previous[$index]) && $row === $previous[$index]) {
            continue;
        }
        $key = ['account_id' => $account_id, 'position' => $positions[$index] ?? ++$last_position];
        $columns = asms_entry_write_columns(asms_entry_columns($row));
        $result = isset($previous[$index]) ? $wpdb->update($table, $columns, $key) : $wpdb->insert($table, $key + $columns);
        if ($result === false) {
            $wpdb->query('ROLLBACK');
            return false;
        }
    }
    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    return true;
}

function asms_delete_report_month($account_id, $month) {
    global $wpdb;
    $first = $month . '-01';
    if (!preg_match('/^\d{4}-\d{2}$/D', $month) || asms_parse_report_date($first) !== $first
        || !asms_migrate_report_entries($account_id)) {
        return false;
    }
    $table = asms_entries_table();
    $end = (new DateTimeImmutable($first))->modify('+1 month')->format('Y-m-d');
    if ($wpdb->query('START TRANSACTION') === false) {
        return false;
    }
    $locked = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table WHERE account_id = %d AND position = 0 FOR UPDATE", $account_id));
    $all_rows = $locked ? asms_read_entry_rows($account_id) : null;
    if ($all_rows === null) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    $start = asms_report_start_month($all_rows, current_datetime(), $account_id);
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM $table WHERE account_id = %d AND position > 0 AND entry_date >= %s AND entry_date < %s",
        $account_id, $first, $end
    ));
    if ($deleted === false || $wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    if ($deleted) {
        update_post_meta($account_id, '_asms_preserved_report_start', $start->format('Y-m-d'));
    }
    $snapshot = json_decode(get_post_meta($account_id, 'ms_report_data_json', true), true);
    if (is_array($snapshot)) {
        $retained = array_values(array_filter($snapshot, static function ($row) use ($first, $end) {
            $date = $row['date'] ?? '';
            return $date < $first || $date >= $end;
        }));
        if (count($retained) !== count($snapshot)) {
            update_post_meta($account_id, 'ms_report_data_json', wp_slash(wp_json_encode($retained)));
        }
    }
    delete_post_meta($account_id, '_asms_summary_' . $month);
    // Earlier month-to-date views may each have cached a different subset.
    $rows = array_values(array_filter($all_rows, static function ($row) use ($first, $end) {
        return $row['date'] >= $first && $row['date'] < $end;
    }));
    foreach (array_unique(array_column($rows, 'date')) as $day) {
        $notes = asms_month_to_date_notes($rows, $day);
        if ($notes !== '') {
            delete_transient('asms_mtd_' . $account_id . '_' . hash('sha256', $notes));
        }
    }
    return $deleted;
}

add_action('deleted_post', static function ($post_id, $post) {
    if ($post->post_type === 'ms_account' && asms_report_is_migrated($post_id)) {
        global $wpdb;
        $wpdb->delete(asms_entries_table(), ['account_id' => $post_id], ['%d']);
    }
}, 10, 2);
