<?php

namespace App\Fleet;

use App\Models\Component;
use App\Models\Site;
use Illuminate\Support\Facades\DB;

/** Reads the versions installed on a site. */
class SiteSync
{
    public function __construct(private readonly ShellFactory $shells) {}

    public function run(Site $site): void
    {
        try {
            $wp = new WpCli($this->shells->for($site), $site);
            $core = [
                'wp_version' => $wp->coreVersion(),
                'php_version' => $wp->phpVersion(),
            ];
            $found = ['plugin' => $wp->components('plugin'), 'theme' => $wp->components('theme')];
            $core['wp_new_version'] = $wp->coreNewVersion();
        } catch (FleetException $e) {
            $site->update(['sync_status' => 'failed', 'sync_error' => $e->getMessage()]);

            return;
        }

        DB::transaction(function () use ($site, $core, $found) {
            foreach ($found as $type => $components) {
                foreach ($components as $component) {
                    $site->components()->updateOrCreate(['type' => $type, 'slug' => $component['slug']], $component);
                }
                // By id: deleting a range would lock rows of other sites and deadlock with their workers.
                $gone = $site->components()->where('type', $type)->get(['id', 'slug'])->whereNotIn('slug', array_column($components, 'slug'));
                Component::whereKey($gone->modelKeys())->delete();
            }
            $site->update([...$core, 'sync_status' => 'ok', 'sync_error' => null, 'synced_at' => now()]);
        }, attempts: 3);
    }
}
