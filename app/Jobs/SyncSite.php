<?php

namespace App\Jobs;

use App\Fleet\SiteSync;
use App\Models\Site;

class SyncSite extends SiteJob
{
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Site $site) {}

    protected function siteId(): int
    {
        return $this->site->id;
    }

    public function handle(SiteSync $sync): void
    {
        $sync->run($this->site);
    }

    public function failed(): void
    {
        $this->site->update(['sync_status' => 'failed', 'sync_error' => 'Unexpected error, see the application log.']);
    }
}
