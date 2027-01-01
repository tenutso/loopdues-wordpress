<?php
/**
 * WordPress users linked to LoopDues members. The member record (status, tier, paid-through date) is copied into
 * user meta at every sign-in and whenever LoopDues sends a webhook, and access is decided from that copy.
 */

defined('ABSPATH') || exit;

/** Roles a sign-in may log into. Anything more (author, editor, admin…) keeps using its WordPress password. */
function loopdues_linkable_roles()
{
    return apply_filters('loopdues_linkable_roles', array_values(array_unique(['subscriber', loopdues_member_role()])));
}

function loopdues_user_is_linkable(WP_User $user)
{
    return ! array_diff((array) $user->roles, loopdues_linkable_roles());
}

function loopdues_user_by_member_id($memberId)
{
    $users = get_users(['meta_key' => 'loopdues_member_id', 'meta_value' => (int) $memberId, 'number' => 1, 'count_total' => false]);

    return $users[0] ?? null;
}

/**
 * Store a LoopDues member record on a user. $at is when LoopDues produced the record: older records (a webhook
 * retried after a newer sign-in, say) are ignored so a stale copy never overwrites a fresh one.
 *
 * $context says where the record came from, for the loopdues_member_updated action:
 * ['source' => 'sign-in'] or ['source' => 'webhook', 'event' => 'membership.renewed', 'event_id' => '…'].
 */
function loopdues_store_member($userId, array $member, $at, array $context = [])
{
    $syncedAt = (int) get_user_meta($userId, 'loopdues_synced_at', true);
    if ($syncedAt && $at < $syncedAt) {
        return false;
    }

    $previous = loopdues_member_record($userId);
    if ($previous) {
        // As last reported by LoopDues, even if it has since gone stale: listeners were never told about that, so an
        // update that finally says "expired" must still look like a change from current to lapsed.
        $previous['current'] = in_array($previous['status'], LOOPDUES_CURRENT_STATUSES, true);
    }

    update_user_meta($userId, 'loopdues_member_id', (int) $member['id']);
    update_user_meta($userId, 'loopdues_status', sanitize_key($member['status'] ?? ''));
    update_user_meta($userId, 'loopdues_tier_id', (int) ($member['tier']['id'] ?? 0));
    update_user_meta($userId, 'loopdues_tier_name', sanitize_text_field($member['tier']['name'] ?? ''));
    update_user_meta($userId, 'loopdues_paid_through', sanitize_text_field($member['paid_through'] ?? ''));
    update_user_meta($userId, 'loopdues_grace_ends_at', strtotime((string) ($member['grace_ends_at'] ?? '')) ?: 0);
    update_user_meta($userId, 'loopdues_synced_at', (int) $at);

    $names = array_filter([
        'first_name' => sanitize_text_field($member['first_name'] ?? ''),
        'last_name' => sanitize_text_field($member['last_name'] ?? ''),
    ]);
    if ($names) {
        $display = trim(($names['first_name'] ?? '').' '.($names['last_name'] ?? ''));
        wp_update_user(['ID' => $userId] + $names + ($display ? ['display_name' => $display] : []));
    }

    /**
     * A linked member's record was stored, at sign-in or from a LoopDues webhook. Runs every time, even when nothing
     * changed: compare $current with $previous to see what did.
     *
     * @param int        $userId   WordPress user id.
     * @param array      $current  The stored record now (see loopdues_member_record()).
     * @param array|null $previous The record before, or null if the user wasn't linked yet.
     * @param array      $member   The full member record from LoopDues (webhooks carry more fields than sign-in).
     * @param array      $context  ['source' => 'sign-in'] or ['source' => 'webhook', 'event' => type, 'event_id' => id].
     */
    do_action('loopdues_member_updated', (int) $userId, loopdues_member_record($userId), $previous, $member, $context);

    return true;
}

/**
 * The LoopDues record stored on a user, or null if they aren't linked.
 *
 * @return array{member_id: int, status: string, current: bool, tier_id: int, tier_name: string, paid_through: string, synced_at: int}|null
 */
function loopdues_member_record($userId = null)
{
    $userId = $userId ?? get_current_user_id();
    $memberId = (int) get_user_meta($userId, 'loopdues_member_id', true);
    if (! $userId || ! $memberId) {
        return null;
    }
    $status = (string) get_user_meta($userId, 'loopdues_status', true);

    return [
        'member_id' => $memberId,
        'status' => $status,
        'current' => in_array($status, LOOPDUES_CURRENT_STATUSES, true) && ! loopdues_record_is_stale($userId),
        'tier_id' => (int) get_user_meta($userId, 'loopdues_tier_id', true),
        'tier_name' => (string) get_user_meta($userId, 'loopdues_tier_name', true),
        'paid_through' => (string) get_user_meta($userId, 'loopdues_paid_through', true),
        'synced_at' => (int) get_user_meta($userId, 'loopdues_synced_at', true),
    ];
}

/**
 * Whether a "current" record has outlived its own dates: LoopDues always says when a membership is renewed or lapses, so
 * if the last paid day (or the end of the grace period) is a week past and nothing came, updates aren't arriving. The
 * member signs in again to go on; that fetches the latest record. Lifetime memberships have no date and never go stale.
 */
function loopdues_record_is_stale($userId = null)
{
    $userId = $userId ?? get_current_user_id();
    $status = (string) get_user_meta($userId, 'loopdues_status', true);
    $paidThrough = (string) get_user_meta($userId, 'loopdues_paid_through', true);
    if (! in_array($status, LOOPDUES_CURRENT_STATUSES, true) || ! ($end = strtotime($paidThrough))) {
        return false;
    }
    if ($status === 'grace_period') {
        // Records stored before 1.0.4 don't have the end of the grace period: allow the longest one (90 days).
        $end = (int) get_user_meta($userId, 'loopdues_grace_ends_at', true) ?: $end + 90 * DAY_IN_SECONDS;
    }
    $checked = (int) get_user_meta($userId, 'loopdues_synced_at', true);

    // A record LoopDues sent after that date is right whatever the date says; it counts for another week.
    return time() > max($end, $checked) + WEEK_IN_SECONDS;
}

/** The member was erased or merged in LoopDues: the WordPress user stays (with their comments etc.), unlinked. */
function loopdues_unlink_user($userId)
{
    foreach (['loopdues_member_id', 'loopdues_status', 'loopdues_tier_id', 'loopdues_tier_name', 'loopdues_paid_through', 'loopdues_grace_ends_at', 'loopdues_synced_at'] as $key) {
        delete_user_meta($userId, $key);
    }
    $user = get_userdata($userId);
    if ($user && in_array(loopdues_member_role(), (array) $user->roles, true) && loopdues_member_role() !== 'subscriber') {
        $user->set_role('subscriber');
    }
}

/**
 * Whether a user is a current member, optionally limited to some tiers (array of LoopDues tier ids).
 * Defaults to the current user.
 */
function loopdues_is_current_member($userId = null, array $tiers = [])
{
    $userId = $userId ?? get_current_user_id();
    if (! $userId || ! get_user_meta($userId, 'loopdues_member_id', true)) {
        return false;
    }

    $current = in_array(get_user_meta($userId, 'loopdues_status', true), LOOPDUES_CURRENT_STATUSES, true) && ! loopdues_record_is_stale($userId);
    if ($current && $tiers) {
        $current = in_array((int) get_user_meta($userId, 'loopdues_tier_id', true), array_map('intval', $tiers), true);
    }

    return (bool) apply_filters('loopdues_is_current_member', $current, $userId, $tiers);
}

function loopdues_is_linked_member($userId = null)
{
    $userId = $userId ?? get_current_user_id();

    return $userId && get_user_meta($userId, 'loopdues_member_id', true);
}

// Members don't need the WordPress dashboard: no admin bar, and wp-admin sends them back to the site.
function loopdues_member_only_user($user = null)
{
    $user = $user ?: wp_get_current_user();

    return $user && $user->exists() && (array) $user->roles === [loopdues_member_role()];
}

add_filter('show_admin_bar', function ($show) {
    return loopdues_member_only_user() && get_option('loopdues_hide_admin_bar', '1') === '1' ? false : $show;
});

add_action('admin_init', function () {
    if (loopdues_member_only_user() && get_option('loopdues_hide_admin_bar', '1') === '1' && ! wp_doing_ajax()) {
        wp_safe_redirect(home_url('/'));
        exit;
    }
});

// Profile column so staff can see who is linked and their standing.
add_filter('manage_users_columns', function ($columns) {
    $columns['loopdues'] = 'LoopDues';

    return $columns;
});
add_filter('manage_users_custom_column', function ($value, $column, $userId) {
    if ($column !== 'loopdues' || ! loopdues_is_linked_member($userId)) {
        return $value;
    }
    $status = get_user_meta($userId, 'loopdues_status', true);
    $tier = get_user_meta($userId, 'loopdues_tier_name', true);
    $through = get_user_meta($userId, 'loopdues_paid_through', true);
    $label = in_array($status, LOOPDUES_CURRENT_STATUSES, true) ? __('Current', 'loopdues') : ucwords(str_replace('_', ' ', $status));

    return esc_html(trim($label.($tier ? ' · '.$tier : '').($through ? ' · '.sprintf(__('to %s', 'loopdues'), $through) : '')));
}, 10, 3);
