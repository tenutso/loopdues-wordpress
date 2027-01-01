<?php
require_once ABSPATH.'wp-admin/includes/user.php';
// What sites' own code relies on (see "Compatibility promise" in the README), and who counts as a current member.
function check($what, $ok)
{
    echo $ok ? "ok   $what\n" : "FAILED: $what\n";
    if (! $ok) {
        exit(1);
    }
}

$api = ['loopdues_is_current_member' => 2, 'loopdues_is_linked_member' => 1, 'loopdues_member_record' => 1, 'loopdues_user_by_member_id' => 1, 'loopdues_login_url' => 1,
    'loopdues_login_html' => 1, 'loopdues_teaser_html' => 1, 'loopdues_can_see' => 2, 'loopdues_record_is_stale' => 1, 'loopdues_post_rule' => 1, 'loopdues_post_hidden' => 1,
    'loopdues_member_role' => 0, 'loopdues_org' => 0, 'loopdues_url' => 1, 'loopdues_connection' => 0];
$missing = array_filter(array_keys($api), fn ($f) => ! function_exists($f) || (new ReflectionFunction($f))->getNumberOfParameters() < $api[$f]);
check('documented functions: '.(implode(', ', $missing) ?: 'all there'), ! $missing);
check('member role and statuses', loopdues_member_role() === 'loopdues_member' && LOOPDUES_ROLE === 'loopdues_member' && get_role('loopdues_member') && LOOPDUES_CURRENT_STATUSES === ['active', 'grace_period']);

// Coming from 1.0.x, where the role was always oao_member.
$upgrade = function () {
    delete_option('loopdues_version');
    delete_option('loopdues_member_role');
    loopdues_ensure_role();

    return [loopdues_member_role(), (bool) get_role('oao_member')];
};
add_role('oao_member', 'Member (LoopDues)', ['read' => true]);
check('upgrade removes an unused oao_member role', $upgrade() === ['loopdues_member', false]);
add_role('oao_member', 'Member (LoopDues)', ['read' => true]);
$old = wp_insert_user(['user_login' => 'old', 'user_pass' => 'test-only', 'user_email' => 'old@example.test', 'role' => 'oao_member']);
check('upgrade keeps oao_member where members have it', $upgrade() === ['oao_member', true] && loopdues_user_is_linkable(get_userdata($old)));
check('upgrade runs before sign-in requests', has_action('init', 'loopdues_ensure_role') === 0);
wp_delete_user($old);
check('no staff role can be chosen for members', ! array_intersect(['administrator', 'editor', 'author', 'contributor'], array_keys(loopdues_member_role_choices())) && loopdues_sanitize_member_role('editor') === 'loopdues_member');
update_option('loopdues_member_role', 'loopdues_member');
check('join and login shortcodes', shortcode_exists('loopdues_join') && shortcode_exists('loopdues_login') && shortcode_exists('loopdues_members_only'));
check('loopdues_url', loopdues_url('portal') === 'https://test.loopdues.com/portal');

$user = wp_insert_user(['user_login' => 'ann', 'user_pass' => 'test-only', 'user_email' => 'ann@example.test', 'role' => loopdues_member_role()]);
$calls = [];
add_action('loopdues_member_updated', function (...$args) use (&$calls) { $calls[] = $args; }, 10, 5);
$now = time();
$store = function ($status, $paidDays, $syncedDays, $graceDays = null) use ($user, $now) {
    delete_user_meta($user, 'loopdues_synced_at');
    loopdues_store_member($user, ['id' => 7, 'status' => $status, 'tier' => ['id' => 3, 'name' => 'Active Member'], 'first_name' => 'Ann', 'last_name' => 'Lee',
        'paid_through' => $paidDays === null ? null : gmdate('Y-m-d', $now + $paidDays * DAY_IN_SECONDS),
        'grace_ends_at' => $graceDays === null ? null : gmdate('c', $now + $graceDays * DAY_IN_SECONDS)], $now + $syncedDays * DAY_IN_SECONDS, ['source' => 'webhook']);
};
foreach ([
    ['active, paid ahead', ['active', 90, -200], true],
    ['active, ended 3 days ago, no update yet', ['active', -3, -200], true],
    ['active, ended 20 days ago, no update', ['active', -20, -200], false],
    ['active, ended 20 days ago, confirmed 2 days ago', ['active', -20, -2], true],
    ['lifetime', ['active', null, -900], true],
    ['grace period running', ['grace_period', -20, -19, 10], true],
    ['grace period long over', ['grace_period', -60, -59, -30], false],
    ['expired', ['expired', -20, -19], false],
    ['cancelled', ['cancelled', 90, -1], false],
] as [$what, $record, $current]) {
    $store(...$record);
    check($what, loopdues_is_current_member($user) === $current && loopdues_member_record($user)['current'] === $current);
}
$store('active', 90, 0);
check('record keys', array_keys(loopdues_member_record($user)) === ['member_id', 'status', 'current', 'tier_id', 'tier_name', 'paid_through', 'synced_at']);
check('tier limits', loopdues_is_current_member($user, [3]) && ! loopdues_is_current_member($user, [4]));
add_filter('loopdues_is_current_member', '__return_false', 99);
check('loopdues_is_current_member filter', ! loopdues_is_current_member($user));
remove_filter('loopdues_is_current_member', '__return_false', 99);
check('older update ignored', loopdues_store_member($user, ['id' => 7, 'status' => 'expired'], $now - 60) === false && loopdues_is_current_member($user));

// The README's "lapsed" example must fire even when the news arrives after the record went stale.
$store('active', -20, -200);
$calls = [];
loopdues_store_member($user, ['id' => 7, 'status' => 'expired'], $now, ['source' => 'webhook']);
check('action sees a late lapse', count($calls) === 1 && count($calls[0]) === 5 && $calls[0][2]['current'] === true && $calls[0][1]['current'] === false);

$member = ['id' => 7];
loopdues_unlink_user($user);
check('unlinking', loopdues_member_record($user) === null && ! loopdues_is_linked_member($user) && get_userdata($user)->roles === ['subscriber']);
check('visitor sees nothing', ! loopdues_can_see() && loopdues_post_hidden(get_page_by_path('plain-members')->ID) && ! loopdues_post_hidden(get_page_by_path('plain-open')->ID));

update_option('test_update_json', '{"version":"1.0 <b>","x":1}');
check('bad update information ignored', loopdues_latest_release() === null);
delete_option('test_update_json');
$info = apply_filters('plugins_api', false, 'plugin_information', (object) ['slug' => 'loopdues']);
check('version details', $info->version === '9.9.9' && apply_filters('plugins_api', false, 'plugin_information', (object) ['slug' => 'akismet']) === false);
