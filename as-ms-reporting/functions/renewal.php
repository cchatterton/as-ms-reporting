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

function asms_renewal_post_data($source) {
    $meta = [];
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

add_action('admin_post_asms_renew_account', static function () {
    $id = isset($_POST['account']) && is_string($_POST['account']) ? absint($_POST['account']) : 0;
    $source = $id ? get_post($id) : null;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !asms_can_renew_account($source)) {
        wp_die('You do not have permission to renew this account.', '', ['response' => 403]);
    }
    check_admin_referer('asms_renew_account_' . $id);
    $draft_id = wp_insert_post(asms_renewal_post_data($source), true);
    if (is_wp_error($draft_id) || !$draft_id) {
        wp_die('The renewal draft could not be created.', '', ['response' => 500]);
    }
    $url = get_edit_post_link($draft_id, 'raw');
    if ($url && wp_safe_redirect($url, 303)) {
        exit;
    }
    wp_die('The renewal draft was created. Open it from MS Accounts.');
});
