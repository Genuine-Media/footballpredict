<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;

class SettingCommand extends Command
{
    protected $signature = 'fp:setting {key} {value? : JSON or plain value; leave out to read}';

    protected $description = 'Read or change a page/slip rule (e.g. fp:setting banker_min_odds 1.25)';

    public function handle(): int
    {
        $key = $this->argument('key');
        if ($this->argument('value') === null) {
            $this->line(json_encode(Setting::get($key), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }
        $raw = $this->argument('value');
        $value = json_decode($raw, true);
        Setting::put($key, json_last_error() === JSON_ERROR_NONE ? $value : $raw);
        $this->info("{$key} = ".json_encode(Setting::get($key)));

        return self::SUCCESS;
    }
}
