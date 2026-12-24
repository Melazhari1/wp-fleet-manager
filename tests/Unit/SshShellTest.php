<?php

namespace Tests\Unit;

use App\Fleet\SshShell;
use App\Fleet\WpCli;
use PHPUnit\Framework\TestCase;

class SshShellTest extends TestCase
{
    public function test_arguments_cannot_become_commands(): void
    {
        $this->assertSame("'echo' '\$(id)' 'it'\\''s; rm -rf /'", SshShell::quote(['echo', '$(id)', "it's; rm -rf /"]));
    }

    public function test_only_plain_names_are_used_as_folders(): void
    {
        foreach (['akismet', 'hello', 'my_plugin-2.0', 'Été'] as $slug) {
            $this->assertTrue(WpCli::isSafeSlug($slug), $slug);
        }
        foreach (['', '.', '..', '../x', 'a/b', '-rf', "a\nb", 'a\\b'] as $slug) {
            $this->assertFalse(WpCli::isSafeSlug($slug), $slug);
        }
    }
}
