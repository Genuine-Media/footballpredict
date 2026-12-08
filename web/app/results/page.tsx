import Link from 'next/link'
import { api, dateParam } from '@/lib/api'
import { COPY } from '@/lib/content'
import { addDays, dayMonth, longDate, odds, shortDate, weekday } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import type { Base, HitStats, SlipRecord } from '@/lib/types'
import type { Matches } from '@/components/ListPage'
import { Prose, SubHead } from '@/components/Blocks'
import MatchBoard from '@/components/MatchBoard'
import { withSeo } from '@/lib/overrides'

interface Results extends Base {
  date: string
  stats: Record<string, HitStats>
  markets: Record<string, { won: number; settled: number; rate: number | null }>
  slip_records: { type: string; name: string; page: string; record: SlipRecord[] }[]
}

const PAGE_NAMES: Record<string, [string, string]> = {
  home: ['Homepage top picks', '/'], today: ['Today predictions (main tip)', '/today-predictions'], 'tomorrow-top': ['Sure wins for tomorrow', '/tomorrow-predictions'],
  'weekend-top': ['Weekend top 10', '/weekend-predictions'], 'sure-win-predictions': ['Sure win predictions', '/sure-win-predictions-today'],
  'sure-six-straight-win': ['Six straight win', '/sure-six-straight-win-today'], 'two-sure-correct-score': ['Two sure correct score', '/two-sure-correct-score'],
  'correct-score': ['Correct score', '/correct-score-predictions'], '100-sure-predictions': ['100 sure predictions', '/100-sure-predictions'],
  'draw-predictions': ['Draw predictions', '/draw-predictions'], 'home-win-predictions': ['Home win predictions', '/home-win-predictions'],
  'over-2-5-predictions': ['Over 2.5 predictions', '/over-2-5-predictions'], 'both-teams-to-score-predictions': ['GG predictions', '/both-teams-to-score-predictions'],
  'gg-over-2-5': ['GG & Over 2.5', '/both-teams-to-score-predictions'], 'sure-2-odds': ['Sure 2 odds slip', '/sure-2-odds'], 'sure-2-odds-single': ['Single match 2 odds', '/sure-2-odds'],
  '4-sure-odds': ['4 sure odds', '/4-sure-odds'], '5-sure-odds': ['5 sure odds', '/5-sure-odds'], '10-sure-odds': ['10 sure odds', '/10-sure-odds'],
  'big-odds': ['Big odds', '/big-odds'], 'accumulator-tips': ['Accumulator tips', '/accumulator-tips'], 'banker-of-the-day': ['Banker of the day', '/banker-of-the-day'],
}
const MARKETS: Record<string, string> = { FAV: '1X2 favourite (homepage)', MAIN: 'Main tip', DC: 'Double chance', OU25: 'Over/Under 2.5', BTTS: 'GG / NG', CS: 'Correct score' }

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }

export async function generateMetadata({ searchParams }: Props) {
  const date = dateParam((await searchParams).date)
  const c = COPY.results
  return meta(c.title, c.description, c.path, { index: !date })
}

export default async function Page({ searchParams }: Props) {
  const asked = dateParam((await searchParams).date)
  const r = await api<Results>('results', { date: asked }, 300)
  const day = await api<Matches>('matches', { page: 'today', date: r.date })
  const c = await withSeo(COPY.results, COPY.results.path)
  const tabs = Array.from({ length: 7 }, (_, i) => addDays(r.today, -1 - i))
  const finished = day.days.map((x) => ({ groups: x.groups.map((g) => ({ ...g, matches: g.matches.filter((m) => m.state === 'ft' || m.state === 'pst') })).filter((g) => g.matches.length) }))
  const pages = Object.entries(r.stats).filter(([k]) => PAGE_NAMES[k]).sort((a, b) => (b[1]['30']?.settled ?? 0) - (a[1]['30']?.settled ?? 0))

  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SubHead h1={c.h1} intro={c.intro}>
        <div className="tabs" role="group" aria-label="Day">
          {tabs.map((d, i) => (
            <Link key={d} href={i === 0 ? '/results' : `/results?date=${d}`} aria-current={d === r.date ? 'page' : undefined}>{i === 0 ? 'Yesterday' : `${weekday(d)} ${dayMonth(d)}`}</Link>
          ))}
        </div>
      </SubHead>
      <h2 className="list-h" style={{ marginTop: 16 }}>Every tip on {longDate(r.date, false)}</h2>
      <p className="lead" style={{ marginTop: 2 }}>Pick a market to see how each of its tips did. Green won, red lost.</p>
      <MatchBoard sections={finished} markets sort
        emptyText="No finished matches in our leagues on this day." />

      <div className="grid2" style={{ marginTop: 16 }}>
        <section className="card msec">
          <h2>Win rate by page</h2>
          <p className="sub">Counted from what each page showed at kick-off.</p>
          <div className="table-scroll">
            <table className="mini-table">
              <thead><tr><th style={{ textAlign: 'left' }}>Page</th><th>7 days</th><th>30 days</th><th>90 days</th></tr></thead>
              <tbody>
                {pages.map(([k, s]) => (
                  <tr key={k}>
                    <td className="team"><Link href={PAGE_NAMES[k][1]}>{PAGE_NAMES[k][0]}</Link></td>
                    {['7', '30', '90'].map((w) => <td key={w}>{s[w]?.settled ? <><b>{s[w].rate}%</b> <span style={{ color: 'var(--muted)' }}>({s[w].won}/{s[w].settled})</span></> : '–'}</td>)}
                  </tr>
                ))}
                {pages.length === 0 && <tr><td colSpan={4}>Win rates appear after the first picks are settled.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          <section className="card msec">
            <h2>Win rate by market, last 30 days</h2>
            <table className="mini-table"><tbody>
              {Object.entries(MARKETS).map(([k, name]) => {
                const s = r.markets[k]
                return <tr key={k}><td>{name}</td><td>{s?.settled ? <><b>{s.rate}%</b> <span style={{ color: 'var(--muted)' }}>({s.won}/{s.settled})</span></> : '–'}</td></tr>
              })}
            </tbody></table>
          </section>
          <section className="card msec">
            <h2>Bet slips</h2>
            <p className="sub">Last 7 days, oldest first</p>
            {r.slip_records.map((s) => (
              <Link key={s.type} href={s.page} className="frow" style={{ justifyContent: 'space-between' }}>
                <span style={{ fontWeight: 600 }}>{s.name}</span>
                <span className="recdots">{[...s.record].reverse().map((x) => <span key={x.date} className={x.status} title={`${shortDate(x.date)} · ${odds(x.total_odds)}`}>{x.status === 'won' ? 'W' : x.status === 'lost' ? 'L' : '–'}</span>)}</span>
              </Link>
            ))}
            {r.slip_records.length === 0 && <p className="sub">Slip results appear after the first slips are settled.</p>}
          </section>
        </div>
      </div>
      <Prose title={c.bodyTitle} body={c.body} faq={c.faq} />
    </main>
  )
}
