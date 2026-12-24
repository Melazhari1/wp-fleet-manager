<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attempt to update one plugin or theme on one site. */
class Update extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const SUCCEEDED = 'succeeded';

    /** Stopped before anything changed on the site. */
    public const FAILED = 'failed';

    public const ROLLBACK_QUEUED = 'rollback_queued';

    public const ROLLED_BACK = 'rolled_back';

    /** The site needs a person: the old version could not be put back, or still fails. */
    public const ROLLBACK_FAILED = 'rollback_failed';

    /** The worker died halfway, so the state of the site is unknown. */
    public const INTERRUPTED = 'interrupted';

    public const ACTIVE = [self::QUEUED, self::RUNNING, self::ROLLBACK_QUEUED];

    protected $guarded = ['id'];

    protected $attributes = ['steps' => '[]', 'status' => self::QUEUED];

    protected function casts(): array
    {
        return ['steps' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE);
    }

    /** Only the last update of a plugin can be undone: older backups hold older code. */
    public function canRollBack(): bool
    {
        return $this->backup_path
            && in_array($this->status, [self::SUCCEEDED, self::INTERRUPTED, self::ROLLBACK_FAILED], true)
            && ! static::where($this->only(['site_id', 'type', 'slug']))
                ->where('id', '>', $this->id)
                ->where('status', '!=', self::FAILED)
                ->exists();
    }
}
