import Link from 'next/link'
import { api } from '@/lib/api'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import type { Base, League, LeagueStats, StatLine } from '@/lib/types'
import { Prose } from '@/components/Blocks'

interface D extends Base { league: League; league_stats: LeagueStats | null; teams: StatLine[] }
type Props = { params: Promise<{ country: string; league: string }> }
const load = async (p: Awaited<Props['params']>) => api<D>('league-statistics', { country: p.country, league: p.league }, 600)

export async function generateMetadata({ params }: Props) {
  const d = await load(await params)
  const l = d.league
  return meta(`${l.name} Statistics – Over 2.5, BTTS, Form & Goals Tables`,
    `${l.name} statistics ${l.season ?? ''}: every team's form, goals for and against, Over 2.5 and BTTS rates, clean sheets, and home and away tables.`, l.stats_path)
}

const Pct = ({ v }: { v: number }) => <span className="pctbar"><i><b style={{ width: `${Math.min(100, v)}%` }} /></i>{v}%</span>

export default async function Page({ params }: Props) {
  const d = await load(await params)
  const l = d.league
  const s = d.league_stats
  const t = d.teams
  const venue = (key: 'home' | 'away', title: string) => (
    <section className="card msec">
      <h2>{title}</h2>
      <div className="table-scroll">
        <table className="mini-table">
          <thead><tr><th style={{ textAlign: 'left' }}>Team</th><th>P</th><th>W</th><th>D</th><th>L</th><th>GF</th><th>GA</th><th>Pts</th><th>PPG</th></tr></thead>
          <tbody>
            {[...t].sort((a, b) => b[key].points - a[key].points || b[key].ppg - a[key].ppg).map((r) => (
              <tr key={r.team.id}><td className="team">{r.team.name}</td><td>{r[key].played}</td><td>{r[key].won}</td><td>{r[key].drawn}</td><td>{r[key].lost}</td><td>{r[key].gf}</td><td>{r[key].ga}</td><td><b>{r[key].points}</b></td><td>{r[key].ppg.toFixed(2)}</td></tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  )
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], ['Statistics', '/statistics'], [`${l.name} statistics`, l.stats_path]])} />
      <section className="card lg-hero">
        <div className="top"><span className="code-badge" aria-hidden>{l.code}</span><p className="kick">{l.country} · {l.long_name}</p></div>
        <h1 className="h1" style={{ marginTop: 10 }}>{l.name} Statistics {l.season ?? ''}</h1>
        <p className="lead">Every {l.name} team&apos;s numbers this season: form over the last six, goals for and against, how often their games go over 2.5 or see both teams score, and how they do at home and away.</p>
        <nav className="tabs" aria-label="League pages"><Link href={l.path}>Predictions</Link><Link href={l.stats_path} aria-current="page">Stats</Link><a href="#home">Home table</a><a href="#away">Away table</a></nav>
      </section>
      {s && (
        <div className="stat-tiles" style={{ marginTop: 16 }}>
          <div className="tile"><span>Goals per game</span><b>{s.goals_avg.toFixed(2)}</b></div>
          <div className="tile"><span>Over 2.5 goals</span><b>{s.over25_pct}%</b></div>
          <div className="tile"><span>Both teams scored</span><b>{s.btts_pct}%</b></div>
          <div className="tile"><span>Home / draw / away</span><b>{s.home_win_pct}/{s.draw_pct}/{s.away_win_pct}</b></div>
        </div>
      )}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 16, marginTop: 16 }}>
        <section className="card msec">
          <h2>Form table (last six)</h2>
          <div className="table-scroll">
            <table className="mini-table">
              <thead><tr><th style={{ textAlign: 'left' }}>Team</th><th>Last six</th><th>PPG last 6</th><th>Pos</th><th>Pts</th></tr></thead>
              <tbody>{[...t].sort((a, b) => (b.ppg_last6 ?? 0) - (a.ppg_last6 ?? 0)).map((r) => (
                <tr key={r.team.id}><td className="team">{r.team.name}</td><td><span className="formpills" style={{ justifyContent: 'flex-end' }}>{(r.form ?? '').split('').map((x, i) => <span key={i} className={'fp ' + x}>{x}</span>)}</span></td><td><b>{r.ppg_last6?.toFixed(2) ?? '–'}</b></td><td>{r.position}</td><td>{r.points}</td></tr>
              ))}</tbody>
            </table>
          </div>
        </section>
        <section className="card msec">
          <h2>Goals, Over 2.5 and GG</h2>
          <div className="table-scroll">
            <table className="mini-table">
              <thead><tr><th style={{ textAlign: 'left' }}>Team</th><th>Scored / game</th><th>Conceded / game</th><th>Over 2.5</th><th>GG (BTTS)</th><th>Clean sheets</th><th>Failed to score</th></tr></thead>
              <tbody>{t.map((r) => (
                <tr key={r.team.id}><td className="team">{r.team.name}</td><td>{r.gf_avg.toFixed(2)}</td><td>{r.ga_avg.toFixed(2)}</td><td><Pct v={r.over25_pct} /></td><td><Pct v={r.btts_pct} /></td><td>{r.clean_sheet_pct}%</td><td>{r.failed_to_score_pct}%</td></tr>
              ))}</tbody>
            </table>
          </div>
        </section>
        <div id="home">{venue('home', `${l.name} home table`)}</div>
        <div id="away">{venue('away', `${l.name} away table`)}</div>
      </div>
      <Prose title="How to use these numbers" body={[
        `These are the numbers behind our ${l.name} tips. A team's Over 2.5 % is the share of its league games this season with three or more goals; its BTTS % is the share where both teams scored. Form uses the last six matches, the same window our engine uses.`,
        `Use them to check a tip before you bet, not as a tip on their own. See this week's tips on [${l.name} predictions](${l.path}).`,
      ]} faq={[
        { q: 'How often are the statistics updated?', a: "Every day, after the night's results." },
        { q: 'Which matches count?', a: 'League matches this season only. Cup games are left out.' },
      ]} />
    </main>
  )
}
