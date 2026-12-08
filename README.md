# footballpredict.com

Football predictions, tips, statistics and odds. Two apps in one repo:

| Folder | What it is | Runs as |
|---|---|---|
| `api/` | Laravel 13 API: FootyStats import, the BetGenuine engine (BG-PPG-SCIENTIFIC-V1), page rules, slips, results and hit rates, statistics, in-play scores | PHP site at `api.footballpredict.com` + one cron line |
| `web/` | Next.js 16 public site, built from the design canvas (Version 2 · one design for desktop and phone) | Node.js app at `footballpredict.com` |

The member accounts, blog, automatic match previews, convert-code page and the admin site at `admin.footballpredict.com` are the next phase; their links stay out of the menus until they are built.

## How it fits together

```
FootyStats ──(every 2 h)──▶ fp:import ─▶ fixtures, odds ─▶ fp:predict (engine) ─▶ predictions
                                                                      │
07:00 fp:build-slips ◀────────────────────────────────────────────────┤
every 5 min fp:freeze  (locks tips 1 h before kick-off, records page picks)
every 15 min fp:settle (FootyStats full-time → won/lost/void → slips → hit rates)
every min fp:live      (API-Football in-play score, display only)
04:00 fp:stats         (league and team statistics)
                                                                      ▼
                         Next.js site ◀── /api/v1/* JSON ◀── Laravel API
```

* **Data:** FootyStats for fixtures, odds, full-time scores and grading; API-Football for in-play scores only (never used for grading), as on BetGenuine.
* **Engine:** `api/app/Engine/BetGenuinePpgModel.php` — last six matches in the same competition and season, PPG, gap → tip, predicted score, double chance, Over/Under 2.5 and GG/NG with ratings. Every stored prediction is labelled `BG-PPG-SCIENTIFIC-V1`. Ratings choose picks and are never sent to the site: every pick shows its odds and the chance they imply (100 ÷ odds).
* **Homepage:** only the top 1X2 picks — the likeliest 1, X or 2 in each featured-league match, odds 1.10–1.50, top leagues first. `/today-predictions` lists every match.
* **Times:** stored in UTC; site days follow Lagos time; kick-off times switch to the visitor's own time zone in the browser.
* **Pages:** every tip page is a saved query over the day's predictions (`api/app/Services/PageRules.php`), with its own 7/30/90-day hit rate counted from what it showed at kick-off.

## Local development

```bash
# API (PHP 8.3+, Composer)
cd api
composer install
cp .env.example .env && php artisan key:generate
# for a quick local database: DB_CONNECTION=sqlite in .env, then
touch database/database.sqlite
php artisan migrate
php artisan db:seed --class=DemoSeeder   # made-up fixtures and odds, local only
php artisan serve                        # http://127.0.0.1:8000
vendor/bin/phpunit                       # engine, grading, slips, FootyStats pipeline

# Site (Node 20.9+)
cd ../web
npm install
echo "API_URL=http://127.0.0.1:8000/api/v1" > .env.local
npm run dev                              # http://localhost:3000
```

With a real FootyStats key instead of demo data:

```bash
php artisan fp:sync-leagues              # finds our leagues in your FootyStats account and their season IDs
php artisan fp:import --full --backfill=1  # whole current seasons + last season (head-to-head)
php artisan fp:stats && php artisan fp:predict && php artisan fp:build-slips
```

If a league isn't found, set its season by hand: `php artisan fp:sync-leagues --set=NGA:12345` (the season ID is in FootyStats' league list).

## Deploy on the cPanel account (shared with Meritpredict)

Follow the build spec's hosting checklist first (back up, remove only the old BetGenuine data, check Meritpredict still runs).

**1. Database.** In cPanel → MySQL Databases, create `footballpredict` and a user with all privileges on it.

**2. API at `api.footballpredict.com`.**
1. Create the subdomain with its document root at `footballpredict/api/public`.
2. Upload or `git clone` this repo to `~/footballpredict`, then in the cPanel Terminal:
   ```bash
   cd ~/footballpredict/api
   composer install --no-dev --optimize-autoloader
   cp .env.example .env && php artisan key:generate
   # edit .env: DB_*, FOOTYSTATS_KEY, API_FOOTBALL_KEY, WEB_REVALIDATE_SECRET, CONVERT_API_KEY
   php artisan migrate --force
   php artisan config:cache && php artisan route:cache
   php artisan fp:sync-leagues && php artisan fp:import --full --backfill=1 && php artisan fp:stats && php artisan fp:predict
   ```
3. Cron Jobs → add one line (every minute):
   `* * * * * cd ~/footballpredict/api && php artisan schedule:run >> /dev/null 2>&1`
4. Check: `https://api.footballpredict.com/api/v1/home` returns JSON.
5. Convert Code page: booking codes are converted by convertbetcodes.com's API, which needs a paid API key from them (`CONVERT_API_KEY`). Until it is set the page says converting is not switched on yet. Bookmaker keys (e.g. `sportybet:ng`, `bet9ja`) are in `config/footballpredict.php` → `convert.bookies`; check them once against their `GET /supported_bookies`.

**2b. Admin at `admin.footballpredict.com`.** Same Laravel app, its own subdomain.
1. Create the subdomain `admin` with its document root also at `footballpredict/api/public`.
2. In `api/.env`: `ADMIN_DOMAIN=admin.footballpredict.com`, `SESSION_SECURE_COOKIE=true` (already in `.env.example`), then `php artisan config:cache && php artisan route:cache`.
3. Create the first super admin (prints a one-time password):
   `php artisan fp:admin you@footballpredict.com "Your Name"`
4. Sign in at `https://admin.footballpredict.com` with that email and password, then set your own password under **My Profile**. Add the rest of the team from **Admin Management** (work emails only; each gets a temporary password shown once).
5. Optional: Settings → Admin sign-in security → IP allowlist. Add your own IP first; the page shows it.

**3. Site at `footballpredict.com`.** (cPanel with CloudLinux: Node comes from Setup Node.js App, which keeps `node_modules` in its own virtual environment.)
1. cPanel → Domains: `footballpredict.com` must exist as a domain (its own document root, e.g. `footballpredict.com`).
2. cPanel → Setup Node.js App → Create Application:
   Node.js 24 · Production · application root `footballpredict/web` · URL `footballpredict.com` · startup file `app.js`.
   Environment variables: `API_URL=https://api.footballpredict.com/api/v1`, `NEXT_PUBLIC_SITE_URL=https://footballpredict.com`, `REVALIDATE_SECRET=` (same as the API's `WEB_REVALIDATE_SECRET`), optional `GA_ID` (Google Analytics 4 measurement ID, `G-…`) and `GOOGLE_SITE_VERIFICATION` (the content of Search Console's HTML tag). Both are read when pages are served, so changing them needs only a restart.
   Also `API_IP=` the account's IP (cPanel → Server Information, "Shared IP Address"; 92.205.8.150 today). The server's own DNS can still give the API's name the domain's old address, which fails with "tlsv1 unrecognized name"; with `API_IP` the site connects straight to this server.
3. Copy the `source /home/…/nodevenv/…/activate && cd …` command shown at the top of the app page, run it in the Terminal, then:
   ```bash
   npm install --include=dev
   NODE_OPTIONS=--max-old-space-size=2048 npm run build
   ```
   Use `npm install`, not `npm ci` (that would delete cPanel's `node_modules` link). The build uses webpack because the server's system libraries are too old for Turbopack's native build tools.
4. Restart the app on the Setup Node.js App page.
5. After a code update: `git pull`, enter the environment again, `npm install --include=dev && npm run build`, restart.

**4. Launch checks** (from the build spec): SSL on; `http` redirects to `https` (cPanel/Cloudflare) and `www` to `https://footballpredict.com` (the site does this itself); `robots.txt` and `https://footballpredict.com/sitemap.xml` load; submit the sitemap in Search Console; GA4 on (`GA_ID`).

## Day-to-day work

Everything below is done in the admin now:

| Task | Where in admin.footballpredict.com |
|---|---|
| Choose the day's Top Match (with expert analysis), Best Bets and Top Predictions | Homepage → Save & Publish (anything left empty falls back to the engine's top 1X2 picks) |
| See every fixture's tips, prices and who set them | Predictions (Prediction Control Centre) |
| Set a tip by hand, add an analyst note | Predictions → open a match → Edit (locks the tip, keeps the edit history, shows "Checked by" on the match page) |
| Tip game weeks 1–2 | Game 1–2 Manual → choose tip and rating → Publish |
| Find strong odds favourites and their past-year win rate | Tips Dashboard |
| Add SportyBet, Bet9ja and 1xBet codes to today's slips | Slips & Codes → Manage → Save codes (a bookmaker without a code is hidden on the site) |
| Rebuild a slip from the latest tips (before its first kick-off) | Slips & Codes → Manage → Rebuild |
| Decide a result when FootyStats and API-Football disagree, or a match is postponed | Grading → Needs a decision |
| Search title, description, heading and intro of a page | SEO → Edit |
| WhatsApp and Telegram buttons in the footer | Contact links |
| Turn leagues on or off, homepage and auto previews, FootyStats season IDs | Leagues |
| Lock time, refresh interval, homepage odds range, rated level, data feeds, IP allowlist | Settings |
| Add staff, change access levels, reset passwords, sign people out | Admin Management |
| Who did what, and when | Audit Logs |

The artisan commands still work as a back-up from the cPanel Terminal:

| Task | Command |
|---|---|
| Add a booking code | `php artisan fp:code odds2 sportybet ABC123XY` (types: odds2, odds4, odds5, odds10, odds20, odds50, acca_safe, acca_medium, acca_bold, banker) |
| Set a tip by hand (game weeks 1–2, corrections) | `php artisan fp:edit {fixture id} MAIN 1 --score=2-0 --by="Name"` — locks it and keeps the edit history |
| Rebuild today's slips before their first kick-off | `php artisan fp:build-slips --rebuild` |
| Change a page or slip rule | `php artisan fp:setting home_odds_max 1.6` · `php artisan fp:setting rated_min 3` |
| Run the 2-hourly cycle now | `php artisan fp:cycle` |

## Open items

* Inspection bundle from BetGenuine (`inspect_betgenuine.sh`): confirm the in-play interval, grading rules and the double-chance rating (the written rules don't give one; this build rates it by the gap bands, "12" always Low).
* FootyStats league names for NPFL, Kenya, Uganda, Ghana and Saudi Arabia: `fp:sync-leagues` reports any it can't find.
* Correct-score odds: the list endpoint has no correct-score prices, so correct-score picks show "–" for odds until a source is added.
* Which leagues to feature on the homepage (now: Premier League, Champions League, La Liga, Serie A, Bundesliga, Ligue 1, NPFL, Kenya, Ghana) — `api/config/footballpredict.php`.
* Who adds booking codes each day; VIP plans; ARGN helpline hours before the responsible gambling page goes live.
