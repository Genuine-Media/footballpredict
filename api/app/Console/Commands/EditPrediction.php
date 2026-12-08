<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionEdit;
use App\Services\PredictionService;
use Illuminate\Console\Command;

class EditPrediction extends Command
{
    protected $signature = 'fp:edit {fixture : Our fixture id} {market : MAIN, DC, OU25, BTTS or CS} {selection} {--score= : Predicted score, e.g. 2-1} {--by=} {--note=}';

    protected $description = 'Set and lock a prediction by hand (game weeks 1–2, corrections), keeping its edit history';

    public function handle(): int
    {
        $fixture = Fixture::with('odds')->findOrFail($this->argument('fixture'));
        $market = strtoupper($this->argument('market'));
        $selection = strtoupper($this->argument('selection'));
        $odds = $fixture->odds->groupBy('market')->map(fn ($c) => $c->pluck('odds', 'selection')->all())->all();
        $price = PredictionService::priceFor($market, $selection, $odds);

        $p = Prediction::firstOrNew(['fixture_id' => $fixture->id, 'market' => $market]);
        $before = $p->exists ? $p->only(['selection', 'odds', 'predicted_score', 'is_locked', 'note']) : [];
        $p->fill([
            'selection' => $selection,
            'odds' => $price,
            'implied_prob' => $price ? round(100 / $price, 2) : null,
            'predicted_score' => $this->option('score') ?? $p->predicted_score,
            'model_version' => $p->model_version ?? 'MANUAL',
            'is_locked' => true,
            'locked_at' => now(),
            'generated_at' => $p->generated_at ?? now(),
            'note' => $this->option('note') ?? $p->note,
            'checked_by' => $this->option('by') ?? $p->checked_by,
        ])->save();
        PredictionEdit::create(['prediction_id' => $p->id, 'before' => $before, 'after' => $p->only(['selection', 'odds', 'predicted_score', 'is_locked', 'note']), 'edited_by' => $this->option('by'), 'created_at' => now()]);
        $this->info("Fixture {$fixture->id} {$market} = {$selection} (locked)");

        return self::SUCCESS;
    }
}
