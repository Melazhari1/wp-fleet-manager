<?php

namespace App\Fleet;

interface Shell
{
    /**
     * Runs one program on the site's server. Arguments are a list, never a
     * string, so nothing read from a site can be run as a command.
     *
     * @param  list<string>  $command
     */
    public function run(array $command, int $timeout = 60): Result;
}
