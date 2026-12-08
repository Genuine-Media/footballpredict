<?php

namespace App\Services;

use App\Models\Fixture;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Converts a booking code from one bookmaker to another through the
 * converter API in config('footballpredict.convert'), and shapes the result
 * for the Convert page: the new code and each selection on both bookmakers.
 */
class ConvertService
{
    public function name(string $book): string
    {
        return config("footballpredict.convert.bookies.{$book}.0", $book);
    }

    private function key(string $book, string $cc): string
    {
        return str_replace('{cc}', $cc, config("footballpredict.convert.bookies.{$book}.1", $book));
    }

    /**
     * @return array{code: string, from: string, to: string, from_total: ?float, to_total: ?float, legs: array}
     *
     * @throws RuntimeException with a message for the visitor
     */
    public function convert(string $from, string $to, string $code, string $cc): array
    {
        $cfg = config('footballpredict.convert');
        if (! $cfg['key']) {
            throw new RuntimeException('Converting codes is not switched on yet. Please try again later.');
        }
        $code = strtoupper(trim($code));

        return Cache::remember("convert:{$from}:{$to}:{$cc}:{$code}", 600, function () use ($cfg, $from, $to, $code, $cc) {
            try {
                $res = Http::timeout(25)->acceptJson()->get(rtrim($cfg['url'], '/').'/conversion_v2', [
                    'from' => $this->key($from, $cc), 'to' => $this->key($to, $cc), 'booking_code' => $code, 'api_key' => $cfg['key'],
                ]);
            } catch (\Throwable $e) {
                Log::warning('convert: '.$e->getMessage());
                throw new RuntimeException('The converter is not answering right now. Please try again in a minute.');
            }
            $body = $res->json() ?? [];
            $conv = $body['data']['conversion'] ?? null;
            if (! $res->successful() || ! $conv || empty($conv['destination_code'])) {
                Log::info('convert failed', ['status' => $res->status(), 'message' => $body['message'] ?? null, 'errors' => $body['data']['errors'] ?? null]);
                $msg = is_string($body['message'] ?? null) && $body['message'] !== '' ? $body['message'] : null;
                throw new RuntimeException($msg && strlen($msg) < 160
                    ? rtrim($msg, '.').'. Check the code and the bookmaker it came from.'
                    : 'We could not convert that code. Check the code and the bookmaker it came from.');
            }

            return $this->shape($conv, $from, $to);
        });
    }

    private function shape(array $conv, string $from, string $to): array
    {
        $dump = $conv['dump'] ?? [];
        $toName = $this->name($to);
        $legs = [];
        foreach ($dump['lists'] ?? [] as $item) {
            $home = $item['home'] ?? [];
            $dest = $item['destination'] ?? [];
            $ok = (bool) ($item['is_converted'] ?? false);
            $h = (string) ($home['home_team'] ?? $dest['home_team'] ?? '');
            $a = (string) ($home['away_team'] ?? $dest['away_team'] ?? '');
            $date = (string) ($home['item_date'] ?? $dest['item_date'] ?? '');
            $legs[] = [
                'match' => trim($h.' v '.$a, ' v') ?: (string) ($home['item_name'] ?? ''),
                'time' => preg_match('/\d{2}:\d{2}/', $date, $m) ? $m[0] : null,
                'league' => $dest['tournament_name'] ?? $home['tournament_name'] ?? null,
                'market' => $home['market_name'] ?? $dest['market_name'] ?? null,
                'pick' => $home['outcome_name'] ?? $dest['outcome_name'] ?? null,
                'from_odds' => is_numeric($home['odd_value'] ?? null) ? (float) $home['odd_value'] : null,
                'to_odds' => $ok && is_numeric($dest['odd_value'] ?? null) ? (float) $dest['odd_value'] : null,
                'converted' => $ok,
                'reason' => $ok ? null : (($item['exempt_reason'] ?? null) ?: "Not offered on {$toName}, so it was left out."),
                'path' => $this->matchPath($h, $a),
            ];
        }
        $num = fn ($v) => is_numeric($v) ? round((float) $v, 2) : null;

        return [
            'code' => (string) $conv['destination_code'],
            'from' => $from, 'to' => $to,
            'from_total' => $num($dump['home']['odds'] ?? null),
            'to_total' => $num($dump['destination']['odds'] ?? null),
            'legs' => $legs,
        ];
    }

    /** Our match page for a selection, when the teams' names match a fixture in the next few days. */
    private function matchPath(string $home, string $away): ?string
    {
        if ($home === '' || $away === '') {
            return null;
        }
        $f = Fixture::with(['league', 'home', 'away'])
            ->whereBetween('kickoff_at', [now()->subHours(6), now()->addDays(7)])
            ->whereHas('home', fn ($q) => $q->where('name', $home))
            ->whereHas('away', fn ($q) => $q->where('name', $away))
            ->first();

        return $f?->path();
    }
}
