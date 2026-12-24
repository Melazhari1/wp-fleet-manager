<?php

namespace App\Fleet;

final readonly class Result
{
    public function __construct(public int $exitCode, public string $output = '', public string $errors = '') {}

    public function ok(): bool
    {
        return $this->exitCode === 0;
    }

    public function message(): string
    {
        $text = trim($this->errors) ?: trim($this->output) ?: "The command ended with code {$this->exitCode}.";

        // Server output can contain anything; the page and the database need valid text.
        return mb_substr(mb_scrub($text), -1500);
    }
}
