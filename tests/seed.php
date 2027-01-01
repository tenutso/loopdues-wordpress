<?php
// Pages open to everyone and for members only: plain, Elementor and Beaver Builder.
$elementor = ['_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'wp-page', '_elementor_version' => ELEMENTOR_VERSION,
    '_elementor_data' => wp_slash(wp_json_encode([['id' => 'aaa1111', 'elType' => 'container', 'settings' => new stdClass, 'elements' => [
        ['id' => 'bbb2222', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => ['editor' => '<p>BUILDERTEXT</p>'], 'elements' => []],
    ]]]))];
$node = fn ($id, $type, $parent, $settings) => (object) ['node' => $id, 'type' => $type, 'parent' => $parent, 'position' => 0, 'settings' => (object) $settings];
$layout = ['r1' => $node('r1', 'row', null, []), 'g1' => $node('g1', 'column-group', 'r1', []), 'c1' => $node('c1', 'column', 'g1', ['size' => 100]),
    'm1' => $node('m1', 'module', 'c1', ['type' => 'html', 'html' => 'BUILDERTEXT', 'connections' => ''])];
$beaver = ['_fl_builder_enabled' => '1', '_fl_builder_data' => $layout, '_fl_builder_draft' => $layout];

foreach (['plain' => [], 'elementor' => $elementor, 'beaver' => $beaver] as $builder => $meta) {
    foreach (['open' => '', 'members' => 'members', 'tier' => 'tiers'] as $name => $access) {
        $id = wp_insert_post(['post_title' => "$builder-$name", 'post_name' => "$builder-$name", 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => 'PLAINTEXT']);
        foreach ($meta as $key => $value) {
            update_post_meta($id, $key, $value);
        }
        if ($access) {
            update_post_meta($id, '_loopdues_access', $access);
            update_post_meta($id, '_loopdues_tiers', [3]);
        }
    }
}
update_option('loopdues_key', 'ldwp_test_9_whsec_'.str_repeat('a', 48));
