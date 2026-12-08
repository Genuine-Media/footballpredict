import Link from 'next/link'
import { notFound } from 'next/navigation'
import { api } from '@/lib/api'
import { longDate, odds, shortDate, siteDay, SITE_URL } from '@/lib/format'
import { breadcrumbs, JsonLd, meta, OG_IMAGE } from '@/lib/seo'
import { covers, isLive, tipLabel } from '@/lib/tips'
import type { Analysis, Base, Card, League, LeagueStats, StatLine, Tip } from '@/lib/types'
import { FormBlocks, HeadToHead, LeagueTable, type H2HRow, type ResultRow, type TableRow } from '@/components/MatchSections'
import KickTime from '@/components/KickTime'
import { Arrow } from '@/components/Icons'
import { LeagueBadge } from '@/components/LeagueBadge'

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
  page: PageData
}

interface Fig { n: number; ppg: number; gf: number; ga: number; btts: number; over: number; cs: number }
interface PageData {
  round: number | null; venue: string | null; season: string | null; competition: string
  results: { home: ResultRow[]; away: ResultRow[] }
  season_stats: { home: Fig; away: Fig }
  venues: { home: Fig; away: Fig }
  h2h: H2HRow[]
  tables: Record<'all' | 'home' | 'away', TableRow[]>
  trends: string[]
  preview: string[]
  article?: string | null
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

const f2 = (v: number) => v.toFixed(2)
const ppgOf = (rows: ResultRow[]) => rows.length ? rows.reduce((p, r) => p + (r.result === 'W' ? 3 : r.result === 'D' ? 1 : 0), 0) / rows.length : 0

/** A double-chance tip shown as its likelier straight side (1X2 row). */
function straight(m: Card, t: Tip): Tip {
  if (t.selection.length !== 2) return t
  const keys = ['1', 'X', '2']
  const cov = covers(t.selection)
  const best = cov.reduce((b, i) => ((m.odds['1X2']?.[keys[i]] ?? 99) < (m.odds['1X2']?.[keys[b]] ?? 99) ? i : b), cov[0])
  const sel = keys[best]
  const price = m.odds['1X2']?.[sel] ?? null
  const outcome = m.score ? (m.score.home > m.score.away ? '1' : m.score.home === m.score.away ? 'X' : '2') : null
  return { ...t, market: 'MAIN', selection: sel, odds: price, chance: price ? Math.round(100 / price) : t.chance, result: m.state === 'ft' && outcome ? (outcome === sel ? 'won' : 'lost') : null }
}

function pickName(m: Card, t: Tip, market: string): string {
  const h = m.home.name, a = m.away.name, s = t.selection
  if (market === '1X2') return `${({ '1': `${h} to win`, '2': `${a} to win`, X: 'Draw', '1X': `${h} or draw`, X2: `${a} or draw`, '12': `${h} or ${a}` } as Record<string, string>)[s] ?? s} (${s})`
  if (market === 'Double chance') return `${s === '1X' ? `${h} or draw` : s === 'X2' ? `${a} or draw` : `${h} or ${a}`} (${s})`
  if (market === 'Over/Under 2.5') return s === 'O' ? 'Over 2.5 goals' : 'Under 2.5 goals'
  if (market === 'Both teams to score') return s === 'GG' ? 'Yes (GG)' : 'No (NG)'
  return `${h} ${s} ${a}`
}

function circle(text: string, result: Tip['result'], big = false) {
  const len = text.length > 2 ? ' l3' : text.length > 1 ? ' l2' : ''
  return 'mv-circle' + len + (big ? ' big' : '') + (result ? ' ' + result : '')
}

export default async function MatchPage({ params }: Props) {
  const d = await load(await params)
  const m = d.match
  const L = d.league
  const P = d.page
  const day = siteDay(m.kickoff)
  const live = isLive(m)
  const done = m.state === 'ft'
  // the main tip as given (1X2 row, result banner); its likelier straight side answers "Who will win?"
  const tip = m.tips.MAIN
  const main = tip ? straight(m, tip) : undefined
  const an = m.analysis
  const H = m.home.name, A = m.away.name

  const markets: [string, Tip | undefined][] = [
    ['1X2', tip], ['Double chance', m.tips.DC], ['Over/Under 2.5', m.tips.OU25], ['Both teams to score', m.tips.BTTS], ['Correct score', m.tips.CS],
  ]
  const lock = new Date(new Date(m.kickoff).getTime() - 3600_000).toISOString()
  const banner = live
    ? <>Live score updates during the match. Our tips were locked at <KickTime iso={lock} />.</>
    : done && m.score
      ? <>Final score {m.score.home}-{m.score.away}.{main ? ` Our pick (${tip?.selection}) ${tip?.result === 'won' ? 'won' : tip?.result === 'lost' ? 'lost' : 'is being graded'}.` : ''}{m.grading_note ? ` ${m.grading_note}` : ''}</>
      : m.state === 'pst' ? <>This match was postponed or abandoned. Its tips are void and leave our record.</> : null

  const last5 = (rows: ResultRow[]) => rows.filter((r) => r.same).slice(0, 5)
  const pills = (rows: ResultRow[], name: string) => {
    const l = last5(rows)
    return <span className="mv-pills" role="img" aria-label={`${name} last 5 league games, newest first: ${l.map((r) => r.result).join(', ')}`}>{l.map((r, i) => <span key={i} className={'tp ' + (r.result === 'W' ? 'good' : r.result === 'L' ? 'bad' : '')}>{r.result}</span>)}</span>
  }
  const hColor = crestColor(H), aColor = crestColor(A)
  const ss = P.season_stats
  const stats: [string, number, number, boolean][] = [
    ['Points per game', ss.home.ppg, ss.away.ppg, false], ['Goals scored per game', ss.home.gf, ss.away.gf, false], ['Goals conceded per game', ss.home.ga, ss.away.ga, false],
    ['Both teams scored', ss.home.btts, ss.away.btts, true], ['Over 2.5 goals', ss.home.over, ss.away.over, true], ['Clean sheets', ss.home.cs, ss.away.cs, true],
  ]
  const vh = P.venues.home, va = P.venues.away
  const expH = (vh.gf + va.ga) / 2, expA = (vh.ga + va.gf) / 2
  const formH = ppgOf(P.results.home.slice(0, 6)), formA = ppgOf(P.results.away.slice(0, 6))
  const winWord = (t: Tip) => t.selection === '1' ? `a ${H} win (1)` : t.selection === '2' ? `a ${A} win (2)` : 'a draw (X)'
  const better = formH >= formA ? H : A
  const jumps: [string, string][] = [['#pred', 'Prediction'], ['#markets', 'odds'], ['#form', 'Form'], ['#stats', 'Stats'], ['#h2h', 'Head to head'], ['#table', 'Table'], ['#preview', 'Preview'], ['#news', 'Team news'], ['#faq', 'FAQ']]
  const previewText = an?.body || an?.summary ? (an.body || an.summary || '').split(/(?:\r?\n\s*){2,}/).filter(Boolean) : P.preview

  return (
    <main className="wrap mv">
      <JsonLd data={[
        breadcrumbs([['Home', '/'], [L.name, L.path], [`${H} vs ${A}`, d.canonical]]),
        {
          '@context': 'https://schema.org', '@type': 'SportsEvent', name: `${H} vs ${A}`, startDate: m.kickoff, sport: 'Football',
          eventStatus: m.state === 'pst' ? 'https://schema.org/EventPostponed' : 'https://schema.org/EventScheduled',
          homeTeam: { '@type': 'SportsTeam', name: H }, awayTeam: { '@type': 'SportsTeam', name: A },
          superEvent: { '@type': 'SportsEvent', name: `${L.country} ${L.name}` },
          location: m.stadium ? { '@type': 'Place', name: m.stadium } : undefined, url: `${SITE_URL}${d.canonical}`, image: [OG_IMAGE.url],
        },
      ]} />
      <h1 className="sr-only">{H} vs {A} Prediction – {L.name}, {longDate(day, false)}</h1>
      <section id="pred" className="mv-hero" aria-label="Scoreboard">
        <div className="meta">
          <span className="l"><LeagueBadge code={L.code} className="b" /><span className="t">{L.name}{P.round ? ` · Round ${P.round}` : ''}</span></span>
          <span className="r">{P.venue ?? ''}</span>
        </div>
        <div className="grid">
          <div className="tm">
            <span className="mv-crest" aria-hidden style={{ background: hColor }}>{m.home.code}</span>
            <span className="nm">{H}</span>
            {pills(P.results.home, H)}
          </div>
          <div className="mid">
            <span className={'main' + (m.score ? ' sc' : '') + (live ? ' live' : '')}>{m.score ? `${m.score.home} - ${m.score.away}` : <KickTime iso={m.kickoff} />}</span>
            <span className={'top' + (live ? ' live' : '')}>{live ? `LIVE · ${m.minute ?? ''}` : done ? 'Full time' : m.state === 'pst' ? 'Postponed' : shortDate(day)}</span>
            <span className="sub"><br /></span>
          </div>
          <div className="tm">
            <span className="mv-crest" aria-hidden style={{ background: aColor }}>{m.away.code}</span>
            <span className="nm">{A}</span>
            {pills(P.results.away, A)}
          </div>
        </div>
        {banner && <p className={'mv-banner' + (done ? ' done' : '')}>{banner}</p>}
      </section>

      <nav aria-label="On this page" className="mv-jumps">{jumps.map(([href, label]) => <a key={href} href={href}>{label}</a>)}</nav>

      <div className="mv-cols">
        <div className="mv-main">
          <section id="markets" className="mv-card">
            <h2 style={{ margin: '0 0 6px' }}>Betting Tips &amp; Predictions</h2>
            <div className="mv-mhead" aria-hidden><span className="n">Market</span><span className="c">Chance</span><span className="o">Odds</span><span className="t">Tip</span></div>
            {markets.map(([name, t]) => {
              if (!t) return null
              const res = done ? t.result : null
              const chance = t.chance ?? (t.odds ? Math.round(100 / t.odds) : null)
              return (
                <div key={name} className={'mv-mrow' + (name === '1X2' && !done ? ' main' : '')}>
                  <span className="n"><b>{name}</b><span>{pickName(m, t, name)}</span></span>
                  <span className="c">{chance != null ? `${chance}%` : '–'}</span>
                  <span className="o">{odds(t.odds)}</span>
                  <span className="t"><span role="img" aria-label={`Tip ${pickName(m, t, name)}${res ? ', ' + res : ''}`} className={circle(t.selection, res, true)}>{t.selection}</span></span>
                </div>
              )
            })}
            <div className="mv-mfoot" />
          </section>

          <section id="form" className="mv-card">
            <FormBlocks competition={P.competition} teams={[
              { code: m.home.code ?? H.slice(0, 3).toUpperCase(), name: H, color: hColor, rows: P.results.home },
              { code: m.away.code ?? A.slice(0, 3).toUpperCase(), name: A, color: aColor, rows: P.results.away },
            ]} />
          </section>

          {(ss.home.n > 0 || ss.away.n > 0) && (
            <section id="stats" className="mv-card">
              <h2>Season stats</h2>
              <p className="mv-note">{P.competition}, {ss.home.n === ss.away.n ? `all ${ss.home.n} games each.` : `${H} ${ss.home.n} games, ${A} ${ss.away.n}.`}</p>
              <div className="mv-legend"><span><i style={{ background: '#111111' }} />{H}</span><span>{A}<i className="brand" /></span></div>
              {stats.map(([label, a, b, pc]) => {
                const sum = a + b || 1
                return (
                  <div key={label} className="mv-stat">
                    <div className="tx"><b>{pc ? `${a}%` : f2(a)}</b><span>{label}</span><b>{pc ? `${b}%` : f2(b)}</b></div>
                    <div className="bars" aria-hidden><span style={{ flex: `${(a / sum).toFixed(3)} 1 0` }} /><span className="brand" style={{ flex: `${(b / sum).toFixed(3)} 1 0` }} /></div>
                  </div>
                )
              })}
              <h3 className="mv-h3" style={{ margin: '22px 0 4px' }}>Goal averages: {H} at home, {A} away</h3>
              <div className="mv-avg">
                <div className="hd" aria-hidden><span /><span>{H} home</span><span>{A} away</span></div>
                {([['Games', String(vh.n), String(va.n)], ['Goals scored a game', f2(vh.gf), f2(va.gf)], ['Goals conceded a game', f2(vh.ga), f2(va.ga)], ['Total goals a game', f2(vh.gf + vh.ga), f2(va.gf + va.ga)]] as const).map(([l, a, b]) => (
                  <div key={l} className="rw"><span>{l}</span><span>{a}</span><span>{b}</span></div>
                ))}
                <div className="exp"><span style={{ fontWeight: 700 }}>Expected in this match</span><span>{H} <strong>{f2(expH)}</strong> · {A} <strong>{f2(expA)}</strong> · <strong>{f2(expH + expA)}</strong> goals</span></div>
              </div>
              <p className="mv-note sm">Expected goals here are the average of one side&apos;s scoring and the other side&apos;s conceding in these venues.</p>
            </section>
          )}

          <section id="h2h" className="mv-card">
            <h2>Head to head</h2>
            <p className="mv-note">{P.h2h.length ? `Last ${P.h2h.length} ${P.h2h.length === 1 ? 'meeting' : 'meetings'} in all competitions.` : 'No meetings between these sides in our data yet.'}</p>
            {P.h2h.length > 0 && <HeadToHead rows={P.h2h} homeId={m.home.id} home={H} away={A} />}
          </section>

          {P.tables.all.length > 0 && (
            <section id="table" className="mv-card">
              <LeagueTable name={L.name} tables={P.tables} ids={[m.home.id, m.away.id]} />
            </section>
          )}

          <section id="preview" className="mv-card">
            <h2>Match preview</h2>
            {previewText.length ? previewText.map((t, i) => <p key={i} className="mv-p">{t}</p>) : <p className="mv-p">The preview appears once both sides have played at home and away this season.</p>}
            {P.article && <Link href={P.article} className="mv-read">Read our full preview<Arrow size={16} /></Link>}
          </section>

          <section id="news" className="mv-card">
            <h2>Team news</h2>
            {an?.team_news ? <p className="mv-p">{an.team_news}</p> : (
              <div className="mv-news">
                <div><div className="t">{H}</div><div className="rw"><span>No injury news yet</span></div></div>
                <div><div className="t">{A}</div><div className="rw"><span>No injury news yet</span></div></div>
              </div>
            )}
            <p className="mv-note sm" style={{ marginTop: 10 }}>Confirmed line-ups appear about an hour before kick-off.</p>
          </section>

          <section id="faq" className="mv-card">
            <h2 style={{ margin: '0 0 4px' }}>{H} vs {A}: questions</h2>
            {main && (
              <details open className="mv-faq">
                <summary>Who will win {H} vs {A}?</summary>
                <p>Our prediction is {winWord(main)}, at odds of {odds(main.odds)}: {main.selection === 'X' || (main.selection === '1') === (better === H)
                  ? <>{better} have the better recent form ({f2(Math.max(formH, formA))} vs {f2(Math.min(formH, formA))} points per game over the last six).</>
                  : <>{better} have the better recent form ({f2(Math.max(formH, formA))} vs {f2(Math.min(formH, formA))} points per game over the last six), but the odds favour {main.selection === '1' ? H : A}.</>}</p>
              </details>
            )}
            {m.predicted_score && (
              <details className="mv-faq">
                <summary>What is the correct score prediction for {H} vs {A}?</summary>
                <p>Our predicted score is {H} {m.predicted_score} {A}.</p>
              </details>
            )}
            <details className="mv-faq last">
              <summary>What time is {H} vs {A}?</summary>
              <p>Kick-off is <KickTime iso={m.kickoff} /> (your local time) on {longDate(day)}{m.stadium ? ` at ${m.stadium}` : ''}.</p>
            </details>
          </section>
        </div>

        <aside className="mv-side">
          <section className="mv-card" aria-labelledby="trends-h">
            <h2 id="trends-h" style={{ margin: '0 0 4px', fontSize: 16 }}>Match trends</h2>
            {P.trends.map((t, i) => <div key={i} className="mv-trend"><i aria-hidden /><span>{t}</span></div>)}
            <Link href="/trends" className="mv-link">More trends and streaks<Arrow size={16} /></Link>
          </section>
        </aside>
      </div>
    </main>
  )
}
