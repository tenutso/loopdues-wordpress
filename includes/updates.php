<?php
/**
 * New versions, from this plugin's own GitHub releases. WordPress asks plugins whose "Update URI" is on github.com
 * through the update_plugins_github.com filter, and never looks them up on WordPress.org.
 *
 * Each release has update.json (version and requirements) next to loopdues.zip.
 */

defined('ABSPATH') || exit;

const LOOPDUES_RELEASES = 'https://github.com/tenutso/loopdues-wordpress/releases';

/** The latest release, or null if it can't be read. */
function loopdues_latest_release()
{
    $response = wp_remote_get(LOOPDUES_RELEASES.'/latest/download/update.json', ['timeout' => 10]);
    $release = is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 ? null : json_decode(wp_remote_retrieve_body($response), true);
    if (! is_array($release) || ! preg_match('/^\d+\.\d+\.\d+$/', (string) ($release['version'] ?? ''))) {
        return null;
    }

    return [
        'id' => 'https://github.com/tenutso/loopdues-wordpress',
        'slug' => 'loopdues',
        'version' => $release['version'],
        'url' => LOOPDUES_RELEASES.'/tag/v'.$release['version'],
        'package' => LOOPDUES_RELEASES.'/download/v'.$release['version'].'/loopdues.zip', // always ours, whatever the file says
        'requires' => sanitize_text_field($release['requires'] ?? ''),
        'requires_php' => sanitize_text_field($release['requires_php'] ?? ''),
        'tested' => sanitize_text_field($release['tested'] ?? ''),
    ];
}

add_filter('update_plugins_github.com', function ($update, $plugin, $file) {
    return $file === plugin_basename(LOOPDUES_DIR.'loopdues.php') ? (loopdues_latest_release() ?: $update) : $update;
}, 10, 3);

// "View version details" on the Plugins page.
add_filter('plugins_api', function ($result, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'loopdues' || ! ($release = loopdues_latest_release())) {
        return $result;
    }

    return (object) ($release + [
        'name' => 'LoopDues',
        'homepage' => 'https://github.com/tenutso/loopdues-wordpress',
        'download_link' => $release['package'],
        'sections' => [
            'changelog' => sprintf('<p><a href="%s" target="_blank">%s</a></p>', esc_url($release['url']), esc_html(sprintf(__('What\'s new in version %s', 'loopdues'), $release['version']))),
        ],
    ]);
}, 10, 3);
