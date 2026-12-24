<?php

namespace App\Fleet;

use App\Models\Site;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/** Opens the site's pages like a visitor and decides whether they work. */
class PageCheck
{
    /**
     * @param  array<string, bool>|null  $before  what this method returned before the update
     * @return array<string, bool> for each path, whether the page was complete (had a closing html tag)
     */
    public function run(Site $site, ?array $before = null): array
    {
        $complete = [];
        foreach ($site->check_paths ?: ['/'] as $path) {
            $complete[$path] = $this->page($site, $path, $before[$path] ?? false);
        }

        return $complete;
    }

    private function page(Site $site, string $path, bool $wasComplete): bool
    {
        $attempts = max(1, config('fleet.check_attempts'));
        for ($attempt = 1; ; $attempt++) {
            [$problem, $complete] = $this->attempt($site, $path, $wasComplete);
            if ($problem === null) {
                return $complete;
            }
            if ($attempt >= $attempts) {
                throw new FleetException("The page {$path} {$problem}.");
            }
            Sleep::for(config('fleet.check_retry_ms'))->milliseconds();
        }
    }

    /** @return array{?string, bool} the problem, if any, and whether the page was complete */
    private function attempt(Site $site, string $path, bool $wasComplete): array
    {
        $url = rtrim($site->url, '/').'/'.ltrim($path, '/');
        // A new address each time, so a page cache cannot answer with the old page.
        $url .= (str_contains($url, '?') ? '&' : '?').'fleet-check='.Str::lower(Str::random(10));

        try {
            $response = Http::timeout(30)->connectTimeout(10)
                ->withHeaders(['Cache-Control' => 'no-cache', 'User-Agent' => 'WP-Fleet-Manager'])
                ->get($url);
        } catch (ConnectionException $e) {
            return ['did not answer: '.Str::limit($e->getMessage(), 200), false];
        }

        $body = $response->body();
        $complete = stripos($body, '</html>') !== false;
        $problem = match (true) {
            ! $response->successful() => "answered with error {$response->status()}",
            trim($body) === '' => 'is blank',
            (bool) preg_match('~<b>(Fatal|Parse) error</b>:|PHP Fatal error:~', $body) => 'shows a PHP error',
            // PHP can crash halfway and still answer 200: the page is just cut short.
            $wasComplete && ! $complete => 'is cut off before its end',
            $site->expected_text && ! str_contains(html_entity_decode($body, ENT_QUOTES | ENT_HTML5), $site->expected_text)
                && $path === ($site->check_paths[0] ?? '/') => "does not contain \"{$site->expected_text}\"",
            default => null,
        };

        return [$problem, $complete];
    }
}
