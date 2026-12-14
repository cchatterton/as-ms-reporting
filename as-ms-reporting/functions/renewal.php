<?php

if (!defined('ABSPATH')) {
    exit;
}

function asms_can_renew_account($post) {
    $type = get_post_type_object('ms_account');
    return $post instanceof WP_Post && $post->post_type === 'ms_account' && $post->post_status === 'publish'
        && $type && asms_current_user_can_view_account_totals()
        && current_user_can('edit_post', $post->ID) && current_user_can($type->cap->create_posts);
}

add_action('post_submitbox_misc_actions', static function ($post) {
    if (asms_can_renew_account($post)) {
        echo '<div class="misc-pub-section"><button type="submit" class="button" form="asms-renew-account-form"'
            . ' aria-label="Renew account in a new tab">Renew</button></div>';
    }
});

add_action('admin_footer-post.php', static function () {
    global $post;
    if (!asms_can_renew_account($post)) {
        return;
    }
    // The Publish box is inside the edit form, so bind the button to a separate POST form.
    echo '<form id="asms-renew-account-form" action="' . esc_url(admin_url('admin-post.php')) . '" method="post" target="_blank" rel="noopener">'
        . '<input type="hidden" name="action" value="asms_renew_account">'
        . '<input type="hidden" name="account" value="' . esc_attr($post->ID) . '">';
    wp_nonce_field('asms_renew_account_' . $post->ID, '_wpnonce', false);
    echo '</form>';
});

function asms_renewal_post_data($source, $meta = []) {
    foreach (['ms_role_map_json', 'ms_related_users', 'ms_monthly_plan'] as $key) {
        if (metadata_exists('post', $source->ID, $key)) {
            $meta[$key] = get_post_meta($source->ID, $key, true);
        }
    }
    return wp_slash([
        'post_type'   => 'ms_account',
        'post_status' => 'draft',
        'post_title'  => $source->post_title,
        'meta_input'  => $meta,
    ]);
}

function asms_create_renewal($source) {
    $id = $source->ID;
    $lock = asms_role_job_lock($id);
    if ($lock === '') {
        return new WP_Error('asms_renewal_busy', 'This account is being updated. Try Renew again in a moment.');
    }

    try {
        $existing = (int) get_post_meta($id, '_asms_renewal_draft', true);
        if ($existing) {
            return get_post_type($existing) === 'ms_account' && get_post_status($existing) !== 'trash'
                ? $existing
                : new WP_Error('asms_renewal_missing', 'This account has already transferred its balance. Restore the renewal account before continuing.');
        }

        $original = get_post_meta($id, 'ms_variations_json', true);
        $variations = $original === '' ? [] : json_decode($original, true);
        if (!is_array($variations)) {
            return new WP_Error('asms_renewal_variations', 'The existing variations could not be read. Check them before renewing.');
        }
        $data = asms_get_account_card_data($id);
        $balance = round($data['remaining_balance'], 2);
        if (!is_finite($balance)) {
            return new WP_Error('asms_renewal_balance', 'The account balance is invalid.');
        }
        $today = current_datetime();
        $start = asms_report_start_month(as_ms_get_report_data($id), $today, $id);
        $source_month = min($start->modify('+11 months')->format('Y-m'), max($start->format('Y-m'), $today->format('Y-m')));
        $destination_date = $today->format('Y-m-01');
        $meta = ['_asms_renewal_start' => $destination_date, '_asms_renewal_source' => $id];
        if ($balance != 0.0) {
            $variations[] = ['date' => $source_month . '-01', 'amount' => -$balance];
            $meta['ms_variations_json'] = wp_json_encode([['date' => $destination_date, 'amount' => $balance]]);
        }
        $draft_id = wp_insert_post(asms_renewal_post_data($source, $meta), true);
        if (is_wp_error($draft_id) || !$draft_id) {
            return new WP_Error('asms_renewal_create', 'The renewal draft could not be created.');
        }

        $linked = add_post_meta($id, '_asms_renewal_draft', $draft_id, true);
        $updated = $balance == 0.0 || ($linked
            && get_post_meta($id, 'ms_variations_json', true) === $original
            && update_post_meta($id, 'ms_variations_json', wp_slash(wp_json_encode($variations)), $original));
        if (!$linked || !$updated) {
            if ($linked) {
                delete_post_meta($id, '_asms_renewal_draft', $draft_id);
            }
            wp_delete_post($draft_id, true);
            return new WP_Error('asms_renewal_save', 'The balance could not be transferred. Reload the source account and try again.');
        }
        return $draft_id;
    } finally {
        asms_role_job_unlock($lock);
    }
}

add_action('admin_post_asms_renew_account', static function () {
    $id = isset($_POST['account']) && is_string($_POST['account']) ? absint($_POST['account']) : 0;
    $source = $id ? get_post($id) : null;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !asms_can_renew_account($source)) {
        wp_die('You do not have permission to renew this account.', '', ['response' => 403]);
    }
    check_admin_referer('asms_renew_account_' . $id);
    $draft_id = asms_create_renewal($source);
    if (is_wp_error($draft_id)) {
        wp_die(esc_html($draft_id->get_error_message()), '', ['response' => 500]);
    }
    $url = get_edit_post_link($draft_id, 'raw');
    if ($url && wp_safe_redirect($url, 303)) {
        exit;
    }
    wp_die('The renewal draft was created. Open it from MS Accounts.');
});
