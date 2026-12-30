<?php

namespace App\Console\Commands;

use App\Services\Recaptcha;
use App\Support\Audit;
use Illuminate\Console\Command;

/** Recovery tool: if reCAPTCHA stops people (or staff) from signing in, switch it off from the server. */
class RecaptchaOffCommand extends Command
{
    protected $signature = 'recaptcha:off';

    protected $description = 'Switch reCAPTCHA off on every form (keys are kept)';

    public function handle(Recaptcha $recaptcha): int
    {
        $recaptcha->switchOff();
        Audit::log('settings.recaptcha_off', null, ['source' => 'cli']);
        $this->info('reCAPTCHA is off. Turn it on again in Admin -> Settings -> Security & system after a new test.');

        return self::SUCCESS;
    }
}
