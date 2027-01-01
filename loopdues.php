<?php
/**
 * Plugin Name:       LoopDues
 * Plugin URI:        https://loopdues.com
 * Description:       Join form, member login and members-only content for organizations that run their memberships on LoopDues.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Tentuso
 * Author URI:        https://loopdues.com
 * License:           GPL-2.0-or-later
 * Text Domain:       loopdues
 * Update URI:        false
 */

defined('ABSPATH') || exit;

define('LOOPDUES_VERSION', '1.1.0');
define('LOOPDUES_DIR', plugin_dir_path(__FILE__));
define('LOOPDUES_URL', plugin_dir_url(__FILE__));

/** The plugin's own member role, used unless the site picks another in Settings → LoopDues. */
const LOOPDUES_DEFAULT_ROLE = 'loopdues_member';

/** LoopDues statuses that count as a current member (grace = renewal payment overdue but not lapsed yet). */
const LOOPDUES_CURRENT_STATUSES = ['active', 'grace_period'];

require_once LOOPDUES_DIR.'includes/connection.php';
require_once LOOPDUES_DIR.'includes/members.php';
require_once LOOPDUES_DIR.'includes/sso.php';
require_once LOOPDUES_DIR.'includes/webhook.php';
require_once LOOPDUES_DIR.'includes/content.php';
require_once LOOPDUES_DIR.'includes/settings.php';

register_activation_hook(__FILE__, 'loopdues_ensure_role');

// Also on load, in case the plugin was updated in place without being reactivated.
add_action('init', 'loopdues_ensure_role');

/**
 * Role given to WordPress users who sign in with LoopDues. What they can see is decided by their membership
 * status, not the role. Settings → LoopDues, or the loopdues_member_role filter.
 */
function loopdues_member_role()
{
    $role = (string) apply_filters('loopdues_member_role', get_option('loopdues_member_role') ?: LOOPDUES_DEFAULT_ROLE);

    return $role !== '' ? $role : LOOPDUES_DEFAULT_ROLE;
}

/** Create the plugin's own role if it's the one in use. A role chosen from another plugin is left to that plugin. */
function loopdues_ensure_role()
{
    loopdues_upgrade();
    if (loopdues_member_role() === LOOPDUES_DEFAULT_ROLE && ! get_role(LOOPDUES_DEFAULT_ROLE)) {
        add_role(LOOPDUES_DEFAULT_ROLE, __('Member (LoopDues)', 'loopdues'), ['read' => true]);
    }
}

/**
 * One-time upgrade from 1.0.x, where the role was hard-coded as oao_member: a site whose members already have
 * that role keeps it (saved as the setting); otherwise the empty leftover role is removed.
 */
function loopdues_upgrade()
{
    if (get_option('loopdues_version') === LOOPDUES_VERSION) {
        return;
    }
    if (get_role('oao_member') && get_option('loopdues_member_role') === false) {
        $inUse = get_users(['role' => 'oao_member', 'number' => 1, 'fields' => 'ID', 'count_total' => false]);
        if ($inUse) {
            update_option('loopdues_member_role', 'oao_member');
        } else {
            remove_role('oao_member');
        }
    }
    update_option('loopdues_version', LOOPDUES_VERSION);
}
