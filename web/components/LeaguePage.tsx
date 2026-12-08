import Link from 'next/link'
import { api } from '@/lib/api'
import { longDate, odds, ordinal, shortDate, siteDay } from '@/lib/format'
import { breadcrumbs, JsonLd } from '@/lib/seo'
import { matchName, tipLabel, tipShort } from '@/lib/tips'
import type { Base, Card, League, LeagueStats, Pick, StatLine } from '@/lib/types'
import { EmptyState, Prose } from './Blocks'
import KickTime from './KickTime'
import MatchBoard from './MatchBoard'
import { dot, PickRows } from './PickRows'
import { withSeo } from '@/lib/overrides'

export interface LeagueData extends Base {
  league: League
  days: { date: string; matches: Card[] }[]
  top: Pick[]
  last_week: Card[]
  table: StatLine[]
  league_stats: LeagueStats | null
  leagues: League[]
}

export function leagueCopy(l: League, d?: LeagueData) {
  const npfl = l.code === 'NGA'
  const md = d?.days.flatMap((x) => x.matches).find((m) => m.matchday)?.matchday
  return {
    title: npfl ? 'NPFL Predictions – Nigeria Premier Football League Tips' : `${l.name} Predictions This Week – Tips & Correct Scores`,
    description: npfl
      ? 'NPFL predictions for this matchday: tips, odds and predicted scores for every Nigeria Premier Football League match, plus the table and form.'
      : `${l.name} predictions for this week: tips, odds and predicted scores for every match, with the ${l.name} table and each team's form.`,
    h1: npfl ? `NPFL Predictions${md ? ` – Matchday ${md}` : ''}` : `${l.name} Predictions${md ? ` – Round ${md}` : ' This Week'}`,
    intro: npfl
      ? 'Tips for every Nigeria Premier Football League match this matchday, with odds, predicted scores, the table and each team\'s last six results.'
      : `Tips for every ${l.name} match this week, with odds, predicted scores, the table and each team's last six results.`,
    bodyTitle: `How we predict the ${npfl ? 'NPFL' : l.name}`,
    body: npfl
      ? [
          'NPFL tips come from the same engine as the rest of the site: each team\'s last six league matches, turned into points per game, with the gap between the teams deciding the tip. In the first two matchdays of a season there isn\'t enough form yet, so our team picks those games by hand.',
          'Home form matters a lot in Nigerian football, so every preview shows the home side\'s record at home this season next to our tip. Weigh it alongside the odds.',
        ]
      : [
          `Every tip comes from each team's last six matches in the ${l.name} this season, turned into points per game. The gap between the two teams decides the tip. Last week's results sit at the bottom of the page, won or lost.`,
          ...(['UCL', 'UEL'].includes(l.code) ? ['Teams play few European games, so early in the competition some teams have fewer than two matches to go on and get no tip.'] : []),
        ],
    faq: npfl
      ? [
          { q: 'How many teams are in the NPFL?', a: '20 clubs.' },
          { q: 'Do you cover the NNL or Nigerian cup matches?', a: 'Not yet. NPFL league matches only.' },
          { q: 'Where are NPFL correct score predictions?', a: 'Each match row shows our predicted score. Tap the match for the full page.' },
        ]
      : [
          { q: `Where can I find ${l.name} correct score predictions?`, a: 'Each match row shows our predicted score. Tap the match for the full page.' },
          { q: `Which ${l.name} tip is strongest this week?`, a: `The top 3 list ranks this week's ${l.name} tips, strongest first.` },
          { q: `Do you post ${l.name} predictions every week?`, a: 'Yes, up to three days before each match, refreshed until kick-off.' },
        ],
  }
}

export default async function LeaguePage({ d }: { d: LeagueData }) {
  const l = d.league
  const c = await withSeo(leagueCopy(l, d), l.path)
  const npfl = l.code === 'NGA'
  const tableByTeam = new Map(d.table.map((t) => [t.team.id, t]))
  const sections = d.days.map((day) => ({
    title: longDate(day.date, false),
    count: `${day.matches.length} ${day.matches.length === 1 ? 'match' : 'matches'}`,
    groups: [{ league: l, matches: day.matches }],
  }))
  const upcoming = d.days.flatMap((x) => x.matches).filter((m) => m.state === 'up')

  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, l.path]])} />
      <section className="card lg-hero" aria-labelledby="lg-title">
        <div className="top"><span className="code-badge" aria-hidden>{l.code}</span><p className="kick">{l.country} · {l.long_name}{l.season ? ` · ${l.season}` : ''}</p></div>
        <h1 id="lg-title" className="h1" style={{ marginTop: 10 }}>{c.h1}</h1>
        <p className="lead">{c.intro}</p>
        <nav className="tabs" aria-label="On this page">
          <Link href={l.path} aria-current="page">Predictions</Link>
          <a href="#table">Table</a>
          <a href="#form">Form</a>
          <a href="#results">Results</a>
          <Link href={l.stats_path}>Stats</Link>
        </nav>
      </section>

      {d.top.length > 0 && (
        <>
          <h2 className="list-h" style={{ marginTop: 16 }}>Top 3 {npfl ? 'NPFL' : l.name} picks this week</h2>
          <section className="card picks" style={{ marginTop: 8 }}><PickRows picks={d.top} /></section>
        </>
      )}

      <MatchBoard sections={sections} markets sort emptyText={`No ${l.name} fixtures in the next seven days. The season may be on a break.`} />

      {npfl && upcoming.length > 0 && (
        <section className="card msec" style={{ marginTop: 16 }} aria-labelledby="prev-h">
          <h2 id="prev-h">Short previews</h2>
          {upcoming.map((m) => {
            const h = tableByTeam.get(m.home.id)
            const a = tableByTeam.get(m.away.id)
            const t = m.tips.MAIN
            return (
              <p key={m.id} style={{ margin: '10px 0 0', color: 'var(--body)' }}>
                <Link href={m.path} style={{ fontWeight: 700 }}>{matchName(m)}</Link>: {m.home.name}{h ? ` (${ordinal(h.position)})` : ''} host {m.away.name}{a ? ` (${ordinal(a.position)})` : ''}.
                {m.ppg && ` ${m.home.name} have taken ${m.ppg.home.toFixed(2)} points per game from their last six; ${m.away.name} ${m.ppg.away.toFixed(2)}.`}
                {h && ` At home this season ${m.home.name} have won ${h.home.won}, drawn ${h.home.drawn} and lost ${h.home.lost}.`}
                {t && ` Our tip: ${tipLabel(m, t)} (odds ${odds(t.odds)}).`}
              </p>
            )
          })}
        </section>
      )}

      <section id="table" className="card msec" style={{ marginTop: 16 }}>
        <h2>{npfl ? 'NPFL' : l.name} table</h2>
        {d.table.length === 0 ? <p className="sub">The table appears once the season&apos;s first results are in.</p> : (
          <div className="table-scroll">
            <table className="mini-table">
              <thead><tr><th>#</th><th style={{ textAlign: 'left' }}>Team</th><th>P</th><th>W</th><th>D</th><th>L</th><th>GF</th><th>GA</th><th>GD</th><th>Pts</th></tr></thead>
              <tbody>
                {d.table.map((r) => (
                  <tr key={r.team.id}><td className="pos">{r.position}</td><td className="team">{r.team.name}</td><td>{r.played}</td><td>{r.won}</td><td>{r.drawn}</td><td>{r.lost}</td><td>{r.gf}</td><td>{r.ga}</td><td>{r.gd > 0 ? `+${r.gd}` : r.gd}</td><td><b>{r.points}</b></td></tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {d.table.length > 0 && (
        <section id="form" className="card msec" style={{ marginTop: 16 }}>
          <h2>Form: last six</h2>
          <p className="sub">Points per game over each team&apos;s last six league matches, the window our engine uses. Oldest result first.</p>
          <div className="table-scroll">
            <table className="mini-table">
              <thead><tr><th style={{ textAlign: 'left' }}>Team</th><th>Last six</th><th>PPG (last 6)</th><th>Season PPG</th></tr></thead>
              <tbody>
                {[...d.table].sort((a, b) => (b.ppg_last6 ?? 0) - (a.ppg_last6 ?? 0)).map((r) => (
                  <tr key={r.team.id}>
                    <td className="team">{r.team.name}</td>
                    <td><span className="formpills" style={{ justifyContent: 'flex-end' }}>{(r.form ?? '').split('').map((x, i) => <span key={i} className={'fp ' + x}>{x}</span>)}</span></td>
                    <td><b>{r.ppg_last6?.toFixed(2) ?? '–'}</b></td><td>{r.ppg.toFixed(2)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}

      <section id="results" className="card msec" style={{ marginTop: 16 }}>
        <h2>Last week&apos;s results</h2>
        {d.last_week.length === 0 ? <p className="sub">No {l.name} results in the last seven days.</p> : d.last_week.map((m) => {
          const t = m.tips.MAIN
          return (
            <Link key={m.id} href={m.path} className="frow">
              <span className="dt">{shortDate(siteDay(m.kickoff))}</span>
              <span className="h">{m.home.name}</span>
              <span className="sc">{m.score ? `${m.score.home} - ${m.score.away}` : '–'}</span>
              <span className="a">{m.away.name}</span>
              {t ? <span className={dot(tipShort(t), t.result)} aria-label={`Our tip ${tipLabel(m, t)}${t.result ? ', ' + t.result : ''}`}>{tipShort(t)}</span> : <span style={{ width: 30 }} />}
            </Link>
          )
        })}
      </section>

      {d.days.length === 0 && d.top.length === 0 && null}
      <Prose title={c.bodyTitle} body={c.body} faq={c.faq} related />
    </main>
  )
}

export { EmptyState, KickTime }
