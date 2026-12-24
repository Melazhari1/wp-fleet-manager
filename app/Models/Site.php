<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use phpseclib3\Crypt\EC;

#[Hidden(['ssh_private_key'])]
class Site extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return [
            'ssh_private_key' => 'encrypted',
            'ssh_port' => 'integer',
            'check_paths' => 'array',
            'restore_database' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every site gets its own key pair. The private half never leaves the app.
        static::creating(function (Site $site) {
            if (! $site->ssh_private_key) {
                $key = EC::createKey('Ed25519');
                $site->ssh_private_key = $key->toString('OpenSSH');
                $site->ssh_public_key = $key->getPublicKey()->toString('OpenSSH', ['comment' => 'wp-fleet-manager']);
            }
        });

        // Another server has another host key.
        static::updating(function (Site $site) {
            if ($site->isDirty(['ssh_host', 'ssh_port'])) {
                $site->ssh_host_key = null;
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(Component::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(Update::class);
    }

    public function hostFingerprint(): ?string
    {
        if (! $this->ssh_host_key) {
            return null;
        }
        $blob = base64_decode(explode(' ', $this->ssh_host_key)[1] ?? '');

        return 'SHA256:'.rtrim(base64_encode(hash('sha256', $blob, true)), '=');
    }

    public function log(string $message, ?int $userId = null): void
    {
        Activity::create([
            'user_id' => $userId ?? auth()->id(),
            'site_id' => $this->id,
            'site_name' => $this->name,
            'message' => mb_substr($message, 0, 1000),
        ]);
    }
}
