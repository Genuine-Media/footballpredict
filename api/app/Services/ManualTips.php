<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionEdit;

/**
 * Tips set by a person (Predictions edit, Game 1–2 Manual, Homepage picks).
 * A tip set by hand is locked, so the engine never overwrites it, and every
 * change is kept in the edit history.
 */
class ManualTips
{
    public const OPTIONS = [
        'MAIN' => ['1', 'X', '2', '1X', 'X2', '12'],
        'DC' => ['1X', '12', 'X2'],
        'OU25' => ['O', 'U'],
        'BTTS' => ['GG', 'NG'],
    ];

    /** Admin market names, BetGenuine style. CS takes a score like 2-1. */
    public const MARKETS = ['MAIN' => '1X2', 'OU25' => 'Over/Under 2.5', 'BTTS' => 'BTTS', 'DC' => 'Double Chance', 'CS' => 'Correct Score'];

    public const RATINGS = [4 => 'Very High', 3 => 'High', 2 => 'Normal', 1 => 'Low'];

    public static function valid(string $market, string $selection): bool
    {
        return $market === 'CS'
            ? (bool) preg_match('/^\d{1,2}-\d{1,2}$/', $selection)
            : in_array($selection, self::OPTIONS[$market] ?? [], true);
    }

    /** Bookmaker odds of a fixture as [market][selection] => odds. */
    public static function oddsOf(Fixture $f): array
    {
        $f->loadMissing('odds');

        return $f->odds->groupBy('market')->map(fn ($c) => $c->pluck('odds', 'selection')->map(fn ($v) => (float) $v)->all())->all();
    }

    /**
     * Set one tip by hand. Returns the prediction when it changed, null when
     * nothing changed. $extra: rating (1–4), odds, note, checked (default true),
     * score (predicted score for MAIN).
     */
    public function set(Fixture $f, string $market, string $selection, string $by, array $extra = []): ?Prediction
    {
        abort_unless(self::valid($market, $selection), 422, "\"{$selection}\" is not a {$market} tip.");
        $p = Prediction::firstOrNew(['fixture_id' => $f->id, 'market' => $market]);
        $before = $p->exists ? $p->only(['selection', 'odds', 'rating', 'predicted_score', 'is_locked', 'note', 'checked_by']) : [];
        $price = isset($extra['odds']) && (float) $extra['odds'] > 1
            ? round((float) $extra['odds'], 2)
            : PredictionService::priceFor($market, $selection, self::oddsOf($f));

        $p->fill([
            'selection' => $selection,
            'odds' => $price,
            'implied_prob' => $price ? round(100 / $price, 2) : null,
            'model_version' => $p->model_version ?: 'MANUAL',
            'generated_at' => $p->generated_at ?? now(),
        ]);
        if ($market === 'CS') {
            $p->predicted_score = $selection;
        } elseif (! empty($extra['score'])) {
            $p->predicted_score = $extra['score'];
        }
        if (array_key_exists('rating', $extra) && $extra['rating']) {
            $p->rating = max(1, min(4, (int) $extra['rating']));
        }
        if (array_key_exists('note', $extra)) {
            $p->note = $extra['note'] ?: null;
        }
        if ($extra['checked'] ?? true) {
            $p->checked_by = $by;
        }
        $p->is_locked = true;
        $p->locked_at = $p->locked_at ?? now();
        if (! $p->isDirty()) {
            return null;
        }
        $p->save();
        PredictionEdit::create([
            'prediction_id' => $p->id, 'before' => $before, 'edited_by' => $by, 'created_at' => now(),
            'after' => $p->only(['selection', 'odds', 'rating', 'predicted_score', 'is_locked', 'note', 'checked_by']),
        ]);

        return $p;
    }

    /** Hand a fixture's tips back to the engine and let it predict again. */
    public function unlock(Fixture $f): void
    {
        Prediction::where('fixture_id', $f->id)->whereIn('market', ['MAIN', 'DC', 'OU25', 'BTTS', 'CS'])->update(['is_locked' => false, 'locked_at' => null]);
        app(PredictionService::class)->predictFixture($f->fresh(['odds']));
    }
}
