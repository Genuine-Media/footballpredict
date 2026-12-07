<?php

namespace App\Console\Commands;

use App\Models\BookingCode;
use App\Models\Slip;
use App\Services\PageRules;
use App\Services\WebCache;
use Illuminate\Console\Command;

class BookingCodeCommand extends Command
{
    protected $signature = 'fp:code {type : odds2, odds5, odds10 ...} {bookmaker : sportybet, bet9ja or 1xbet} {code} {--date=} {--by=}';

    protected $description = 'Add a booking code to a slip (until the admin panel is live)';

    public function handle(): int
    {
        $date = $this->option('date') ?: PageRules::today()->toDateString();
        $book = strtolower($this->argument('bookmaker'));
        if (! array_key_exists($book, config('footballpredict.bookmakers'))) {
            $this->error('Bookmaker must be one of: '.implode(', ', array_keys(config('footballpredict.bookmakers'))));

            return self::FAILURE;
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $this->argument('code')));
        if (strlen($code) < 5 || strlen($code) > 12) {
            $this->error('A code is 5–12 letters or numbers');

            return self::FAILURE;
        }
        $slip = Slip::where('type', $this->argument('type'))->whereDate('date', $date)->first();
        if (! $slip) {
            $this->error('No '.$this->argument('type')." slip on {$date}");

            return self::FAILURE;
        }
        BookingCode::updateOrCreate(['slip_id' => $slip->id, 'bookmaker' => $book], ['code' => $code, 'added_by' => $this->option('by'), 'added_at' => now()]);
        $this->info("{$book} code {$code} added to {$slip->type} on {$date}");
        WebCache::flush('codes');

        return self::SUCCESS;
    }
}
