<?php

use App\Jobs\SyncSite;
use App\Models\Site;
use Illuminate\Support\Facades\Schedule;

// Sites that never connected are skipped: their key is not installed yet.
Schedule::call(function () {
    Site::whereNotNull('synced_at')->where('sync_status', '!=', 'queued')->each(function (Site $site) {
        $site->update(['sync_status' => 'queued']);
        SyncSite::dispatch($site);
    });
})->twiceDaily(6, 18)->name('sync-sites');
