import Link from 'next/link'
import { notFound } from 'next/navigation'
import { api } from '@/lib/api'
import { longDate, odds, ordinal, shortDate, siteDay, SITE_URL, timeIn, words } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { covers, isLive, matchName, tipLabel, tipShort } from '@/lib/tips'
import type { Analysis, Base, Card, League, LeagueStats, StatLine, Tip } from '@/lib/types'
import KickTime from '@/components/KickTime'
import { dot } from '@/components/PickRows'

interface FormRow { date: string; path: string; venue: 'H' | 'A'; opponent: Card['home']; score: string; result: 'W' | 'D' | 'L'; competition: string; same_competition: boolean }
interface MatchData extends Base {
  match: Card & { stadium: string | null; season: string | null; xg: { home: number; away: number } | null; ht: { home: number; away: number } | null; corners: { home: number; away: number } | null; labels: Record<string, string>; analysis: Analysis | null }
  league: League
  form: { home: FormRow[]; away: FormRow[] }
  team_stats: { home: StatLine | null; away: StatLine | null }
  h2h: { summary: { meetings: number; home_wins: number; draws: number; away_wins: number; since: string | null }; matches: { date: string; home: Card['home']; away: Card['away']; score: string; competition: string; path: string }[] }
  table: (StatLine & { highlight: boolean })[]
  league_stats: LeagueStats | null
  more: Card[]
  indexable: boolean
  canonical: string
}

type Props = { params: Promise<{ country: string; league: string; match: string }> }

async function load(p: Awaited<Props['params']>) {
  if (!p.match.endsWith('-prediction') && !/-prediction-\d{4}-\d{2}-\d{2}$/.test(p.match)) notFound()
  return api<MatchData>('match', { path: `/${p.country}/${p.league}/${p.match}` })
}

const CREST = ['#1D4ED8', '#B91C1C', '#047857', '#7C3AED', '#C2410C', '#0F766E', '#BE185D', '#334155', '#A16207', '#4338CA']
const crestColor = (name: string) => CREST[[...name].reduce((n, ch) => n + ch.charCodeAt(0), 0) % CREST.length]

export async function generateMetadata({ params }: Props) {
  const d = await load(await params)
  const m = d.match
  const main = m.tips.MAIN
  const day = siteDay(m.kickoff)
  const title = `${m.home.name} vs ${m.away.name} Prediction, Tips & Odds – ${shortDate(day)}`
  const desc = main
    ? `${m.home.name} vs ${m.away.name} prediction for ${longDate(day)}: ${tipLabel(m, main)} (odds ${odds(main.odds)}, ${main.chance ?? '–'}% chance). Predicted score ${m.predicted_score}, Over/Under 2.5 ${m.tips.OU25 ? tipLabel(m, m.tips.OU25) : '–'}, GG/NG ${m.tips.BTTS?.selection ?? '–'}, form and head-to-head.`
    : `${m.home.name} vs ${m.away.name} on ${longDate(day)}: odds, form, head-to-head and the ${d.league.name} table.`
  return meta(title, desc, d.canonical, { index: d.indexable })
}

function FormPills({ rows }: { rows: FormRow[] }) {
  const last5 = rows.slice(0, 5).reverse()
  return <span className="formpills" role="img" aria-label={`Last results, oldest first: ${last5.map((r) => r.result).join(' ')}`}>{last5.map((r, i) => <span key={i} className={'fp ' + r.result}>{r.result}</span>)}</span>
}

function plural(n: number, word: string) {
  return `${n} ${word}${n === 1 ? '' : 's'}`
}

function ppg(rows: FormRow[]) {
  const n = rows.length
  return n ? Math.round((100 * rows.reduce((p, r) => p + (r.result === 'W' ? 3 : r.result === 'D' ? 1 : 0), 0)) / n) / 100 : 0
}

function Cmp({ label, a, b, fmt = (v: number) => String(v) }: { label: string; a: number; b: number; fmt?: (v: number) => string }) {
  const sum = a + b || 1
  return (
    <div className="cmp">
      <div className="tx"><b>{fmt(a)}</b><span>{label}</span><b>{fmt(b)}</b></div>
      <div className="bars"><span style={{ flex: a / sum, background: '#111111' }} /><span style={{ flex: b / sum, background: 'var(--brand)' }} /></div>
    </div>
  )
}

function trendLines(name: string, s: StatLine | null): string[] {
  if (!s?.streaks) return []
  const st = s.streaks
  const out: string[] = []
  if (st.wins >= 2) out.push(`${name} have won their last ${words(st.wins)} league games.`)
  else if (st.unbeaten >= 4) out.push(`${name} are unbeaten in ${words(st.unbeaten)} league games.`)
  if (st.losses >= 2) out.push(`${name} have lost their last ${words(st.losses)} league games.`)
  if (st.over25 >= 3) out.push(`${name}'s last ${words(st.over25)} league games had over 2.5 goals.`)
  if (st.btts >= 3) out.push(`Both teams scored in ${name}'s last ${words(st.btts)} league games.`)
  if (st.clean_sheets >= 2) out.push(`${name} have kept ${words(st.clean_sheets)} clean sheets in a row.`)
  if (st.no_goals >= 2) out.push(`${name} have not scored in ${words(st.no_goals)} league games.`)
  if (st.played >= 6) out.push(`${name} have scored in ${words(st.scored_in)} of their ${st.played} league games.`)
  return out
}

export default async function MatchPage({ params }: Props) {
  const d = await load(await params)
  const m = d.match
  const L = d.league
  const day = siteDay(m.kickoff)
  const live = isLive(m)
  const done = m.state === 'ft'
  const main = m.tips.MAIN
  const hs = d.team_stats.home
  const as = d.team_stats.away
  const hp = ppg(d.form.home)
  const ap = ppg(d.form.away)
  const stronger = hp >= ap ? m.home.name : m.away.name

  const markets: [string, Tip | undefined][] = [
    ['1X2', main], ['Double chance', m.tips.DC], ['Over/Under 2.5', m.tips.OU25], ['Both teams to score', m.tips.BTTS], ['Correct score', m.tips.CS],
  ]
  const bannerBase = live
    ? `Live score updates during the match. Our tips were locked one hour before kick-off.`
    : done && main && m.score
      ? `Final score ${m.score.home}-${m.score.away}. Our pick (${tipLabel(m, main)}) ${main.result === 'won' ? 'won' : main.result === 'lost' ? 'lost' : 'is being graded'}.`
      : m.state === 'pst' ? 'This match was postponed or abandoned. Its tips are void and leave our record.' : null
  const banner = bannerBase && m.grading_note ? `${bannerBase} ${m.grading_note}` : bannerBase ?? (m.grading_note || null)

  const h = d.h2h.summary
  const h2hGoals = d.h2h.matches.map((g) => g.score.split('-').map(Number))
  const nM = h2hGoals.length || 1
  const xgH = hs && as ? Math.round(((hs.home?.gf_avg ?? hs.gf_avg) + (as.away?.ga_avg ?? as.ga_avg)) / 2 * 100) / 100 : null
  const xgA = hs && as ? Math.round(((as.away?.gf_avg ?? as.gf_avg) + (hs.home?.ga_avg ?? hs.ga_avg)) / 2 * 100) / 100 : null
  const trends = [...trendLines(m.home.name, hs), ...trendLines(m.away.name, as)].slice(0, 8)

  const preview: string[] = []
  if (hs && as) {
    preview.push(`${m.home.name} come into this game ${ordinal(hs.position)}, with ${hs.points} points from ${hs.played} matches (${hs.ppg.toFixed(2)} a game). At home they score ${hs.home.gf_avg.toFixed(2)} goals a game and concede ${hs.home.ga_avg.toFixed(2)}.`)
    preview.push(`${m.away.name} are ${ordinal(as.position)} on ${as.points} points. Away from home they score ${as.away.gf_avg.toFixed(2)} goals a game and concede ${as.away.ga_avg.toFixed(2)}, and they have scored in ${words(as.streaks.scored_in)} of their ${as.played} league games.`)
  }
  if (main) {
    preview.push(`Over their last six matches ${m.home.name} have taken ${hp.toFixed(2)} points per game and ${m.away.name} ${ap.toFixed(2)}. Our tip: ${tipLabel(m, main)} at ${odds(main.odds)}${m.tips.OU25 ? `, with ${tipLabel(m, m.tips.OU25).toLowerCase()} as the goals pick` : ''}.`)
  }
  if (h.meetings === 1) {
    const g = d.h2h.matches[0]
    preview.push(`They have met once in our data: ${g.home.name} ${g.score} ${g.away.name}.`)
  } else if (h.meetings > 1) {
    preview.push(`In their last ${words(h.meetings)} meetings in our data, ${m.home.name} won ${words(h.home_wins)}, ${m.away.name} won ${words(h.away_wins)} and ${words(h.draws)} ended level.`)
  }

  const an = m.analysis
  const jumps: [string, string][] = [['#markets', 'Tips & odds'], ...(an ? [['#analysis', 'Expert analysis'] as [string, string]] : []), ['#form', 'Form'], ['#stats', 'Stats'], ['#h2h', 'Head to head'], ['#table', 'Table'], ['#preview', 'Preview'], ['#faq', 'FAQ']]
  const tableRows = d.table

  return (
    <main className="wrap">
      <JsonLd data={[
        breadcrumbs([['Home', '/'], [L.name, L.path], [`${m.home.name} vs ${m.away.name}`, d.canonical]]),
        {
          '@context': 'https://schema.org', '@type': 'SportsEvent', name: `${m.home.name} vs ${m.away.name}`, startDate: m.kickoff, sport: 'Football',
          eventStatus: m.state === 'pst' ? 'https://schema.org/EventPostponed' : 'https://schema.org/EventScheduled',
          homeTeam: { '@type': 'SportsTeam', name: m.home.name }, awayTeam: { '@type': 'SportsTeam', name: m.away.name },
          superEvent: { '@type': 'SportsEvent', name: `${L.country} ${L.name}` },
          location: m.stadium ? { '@type': 'Place', name: m.stadium } : undefined, url: `${SITE_URL}${d.canonical}`,
        },
      ]} />
      <h1 className="sr-only">{m.home.name} vs {m.away.name} Prediction – {L.name}, {longDate(day, false)}</h1>
      <section className="card scoreboard" aria-label="Scoreboard">
        <div className="sb-meta">
          <span><span className="code-badge sm" aria-hidden>{L.code}</span><Link href={L.path}>{L.name}</Link>{m.matchday ? ` · Round ${m.matchday}` : ''}</span>
          <span>{m.stadium ?? m.season ?? ''}</span>
        </div>
        <div className="sb-grid">
          <div className="sb-team">
            <span className="crest" aria-hidden style={{ background: crestColor(m.home.name) }}>{m.home.code}</span>
            <span className="nm">{m.home.name}</span>
            <FormPills rows={d.form.home} />
          </div>
          <div className="sb-mid">
            <span className={'big' + (m.score ? '' : ' ko') + (live ? ' live' : '')}>{m.score ? `${m.score.home} - ${m.score.away}` : <KickTime iso={m.kickoff} />}</span>
            <span className={'st' + (live ? ' live' : '')}>{live ? `LIVE · ${m.minute ?? ''}` : done ? 'Full time' : m.state === 'pst' ? 'Postponed' : shortDate(day)}</span>
            {m.ht && done && <span className="st">HT {m.ht.home}-{m.ht.away}</span>}
          </div>
          <div className="sb-team">
            <span className="crest" aria-hidden style={{ background: crestColor(m.away.name) }}>{m.away.code}</span>
            <span className="nm">{m.away.name}</span>
            <FormPills rows={d.form.away} />
          </div>
        </div>
        {banner && <p className={'banner' + (done && main?.result ? ' ' + main.result : '')}>{banner}</p>}
      </section>
      <nav aria-label="On this page" className="jumps">{jumps.map(([href, label]) => <a key={href} href={href}>{label}</a>)}</nav>

      <div className="cols">
        <div className="col-main">
          <section id="markets" className="card msec">
            <h2>{m.home.name} vs {m.away.name} prediction</h2>
            {main ? (
              <p className="sub">{m.home.name} host {m.away.name} in the {L.name} on {longDate(day, false)}, kick-off <KickTime iso={m.kickoff} />. {m.home.name} have taken {hp.toFixed(2)} points per game from their last six matches, {m.away.name} {ap.toFixed(2)}. Our tip: <b>{tipLabel(m, main)}</b> (odds {odds(main.odds)}, {main.chance}% chance). Predicted score: <b>{m.predicted_score}</b>.</p>
            ) : (
              <p className="sub">No tip for this match: one of the teams has fewer than two games in this competition yet{m.matchday && m.matchday <= 2 ? ', and the first two rounds are picked by hand' : ''}. The odds are below.</p>
            )}
            <div className="mk-head" aria-hidden><span className="nm">Market</span><span className="ch">Chance</span><span className="od">Odds</span><span className="tp">Tip</span></div>
            {markets.map(([name, t]) => t && (
              <div key={name} className={'mk-row' + (name === '1X2' && !done ? ' main' : '')}>
                <span className="nm"><b>{name}</b><span>{m.labels[t.market] ?? tipLabel(m, t)}{t.checked_by ? ` · Checked by ${t.checked_by}` : ''}</span></span>
                <span className="ch">{t.chance ? `${t.chance}%` : '–'}</span>
                <span className="od">{odds(t.odds)}</span>
                <span className="tp"><span className={dot(tipShort(t), t.result, 'big')} aria-label={`Tip ${tipLabel(m, t)}${t.result ? ', ' + t.result : ''}`}>{tipShort(t)}</span></span>
              </div>
            ))}
            {m.odds['1X2'] && (
              <div className="oddsgrid" aria-label="1X2 odds and the chance they imply">
                {(['1', 'X', '2'] as const).map((k, i) => {
                  const o = m.odds['1X2']?.[k]
                  return (
                    <div key={k} className={main && covers(main.selection).includes(i) && !done ? 'on' : ''}>
                      <span>{k === '1' ? m.home.name : k === 'X' ? 'Draw' : m.away.name}</span>
                      <b>{o ? `${Math.round(100 / o)}%` : '–'}</b>
                      <small>odds {odds(o)}{m.opening['1X2']?.[k] && m.opening['1X2']?.[k] !== o ? ` · opened ${odds(m.opening['1X2']?.[k])}` : ''}</small>
                    </div>
                  )
                })}
              </div>
            )}
            {main?.note && <p className="note" style={{ marginTop: 12 }}><i aria-hidden>AN</i><span><b>Analyst note{main.checked_by ? ` (${main.checked_by})` : ''}:</b> {main.note}</span></p>}
            <p className="fine">Chance = 100 ÷ the bookmaker&apos;s odds. Tips lock one hour before kick-off and are graded at full time.</p>
          </section>

          {an && (
            <section id="analysis" className="card msec analysis-sec">
              <h2>{an.headline || `Expert analysis: ${m.home.name} vs ${m.away.name}`}</h2>
              {an.analyst && <p className="an-by">By {an.analyst}, FootballPredict analyst</p>}
              {an.summary && <p className="an-sum">{an.summary}</p>}
              {an.body && an.body.split(/(?:\r?\n\s*){2,}/).map((para, i) => <p key={i}>{para}</p>)}
              {(an.key_stats || an.team_news || an.tactical || an.risk_note) && (
                <div className="an-grid">
                  {an.key_stats && <div className="an-box"><h3>Key stats</h3><p>{an.key_stats}</p></div>}
                  {an.team_news && <div className="an-box"><h3>Team news</h3><p>{an.team_news}</p></div>}
                  {an.tactical && <div className="an-box"><h3>Tactical view</h3><p>{an.tactical}</p></div>}
                  {an.risk_note && <div className="an-box risk"><h3>Risk note</h3><p>{an.risk_note}</p></div>}
                </div>
              )}
            </section>
          )}

          <section id="form" className="card msec">
            <h2>Form: last six matches</h2>
            <div className="formblocks">
              {([[m.home, d.form.home, hp], [m.away, d.form.away, ap]] as const).map(([team, rows, p]) => (
                <div key={team.id}>
                  <div className="fb-head"><span className="code-badge sm" aria-hidden>{team.code}</span><h3>{team.name}</h3></div>
                  {rows.length === 0 && <p className="fine">No completed matches in our data yet.</p>}
                  {rows.map((r) => {
                    const home = r.venue === 'H'
                    const [a, b] = r.score.split('-')
                    return (
                      <Link key={r.path + r.date} href={r.path} className="frow">
                        <span className="dt">{shortDate(siteDay(r.date)).slice(4)}</span>
                        <span className={'h' + (home ? ' me' : '')}>{home ? team.name : r.opponent.name}</span>
                        <span className={'sc ' + r.result}>{a} - {b}</span>
                        <span className={'a' + (!home ? ' me' : '')}>{home ? r.opponent.name : team.name}</span>
                      </Link>
                    )
                  })}
                  {rows.length > 0 && <p className="fb-sum">{team.name}: {plural(rows.filter((r) => r.result === 'W').length, 'win')}, {plural(rows.filter((r) => r.result === 'D').length, 'draw')} and {plural(rows.filter((r) => r.result === 'L').length, 'defeat')}, <b>{p.toFixed(2)} points per game</b>.</p>}
                </div>
              ))}
            </div>
          </section>

          {hs && as && (
            <section id="stats" className="card msec">
              <h2>Season stats</h2>
              <p className="sub">{L.name} {m.season ?? ''}: {m.home.name} {hs.played} games, {m.away.name} {as.played}.</p>
              <div className="cmp-head"><span><i style={{ background: '#111111' }} />{m.home.name}</span><span>{m.away.name}<i style={{ background: 'var(--brand)' }} /></span></div>
              <Cmp label="Points per game" a={hs.ppg} b={as.ppg} fmt={(v) => v.toFixed(2)} />
              <Cmp label="Goals scored per game" a={hs.gf_avg} b={as.gf_avg} fmt={(v) => v.toFixed(2)} />
              <Cmp label="Goals conceded per game" a={hs.ga_avg} b={as.ga_avg} fmt={(v) => v.toFixed(2)} />
              <Cmp label="Over 2.5 goals" a={hs.over25_pct} b={as.over25_pct} fmt={(v) => `${v}%`} />
              <Cmp label="Both teams scored" a={hs.btts_pct} b={as.btts_pct} fmt={(v) => `${v}%`} />
              <Cmp label="Clean sheets" a={hs.clean_sheet_pct} b={as.clean_sheet_pct} fmt={(v) => `${v}%`} />
              <h3>Goal averages: {m.home.name} at home, {m.away.name} away</h3>
              <table className="mini-table">
                <thead><tr><th /><th>{m.home.name} home</th><th>{m.away.name} away</th></tr></thead>
                <tbody>
                  <tr><td>Played</td><td>{hs.home.played}</td><td>{as.away.played}</td></tr>
                  <tr><td>Scored per game</td><td>{hs.home.gf_avg.toFixed(2)}</td><td>{as.away.gf_avg.toFixed(2)}</td></tr>
                  <tr><td>Conceded per game</td><td>{hs.home.ga_avg.toFixed(2)}</td><td>{as.away.ga_avg.toFixed(2)}</td></tr>
                  <tr><td>Points per game</td><td>{hs.home.ppg.toFixed(2)}</td><td>{as.away.ppg.toFixed(2)}</td></tr>
                </tbody>
              </table>
              {xgH !== null && xgA !== null && <p className="fb-sum">Expected in this match: {m.home.name} <b>{xgH.toFixed(2)}</b> · {m.away.name} <b>{xgA.toFixed(2)}</b> · about <b>{Math.round(xgH + xgA)}</b> goals. Expected goals here are the average of one side&apos;s scoring and the other side&apos;s conceding in these venues.</p>}
            </section>
          )}

          <section id="h2h" className="card msec">
            <h2>Head to head</h2>
            {h.meetings === 0 ? <p className="sub">No meetings between these teams in our data yet.</p> : (
              <>
                <p className="sub">{h.meetings === 1 ? 'Their only meeting' : `Last ${h.meetings} meetings`} in our data{h.since ? `, since ${shortDate(h.since)} ${h.since.slice(0, 4)}` : ''}.</p>
                <div className="h2h-legend">
                  <span><i style={{ background: '#111111' }} /><b>{m.home.name}</b> {plural(h.home_wins, 'win')}</span>
                  <span><i style={{ background: '#D0D5DD' }} />{plural(h.draws, 'draw')}</span>
                  <span>{plural(h.away_wins, 'win')} <b>{m.away.name}</b><i style={{ background: 'var(--brand)' }} /></span>
                </div>
                <div className="h2h-bar" aria-hidden><span style={{ flex: h.home_wins || 0.001, background: '#111111' }} /><span style={{ flex: h.draws || 0.001, background: '#D0D5DD' }} /><span style={{ flex: h.away_wins || 0.001, background: 'var(--brand)' }} /></div>
                {d.h2h.matches.map((g) => (
                  <Link key={g.path + g.date} href={g.path} className="frow">
                    <span className="dt">{shortDate(siteDay(g.date)).slice(4)} {g.date.slice(2, 4)}</span>
                    <span className="h">{g.home.name}</span>
                    <span className="sc">{g.score.replace('-', ' - ')}</span>
                    <span className="a">{g.away.name}</span>
                  </Link>
                ))}
                <h3>Goals in these meetings</h3>
                <table className="mini-table">
                  <tbody>
                    <tr><td>Over 2.5 goals</td><td>{Math.round(100 * h2hGoals.filter(([a, b]) => a + b >= 3).length / nM)}%</td></tr>
                    <tr><td>Both teams scored</td><td>{Math.round(100 * h2hGoals.filter(([a, b]) => a > 0 && b > 0).length / nM)}%</td></tr>
                    <tr><td>Goals per game</td><td>{(h2hGoals.reduce((s, [a, b]) => s + a + b, 0) / nM).toFixed(2)}</td></tr>
                  </tbody>
                </table>
              </>
            )}
          </section>

          {tableRows.length > 0 && (
            <section id="table" className="card msec">
              <h2>{L.name} table</h2>
              <div className="table-scroll">
                <table className="mini-table">
                  <thead><tr><th>#</th><th style={{ textAlign: 'left' }}>Team</th><th>P</th><th>W</th><th>D</th><th>L</th><th>GD</th><th>Pts</th><th className="desk-only">Form</th></tr></thead>
                  <tbody>
                    {tableRows.map((r) => (
                      <tr key={r.team.id} className={r.highlight ? 'hl' : ''}>
                        <td className="pos">{r.position}</td><td className="team">{r.team.name}</td><td>{r.played}</td><td>{r.won}</td><td>{r.drawn}</td><td>{r.lost}</td>
                        <td>{r.gd > 0 ? `+${r.gd}` : r.gd}</td><td><b>{r.points}</b></td>
                        <td className="desk-only"><span className="formpills" style={{ justifyContent: 'flex-end' }}>{(r.form ?? '').split('').slice(-5).map((x, i) => <span key={i} className={'fp ' + x}>{x}</span>)}</span></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {hs && as && <p className="fb-sum">{hs.position < as.position ? m.home.name : m.away.name} sit {words(Math.abs(hs.position - as.position))} {Math.abs(hs.position - as.position) === 1 ? 'place' : 'places'} above {hs.position < as.position ? m.away.name : m.home.name}, {Math.abs(hs.points - as.points) === 0 ? 'level on points' : `with a ${Math.abs(hs.points - as.points)}-point lead`}.</p>}
              <p className="fine"><Link href={L.stats_path}>{L.name} statistics</Link> · <Link href={L.path}>{L.name} predictions</Link></p>
            </section>
          )}

          {preview.length > 0 && (
            <section id="preview" className="card msec">
              <h2>Match preview</h2>
              {preview.map((p, i) => <p key={i} style={{ margin: '8px 0 0', color: 'var(--body)' }}>{p}</p>)}
              <p className="fine">Written from the data on this page: league form, home and away records and head-to-head.</p>
            </section>
          )}

          <section id="faq" className="card msec prose" style={{ marginTop: 0 }}>
            <div>
              <h2>{m.home.name} vs {m.away.name}: questions</h2>
              {main && (
                <details open>
                  <summary>Who will win {m.home.name} vs {m.away.name}?</summary>
                  <p>Our tip is {tipLabel(m, main)}, at odds of {odds(main.odds)}: {stronger} have the better recent form ({Math.max(hp, ap).toFixed(2)} vs {Math.min(hp, ap).toFixed(2)} points per game over the last six).</p>
                </details>
              )}
              {m.predicted_score && (
                <details>
                  <summary>What is the correct score prediction for {m.home.name} vs {m.away.name}?</summary>
                  <p>Our predicted score is {m.home.name} {m.predicted_score} {m.away.name}.</p>
                </details>
              )}
              <details>
                <summary>What time is {m.home.name} vs {m.away.name}?</summary>
                <p>Kick-off is {timeIn(m.kickoff)} Lagos time (WAT) on {longDate(day)}.{m.stadium ? ` The match is at ${m.stadium}.` : ''}</p>
              </details>
            </div>
          </section>
        </div>

        <aside className="col-right">
          {trends.length > 0 && (
            <section className="card aside-card" aria-labelledby="trends-h">
              <h2 id="trends-h">Match trends</h2>
              {trends.map((t, i) => <div key={i} className="trend-li"><i aria-hidden /><span>{t}</span></div>)}
              <Link href="/trends" className="lk" style={{ display: 'flex', justifyContent: 'space-between', minHeight: 44, alignItems: 'center', borderTop: '1px solid var(--line2)', fontWeight: 600, textDecoration: 'none' }}>More trends and streaks<span aria-hidden>›</span></Link>
            </section>
          )}
          {d.league_stats && (
            <section className="card aside-card">
              <h2>{L.name} this season</h2>
              <table className="hit-table"><tbody>
                <tr><td>Goals per game</td><td className="r">{d.league_stats.goals_avg.toFixed(2)}</td></tr>
                <tr><td>Over 2.5 goals</td><td className="r">{d.league_stats.over25_pct}%</td></tr>
                <tr><td>Both teams scored</td><td className="r">{d.league_stats.btts_pct}%</td></tr>
                <tr><td>Home / draw / away</td><td className="r">{d.league_stats.home_win_pct} / {d.league_stats.draw_pct} / {d.league_stats.away_win_pct}%</td></tr>
              </tbody></table>
            </section>
          )}
          {d.more.length > 0 && (
            <section className="card aside-card more-matches">
              <h2>More {L.name} matches</h2>
              {d.more.map((x) => (
                <Link key={x.id} href={x.path}>
                  <span className={'w' + (isLive(x) ? ' live' : '')}>{x.state === 'up' ? <KickTime iso={x.kickoff} /> : x.score ? `${x.score.home}-${x.score.away}` : x.minute}</span>
                  <span className="m">{matchName(x)}</span>
                  {x.tips.MAIN && <span className={dot(x.tips.MAIN.selection, x.tips.MAIN.result)}>{x.tips.MAIN.selection}</span>}
                </Link>
              ))}
              <Link href={L.path} style={{ fontWeight: 700 }}>All {L.name} predictions ›</Link>
            </section>
          )}
        </aside>
      </div>
    </main>
  )
}
