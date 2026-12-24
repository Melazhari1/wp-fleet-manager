<?php

namespace Tests\Feature;

use App\Jobs\RunUpdate;
use App\Models\Site;
use App\Models\Update;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        $this->site = Site::factory()->create();
    }

    private function form(array $changes = []): array
    {
        return [...$this->site->only('name', 'url', 'ssh_host', 'ssh_port', 'ssh_user', 'wp_path', 'wp_binary'), 'check_paths' => "/\n/shop", 'restore_database' => false, ...$changes];
    }

    public function test_guests_must_log_in(): void
    {
        foreach (['/', '/activity', "/sites/{$this->site->id}"] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_login_is_limited(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_site_of_another_user_is_out_of_reach(): void
    {
        $update = $this->site->updates()->create(['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop']);
        $this->actingAs(User::factory()->create());
        $base = "/sites/{$this->site->id}";

        $this->get($base)->assertForbidden();
        $this->get("$base/edit")->assertForbidden();
        $this->put($base, $this->form())->assertForbidden();
        $this->delete($base)->assertForbidden();
        $this->post("$base/sync")->assertForbidden();
        $this->delete("$base/host-key")->assertForbidden();
        $this->post("$base/updates", ['components' => [1]])->assertForbidden();
        $this->get("$base/updates/{$update->id}")->assertForbidden();
        $this->post("$base/updates/{$update->id}/rollback", ['database' => false])->assertForbidden();
    }

    public function test_an_update_cannot_be_opened_through_another_site(): void
    {
        $other = Site::factory()->create();
        $update = $other->updates()->create(['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop']);

        $this->actingAs($this->site->user)->get("/sites/{$this->site->id}/updates/{$update->id}")->assertNotFound();
    }

    public function test_the_private_key_is_encrypted_and_never_sent(): void
    {
        $this->assertStringContainsString('PRIVATE KEY', $this->site->ssh_private_key);
        $this->assertStringNotContainsString('PRIVATE KEY', DB::table('sites')->value('ssh_private_key'));

        $this->actingAs($this->site->user);
        foreach (['/', "/sites/{$this->site->id}", "/sites/{$this->site->id}/edit"] as $url) {
            $this->get($url)->assertOk()->assertDontSee('PRIVATE KEY')->assertDontSee('ssh_private_key');
        }
    }

    public function test_dangerous_settings_are_refused(): void
    {
        $this->actingAs($this->site->user);
        $bad = ['ssh_user' => 'root', 'wp_path' => 'www', 'wp_binary' => 'wp; rm -rf /', 'ssh_host' => 'a b', 'url' => 'file:///etc/passwd', 'check_paths' => '//evil test'];
        foreach ($bad as $field => $value) {
            $errors = $this->post('/sites', $this->form([$field => $value]))->assertRedirect()->getSession()->get('errors');
            $this->assertNotNull($errors, "$field was accepted");
        }
        $this->assertSame(1, Site::count());
    }

    public function test_a_moved_server_loses_its_saved_identity(): void
    {
        $this->site->forceFill(['ssh_host_key' => 'ssh-ed25519 AAAA'])->save();
        $this->actingAs($this->site->user);

        $this->put("/sites/{$this->site->id}", $this->form(['name' => 'New name']))->assertRedirect();
        $this->assertNotNull($this->site->refresh()->ssh_host_key);
        $this->put("/sites/{$this->site->id}", $this->form(['ssh_host' => 'new.test']))->assertRedirect();
        $this->assertNull($this->site->refresh()->ssh_host_key);
        $this->assertSame(['/', '/shop'], $this->site->check_paths);
    }

    public function test_the_same_plugin_is_queued_once(): void
    {
        $component = $this->site->components()->create(['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop', 'version' => '1.0', 'new_version' => '2.0']);
        $this->actingAs($this->site->user);
        $this->post("/sites/{$this->site->id}/updates", ['components' => [$component->id]]);
        $this->post("/sites/{$this->site->id}/updates", ['components' => [$component->id]]);

        Queue::assertPushed(RunUpdate::class, 1);
        $this->delete("/sites/{$this->site->id}");
        $this->assertModelExists($this->site); // not while an update is waiting
    }

    public function test_only_the_last_update_of_a_plugin_can_be_rolled_back(): void
    {
        $data = ['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop', 'status' => Update::SUCCEEDED, 'backup_path' => '/x'];
        $old = $this->site->updates()->create($data);
        $new = $this->site->updates()->create($data);
        $this->actingAs($this->site->user);

        $this->post("/sites/{$this->site->id}/updates/{$old->id}/rollback", ['database' => false]);
        Queue::assertNothingPushed();
        $this->post("/sites/{$this->site->id}/updates/{$new->id}/rollback", ['database' => false]);
        $this->assertSame(Update::ROLLBACK_QUEUED, $new->refresh()->status);
        Queue::assertPushed(RunUpdate::class, 1);
    }
}
