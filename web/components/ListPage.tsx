import Link from 'next/link'
import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { addDays, dayMonth, longDate, odds, shortDate, weekday } from '@/lib/format'
import { breadcrumbs, JsonLd } from '@/lib/seo'
import { matchName, tipLabel, tipShort } from '@/lib/tips'
import type { Base, Group, HitStats, League, Pick } from '@/lib/types'
import { HitBadge, Prose, SubHead } from './Blocks'
import DatePicker from './DatePicker'
import KickTime from './KickTime'
import MatchBoard from './MatchBoard'
import { withSeo } from '@/lib/overrides'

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
    match_count: d.counts.all,
  }
}
type Pick0 = { date: string; dates: string[]; counts: Matches['counts'] }

/** "Sure wins for tomorrow" / weekend top 10. */
function TopPicks({ title, picks, stats }: { title: string; picks: Pick[]; stats: HitStats }) {
  if (!picks.length) return null
  return (
    <section className="card picks" aria-labelledby="top-h" style={{ marginTop: 14 }}>
      <div style={{ padding: '14px 14px 4px' }}>
        <h2 id="top-h" className="list-h" style={{ margin: 0 }}>{title}</h2>
        <HitBadge stats={stats} />
      </div>
      {picks.map((p, i) => (
        <Link key={p.fixture.id + p.market} href={p.fixture.path} className="prow">
          <span className="rk">{i + 1}</span>
          <span className="bd">
            <span className="mt"><span className="code-badge sm" aria-hidden>{p.fixture.league.code}</span><KickTime iso={p.fixture.kickoff} withDay /></span>
            <span className="nm">{matchName(p.fixture)}</span>
            <span className="bar"><i><b style={{ width: `${p.chance ?? 0}%` }} /></i>{p.chance}% · {tipLabel(p.fixture, p)}</span>
          </span>
          <span className={'tipdot' + (tipShort(p).length > 2 ? ' l3' : tipShort(p).length > 1 ? ' l2' : '') + (p.result ? ' ' + p.result : '')}>{tipShort(p)}</span>
          <span className="od">{odds(p.odds)}</span>
        </Link>
      ))}
    </section>
  )
}

export default async function ListPage({ kind, date }: { kind: ListKind; date?: string }) {
  const page = kind === 'date' ? 'today' : kind
  const d = await api<Matches>('matches', { page, date: kind === 'date' ? date : date })
  const c = kind === 'date' ? COPY[kind] : await withSeo(COPY[kind], COPY[kind].path)
  const v = vars(d)
  const tomorrow = addDays(d.today, 1)
  let h1 = fill(c.h1, v)
  if (kind === 'today') h1 = `${h1} – ${longDate(d.date, false)}`
  if (kind === 'tomorrow') h1 = `${h1} – ${longDate(d.date, false)}`
  if (kind === 'weekend') h1 = `${h1} – ${v.weekend_dates}`
  const picker = <DatePicker value={kind === 'weekend' ? d.dates[0] : d.date} />

  const sections = d.days.map((day) => ({
    title: kind === 'weekend' ? longDate(day.date, false) : undefined,
    count: kind === 'weekend' ? `${day.groups.reduce((n, g) => n + g.matches.length, 0)} matches` : undefined,
    groups: day.groups,
  }))
  const first = d.first_kickoff
  const isPast = kind === 'date' && d.date < d.today

  const crumbs: [string, string][] = [['Home', '/'], [h1, kind === 'date' ? `/predictions/${d.date}` : c.path]]
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs(crumbs)} />
      <SubHead h1={h1} intro={fill(c.intro, v)} right={picker}>
        {kind === 'date' && (
          <p className="lead" style={{ marginTop: 10 }}>
            <Link href={`/predictions/${addDays(d.date, -1)}`} className="chip" style={{ marginRight: 6 }}>← {shortDate(addDays(d.date, -1))}</Link>
            <Link href={`/predictions/${addDays(d.date, 1)}`} className="chip">{shortDate(addDays(d.date, 1))} →</Link>
          </p>
        )}
      </SubHead>
      {kind === 'tomorrow' && <TopPicks title="Sure wins for tomorrow" picks={d.top ?? []} stats={d.stats} />}
      {kind === 'weekend' && <TopPicks title="Top 10 weekend picks" picks={d.top ?? []} stats={d.stats} />}
      <MatchBoard
        sections={sections}
        leagues={d.leagues}
        markets
        statusTabs={kind !== 'tomorrow' && kind !== 'weekend' && !isPast}
        tabsNote={kind === 'tomorrow' && first ? `${d.counts.all} matches` : kind === 'weekend' ? `${d.counts.all} matches over two days` : undefined}
        sort
        autoRefresh={kind === 'today'}
        emptyText={kind === 'date' ? 'No fixtures in our leagues on this date yet. Future dates fill in as fixtures arrive.' : 'Pick another day, or see the leagues on the left.'}
      />
      {kind === 'today' && <p className="fine" style={{ textAlign: 'center' }}>Kick-off times are in your own time zone. See also <Link href={`/predictions/${tomorrow}`}>{shortDate(tomorrow)}</Link> · <Link href="/weekend-predictions">Weekend</Link> · <Link href="/live-predictions">Live</Link>.</p>}
      <Prose title={c.bodyTitle} body={c.body} faq={c.faq} related={kind !== 'date'} />
    </main>
  )
}
