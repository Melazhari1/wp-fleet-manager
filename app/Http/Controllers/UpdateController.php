<?php

namespace App\Http\Controllers;

use App\Jobs\RunUpdate;
use App\Models\Site;
use App\Models\Update;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UpdateController extends Controller
{
    public function store(Request $request, Site $site): RedirectResponse
    {
        $ids = $request->validate(['components' => 'required|array|max:200', 'components.*' => 'integer'])['components'];

        $created = DB::transaction(function () use ($request, $site, $ids) {
            Site::whereKey($site->id)->lockForUpdate()->first(); // two quick clicks must not start two updates
            $busy = $site->updates()->active()->get()->map(fn (Update $update) => "{$update->type}/{$update->slug}");

            return $site->components()->whereKey($ids)->whereNotNull('new_version')->orderBy('name')->get()
                ->reject(fn ($component) => $busy->contains("{$component->type}/{$component->slug}"))
                ->map(fn ($component) => $site->updates()->create([
                    'user_id' => $request->user()->id,
                    'type' => $component->type,
                    'slug' => $component->slug,
                    'name' => $component->name,
                    'from_version' => $component->version,
                    'to_version' => $component->new_version,
                ]))->values();
        });

        foreach ($created as $update) {
            $site->log("{$update->name}: update to {$update->to_version} requested");
            RunUpdate::dispatch($update);
        }

        return match ($created->count()) {
            0 => back()->with('message', 'Nothing to update.'),
            1 => redirect()->route('updates.show', [$site, $created->first()]),
            default => back()->with('message', "{$created->count()} updates are queued. They run one after the other."),
        };
    }

    public function show(Site $site, Update $update): Response
    {
        return Inertia::render('Updates/Show', [
            'site' => $site->only('id', 'name', 'url', 'restore_database'),
            'update' => [
                ...$update->only('id', 'name', 'type', 'from_version', 'to_version', 'status', 'steps', 'error', 'backup_path', 'created_at', 'started_at', 'finished_at'),
                'user' => $update->user?->name,
                'can_roll_back' => $update->canRollBack(),
            ],
        ]);
    }

    public function rollBack(Request $request, Site $site, Update $update): RedirectResponse
    {
        $withDatabase = $request->validate(['database' => 'required|boolean'])['database'];

        $queued = DB::transaction(function () use ($site, $update) {
            Site::whereKey($site->id)->lockForUpdate()->first();
            $update->refresh();

            return $update->canRollBack() && $update->update(['status' => Update::ROLLBACK_QUEUED, 'finished_at' => null]);
        });
        if (! $queued) {
            return back()->with('message', 'This update can no longer be rolled back.');
        }
        $site->log("{$update->name}: rollback requested".($withDatabase ? ', with the database' : ''));
        RunUpdate::dispatch($update, rollBack: true, withDatabase: $withDatabase);

        return back();
    }
}
