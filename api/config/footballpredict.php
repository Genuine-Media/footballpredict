<?php

/*
|--------------------------------------------------------------------------
| footballpredict.com settings
|--------------------------------------------------------------------------
|
| Leagues, data feeds and the default page and slip rules. Anything in
| "defaults" can be changed later without code through the settings table
| (php artisan fp:setting key value).
|
*/

return [

    'site_url' => env('SITE_URL', 'https://footballpredict.com'),

    // Times are stored in UTC. Site days (today, tomorrow, weekend) follow Lagos time.
    'site_timezone' => env('SITE_TIMEZONE', 'Africa/Lagos'),

    'model_version' => 'BG-PPG-SCIENTIFIC-V1',

    // admin.footballpredict.com. Leave ADMIN_DOMAIN empty locally to serve the admin at /admin instead.
    'admin_domain' => env('ADMIN_DOMAIN'),
    'admin_email_domain' => env('ADMIN_EMAIL_DOMAIN', 'footballpredict.com'),

    'footystats' => [
        'key' => env('FOOTYSTATS_KEY'),
        'base_url' => env('FOOTYSTATS_URL', 'https://api.football-data-api.com'),
        'days_ahead' => 6,
    ],

    // How often fp:live runs while matches are on: 30 (default) or 60 seconds.
    'live_seconds' => (int) env('LIVE_SECONDS', 30),

    'api_football' => [
        'key' => env('API_FOOTBALL_KEY'),
        'base_url' => env('API_FOOTBALL_URL', 'https://v3.football.api-sports.io'),
    ],

    // Next.js front end: called after jobs so pages show fresh picks at once.
    'web_revalidate_url' => env('WEB_REVALIDATE_URL'),
    'web_revalidate_secret' => env('WEB_REVALIDATE_SECRET'),

    /*
    | Leagues we cover. "footystats" lists the names FootyStats may use for the
    | league (country + league name, as in league-list), so fp:sync-leagues can
    | find its season IDs. Set an ID by hand with fp:sync-leagues --set=CODE:SEASONID.
    */
    'leagues' => [
        ['code' => 'ENG', 'name' => 'Premier League', 'country' => 'England', 'country_slug' => 'england', 'league_slug' => 'premier-league', 'footystats' => ['England Premier League'], 'featured' => true, 'previews' => true, 'color' => '#3D195B'],
        ['code' => 'UCL', 'name' => 'Champions League', 'country' => 'Europe', 'country_slug' => 'europe', 'league_slug' => 'champions-league', 'footystats' => ['Europe UEFA Champions League', 'International UEFA Champions League', 'UEFA Champions League'], 'featured' => true, 'previews' => true],
        ['code' => 'ESP', 'name' => 'La Liga', 'country' => 'Spain', 'country_slug' => 'spain', 'league_slug' => 'la-liga', 'footystats' => ['Spain La Liga'], 'featured' => true, 'previews' => true],
        ['code' => 'ITA', 'name' => 'Serie A', 'country' => 'Italy', 'country_slug' => 'italy', 'league_slug' => 'serie-a', 'footystats' => ['Italy Serie A'], 'featured' => true, 'previews' => true],
        ['code' => 'GER', 'name' => 'Bundesliga', 'country' => 'Germany', 'country_slug' => 'germany', 'league_slug' => 'bundesliga', 'footystats' => ['Germany Bundesliga'], 'featured' => true, 'previews' => true],
        ['code' => 'FRA', 'name' => 'Ligue 1', 'country' => 'France', 'country_slug' => 'france', 'league_slug' => 'ligue-1', 'footystats' => ['France Ligue 1'], 'featured' => true, 'previews' => true],
        ['code' => 'NGA', 'name' => 'NPFL', 'long_name' => 'Nigeria Premier Football League', 'country' => 'Nigeria', 'country_slug' => 'nigeria', 'league_slug' => 'npfl', 'footystats' => ['Nigeria NPFL', 'Nigeria Professional Football League', 'Nigeria Premier Football League', 'Nigeria Premier League'], 'featured' => true, 'previews' => true, 'page' => '/npfl-predictions'],
        ['code' => 'POR', 'name' => 'Primeira Liga', 'country' => 'Portugal', 'country_slug' => 'portugal', 'league_slug' => 'primeira-liga', 'footystats' => ['Portugal Liga NOS', 'Portugal Primeira Liga', 'Portugal Liga Portugal'], 'featured' => false, 'previews' => true],
        ['code' => 'NED', 'name' => 'Eredivisie', 'country' => 'Netherlands', 'country_slug' => 'netherlands', 'league_slug' => 'eredivisie', 'footystats' => ['Netherlands Eredivisie'], 'featured' => false, 'previews' => true],
        ['code' => 'TUR', 'name' => 'Süper Lig', 'country' => 'Turkey', 'country_slug' => 'turkey', 'league_slug' => 'super-lig', 'footystats' => ['Turkey Süper Lig', 'Turkey Super Lig'], 'featured' => false, 'previews' => true],
        ['code' => 'KSA', 'name' => 'Saudi Pro League', 'country' => 'Saudi Arabia', 'country_slug' => 'saudi-arabia', 'league_slug' => 'saudi-pro-league', 'footystats' => ['Saudi Arabia Professional League', 'Saudi Arabia Pro League', 'Saudi Arabia Saudi Pro League'], 'featured' => false, 'previews' => true],
        ['code' => 'BRA', 'name' => 'Brasileirão', 'country' => 'Brazil', 'country_slug' => 'brazil', 'league_slug' => 'brasileirao', 'footystats' => ['Brazil Serie A'], 'featured' => false, 'previews' => false],
        ['code' => 'USA', 'name' => 'MLS', 'country' => 'USA', 'country_slug' => 'usa', 'league_slug' => 'mls', 'footystats' => ['USA MLS'], 'featured' => false, 'previews' => false],
        ['code' => 'KEN', 'name' => 'Kenya Premier League', 'country' => 'Kenya', 'country_slug' => 'kenya', 'league_slug' => 'premier-league', 'footystats' => ['Kenya Premier League'], 'featured' => true, 'previews' => true],
        ['code' => 'UGA', 'name' => 'Uganda Premier League', 'country' => 'Uganda', 'country_slug' => 'uganda', 'league_slug' => 'premier-league', 'footystats' => ['Uganda Premier League'], 'featured' => false, 'previews' => true],
        ['code' => 'GHA', 'name' => 'Ghana Premier League', 'country' => 'Ghana', 'country_slug' => 'ghana', 'league_slug' => 'premier-league', 'footystats' => ['Ghana Premier League'], 'featured' => true, 'previews' => true],
        ['code' => 'UEL', 'name' => 'Europa League', 'country' => 'Europe', 'country_slug' => 'europe', 'league_slug' => 'europa-league', 'footystats' => ['Europe UEFA Europa League', 'International UEFA Europa League', 'UEFA Europa League'], 'featured' => false, 'previews' => false, 'active' => false],
    ],

    // Editable later through the settings table.
    'defaults' => [
        'lock_minutes' => 60,
        'refresh_hours' => 2,
        // Homepage "Football Expert Predictions": the tips at these odds with the highest chance,
        // 10 matches Monday to Thursday and 15 Friday to Sunday (staff Top Predictions first)
        'home_odds_min' => 1.15,
        'home_odds_max' => 1.65,
        'home_count_weekday' => 10,
        'home_count_weekend' => 15,
        'rated_min' => 3, // 3 = High, 4 = Very High
        'pick_min_odds' => 1.10,
        'banker_min_odds' => 1.20,
        'sure2_single_min' => 1.85,
        'sure2_single_max' => 2.20,
        'index_min_matches' => 5,
        'slips' => [
            'odds2' => ['min' => 1.90, 'max' => 2.20, 'legs' => [2, 3], 'pool' => 'rated'],
            'odds4' => ['min' => 3.80, 'max' => 4.50, 'legs' => [3, 5], 'pool' => 'rated'],
            'odds5' => ['min' => 4.50, 'max' => 5.50, 'legs' => [4, 6], 'pool' => 'rated'],
            'odds10' => ['min' => 9.00, 'max' => 11.00, 'legs' => [6, 8], 'pool' => 'rated'],
            'odds20' => ['min' => 18.00, 'max' => 25.00, 'legs' => [8, 12], 'pool' => 'rated'],
            'odds50' => ['min' => 45.00, 'max' => 60.00, 'legs' => [8, 12], 'pool' => 'rated'],
            'acca_safe' => ['min' => 1.80, 'max' => 2.40, 'legs' => [2, 3], 'pool' => 'very_high'],
            'acca_medium' => ['min' => 4.50, 'max' => 5.50, 'legs' => [4, 5], 'pool' => 'rated'],
            'acca_bold' => ['min' => 10.00, 'max' => 1000.00, 'legs' => [6, 8], 'pool' => 'rated'],
        ],
    ],

    'bookmakers' => ['sportybet' => 'SportyBet', 'bet9ja' => 'Bet9ja', '1xbet' => '1xBet'],

    // Site pages whose SEO text can be overridden in admin → SEO (league pages are added from the leagues table).
    'seo_pages' => [
        'Main pages' => [
            '/' => 'Homepage', '/today-predictions' => 'Today predictions', '/tomorrow-predictions' => 'Tomorrow predictions',
            '/weekend-predictions' => 'Weekend predictions', '/live-predictions' => 'Live predictions',
        ],
        'Tip pages' => [
            '/sure-win-predictions-today' => 'Sure win predictions', '/sure-six-straight-win-today' => 'Six straight win',
            '/100-sure-predictions' => '100 sure predictions', '/two-sure-correct-score' => 'Two sure correct score',
            '/correct-score-predictions' => 'Correct score', '/draw-predictions' => 'Draw predictions',
            '/home-win-predictions' => 'Home win predictions', '/over-2-5-predictions' => 'Over 2.5 predictions',
            '/both-teams-to-score-predictions' => 'GG predictions',
        ],
        'Slip pages' => [
            '/sure-2-odds' => 'Sure 2 odds', '/4-sure-odds' => '4 sure odds', '/5-sure-odds' => '5 sure odds', '/10-sure-odds' => '10 sure odds',
            '/big-odds' => 'Big odds', '/accumulator-tips' => 'Accumulator tips', '/banker-of-the-day' => 'Banker of the day',
            '/booking-codes-today' => 'Booking codes',
        ],
        'Info pages' => [
            '/results' => 'Results', '/statistics' => 'Statistics', '/trends' => 'Trends',
            '/match-previews' => 'Match previews', '/blog' => 'Blog', '/convert-booking-code' => 'Convert booking code',
            '/how-we-predict' => 'How we predict', '/responsible-gambling' => 'Responsible gambling',
        ],
    ],

    /*
     * Booking code converter (design: Convert). Codes are converted by
     * convertbetcodes.com's API (GET /conversion_v2), which needs an API key
     * from them. Bookmaker keys are "bookie:cc" where the bookmaker works per
     * country ({cc} is replaced by ng, gh or ke). Check them against the
     * provider's GET /supported_bookies once the key is in.
     */
    'convert' => [
        'url' => env('CONVERT_API_URL', 'https://convertbetcodes.com/api'),
        'key' => env('CONVERT_API_KEY'),
        'bookies' => [
            'sportybet' => ['SportyBet', 'sportybet:{cc}'],
            'bet9ja' => ['Bet9ja', 'bet9ja'],
            '1xbet' => ['1xBet', '1xbet:{cc}'],
            'betking' => ['BetKing', 'betking'],
            'betway' => ['Betway', 'betway:{cc}'],
            'msport' => ['MSport', 'msport:{cc}'],
            '22bet' => ['22Bet', '22bet'],
            'footballcom' => ['Football.com', 'footballcom:{cc}'],
        ],
        'countries' => ['ng', 'gh', 'ke'],
    ],

    /*
     * Member sign-up codes. Email goes through Laravel mail (MAIL_* in .env).
     * Texts go through Termii (https://termii.com): set TERMII_API_KEY, the
     * account's base URL from the Termii dashboard and an approved sender ID.
     * Without them, sign-up by phone says texts are not switched on yet.
     */
    'sms' => [
        'termii_url' => env('TERMII_BASE_URL'),
        'termii_key' => env('TERMII_API_KEY'),
        'sender' => env('TERMII_SENDER', 'FootballPrd'),
        'channel' => env('TERMII_CHANNEL', 'dnd'),
    ],
];
