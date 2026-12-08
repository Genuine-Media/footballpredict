import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { dayMonth, longDate, shortDate, weekday } from '@/lib/format'
import { breadcrumbs, JsonLd } from '@/lib/seo'
import type { Base, Group, HitStats, League, Pick } from '@/lib/types'
import { Prose, SubHead } from './Blocks'
import DatePicker from './DatePicker'
import KickTime from './KickTime'
import MatchBoard from './MatchBoard'
import { withSeo } from '@/lib/overrides'
import { SHOW_PAGE_TEXT } from '@/lib/site'

export interface Matches extends Base {
  page: string
  date: string
  dates: string[]
  days: { date: string; groups: Group[] }[]
  counts: { all: number; live: number; up: number; ft: number }
  first_kickoff: string | null
  leagues: League[]
  top?: Pick[]
  stats: HitStats
}

export type ListKind = 'today' | 'tomorrow' | 'weekend' | 'date'

export function vars(d: Pick0) {
  return {
    date: longDate(d.date),
    date_nameless: longDate(d.date, false),
    short_date: shortDate(d.date),
    tomorrow_date: longDate(d.date),
    weekend_dates: d.dates.length === 2 ? `${weekday(d.dates[0])} ${dayMonth(d.dates[0])} – ${weekday(d.dates[1])} ${dayMonth(d.dates[1])}` : '',
    weekend_long: weekendLong(d.dates),
    match_count: d.counts.all,
  }
}
type Pick0 = { date: string; dates: string[]; counts: Matches['counts'] }

/** "Saturday 5 and Sunday 6 December" (both months when they differ) */
function weekendLong(dates: string[]): string {
  if (dates.length !== 2) return dates[0] ? longDate(dates[0], false) : ''
  const [a, b] = [longDate(dates[0], false), longDate(dates[1], false)]
  const sameMonth = dates[0].slice(0, 7) === dates[1].slice(0, 7)
  return sameMonth ? `${a.split(' ').slice(0, 2).join(' ')} and ${b}` : `${a} and ${b}`
}

export default async function ListPage({ kind, date }: { kind: ListKind; date?: string }) {
  const page = kind === 'date' ? 'today' : kind
  const d = await api<Matches>('matches', { page, date })
  const c = kind === 'date' ? COPY[kind] : await withSeo(COPY[kind], COPY[kind].path)
  const v = vars(d)
  const h1 = fill(c.h1, v)
  const picker = <DatePicker value={kind === 'weekend' ? d.dates[0] : d.date} />

  const sections = d.days.map((day) => ({
    title: kind === 'weekend' ? longDate(day.date, false) : undefined,
    count: kind === 'weekend' ? `${day.groups.reduce((n, g) => n + g.matches.length, 0)} matches` : undefined,
    groups: day.groups,
    date: day.date,
  }))
  const first = d.first_kickoff

  const crumbs: [string, string][] = [['Home', '/'], [h1, kind === 'date' ? `/predictions/${d.date}` : c.path]]
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs(crumbs)} />
      <SubHead h1={h1} intro={fill(c.intro, v)} right={picker} />
      <MatchBoard
        sections={sections}
        leagues={d.leagues}
        markets
        statusTabs={kind === 'today' || kind === 'date'}
        dayTabs={kind === 'weekend'}
        tabsNote={kind === 'tomorrow' ? <>{d.counts.all} matches{first && <> · first kick-off <KickTime iso={first} /></>}</> : undefined}
        sort
        autoRefresh={kind === 'today'}
        emptyText="Pick another day or open All Competitions."
      />
      {SHOW_PAGE_TEXT && <Prose title={c.bodyTitle} body={c.body} faq={c.faq} related={kind !== 'date'} />}
    </main>
  )
}
