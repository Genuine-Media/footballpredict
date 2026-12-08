<?php

namespace App\Services;

use App\Models\Fixture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Grading, admin side. Matches are graded at the final whistle from API-Football's
 * 90-minute score (LiveScoreService); FootyStats' result confirms it later. A match
 * needs a decision when the two disagree, or when it is postponed or abandoned.
 */
class GradingQueue
{
    public const ENDED = ['FT', 'AET', 'PEN'];

    public function recent(int $days = 7): Builder
    {
        return Fixture::with(['league', 'home', 'away', 'predictions'])
            ->whereBetween('kickoff_at', [now()->subDays($days), now()])
            ->whereHas('league', fn ($q) => $q->where('is_active', true));
    }

    public static function kind(Fixture $f): string
    {
        if ($f->grading_status === 'decided') {
            return 'graded';
        }
        if (in_array($f->status, ['postponed', 'abandoned'], true)) {
            return $f->grading_status === 'open' ? 'open' : 'decide';
        }
        if ($f->status === 'finished') {
            if (self::disagree($f)) {
                return 'decide';
            }

            return 'graded';
        }

        return 'open'; // not finished yet (or FootyStats is late)
    }

    public static function disagree(Fixture $f): bool
    {
        return $f->status === 'finished' && in_array($f->live_status, self::ENDED, true)
            && $f->live_home !== null && ($f->live_home !== $f->ft_home || $f->live_away !== $f->ft_away);
    }

    /** @return Collection<string, Collection> fixtures by kind */
    public function grouped(int $days = 7): Collection
    {
        return $this->recent($days)->orderByDesc('kickoff_at')->get()->groupBy(fn ($f) => self::kind($f));
    }

    public function needsDecisionCount(): int
    {
        return $this->grouped()->get('decide', collect())->count();
    }

    /** Kicked off more than three hours ago and still no FootyStats result. */
    public function lateCount(): int
    {
        return Fixture::whereIn('status', ['scheduled', 'live'])->whereBetween('kickoff_at', [now()->subDays(3), now()->subHours(3)])
            ->whereHas('league', fn ($q) => $q->where('is_active', true))->count();
    }
}
