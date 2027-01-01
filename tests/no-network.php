<?php
// Test site only: no request leaves the computer, and GitHub answers with a pretend 9.9.9 release.
add_filter('pre_http_request', function ($pre, $args, $url) {
    $ok = ['headers' => [], 'cookies' => [], 'response' => ['code' => 200, 'message' => 'OK'], 'body' => '', 'filename' => $args['filename'] ?? null];
    $releases = 'https://github.com/tenutso/loopdues-wordpress/releases/';
    if ($url === $releases.'latest/download/update.json') {
        return ['body' => get_option('test_update_json', '{"version":"9.9.9","requires":"6.2","requires_php":"7.4","tested":"6.8"}')] + $ok;
    }
    if ($url === $releases.'download/v9.9.9/loopdues.zip') {
        copy(ABSPATH.'next-release.zip', $args['filename']);

        return $ok;
    }

    if (strpos($url, 'https://api.wordpress.org/plugins/update-check/') === 0) { // WordPress only asks GitHub if this answers
        return ['body' => '{"plugins":[],"no_update":[],"translations":[]}'] + $ok;
    }

    return new WP_Error('test', 'No network in tests: '.$url);
}, 10, 3);
