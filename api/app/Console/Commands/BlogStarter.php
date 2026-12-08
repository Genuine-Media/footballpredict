<?php

namespace App\Console\Commands;

use App\Models\BlogPost;
use Illuminate\Console\Command;

/**
 * Starter guides for the blog: evergreen posts that need no match data.
 * They go in as drafts to read through in the admin (Blog), or straight to
 * the blog with --publish. A post whose address is taken is left alone.
 */
class BlogStarter extends Command
{
    protected $signature = 'fp:blog-starter {--publish : publish them now instead of saving drafts}';

    protected $description = 'Add the starter guides to the blog (drafts unless --publish)';

    public function handle(): int
    {
        $added = 0;
        foreach (self::posts() as $i => $p) {
            if (BlogPost::where('slug', $p['slug'])->exists()) {
                $this->line("Skipped (already there): {$p['title']}");

                continue;
            }
            BlogPost::create($p + [
                'author' => 'FootballPredict Desk', 'updated_by' => 'starter',
                'status' => $this->option('publish') ? 'published' : 'draft',
                'published_at' => $this->option('publish') ? now()->subMinutes(10 * $i) : null,
            ]);
            $added++;
            $this->line('Added: '.$p['title']);
        }
        $this->info("{$added} posts added".($this->option('publish') ? ' and published.' : ' as drafts. Publish them in the admin under Blog.'));

        return self::SUCCESS;
    }

    public static function posts(): array
    {
        return [
            [
                'slug' => 'how-to-read-1x2-chances', 'category' => 'guides', 'cover' => 'chances', 'is_featured' => true,
                'title' => 'How to read 1X2 chances before you bet',
                'excerpt' => 'What the three percentages on every match mean, and how to use them to spot a fair price.',
                'body' => <<<'TXT'
Every match on FootballPredict shows three percentages under 1, X and 2. They are the chance of a home win, a draw and an away win, worked out from the bookmakers' odds.

## Where the numbers come from

A price is a chance in disguise. Divide 100 by the odds and you get the chance the bookmaker is giving that result. Odds of 2.00 mean 50%. Odds of 1.25 mean 80%. Odds of 4.00 mean 25%.

Add the three chances for one match together and you will usually get a little over 100%, often 104% to 108%. The extra is the bookmaker's margin: their built-in edge on every bet.

## How to use them

- A high percentage is not a sure thing. An 80% chance still loses one time in five.
- Compare our tip with the chance. If we back a team at 70% and you think it is closer, our match page shows the form, the table and the last meetings so you can check our reasoning.
- Look at the draw. When the home and away chances are close, the draw is often the result people underrate. That is when double chance (1X or X2) can make sense.

## A quick example

Say a match is priced 1.80, 3.60 and 4.50. That is 56%, 28% and 22%: 106% in total, so about a 6% margin. The home side are favourites, but the draw and an away win together still happen 44% of the time on those numbers.

Our tips use these chances as a starting point, then add form, goals and the head to head. You can see every graded tip, won or lost, on our [results page](/results).
TXT,
            ],
            [
                'slug' => 'double-chance-explained', 'category' => 'guides', 'cover' => 'dc',
                'title' => 'Double chance explained: when X2 beats a straight win',
                'excerpt' => 'Double chance covers two of the three results. Here is when giving up some odds for that cover is worth it.',
                'body' => <<<'TXT'
A double chance bet covers two of the three results in a match. 1X wins if the home side win or draw. X2 wins if the away side win or draw. 12 wins if either side wins.

## What you give up

Cover costs odds. If the away side are 2.15 to win, X2 might be around 1.40. You win more often, but each win pays less.

## When it makes sense

- The favourite is not much of a favourite. When the two win chances are close, the draw is live, and backing one side outright means losing every time it ends level.
- The fixture keeps ending level. Some meetings draw far more often than the league average. Our match pages show the last 12 meetings, so you can see it.
- You are building a slip. On an accumulator every leg has to win. Swapping a shaky straight win for a double chance makes that leg far more likely to land, at the cost of a lower total.

## When it does not

If a team is a heavy favourite, say odds of 1.30 to win, double chance odds can drop so low that they are not worth the stake. In that case the straight win is usually the cleaner bet.

## How we use it

When our model leans one way but the draw is too likely to ignore, our tip is a double chance. You will see it marked 1X or X2 on the match list, and the match page explains why. Our [Sure 2 Odds slip](/sure-2-odds) often uses double chance for exactly this reason.
TXT,
            ],
            [
                'slug' => 'how-to-convert-booking-codes', 'category' => 'slips', 'cover' => 'convert',
                'title' => 'How to convert booking codes between SportyBet, Bet9ja and 1xBet',
                'excerpt' => 'Got a code for the wrong bookmaker? Here is how converting works, and why some games can drop off.',
                'body' => <<<'TXT'
A booking code is a short code that loads a whole bet slip on one bookmaker. The trouble is that a SportyBet code means nothing on Bet9ja or 1xBet. Converting finds the same selections on the other bookmaker and makes a new code there.

## How to do it

- Copy the booking code from your slip, or from the post where you found it.
- Open our [Convert Code](/convert-booking-code) page and pick the bookmaker the code is from and the one you want to bet on.
- Choose your country. Codes only work in the country they were made for.
- Tap Convert, then copy the new code and load it on your bookmaker's betslip.

## Why some games drop off

Every bookmaker offers different matches and markets. If the new bookmaker does not have a game, or does not offer that market for it, the selection cannot be carried over. We show you which ones were left out, so nothing is missed by surprise.

## Why the odds change

Each bookmaker sets its own prices. The same selection can be 1.66 on one and 1.70 on another, so the total odds of the new slip can go up or down. We show both prices for every selection so you can compare.

## Check before you stake

Odds and markets can change before kick-off. Always check the loaded slip on your bookmaker before you place it, and only stake what you can afford to lose.
TXT,
            ],
            [
                'slug' => 'why-we-grade-every-tip', 'category' => 'news', 'cover' => 'grade',
                'title' => 'Why we grade every tip after full time',
                'excerpt' => 'Every tip we publish is marked won or lost after the match, and it stays on our results page.',
                'body' => <<<'TXT'
Anyone can post winners after the fact. A record only means something if the losing tips are in it too. That is why every tip on FootballPredict is graded after full time and stays on our [results page](/results), won or lost.

## How a tip is graded

- A tip counts as won if it wins in normal time, including stoppage time.
- Extra time and penalties do not count.
- Postponed or abandoned matches are removed from the record.
- The win rate is tips won divided by tips settled.

## Why we never delete a losing tip

If a page has a bad week, you will see it. That is the point. A win rate you can check is worth more than one you have to take on trust.

## What a good win rate looks like

It depends on the odds. Winning 60% of tips at average odds of 2.00 makes money over time. Winning 60% at odds of 1.30 loses money. So when you look at our record, look at the odds too, not just the percentage.

## Where to see it

The results page shows every day's tips by league and market, and the last seven days of each bet slip. Each match page also shows its own tips graded once the game is over.
TXT,
            ],
            [
                'slug' => 'over-2-5-goals-which-leagues', 'category' => 'guides', 'cover' => 'goals',
                'title' => 'Over 2.5 goals: which leagues see the most',
                'excerpt' => 'What Over 2.5 means, why some leagues are far higher than others, and where to check the current numbers.',
                'body' => <<<'TXT'
Over 2.5 goals wins if a match has three goals or more. Under 2.5 wins with two or fewer. There is no half goal, so there is no push: every match lands on one side.

## Why leagues differ so much

Some leagues produce goals week after week; others are tight and low-scoring. Style of play, the gap between the top and bottom sides, pitches and travel all play a part. The difference between leagues can be large enough to matter more than the two teams on the day.

## Where to find the numbers

Our [Statistics page](/statistics) has a league trends table with the share of games over 2.5, both teams scoring, and home and away wins in every league we cover this season. The highest in each column is highlighted, and it updates after every round.

Each league page also shows its own season in numbers, and each match page shows how often both teams' games have gone over 2.5.

## How to use it

- Start with the league. A strong over-2.5 league gives you a head start.
- Then check both teams. A side that scores in almost every game, or concedes in almost every game, pushes the number up.
- Check the head to head. Some fixtures are tight whatever the league average says.

Our goals tips use the same numbers, and every one is graded on our [results page](/results).
TXT,
            ],
            [
                'slug' => 'responsible-betting-weekly-limit', 'category' => 'guides', 'cover' => 'gauge',
                'title' => 'Responsible betting: setting a weekly limit that works',
                'excerpt' => 'A simple way to keep betting fun: decide your limit before the week starts, and stick to it.',
                'body' => <<<'TXT'
Betting should be entertainment, paid for with money you can afford to lose. The simplest way to keep it that way is a weekly limit you set before the week starts, not in the middle of a bad run.

## Setting the limit

- Start from what is left after rent, food, transport, school fees and savings. Your limit comes out of what is left, never before.
- Pick an amount you would be fine losing in full. If losing it would hurt, it is too high.
- Write it down, and set it in your bookmaker account too. Most bookmakers let you set deposit limits.

## Keeping to it

- Never chase a loss. Raising your stake to win back what you lost is how small losses become big ones.
- Keep stakes small and steady. Even a 75% chance loses one time in four.
- Do not borrow to bet, and do not bet with money meant for something else.
- Take breaks. If betting stops being fun, stop for a while.

## Warning signs

Betting more than you planned, hiding it from people close to you, or feeling you have to win something back are signs to step away and talk to someone you trust. Our [responsible gambling page](/responsible-gambling) has more help.

FootballPredict is for adults only. You must be 18 or over to bet.
TXT,
            ],
        ];
    }
}
