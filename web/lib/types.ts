// Shapes returned by the Laravel API (api/app/Http/Presenters/FixturePresenter.php).

export type State = 'up' | 'live' | 'ht' | 'ft' | 'pst'
export type Market = 'MAIN' | 'DC' | 'OU25' | 'BTTS' | 'CS' | 'FAV' | 'CORNERS'
export type Result = 'won' | 'lost' | 'void' | null

export interface LeagueRef {
  code: string
  name: string
  country: string
  path: string
}

export interface League extends LeagueRef {
  long_name: string
  country_slug: string
  league_slug: string
  stats_path: string
  featured: boolean
  count?: number
  season?: string | null
}

export interface TeamRef {
  id: number
  name: string
  code: string | null
  slug: string
  image: string | null
}

export interface Tip {
  market: Market
  selection: string
  odds: number | null
  chance: number | null
  result: Result
  checked_by: string | null
  note: string | null
}

export type OddsBook = Partial<Record<'1X2' | 'DC' | 'OU25' | 'OU15' | 'BTTS' | 'CRN95', Record<string, number>>>

export interface Card {
  id: number
  path: string
  league: LeagueRef
  kickoff: string
  state: State
  minute: string | null
  score: { home: number; away: number } | null
  graded: boolean
  home: TeamRef
  away: TeamRef
  odds: OddsBook
  opening: OddsBook
  tips: Partial<Record<Market, Tip>>
  /** the model's chances in %: 1x2 [1, X, 2], dc [1X, 12, X2], ou25 [O, U], btts [GG, NG] */
  probs?: { '1x2'?: number[]; dc?: number[]; ou25?: number[]; btts?: number[] } | null
  predicted_score: string | null
  ppg: { home: number; away: number } | null
  matchday: number | null
  grading_note?: string | null
  pick?: Tip
}

export interface Pick extends Tip {
  fixture: Card
  label?: string
}

export interface Group {
  league: League
  matches: Card[]
  /** a day group on league pages: "Today, Friday 4 December" with a FRI badge */
  label?: string
  badge?: string
}

export interface HitStats {
  [window: string]: { won: number; settled: number; rate: number | null }
}

/** Expert analysis of a match, written in the admin (homepage Top Match). */
export interface Analysis {
  analyst: string | null
  headline: string | null
  summary: string | null
  body?: string | null
  key_stats?: string | null
  team_news?: string | null
  tactical?: string | null
  risk_note?: string | null
  published_at?: string | null
}

export interface Contact {
  whatsapp: string | null
  telegram: string | null
}

export interface Base {
  today: string
  timezone: string
  last_check: string | null
  live_count: number
}

export interface SlipLeg extends Tip {
  label: string
  fixture: Card
}

export interface Slip {
  type: string
  name: string
  date: string
  total_odds: number
  chance: number | null
  status: 'published' | 'won' | 'lost' | 'void'
  legs: SlipLeg[]
  codes: Record<string, string>
  page: string
}

export interface SlipRecord {
  date: string
  total_odds: number
  status: string
}

export interface Trend {
  kind: string
  stat: string
  count: number
  text: string
  category: string
  side: 'home' | 'away'
  team: TeamRef
  fixture: Card
  tip: Tip | null
}

export interface Leader {
  team: TeamRef
  league: League
  count: number
}

export interface StatLine {
  position: number
  team: TeamRef
  played: number
  won: number
  drawn: number
  lost: number
  gf: number
  ga: number
  gd: number
  points: number
  form: string | null
  ppg: number
  ppg_last6: number | null
  gf_avg: number
  ga_avg: number
  over25_pct: number
  btts_pct: number
  clean_sheet_pct: number
  failed_to_score_pct: number
  home: Split
  away: Split
  streaks: Record<string, number>
}

export interface Split {
  played: number
  won: number
  drawn: number
  lost: number
  gf: number
  ga: number
  points: number
  ppg: number
  gf_avg: number
  ga_avg: number
}

export interface LeagueStats {
  matches: number
  goals_avg: number
  over15_pct: number
  over25_pct: number
  btts_pct: number
  home_win_pct: number
  draw_pct: number
  away_win_pct: number
  corners_avg: number | null
}
