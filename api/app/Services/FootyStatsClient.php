<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * FootyStats API (api.football-data-api.com). Fixtures, odds, full-time
 * scores and grading all come from here, as on BetGenuine.
 */
class FootyStatsClient
{
    public function __construct(
        private ?string $key = null,
        private ?string $baseUrl = null,
    ) {
        $this->key ??= config('footballpredict.footystats.key');
        $this->baseUrl ??= config('footballpredict.footystats.base_url');
    }

    private function http(): PendingRequest
    {
        if (! $this->key) {
            throw new RuntimeException('FOOTYSTATS_KEY is not set in .env');
        }

        return Http::baseUrl($this->baseUrl)->acceptJson()->timeout(60)->retry(3, 2000, throw: false);
    }

    /** One call; returns the decoded body. */
    public function get(string $endpoint, array $params = []): array
    {
        $res = $this->http()->get('/'.ltrim($endpoint, '/'), ['key' => $this->key] + $params);
        $body = $res->json() ?? [];
        if ($res->failed() || (isset($body['success']) && $body['success'] === false)) {
            $msg = $body['message'] ?? $body['error'] ?? $res->body();
            throw new RuntimeException("FootyStats {$endpoint} failed ({$res->status()}): ".mb_substr((string) (is_array($msg) ? json_encode($msg) : $msg), 0, 300));
        }

        return $body;
    }

    /** Every page of a paginated endpoint, data rows merged. */
    public function all(string $endpoint, array $params = [], int $maxPages = 20): array
    {
        $rows = [];
        $page = 1;
        do {
            $body = $this->get($endpoint, $params + ['page' => $page]);
            $data = $body['data'] ?? [];
            $rows = array_merge($rows, is_array($data) ? $data : []);
            $maxPage = (int) ($body['pager']['max_page'] ?? 1);
            $page++;
        } while ($page <= $maxPage && $page <= $maxPages);

        return $rows;
    }

    /** Leagues chosen in the FootyStats account, each with its seasons. */
    public function leagueList(): array
    {
        return $this->get('league-list', ['chosen_leagues_only' => 'true'])['data'] ?? [];
    }

    /** The whole schedule of a league season: results and upcoming games, with odds. */
    public function leagueMatches(int $seasonId): array
    {
        return $this->all('league-matches', ['season_id' => $seasonId, 'max_per_page' => 1000]);
    }

    /** Matches on one date (YYYY-MM-DD) in the chosen leagues. */
    public function matchesOn(string $date, string $timezone = 'Etc/UTC'): array
    {
        return $this->all('todays-matches', ['date' => $date, 'timezone' => $timezone]);
    }

    /** Teams of a league season (used only when match rows lack team names). */
    /** One league season's details; its "image" is the competition logo. */
    public function leagueSeason(int $seasonId): array
    {
        $data = $this->get('league-season', ['season_id' => $seasonId])['data'] ?? [];

        return array_is_list($data) ? ($data[0] ?? []) : $data;
    }

    public function leagueTeams(int $seasonId): array
    {
        return $this->get('league-teams', ['season_id' => $seasonId])['data'] ?? [];
    }

    public function match(int $matchId): array
    {
        return $this->get('match', ['match_id' => $matchId])['data'] ?? [];
    }
}
