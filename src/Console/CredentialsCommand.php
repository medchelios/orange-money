<?php

namespace Tmoh\OrangeMoney\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CredentialsCommand extends Command
{
    protected $signature = 'orange-money:credentials';

    protected $description = 'Generate the Authorization header Orange must send to your callback URL';

    public function handle(): int
    {
        $username = Str::random(16);
        $password = Str::random(32);
        $header = 'Basic '.base64_encode("{$username}:{$password}");

        $this->line("Username: {$username}");
        $this->line("Password: {$password}");
        $this->newLine();
        $this->line('Add to your .env and give the same header to Orange:');
        $this->line("ORANGE_MONEY_B2B_AUTH_HEADER=\"{$header}\"");

        return self::SUCCESS;
    }
}
