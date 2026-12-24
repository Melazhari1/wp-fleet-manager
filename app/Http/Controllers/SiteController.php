<?php

namespace App\Http\Controllers;

use App\Http\Requests\SiteRequest;
use App\Jobs\SyncSite;
use App\Models\Site;
use App\Models\Update;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    private const FORM_FIELDS = ['id', 'name', 'url', 'ssh_host', 'ssh_port', 'ssh_user', 'wp_path', 'wp_binary', 'expected_text', 'restore_database'];

    public function index(Request $request): Response
    {
        $sites = $request->user()->sites()->orderBy('name')
            ->withCount(['components as outdated' => fn ($query) => $query->whereNotNull('new_version')])
            ->withExists(['updates as busy' => fn ($query) => $query->active()])
            ->get();
        // The newest update of each site tells whether it needs a person.
        $latest = Update::whereIn('id', Update::selectRaw('max(id)')->whereIn('site_id', $sites->modelKeys())->groupBy('site_id'))
            ->get()->keyBy('site_id');

        return Inertia::render('Sites/Index', [
            'sites' => $sites->map(fn (Site $site) => [
                ...$site->only('id', 'name', 'url', 'wp_version', 'wp_new_version', 'php_version', 'sync_status', 'sync_error', 'synced_at', 'outdated', 'busy'),
                'last_update' => $latest->get($site->id)?->only('id', 'name', 'status', 'finished_at'),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Sites/Form', ['site' => null]);
    }

    public function store(SiteRequest $request): RedirectResponse
    {
        $site = $request->user()->sites()->create($request->validated());
        $site->log('Site added');

        return redirect()->route('sites.show', $site);
    }

    public function show(Site $site): Response
    {
        return Inertia::render('Sites/Show', [
            'site' => [
                ...$site->only('id', 'name', 'url', 'ssh_host', 'ssh_user', 'ssh_public_key', 'wp_version', 'wp_new_version', 'php_version', 'sync_status', 'sync_error', 'synced_at'),
                'fingerprint' => $site->hostFingerprint(),
            ],
            'components' => $site->components()->orderByRaw('new_version is null')->orderBy('name')->get(['id', 'type', 'slug', 'name', 'version', 'new_version', 'status']),
            'active' => $site->updates()->active()->get()->mapWithKeys(fn (Update $update) => ["{$update->type}/{$update->slug}" => $update->only('id', 'status')]),
            'updates' => $site->updates()->latest('id')->limit(15)->get(['id', 'name', 'from_version', 'to_version', 'status', 'created_at']),
        ]);
    }

    public function edit(Site $site): Response
    {
        return Inertia::render('Sites/Form', [
            'site' => [...$site->only(self::FORM_FIELDS), 'check_paths' => implode("\n", $site->check_paths), 'fingerprint' => $site->hostFingerprint()],
        ]);
    }

    public function update(SiteRequest $request, Site $site): RedirectResponse
    {
        if ($busy = $this->refuseWhenBusy($site)) {
            return $busy;
        }
        $site->update($request->validated());
        $site->log('Site settings changed');

        return redirect()->route('sites.show', $site)->with('message', 'Settings saved.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        if ($busy = $this->refuseWhenBusy($site)) {
            return $busy;
        }
        $site->log('Site removed from the app');
        $site->delete();

        return redirect()->route('sites.index')->with('message', "{$site->name} was removed from the app. The website itself did not change.");
    }

    public function sync(Site $site): RedirectResponse
    {
        if ($site->sync_status !== 'queued') {
            $site->update(['sync_status' => 'queued', 'sync_error' => null]);
            SyncSite::dispatch($site);
        }

        return back();
    }

    public function forgetHost(Site $site): RedirectResponse
    {
        $site->update(['ssh_host_key' => null]);
        $site->log('Server identity forgotten');

        return back()->with('message', 'The next connection will save the new server identity.');
    }

    private function refuseWhenBusy(Site $site): ?RedirectResponse
    {
        return $site->updates()->active()->exists()
            ? back()->with('message', 'An update is running on this site. Wait until it is finished.')
            : null;
    }
}
