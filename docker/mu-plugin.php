<?php

/*
 * Plugin Name: Fleet demo updates
 * Offers local "new versions" of the two demo plugins, as wordpress.org would.
 */
add_filter('site_transient_update_plugins', function ($updates) {
    $updates = is_object($updates) ? $updates : new stdClass;
    $new = ['fleet-demo-safe' => '1.1.0', 'fleet-demo-broken' => '2.0.0'];

    foreach ($new as $slug => $version) {
        $file = "$slug/$slug.php";
        $path = WP_PLUGIN_DIR."/$file";
        if (! is_file($path) || ! is_file("/opt/$slug.zip")) {
            continue;
        }
        $installed = get_file_data($path, ['v' => 'Version'])['v'];
        unset($updates->response[$file], $updates->no_update[$file]);
        if (version_compare($installed, $version, '<')) {
            $updates->response[$file] = (object) [
                'id' => $slug, 'slug' => $slug, 'plugin' => $file,
                'new_version' => $version, 'package' => "/opt/$slug.zip", 'url' => '',
            ];
        }
    }

    return $updates;
});
