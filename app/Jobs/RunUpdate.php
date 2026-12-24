<?php

namespace App\Jobs;

use App\Fleet\SiteSync;
use App\Fleet\Updater;
use App\Models\Update;

class RunUpdate extends SiteJob
{
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Update $update, public bool $rollBack = false, public bool $withDatabase = false) {}

    protected function siteId(): int
    {
        return $this->update->site_id;
    }

    public function handle(Updater $updater, SiteSync $sync): void
    {
        // "Running" here means an earlier worker died halfway. Starting again could
        // back up a broken plugin over a good story, so a person decides.
        if ($this->update->status === Update::RUNNING) {
            $this->failed();

            return;
        }
        if ($this->update->status !== ($this->rollBack ? Update::ROLLBACK_QUEUED : Update::QUEUED)) {
            return;
        }

        $this->rollBack
            ? $updater->rollBack($this->update, $this->withDatabase)
            : $updater->update($this->update);
        $sync->run($this->update->site);
    }

    public function failed(): void
    {
        if (in_array($this->update->refresh()->status, Update::ACTIVE, true)) {
            $this->update->update([
                'status' => Update::INTERRUPTED,
                'finished_at' => now(),
                'error' => 'The worker stopped in the middle. Look at the site, then roll back if needed.',
            ]);
            $this->update->site->log("{$this->update->name}: interrupted, the site needs attention", $this->update->user_id);
        }
    }
}
