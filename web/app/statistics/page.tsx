import Link from 'next/link'
import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import type { Base, League, LeagueStats, Leader, TeamRef } from '@/lib/types'
import { Prose, SubHead } from '@/components/Blocks'
import { withSeo } from '@/lib/overrides'

interface TopRow { team: TeamRef; league: League; value: number; played: number; form: string | null }
interface Stats extends Base {
  leagues: (League & { stats: LeagueStats })[]
  top: { over25: TopRow[]; btts: TopRow[]; clean_sheets: TopRow[]; form: TopRow[]; goals: TopRow[] }
  streaks: Record<string, Leader[]>
}

export async function generateMetadata() {
  const d = await api<Stats>('statistics', {}, 600)
  const c = await withSeo(COPY.statistics, COPY.statistics.path)
  return meta(c.title, fill(c.description, { league_count: d.leagues.length }), c.path)
}

function Bar({ v }: { v: number }) {
  return <span className="pctbar"><i><b style={{ width: `${Math.min(100, v)}%` }} /></i>{v}%</span>
}

function TopTable({ title, rows, fmt }: { title: string; rows: TopRow[]; fmt: (r: TopRow) => React.ReactNode }) {
  return (
    <section className="card msec">
      <h2>{title}</h2>
      <table className="mini-table">
        <tbody>
          {rows.map((r, i) => (
            <tr key={r.team.id + r.league.code}>
              <td className="pos">{i + 1}</td>
              <td className="team"><span className="code-badge sm" aria-hidden style={{ marginRight: 6 }}>{r.league.code}</span><Link href={r.league.stats_path}>{r.team.name}</Link></td>
              <td>{fmt(r)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  )
}

const STREAKS: [string, string, string][] = [['wins', 'Longest winning runs', 'wins'], ['unbeaten', 'Unbeaten runs', 'games'], ['over25', 'Over 2.5 goals in a row', 'games'], ['btts', 'Both teams scored in a row', 'games'], ['clean_sheets', 'Clean sheets in a row', 'games'], ['losses', 'Losing runs', 'defeats']]

export default async function Page() {
  const d = await api<Stats>('statistics', {}, 600)
  const c = COPY.statistics
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SubHead h1={c.h1} intro={c.intro} />
      <section className="card msec" style={{ marginTop: 16 }}>
        <h2>Leagues compared</h2>
        <p className="sub">This season&apos;s league matches. Open a league for team-by-team tables.</p>
        <div className="table-scroll">
          <table className="mini-table">
            <thead><tr><th style={{ textAlign: 'left' }}>League</th><th>Games</th><th>Goals / game</th><th>Over 2.5</th><th>GG (BTTS)</th><th>Home</th><th>Draw</th><th>Away</th></tr></thead>
            <tbody>
              {d.leagues.map((l) => (
                <tr key={l.code}>
                  <td className="team"><span className="code-badge sm" aria-hidden style={{ marginRight: 6 }}>{l.code}</span><Link href={l.stats_path}>{l.name}</Link></td>
                  <td>{l.stats.matches}</td><td><b>{l.stats.goals_avg.toFixed(2)}</b></td><td><Bar v={l.stats.over25_pct} /></td><td><Bar v={l.stats.btts_pct} /></td>
                  <td>{l.stats.home_win_pct}%</td><td>{l.stats.draw_pct}%</td><td>{l.stats.away_win_pct}%</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
      <div className="grid2" style={{ marginTop: 16 }}>
        <TopTable title="Top 10 teams for Over 2.5" rows={d.top.over25} fmt={(r) => <Bar v={r.value} />} />
        <TopTable title="Top 10 teams for GG (BTTS)" rows={d.top.btts} fmt={(r) => <Bar v={r.value} />} />
        <TopTable title="Top 10 for clean sheets" rows={d.top.clean_sheets} fmt={(r) => <Bar v={r.value} />} />
        <TopTable title="Best form (last six)" rows={d.top.form} fmt={(r) => <><span className="formpills" style={{ display: 'inline-flex', marginRight: 8 }}>{(r.form ?? '').split('').map((x, i) => <span key={i} className={'fp ' + x}>{x}</span>)}</span><b>{r.value?.toFixed(2)}</b></>} />
      </div>
      <h2 className="list-h" style={{ marginTop: 20 }}>Current streaks</h2>
      <div className="grid2" style={{ marginTop: 8 }}>
        {STREAKS.map(([k, title, unit]) => (
          <section key={k} className="card ov-list" style={{ background: '#FFF' }}>
            <h3>{title}</h3>
            {(d.streaks[k] ?? []).map((r) => (
              <Link key={r.team.id} href={r.league.stats_path}>
                <span className="code-badge sm" aria-hidden>{r.league.code}</span><span className="tm">{r.team.name}</span><span className="ct">{r.count}</span><span className="un">{unit}</span>
              </Link>
            ))}
          </section>
        ))}
      </div>
      <Prose title={c.bodyTitle} body={c.body} faq={c.faq} />
    </main>
  )
}
