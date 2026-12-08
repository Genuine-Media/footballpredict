// Page copy, from the "Wave 1" and "Wave 2 & 3" page copy docs.
// Links are written [text](/path). Placeholders are filled by each page.

export interface Faq { q: string; a: string }
export interface PageCopy {
  path: string
  title: string // the layout adds " | FootballPredict" (not on Home)
  description: string
  h1: string
  intro: string
  bodyTitle?: string
  body: string[]
  faq: Faq[]
  /** "sure" and odds pages show the honesty line and hit-rate badge */
  sure?: boolean
}

export const HONESTY = 'These are our strongest picks, not guarantees. No football tip is 100% sure.'
export const RELATED = '[Sure Wins Today](/sure-win-predictions-today) · [Six Straight Win](/sure-six-straight-win-today) · [Sure 2 Odds](/sure-2-odds) · [5 Sure Odds](/5-sure-odds) · [Correct Score](/correct-score-predictions) · [Results](/results)'

export const COPY: Record<string, PageCopy> = {
  home: {
    path: '/',
    title: 'FootballPredict.com - Football Predictions & Free Tips Today',
    description: 'Free football predictions for every match today, {date}: tips, odds, predicted scores, and Over 2.5 and GG picks.',
    h1: 'Football Predictions Today',
    intro: 'Free predictions for all matches today, with our tip and its odds, a predicted score, and Over 2.5 and GG picks.',
    bodyTitle: "How to read today's predictions",
    body: [
      'Every match shows our tip, its odds, the chance those odds imply and a predicted score. The Over 2.5 and GG columns show our goals picks the same way. The chance is the bookmaker\'s view: 100 ÷ the odds.',
      "A higher chance means bookmakers think the pick is more likely, but no prediction is certain. Even strong favourites lose sometimes. That's why we publish every result on our [results page](/results), wins and losses, so you can see how each type of pick has done.",
      "Want a shortlist? [Sure Win Predictions](/sure-win-predictions-today) keeps only today's strongest picks. [Sure Six Straight Win](/sure-six-straight-win-today) lists the six strongest home and away wins. Our odds pages build ready-made [2-odds](/sure-2-odds) and [5-odds](/5-sure-odds) slips. For tomorrow's games, see [Tomorrow Predictions](/tomorrow-predictions).",
    ],
    faq: [
      { q: 'Are these football predictions free?', a: 'Yes. Every prediction on this page is free, for every league we cover.' },
      { q: 'How accurate are your predictions?', a: 'It depends on the market and the odds. Our [results page](/results) shows the real win rate of each page over the last 7, 30 and 90 days.' },
      { q: "When are today's predictions published?", a: 'Predictions go up to three days ahead and are refreshed every two hours until kick-off.' },
    ],
  },
  today: {
    path: '/today-predictions',
    title: 'Today Match Predictions – {short_date}',
    description: 'Predictions for every match today, {date}: our tip and its odds, the chance those odds imply, a predicted score, and Over 2.5 and GG picks.',
    h1: 'Today Match Predictions',
    intro: 'Every match today, {date_nameless}, with our tip and its odds, the chance those odds imply, a predicted score, and Over 2.5 and GG picks.',
    bodyTitle: "About today's match predictions",
    body: [
      "Our engine reads each team's last six league games and turns the gap in form into a tip. Every tip locks one hour before kick-off.",
      "The 1, X and 2 chances are the bookmaker's view, worked out as 100 ÷ the odds. A high chance is not a guarantee: strong favourites still lose. We grade every tip after full time and keep it on our [results page](/results).",
      "Want fewer picks? See [Sure Win Predictions](/sure-win-predictions-today), [Sure 2 Odds](/sure-2-odds) or [5 Sure Odds](/5-sure-odds). For tomorrow's games, see [Tomorrow Predictions](/tomorrow-predictions).",
    ],
    faq: [
      { q: "Are today's match predictions free?", a: 'Yes. Every tip on this page is free, for every league we cover.' },
      { q: "When do today's predictions change?", a: 'Tips are refreshed every two hours and lock one hour before each kick-off. Live scores update during the match.' },
      { q: 'Which leagues are on this page?', a: 'Every league in our data with a match today, from the Premier League to the NPFL, the Ghana Premier League and the Kenya Premier League.' },
    ],
  },
  tomorrow: {
    path: '/tomorrow-predictions',
    title: 'Tomorrow Predictions & Sure Wins for Tomorrow',
    description: 'Football predictions for tomorrow, {tomorrow_date}: tips, odds and predicted scores for every match, plus our top sure wins for tomorrow.',
    h1: 'Tomorrow Match Predictions',
    intro: 'Every match tomorrow, {date_nameless}, with our tip and its odds, the chance those odds imply, a predicted score, and Over 2.5 and GG picks.',
    bodyTitle: "Planning tomorrow's bets",
    body: [
      "Tomorrow's predictions use each team's last six results in the same competition. They are refreshed every two hours until kick-off, so check back on the day.",
      'The "Sure wins for tomorrow" list keeps the ten strongest picks across all markets. For today\'s games, see [Football Predictions Today](/today-predictions). For Saturday and Sunday, see [Weekend Predictions](/weekend-predictions).',
    ],
    faq: [
      { q: "When are tomorrow's predictions posted?", a: 'Up to three days before each match, and refreshed every two hours until kick-off.' },
      { q: "Can tomorrow's predictions change?", a: 'Yes. Picks are refreshed every two hours until kick-off, and bookmaker odds move through the day.' },
      { q: 'Where are the sure wins for tomorrow?', a: 'In the list at the top of this page: the ten strongest picks.' },
    ],
  },
  weekend: {
    path: '/weekend-predictions',
    title: 'Weekend Football Predictions – Saturday & Sunday',
    description: 'Football predictions for this weekend, {weekend_dates}: tips, odds and predicted scores for every Saturday and Sunday match, plus our top 10.',
    h1: 'Weekend Match Predictions',
    intro: 'Every match this weekend, {weekend_long}, with our tip and its odds, the chance those odds imply, a predicted score, and Over 2.5 and GG picks.',
    bodyTitle: 'Planning your weekend bets',
    body: [
      "The weekend brings the biggest football card of the week, so it's where most of our strongest picks come from. The Top 10 list keeps the strongest tips from both days.",
      "Weekend predictions go up from Thursday and are refreshed every two hours until each kick-off, as midweek results change each team's last six matches. Check back on the day before you bet.",
    ],
    faq: [
      { q: 'When are weekend predictions posted?', a: 'From Thursday, up to three days ahead of each match.' },
      { q: 'Do weekend picks change?', a: "Yes. Midweek results update each team's form, and odds move through the week." },
      { q: 'Where are Friday and Monday games?', a: 'On [Football Predictions Today](/today-predictions) and [Tomorrow Predictions](/tomorrow-predictions).' },
    ],
  },
  date: {
    path: '/predictions',
    title: 'Football Predictions for {date}',
    description: 'Our tips for every match on {date}, with the 1X2 chances, a predicted score and the odds.',
    h1: 'Football Predictions for {date_nameless}',
    intro: 'Our tips for every match on {date_nameless}, with the 1X2 chances, a predicted score and the odds. Pick another date to see that day.',
    bodyTitle: 'Predictions by date',
    body: [
      'Pick any date to see our tips for that day. Future dates fill in as fixtures and odds arrive, and tips can change until they lock one hour before kick-off.',
      'Past dates show every tip with its result, won or lost, so you can check our record day by day.',
    ],
    faq: [],
  },
  live: {
    path: '/live-predictions',
    title: 'Live Football Predictions',
    description: 'Matches being played right now, with the live score, our pre-match tip and the 1X2 chances.',
    h1: 'Live Football Predictions',
    intro: 'Matches being played right now, with the live score, our pre-match tip and the 1X2 chances. Scores update during the match.',
    bodyTitle: 'About live predictions',
    body: [
      'The tips on this page were set before kick-off and locked one hour before each match. We do not change them during play.',
      'Live scores come from our match feed and update during the game. After full time every tip is graded won or lost and kept on our [results page](/results).',
    ],
    faq: [],
  },
  'two-sure-correct-score': {
    path: '/two-sure-correct-score',
    title: 'Two Sure Correct Score Today – Daily Correct Score Double',
    description: 'Two sure correct score picks for {date}: our predicted scores for the two matches with the biggest form gap today, with the odds for each.',
    h1: 'Two Sure Correct Score Today',
    intro: "Today's two correct-score picks are our predicted scores for the two matches with the biggest form gap today. Together they make a correct-score double.",
    sure: true,
    bodyTitle: 'Why a correct-score double is a long shot',
    body: [
      "Correct score is the hardest market in football. Even the single most likely scoreline in a match rarely has more than a 20% chance, so two correct scores landing together is a long shot. That's why the odds are big.",
      'We take the two matches with the biggest form gap between the teams today, and use our predicted score for each. Each pick shows its bookmaker odds, so you can see exactly how long a shot the double is.',
      'Want better chances? Single correct scores for every match are on [Correct Score Predictions](/correct-score-predictions). Straight results are on [Sure Six Straight Win](/sure-six-straight-win-today).',
      'We never sell or promote "fixed matches". Anyone selling a guaranteed correct score is selling something they don\'t have.',
    ],
    faq: [
      { q: 'What is two sure correct score?', a: 'A double of two correct-score picks: you need both exact final scores to be right.' },
      { q: 'How often do two correct scores both win?', a: "Rarely. The double's odds, shown under the picks, tell you how long a shot it is." },
      { q: 'Are fixed correct scores real?', a: 'People selling "fixed" correct scores are almost always running a scam. We only publish our engine\'s predictions, free.' },
    ],
  },
  'sure-six-straight-win': {
    path: '/sure-six-straight-win-today',
    title: 'Sure Six Straight Win for Today – Top 6 Win Picks',
    description: 'Sure six straight win for today, {date}: the six home and away wins with the biggest form edge, each with its odds and our record.',
    h1: 'Sure Six Straight Win for Today',
    intro: "Today's six straight-win picks: the six teams with the biggest form edge over their opponents, one pick per match. Use the Tomorrow tab for tomorrow's six.",
    sure: true,
    bodyTitle: 'How we choose the six straight wins',
    body: [
      'A straight win is a bet on one team to win in 90 minutes, with no draw cover. Each day we rank every Win tip by the form gap between the teams, and keep the six with the clearest edge. On quiet days you may see fewer than six.',
      'Six straight wins in one slip is a big ask. Even if every pick is 70%, all six win together only about one time in eight or nine. Many bettors play them as singles or small doubles instead.',
      'Must-win teams and direct wins are the same idea: teams strongly fancied to win today. You\'ll find them all here, and the full record of past six straight win picks on our [results page](/results).',
    ],
    faq: [
      { q: 'What is a sure six straight win?', a: 'Six teams to win their matches outright, chosen because each has a big form edge over its opponent. No pick is certain.' },
      { q: 'Can I play all six in one slip?', a: 'You can, but the chance of all six winning is much lower than any single pick. We show the total odds and the bookmaker\'s chance under the list.' },
      { q: "Where are tomorrow's straight wins?", a: 'Use the Tomorrow tab at the top of the list.' },
    ],
  },
  'sure-win-predictions': {
    path: '/sure-win-predictions-today',
    title: 'Sure Win Predictions Today: Highest-Chance Football Tips',
    description: 'Sure win predictions for today, {date}: one straight result per match with at least a 65% chance, odds 1.10 to 1.55, highest chance first.',
    h1: 'Sure Win Predictions Today',
    intro: "Today's sure win predictions: every pick with a clear form edge, in any market, strongest first.",
    sure: true,
    bodyTitle: 'Sure wins only: how this list works',
    body: [
      'Most prediction sites call everything "sure". We set a bar instead: a tip only makes this list when the form gap between the teams is big enough, whether it\'s a win, Over 2.5 goals or GG. Its odds and the chance they imply sit beside every pick, so you decide how much risk to take.',
      'Strong picks usually come with low odds, so many bettors combine two or three into one slip. Each pick you add lowers the chance of the whole slip winning. Our [Sure 2 Odds](/sure-2-odds) and [5 Sure Odds](/5-sure-odds) pages build those slips for you and show the total odds.',
      "Want to check us? Our [results page](/results) lists every sure win pick we've posted, won or lost, with the win rate for the last 7, 30 and 90 days.",
    ],
    faq: [
      { q: 'Are sure wins 100% guaranteed?', a: 'No. No football prediction is 100% sure. These are our strongest picks, and our record shows how often they win.' },
      { q: 'Why are the odds so low?', a: 'Bookmakers price likely results low. A pick that wins often pays little, which is why bettors combine them.' },
      { q: 'How many sure wins are there each day?', a: 'It depends on the fixtures. Busy weekends have more; some midweek days have only a few.' },
    ],
  },
  'correct-score': {
    path: '/correct-score-predictions',
    title: 'Correct Score Predictions Today – Most Likely Scores',
    description: 'Correct score predictions for every match today, {date}: our predicted score and the odds for that score.',
    h1: 'Correct Score Predictions Today',
    intro: "Our predicted final score for every match today, with the bookmaker odds for that score where we have them. Use the Tomorrow tab for tomorrow's games.",
    sure: true,
    bodyTitle: 'How our correct score predictions work',
    body: [
      "Our predicted score comes from each team's points per game over its last six matches: the better a team's recent form, the more goals we expect from it. When the two teams are level on form, we lean the score towards a draw.",
      "Correct score pays well because it's hard to hit. Even the top scoreline rarely has more than a 20% chance. Some bettors cover two or three likely scores in the same match to raise their chances.",
      'Want just two picks for a double? See [Two Sure Correct Score](/two-sure-correct-score). Want something with better chances? Try [Sure Win Predictions](/sure-win-predictions-today).',
    ],
    faq: [
      { q: 'What is the most common correct score?', a: 'In most leagues, low scores such as 1-0, 1-1 and 2-1 come up most often.' },
      { q: 'Is there a 100 sure correct score?', a: "No. Nobody can guarantee an exact score. We show the bookmaker odds so you can see how long a shot it is." },
      { q: 'Can I see correct scores for tomorrow?', a: 'Yes. Use the Tomorrow tab above the list.' },
    ],
  },
  '100-sure-predictions': {
    path: '/100-sure-predictions',
    title: "100 Sure Football Predictions? Today's Most Confident Picks",
    description: "Looking for 100 sure football predictions? Here are today's most confident picks in each market, {date}, with odds and our record.",
    h1: '100 Sure Football Predictions Today? Our Most Confident Picks',
    intro: 'No prediction is 100% sure, but these are the closest we have: the single most confident pick in each main market today.',
    sure: true,
    bodyTitle: 'Why nobody can give 100% sure predictions',
    body: [
      'Football is low-scoring, so one deflection, red card or penalty can change any result. Even a favourite priced at 1.20 loses roughly one game in five or six. Sites that promise 100% sure wins are selling a feeling, not a fact.',
      'What we can do is be clear about the chances. Each pick here shows its odds, the chance they imply and how picks like it have done over the last 30 days. For more picks at a similar level, see [Sure Win Predictions](/sure-win-predictions-today). To have them combined into a slip, see [Sure 2 Odds Today](/sure-2-odds).',
      'Treat every pick as a risk, stake only what you can afford to lose, and keep a record of your own bets.',
    ],
    faq: [
      { q: 'Are there any 100 sure football predictions?', a: 'No. Every match can go either way. Our picks are the most likely outcomes, with their odds and chances shown.' },
      { q: "What's the safest market?", a: 'Double chance usually wins most often, and pays the lowest odds.' },
      { q: 'How do I check your record?', a: 'Every pick on this page is listed on our [results page](/results), won or lost.' },
    ],
  },
  'draw-predictions': {
    path: '/draw-predictions',
    title: 'Draw Predictions Today & Tomorrow',
    description: 'Draw predictions for today, {date}: the matches where the two teams are closest on form, so our engine tips a draw, with the draw odds.',
    h1: 'Draw Predictions Today',
    intro: "Today's draw tips: the matches where the two teams are closest on recent form, so our engine tips a draw. Use the Tomorrow tab for tomorrow's games.",
    sure: true,
    bodyTitle: 'How we find draw tips',
    body: [
      "Our engine compares each team's points per game over its last six matches. When the two numbers are almost level, the tip is a draw. We list the ten matches where the gap is smallest, closest first.",
      "Draws are the hardest result to call. Even between evenly matched teams, one goal settles the match, so draws lose more often than they win. That's why they pay around 3.00 or more.",
    ],
    faq: [
      { q: 'Why do draws pay so much?', a: 'Draws are the hardest result to call, even when the teams are level on form, so bookmakers price them at around 3.00 or more.' },
      { q: 'How many draw tips are there each day?', a: 'Up to ten, depending on how many evenly matched games are on.' },
      { q: "Can I see tomorrow's draw predictions?", a: 'Yes. Use the Tomorrow tab above the list.' },
    ],
  },
  'home-win-predictions': {
    path: '/home-win-predictions',
    title: 'Home Win Predictions Today – Sure Home Wins',
    description: 'Home win predictions for today, {date}: home teams with a clear form edge, with odds and our record.',
    h1: 'Home Win Predictions Today',
    intro: "Today's home-win tips: every match where the home side has a big form edge, strongest first.",
    sure: true,
    bodyTitle: 'How we pick home wins',
    body: [
      "Our engine compares both teams' points per game over their last six matches, home and away together. When the home side is well ahead, the tip is a home win. This page lists only home wins with a big form gap, strongest first.",
      "Playing at home helps, but the engine doesn't add anything for it. A home win here means the home team is in clearly better recent form. For wins by either side, see [Sure Six Straight Win](/sure-six-straight-win-today).",
    ],
    faq: [
      { q: 'Are these sure home wins?', a: 'No. They are our strongest home wins, and our record shows how often they land.' },
      { q: "Why don't you count home advantage?", a: "The engine judges recent form across all six matches. We'd rather show one clear number than guess how much home support is worth." },
      { q: 'How many home wins are there each day?', a: 'It depends on the fixtures. Some days have several, some have none.' },
    ],
  },
  'over-2-5-predictions': {
    path: '/over-2-5-predictions',
    title: 'Over 2.5 Goals Predictions Today',
    description: "Over 2.5 goals predictions for today, {date}: matches where both teams' form points to three or more goals, with odds.",
    h1: 'Over 2.5 Goals Predictions Today',
    intro: "Today's Over 2.5 picks: the matches where both teams' form points most strongly to three or more goals, strongest first.",
    sure: true,
    bodyTitle: 'How we pick Over 2.5',
    body: [
      'Over 2.5 wins when the match has three or more goals in normal time. We pick it when both teams are in strong form, measured by points per game over their last six matches: the stronger both sides are, the higher the match sits on this list.',
      'One late goal can decide this market either way, so even our strongest picks lose sometimes. Each pick shows its odds and the chance they imply, and our [results page](/results) shows how the page has done.',
    ],
    faq: [
      { q: 'What does Over 2.5 mean?', a: 'Three or more goals in the match, counting both teams. Two goals or fewer loses.' },
      { q: 'Are there 100% over 2.5 predictions?', a: 'No. These are our strongest Over 2.5 picks, not guarantees.' },
      { q: 'Do extra time goals count?', a: 'No. Only normal time, including stoppage time.' },
    ],
  },
  'both-teams-to-score-predictions': {
    path: '/both-teams-to-score-predictions',
    title: 'GG Predictions Today – BTTS & GG + Over 2.5',
    description: "GG predictions for today, {date}: matches where both teams' form points to both scoring, plus GG and Over 2.5 picks.",
    h1: 'GG Predictions Today',
    intro: "Today's GG picks (both teams to score, also called BTTS): the matches where both teams' form points most strongly to GG, strongest first.",
    sure: true,
    bodyTitle: 'How we pick GG',
    body: [
      'GG wins when both teams score at least once. We pick it when both sides are in good form over their last six matches, measured by points per game: a team that keeps picking up points is usually finding the net.',
      'The GG & Over 2.5 list is stricter: the same match has to make both lists. It pays more because both have to land.',
    ],
    faq: [
      { q: 'What does GG mean in betting?', a: 'Both teams score, also called BTTS. NG (no goal) means at least one team fails to score.' },
      { q: 'What is GG and Over 2.5?', a: 'Both teams score and the match has three or more goals. It needs both to happen.' },
      { q: 'Do own goals count for GG?', a: "Yes. An own goal counts for the team it's credited to." },
    ],
  },
  'sure-2-odds': {
    path: '/sure-2-odds',
    title: 'Sure 2 Odds Today: Bet Slips and Booking Codes',
    description: 'Sure 2 odds for today, {date}: a 2–3 pick slip totalling about 2.00 odds, plus a single-match 2 odds pick, each with its odds and chance.',
    h1: 'Sure 2 Odds Today',
    intro: "Today's 2-odds slip: two or three of our strongest picks combined to about 2.00 odds, plus a single match at around 2 odds for those who prefer one game.",
    sure: true,
    bodyTitle: 'How the 2-odds slip works',
    body: [
      'A 2-odds slip aims to double your stake with as few picks as possible. At bookmaker prices it wins about half the time, and less once their margin is counted. We use only our strongest legs, and the [results page](/results) shows how often the slip lands.',
      "The single-match 2 odds pick is one game priced around 2.00, often a home win or Over 2.5 goals. It carries more risk per game, but there's no chain of picks to go wrong.",
      'Some bettors call the strongest single pick of the day a "banker". Ours is on [Banker of the Day](/banker-of-the-day).',
    ],
    faq: [
      { q: 'What is sure 2 odds?', a: 'A slip of two or three strong picks whose odds multiply to about 2.00, so a winning slip doubles your stake.' },
      { q: 'Is a 2 odds banker safe?', a: 'No bet is safe. Strong picks still lose, so stake only what you can afford to lose.' },
      { q: 'What happens if one pick loses?', a: "The whole slip loses. That's why we keep 2-odds slips to two or three picks." },
    ],
  },
  '4-sure-odds': {
    path: '/4-sure-odds',
    title: '4 Sure Odds Today – Daily 4-Odds Slip',
    description: '4 sure odds today, {date}: a ready-made slip of our strongest picks totalling about 4.00 odds, with its booking code.',
    h1: '4 Sure Odds Today',
    intro: "Today's 4-odds slip: our strongest picks combined until the total odds reach about 4.00 (between 3.80 and 4.50).",
    sure: true,
    bodyTitle: 'A step up from 2 odds',
    body: [
      'The 4-odds slip sits between our [Sure 2 Odds](/sure-2-odds) and [5 Sure Odds](/5-sure-odds) slips. It usually holds three to five of our strongest picks, so it pays four times your stake when every pick lands.',
      'At bookmaker prices, a 4-odds slip wins about one time in four, and less once their margin is counted. The bookmaker\'s chance is shown under the slip, and the [results page](/results) shows how often ours actually lands.',
    ],
    faq: [
      { q: 'What is odd 4 sure wins?', a: 'A slip of strong picks whose odds multiply to about 4.00.' },
      { q: 'How is it different from 5 sure odds?', a: 'It has fewer or safer picks, so it pays a little less and loses a little less often.' },
      { q: 'Is there a booking code?', a: 'When one has been added, it shows under the slip and on [Booking Codes Today](/booking-codes-today).' },
    ],
  },
  '5-sure-odds': {
    path: '/5-sure-odds',
    title: '5 Sure Odds Today – Daily 5-Odds Accumulator',
    description: '5 sure odds today, {date}: a ready-made slip of our strongest picks totalling about 5.00 odds.',
    h1: '5 Sure Odds Today',
    intro: "Today's 5-odds slip: our strongest picks combined until the total odds reach about 5.00 (between 4.50 and 5.50).",
    sure: true,
    bodyTitle: 'How we build the 5-odds slip',
    body: [
      "We start with today's strongest picks and add them one at a time, choosing the strongest mix that reaches 5 odds. That usually means four to six low-odds picks.",
      "Every pick you add lowers the chance of the slip winning, which is why we show the bookmaker's chance of the whole slip at the bottom. At bookmaker prices, a 5-odds slip wins about one time in five, and less once their margin is counted. Ours aims to beat that, and the [results page](/results) shows whether it does.",
      'Want lower risk? See [Sure 2 Odds Today](/sure-2-odds). Want it ready to load? See [Booking Codes Today](/booking-codes-today).',
    ],
    faq: [
      { q: 'What is 5 sure odds?', a: 'A slip of several strong picks whose odds multiply to about 5.00, so a winning slip returns about five times your stake.' },
      { q: 'How many games are in the slip?', a: 'Usually four to six.' },
      { q: 'Can I see past 5-odds slips?', a: 'Yes. Every slip, won or lost, is on our [results page](/results).' },
    ],
  },
  '10-sure-odds': {
    path: '/10-sure-odds',
    title: '10 Sure Odds Today – Free Daily 10-Odds Slip',
    description: 'Free 10 sure odds for today, {date}: a daily slip of our strongest picks totalling about 10.00 odds, with its booking code.',
    h1: '10 Sure Odds Today',
    intro: "Today's free 10-odds slip: our strongest picks combined until the total odds reach about 10.00 (between 9 and 11).",
    sure: true,
    bodyTitle: 'What to expect from a 10-odds slip',
    body: [
      'Reaching 10 odds takes more picks, usually six to eight, and every extra pick is another way for the slip to lose. At bookmaker prices a 10-odds slip wins about one time in ten, and less once their margin is counted.',
      'We build it from the strongest tips of the day, but treat it as a long shot: a small stake, never money you need. For a slip that lands more often, see [Sure 2 Odds Today](/sure-2-odds) or [5 Sure Odds Today](/5-sure-odds).',
    ],
    faq: [
      { q: 'Is the 10 odds slip free?', a: 'Yes, every day.' },
      { q: 'How many games are in it?', a: 'Usually six to eight.' },
      { q: 'What if one game is postponed?', a: "Most bookmakers settle that leg at odds of 1.00 and pay the rest of the slip. Check your bookmaker's rules." },
    ],
  },
  'big-odds': {
    path: '/big-odds',
    title: 'Big Odds Predictions – 20 & 50 Odds Slips Today',
    description: 'Big odds predictions for today, {date}: a 20-odds and a 50-odds slip from our strongest picks, with the real long-shot chance shown.',
    h1: 'Big Odds Predictions',
    intro: "Today's two big-odds slips: one around 20 odds and one around 50, built from our strongest picks. These are long shots, and we show you exactly how long.",
    sure: true,
    bodyTitle: 'Play big odds with small stakes',
    body: [
      'A 20-odds slip wins about one time in 20 at bookmaker prices, and a 50-odds slip about one time in 50, and less once their margin is counted. Even with strong picks in every leg, most big-odds slips lose.',
      "If you play them, use a stake you would be happy to lose, and don't chase a big win by raising your stake after a loss. The [results page](/results) shows how often our big-odds slips have landed.",
    ],
    faq: [
      { q: 'What are 5 big odds?', a: 'People use it for a slip of about five picks with high total odds. Our 20-odds slip usually covers that.' },
      { q: 'Do you have sure 50 odds daily?', a: "We post a 50-odds slip on days our strongest picks can make one, but nothing about it is sure: it's a long shot." },
      { q: 'Where can I find 20 odds sure tips?', a: 'Here. The 20-odds slip is at the top of this page.' },
    ],
  },
  'accumulator-tips': {
    path: '/accumulator-tips',
    title: 'Accumulator Tips Today – Daily Acca Predictions',
    description: 'Accumulator tips for today, {date}: three ready-made accas (safe, medium and bold) from our strongest picks, with total odds.',
    h1: 'Accumulator Tips Today',
    intro: 'Three accumulators for today, built from our strongest picks: a safe acca, a medium one and a bold one. Pick the one that fits your risk.',
    sure: true,
    bodyTitle: 'How accumulators work',
    body: [
      'An accumulator (acca) joins several picks into one bet. The odds multiply, so the payout grows fast, but every pick has to win. One loss and the whole acca loses.',
      "That's why we build three. The safe acca lands most often, the bold one pays most. Each shows its total odds and the bookmaker's chance, and every acca, won or lost, goes on our [results page](/results).",
    ],
    faq: [
      { q: 'How many games should an acca have?', a: 'Fewer picks win more often. Two to four strong picks is a common middle ground.' },
      { q: 'What happens if a game in my acca is postponed?', a: "Most bookmakers settle that leg at odds of 1.00 and pay the rest. Check your bookmaker's rules." },
      { q: 'Can I get these accas as booking codes?', a: 'When codes have been added, they show under each acca.' },
    ],
  },
  'banker-of-the-day': {
    path: '/banker-of-the-day',
    title: "Banker of the Day – Today's Single Best Pick",
    description: "Banker of the day for today, {date}: our single strongest pick, with its odds and the banker's running record.",
    h1: 'Banker of the Day',
    intro: "Today's banker: our strongest pick, from the match with the biggest form gap, at odds of 1.20 or more.",
    sure: true,
    bodyTitle: 'What makes a banker',
    body: [
      "A banker is the pick you'd build a slip around. Ours is the tip with the biggest gap in points per game between the two teams over their last six matches: our strongest pick of the day. We skip picks priced below 1.20, because they add almost nothing to a slip.",
      "A banker can still lose, and when it does, every slip built on it loses too. That's why we show the banker's record right under the pick.",
    ],
    faq: [
      { q: 'What is a banker in betting?', a: 'The single pick you trust most, often used as the base of an accumulator.' },
      { q: 'Is the banker of the day sure?', a: "No. It's our strongest pick, not a guaranteed one." },
      { q: 'When is the banker posted?', a: 'By 07:00 Lagos time each day.' },
    ],
  },
  'booking-codes-today': {
    path: '/booking-codes-today',
    title: 'Booking Codes for Today – SportyBet, Bet9ja & More',
    description: 'Free booking codes for today, {date}, for SportyBet, Bet9ja and more, built from our 2, 5 and 10 odds slips. See every pick before you load it.',
    h1: 'Booking Codes for Today',
    intro: "Today's free booking codes, built from our own slips. Each code lists the picks inside it and the total odds, so you know what you're loading.",
    sure: true,
    bodyTitle: 'How to use a booking code',
    body: [
      'Copy the code for your bookmaker. On the bookmaker\'s site or app, open "Load booking code" (or "Booking number") and paste it. Check the picks and odds match the list here: odds can move after we create the code. Then choose your stake and place the bet.',
      "Every code comes from a slip on our [Sure 2 Odds](/sure-2-odds), [5 Sure Odds](/5-sure-odds) or [10 Sure Odds](/10-sure-odds) pages, so its record is on our [results page](/results). We don't sell codes, and we never ask for payment for a \"sure code\".",
    ],
    faq: [
      { q: 'Are these booking codes free?', a: 'Yes, every code on this page is free.' },
      { q: "Why don't the odds match the code exactly?", a: 'Bookmakers change odds through the day. Load the code close to kick-off and check the slip before you stake.' },
      { q: 'Which bookmakers do you post codes for?', a: 'SportyBet, Bet9ja and 1xBet.' },
    ],
  },
  results: {
    path: '/results',
    title: 'Football Prediction Results and Hit Rate',
    description: 'Every FootballPredict tip, won or lost: yesterday\'s results first, then every earlier day by date, by market and league, with our bet slips\' last seven days.',
    h1: 'Football Prediction Results',
    intro: 'Yesterday’s tips first, then every earlier day by date. Each tip is graded at full time and stays here, won or lost.',
    bodyTitle: 'How we count results',
    body: [
      "A pick counts as won if it wins in normal time, including stoppage time. Extra time and penalties don't count. Postponed or abandoned matches are removed from the record. The win rate is picks won divided by picks settled.",
      "We never delete a losing pick. If a page has a bad week, you'll see it here.",
    ],
    faq: [
      { q: 'Why do you show losing picks?', a: "Because a record with only wins isn't a record. Seeing the losses is how you judge whether a page is worth following." },
      { q: "What's a good win rate?", a: 'It depends on the odds. A 60% win rate at average odds of 2.00 makes money over time. The same rate at odds of 1.30 loses money.' },
    ],
  },
  statistics: {
    path: '/statistics',
    title: 'Football Statistics & Trends: Streaks, Goals and Form',
    description: 'Winning and losing streaks, unbeaten runs, Over 2.5, both-teams-score and clean-sheet runs for every league we cover, each with the next match, its odds and our tip.',
    h1: 'Football Statistics & Trends',
    intro: '',
    bodyTitle: 'How we count streaks',
    body: [
      'Streaks count league games only, newest first, and end the moment the run breaks: a draw ends a winning streak but not an unbeaten run. Home and Away count only games at that venue.',
      'A long run is not a promise. Our tip for each match comes from our model and an analyst check, and is the same tip you see on the match page.',
    ],
    faq: [],
  },
  trends: {
    path: '/trends',
    title: 'Football Betting Trends Today and Tomorrow',
    description: 'The stand-out trends for each match: winning and losing runs, goals, both teams scoring and clean sheets, with the pick each trend points to and our tip.',
    h1: 'Football Betting Trends',
    intro: 'The stand-out trends for each match: winning and losing runs, goals, both teams scoring and clean sheets, with the pick each trend points to and our tip.',
    bodyTitle: 'How to read these trends',
    body: [
      'Each number is how often the trend held: 8/8 means it happened in all of the last eight games. Trends use league games only and are updated after every match.',
      'The trend pick is what the trend points to. Our tip comes from our model and an analyst check, so the two can differ. A trend is not a promise.',
    ],
    faq: [],
  },
}

export const HOW_WE_PREDICT = {
  path: '/how-we-predict',
  title: 'How Our Football Predictions Work',
  description: 'How FootballPredict turns match data into predictions: the data we use, how our engine works, what the odds and chances mean, and why no tip is guaranteed.',
  h1: 'How Our Football Predictions Work',
  intro: "Every prediction on FootballPredict comes from a rules-based engine built on recent form, not a tipster's hunch. Every pick shows its odds and the chance they imply, and every result is published, so you can check us.",
  sections: [
    ['Where the data comes from', 'Fixtures, results and bookmaker odds come from a licensed football data provider. Predictions go up to three days ahead and are refreshed every two hours until kick-off.'],
    ['What the engine looks at', 'For each team, the engine takes its last six matches in the same competition and season, home and away together. It works out points per game: 3 for a win, 1 for a draw, 0 for a loss, divided by matches played. A team with fewer than two matches gets no prediction.'],
    ['From numbers to a pick', 'The gap between the two teams\' points per game decides the tip. A small gap points to a draw, a medium gap to double chance, and a big gap to a win. The bigger the gap, the stronger the pick, and the strongest picks feed our sure and odds pages. The same form numbers give our predicted score and our Over/Under 2.5 and GG picks.'],
    ['What the odds and chance mean', "Beside each pick we show the bookmaker's odds and the chance they imply (100 ÷ odds), so you can see how likely the market thinks it is. A big form gap makes a strong pick, not a sure win: strong picks still lose sometimes, occasionally several in a row."],
    ['Why we publish every result', "Our [results page](/results) lists every pick, won or lost, with the win rate of each page. If something isn't working, you'll see it as soon as we do."],
    ["What we don't do", "We don't sell fixed matches, paid \"sure\" codes or guarantees. Anyone who promises a certain win in football is not telling the truth."],
  ] as [string, string][],
}

/** Copy for pages outside COPY (their headings and intros can be changed in the admin too). */
export const BLOG_COPY = {
  path: '/blog',
  title: 'Football Betting Blog: Guides, African Football and Slips',
  description: 'Betting guides, African football, slip breakdowns and the thinking behind our tips.',
  h1: 'Blog',
  intro: 'Betting guides, African football, slip breakdowns and the thinking behind our tips.',
}

export const PREVIEWS_COPY = {
  path: '/match-previews',
  title: 'Match Previews Today: Top 10 Leagues, NPFL, Kenya, Uganda and Ghana',
  description: 'A preview for every match in 14 leagues: the top 10 plus NPFL, Kenya, Uganda and Ghana, written from our data 24 hours before kick-off and checked by an analyst.',
  h1: 'Match Previews',
  intro: 'A preview for every match in 14 leagues: the top 10 plus NPFL, Kenya, Uganda and Ghana. Each one is written from our data 24 hours before kick-off and checked by an analyst.',
}

export const CONVERT_COPY = {
  path: '/convert-booking-code',
  title: 'Convert Booking Codes: 1xBet, SportyBet, Bet9ja and More',
  description: 'Turn a booking code from one bookmaker into a code for another, for example 1xBet to SportyBet or SportyBet to Bet9ja. Free, and no account needed.',
  h1: 'Convert Booking Codes',
  intro: 'Turn a booking code from one bookmaker into a code for another, for example 1xBet to SportyBet or SportyBet to Bet9ja. Free, and no account needed.',
}

export const RESPONSIBLE_COPY = {
  path: '/responsible-gambling',
  title: 'Responsible Gambling – 18+',
  description: 'Bet safely: set limits, spot the signs of a gambling problem, and find free, confidential help in Nigeria and online.',
}

/**
 * The SEO article at the bottom of the homepage (editable in the admin's SEO page, "Page article").
 * ## starts a heading, ### a sub-heading, - a bullet; a blank line separates paragraphs; [text](/path) links.
 */
export const HOME_ARTICLE = `## Football Predictions Today: Free Tips, Odds and Statistics

FootballPredict publishes free football predictions for every match we cover today, {date}: from the Premier League, La Liga, Serie A, the Bundesliga and Ligue 1 to the Champions League, the NPFL, the Ghana Premier League and the Kenya Premier League. Every match shows our tip and its odds, the chance those odds imply, a predicted score, and our Over 2.5 and GG picks.

We cover more than 300 leagues and competitions, and every prediction is free. Picks go up to three days ahead, are refreshed every two hours, and lock one hour before kick-off, so what you see at kick-off is what we are graded on.

### How our football predictions work

Each tip comes from a rules-based engine, not a tipster's hunch. For every team it takes the last six matches in the same competition and season, works out points per game (3 for a win, 1 for a draw), and turns the gap between the two teams into a tip: a home win, an away win, a draw or a double chance. The same form gives the predicted score, Over/Under 2.5 and both teams to score. You can read the full method on [How we predict](/how-we-predict).

Beside every pick we show the bookmaker's odds and the chance they imply (100 ÷ odds), so you can judge how likely the market thinks it is.

### Today, tomorrow and weekend predictions

- [Today Match Predictions](/today-predictions): every match today, league by league, with live scores during the game.
- [Tomorrow Predictions](/tomorrow-predictions): tomorrow's tips, plus the ten strongest picks for tomorrow.
- [Weekend Predictions](/weekend-predictions): every Saturday and Sunday match in one place.
- [Live Predictions](/live-predictions): the matches being played right now, with our tip beside the score.

### Sure wins, sure odds and banker of the day

Our "sure" pages keep only the day's strongest picks. [Sure Win Predictions Today](/sure-win-predictions-today) lists the picks with the biggest form gaps, [Sure Six Straight Win](/sure-six-straight-win-today) the six strongest wins, and [Banker of the Day](/banker-of-the-day) our single strongest pick. For ready-made slips, see [Sure 2 Odds](/sure-2-odds), [5 Sure Odds](/5-sure-odds), [10 Sure Odds](/10-sure-odds) and [Accumulator Tips](/accumulator-tips). They are our strongest picks, not guarantees: no football tip is 100% sure, and each page shows its real win rate.

### Correct score, Over 2.5, GG and draw predictions

- [Correct Score Predictions](/correct-score-predictions) and [Two Sure Correct Score](/two-sure-correct-score) for the likeliest scorelines.
- [Over 2.5 Goals Predictions](/over-2-5-predictions) and [Both Teams to Score (GG) Predictions](/both-teams-to-score-predictions) for goals markets.
- [Draw Predictions](/draw-predictions), [Home Win Predictions](/home-win-predictions) and [100 Sure Predictions](/100-sure-predictions) for 1X2 bettors.

### Booking codes for SportyBet, Bet9ja and 1xBet

Our daily slips come with [booking codes](/booking-codes-today) for SportyBet, Bet9ja and 1xBet, so you can load a slip in one step. Have a code from another bookmaker? [Convert booking codes](/convert-booking-code) between 1xBet, SportyBet, Bet9ja and more, free and with no account.

### NPFL, African and European leagues

Nigerian football gets the same attention as the Premier League: see [NPFL Predictions](/npfl-predictions) for every Nigeria Premier Football League match, with the table and each team's form. Our [match previews](/match-previews) cover the top 10 leagues plus the NPFL, Kenya, Uganda and Ghana, and the [blog](/blog) has betting guides and African football.

### Statistics, trends and results

Before you bet, check the numbers. [Football Statistics](/statistics) shows winning, unbeaten and losing streaks, Over 2.5, BTTS and clean-sheet runs for every league, and [Trends](/trends) picks out the stand-out trends for each upcoming match. Every tip is graded after full time and kept on our [results page](/results), wins and losses, with each page's hit rate over the last 7, 30 and 90 days.

### Bet responsibly

FootballPredict is for adults aged 18 and over. Our predictions are information, not a promise of winnings: only stake what you can afford to lose, never chase losses, and read our [responsible gambling](/responsible-gambling) page for limits and free help.`

/** Fill {placeholders}. */
export function fill(text: string, vars: Record<string, string | number | undefined>): string {
  return text.replace(/\{(\w+)\}/g, (m, k) => (vars[k] !== undefined ? String(vars[k]) : m))
}

/** Convert Code page (design: Convert): the questions under the converter. */
export const CONVERT_FAQ: [string, string][] = [
  ['Is converting a booking code free?', 'Yes. Converting is free and you do not need an account with us. You only need an account with the bookmaker you want to bet on.'],
  ['Why are some games missing from my new code?', 'Each bookmaker offers different games and markets. If the new bookmaker does not offer a game or market from your code, we leave it out and show you which one.'],
  ['Will the odds be the same?', 'Not always. Every bookmaker sets its own odds, so the total can go up or down. We show both prices for each selection so you can compare.'],
  ['Does it work for Ghana and Kenya?', 'Yes. Pick your country before you convert, because booking codes only work in the country they were made for.'],
]
