<?php

if (!defined('ABSPATH')) {
    exit;
}

function asms_default_terms() {
    $defaults = [
        'roles' => [
            'Platform Owner' => 'Typically handles reactive support, enhancements, configuration and maintenance.',
            'Managed Services Lead' => 'Often handles planning, status updates and coordination.',
            'Director' => 'Often handles advisory work, investigation and planning.',
            'FC/TDL' => 'Often handles investigation, enhancements and configuration.',
            'TechOps/Dev' => 'Often handles maintenance, technical support and development.',
            'Other' => '',
        ],
        'classifications' => [
            'Onboarding/Documentation' => 'Onboarding and documentation work.',
            'Consulting/Investigation' => 'Analysis, diagnosis, advisory work, investigation, scoping, feasibility and solution review.',
            'Break/Fix' => 'Reactive support, bugs, incidents, errors, broken functionality and ticket fixes.',
            'Enhancements' => 'Development, new functionality, improvements and feature changes.',
            'Content/Config/Access' => 'Content, configuration, access and tasks that can be completed with clicks rather than code.',
            'Outsourcing/Training' => 'Work requiring an external partner or client training.',
            'Maintenance/Optimisation' => 'Maintenance, upgrades, cleanup, health checks, optimisation and preventive work.',
            'Planning/Coordination' => 'Planning, scheduling, status updates, coordination and project administration.',
            'Other' => 'Last resort when no other category reasonably fits.',
        ],
    ];
    foreach ($defaults as &$list) {
        foreach ($list as $id => $definition) {
            $list[$id] = ['label' => $id, 'definition' => $definition, 'active' => true];
        }
    }
    return $defaults;
}

function asms_terms() {
    $terms = get_option('asms_terms', null);
    return is_array($terms) ? $terms : asms_default_terms();
}

function asms_active_terms($group, $terms = null) {
    return array_filter(($terms ?? asms_terms())[$group], static function ($term) {
        return $term['active'];
    });
}

function asms_term_label($group, $id, $terms = null) {
    return ($terms ?? asms_terms())[$group][$id]['label'] ?? $id;
}

function asms_report_term_order($group, $observed, $terms) {
    $observed = array_filter($observed, static function ($id) { return is_string($id) && $id !== ''; });
    return array_values(array_unique(array_merge(array_keys(asms_active_terms($group, $terms)), $observed)));
}

/** Keep saved identifiers permanent, and reserve labels across active and retired terms. */
function asms_validate_terms($submitted, $existing) {
    $result = [];
    foreach (['roles', 'classifications'] as $group) {
        if (!isset($submitted[$group]) || !is_array($submitted[$group]) || count($submitted[$group]) > 100) {
            return new WP_Error('asms_terms_rows', 'Each list must contain its existing terms and no more than 100 rows.');
        }
        $labels = [];
        foreach ($submitted[$group] as $row) {
            foreach (['id', 'label', 'definition'] as $field) {
                if (!is_string($row[$field] ?? null)) {
                    return new WP_Error('asms_terms_field', 'One of the term rows is incomplete.');
                }
            }
            $id = $row['id'];
            $label = trim(sanitize_text_field($row['label']));
            $definition = sanitize_textarea_field($row['definition']);
            $active = ($row['status'] ?? '') === 'active';
            if ($id === '' && $label === '' && $definition === '') {
                continue;
            }
            if ($id !== '' && (!isset($existing[$group][$id]) || isset($result[$group][$id]))) {
                return new WP_Error('asms_terms_identity', 'A term identifier changed. Reload the page and try again.');
            }
            if ($id === 'Other') {
                $label = 'Other';
                $active = true;
            }
            if ($label === '' || strlen($label) > 160 || strlen($definition) > 3000 || isset($labels[strtolower($label)])) {
                return new WP_Error('asms_terms_label', 'Use unique, non-empty names and definitions of 3,000 bytes or fewer.');
            }
            $labels[strtolower($label)] = true;
            $result[$group][$id ?: 'term-' . wp_generate_uuid4()] = compact('label', 'definition', 'active');
        }
        if (array_diff_key($existing[$group], $result[$group] ?? [])) {
            return new WP_Error('asms_terms_missing', 'Retire saved terms to preserve report history.');
        }
    }
    return $result;
}

function asms_render_term_row($group, $id, $term, $index) {
    $prefix = "asms_terms[$group][$index]";
    ?>
    <div class="asms-term-row">
        <button type="button" class="button asms-term-handle" draggable="true" aria-label="Drag to reorder" tabindex="-1">↕</button>
        <input type="hidden" name="<?php echo esc_attr($prefix . '[id]'); ?>" value="<?php echo esc_attr($id); ?>">
        <label class="asms-term-name"><span class="screen-reader-text">Term name</span>
            <input type="text" maxlength="100" name="<?php echo esc_attr($prefix . '[label]'); ?>" value="<?php echo esc_attr($term['label']); ?>" <?php if ($id === 'Other') { echo 'readonly'; } ?>>
        </label>
        <button type="button" class="button asms-term-up" aria-label="Move term up">↑</button>
        <button type="button" class="button asms-term-down" aria-label="Move term down">↓</button>
        <?php if ($id === '') : ?><button type="button" class="button-link-delete asms-term-remove">Remove</button><?php endif; ?>
        <details>
            <summary><?php echo $term['active'] ? 'Edit details' : 'Edit details · Retired'; ?></summary>
            <label>AI guidance
                <textarea maxlength="1500" rows="3" name="<?php echo esc_attr($prefix . '[definition]'); ?>"><?php echo esc_textarea($term['definition']); ?></textarea>
            </label>
            <?php if ($id !== 'Other') : ?>
                <label>Status <select name="<?php echo esc_attr($prefix . '[status]'); ?>">
                    <option value="active" <?php selected($term['active']); ?>>Active</option>
                    <option value="retired" <?php selected(!$term['active']); ?>>Retired</option>
                </select></label>
            <?php endif; ?>
        </details>
    </div>
    <?php
}

function asms_render_terms_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $terms = asms_terms();
    $notice = null;
    if (isset($_POST['asms_terms_save'])) {
        check_admin_referer('asms_terms_save');
        $revision = isset($_POST['asms_terms_revision']) && is_string($_POST['asms_terms_revision']) ? wp_unslash($_POST['asms_terms_revision']) : '';
        $candidate = hash('sha256', serialize($terms)) === $revision
            ? asms_validate_terms(wp_unslash($_POST['asms_terms'] ?? []), $terms)
            : new WP_Error('asms_terms_stale', 'These lists changed after you opened the page. Review the current terms and try again.');
        if (is_wp_error($candidate)) {
            $notice = ['error', $candidate->get_error_message()];
        } elseif ($candidate === $terms || update_option('asms_terms', $candidate, false)) {
            $terms = $candidate;
            $notice = ['success', 'MS Terms saved.'];
        } else {
            $notice = ['error', 'The lists could not be saved.'];
        }
    }
    ?>
    <div class="wrap">
        <h1>MS Terms</h1>
        <?php if ($notice) : ?>
            <div class="notice notice-<?php echo esc_attr($notice[0]); ?>"><p><?php echo esc_html($notice[1]); ?></p></div>
        <?php endif; ?>
        <p>Set the order by dragging or using the arrow buttons. Retired terms remain on historical reports.</p>
        <form method="post">
            <?php wp_nonce_field('asms_terms_save'); ?>
            <input type="hidden" name="asms_terms_save" value="1">
            <input type="hidden" name="asms_terms_revision" value="<?php echo esc_attr(hash('sha256', serialize($terms))); ?>">
            <div class="asms-terms-grid">
            <?php foreach (['roles' => 'Roles', 'classifications' => 'Classifications'] as $group => $label) : ?>
                <section class="asms-terms-panel" data-next="<?php echo count($terms[$group]); ?>">
                    <h2><?php echo esc_html($label); ?></h2>
                    <div class="asms-term-list">
                    <?php $index = 0; foreach ($terms[$group] as $id => $term) {
                        asms_render_term_row($group, (string) $id, $term, $index++);
                    } ?>
                    </div>
                    <template><?php asms_render_term_row($group, '', ['label' => '', 'definition' => '', 'active' => true], '__index__'); ?></template>
                    <button type="button" class="button asms-term-add"><?php echo $group === 'roles' ? 'Add role' : 'Add classification'; ?></button>
                </section>
            <?php endforeach; ?>
            </div>
            <?php submit_button('Save changes'); ?>
        </form>
    </div>
    <?php
}

add_action('admin_menu', static function () {
    $GLOBALS['asms_terms_screen'] = add_submenu_page('edit.php?post_type=ms_account', 'MS Terms', 'MS Terms', 'manage_options', 'asms-terms', 'asms_render_terms_page');
});

add_filter('admin_body_class', static function ($classes) {
    $page_hook = $GLOBALS['asms_terms_screen'] ?? false;
    if ($page_hook && $page_hook === ($GLOBALS['hook_suffix'] ?? null)) {
        $classes .= ' asms-terms-screen';
    }
    return $classes;
});
