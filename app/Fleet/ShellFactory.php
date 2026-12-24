<?php

namespace App\Fleet;

use App\Models\Site;

class ShellFactory
{
    public function for(Site $site): Shell
    {
        return new SshShell($site);
    }
}
