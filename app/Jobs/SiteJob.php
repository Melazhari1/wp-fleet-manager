<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Work on one site. Two jobs never touch the same site at the same time. */
abstract class SiteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 0; // waiting for another job counts as a try, so no limit here

    public int $maxExceptions = 1;

    // Must stay below retry_after in config/queue.php.
    public int $timeout = 3000;

    abstract protected function siteId(): int;

    public function middleware(): array
    {
        return [(new WithoutOverlapping("site-{$this->siteId()}"))->shared()->releaseAfter(5)->expireAfter(3300)];
    }
}
