'use client'
import Link from 'next/link'
import { useState } from 'react'
import { dayText, timeText, useVisitorTz } from './KickTime'
import type { Base } from '@/lib/types'

/* The Statistics page (design: Stats): top trends today, trend lists with each
   team's next match, league trends this season and how streaks are counted. */

type Scope = 'all' | 'home' | 'away'
type Run = [number, string[]]
export interface StreakRow { team: string; all: Run; home: Run; away: Run }
interface Next {
  path: string; home: string; away: string; at_home: boolean; kickoff: string
  day: 'today' | 'tomorrow' | 'later'; odds: (number | null)[]; tip: string | null; tip_odds: number | null
}
interface TeamInfo { name: string; code: string; league: string; league_path: string; next: Next | null }
interface TopTrend { kind: string; cat: string; title: string; pills: string[]; opponent: string; at_home: boolean; kickoff: string; path: string; tip: string | null; odds: number | null }
interface LeagueTrend { code: string; name: string; path: string; games: number; goals: number; over: number; btts: number; home: number; draw: number; away: number }
export interface StatsData extends Base {
  top: TopTrend[]
  teams: Record<string, TeamInfo>
  cats: Record<string, StreakRow[]>
  leagues: LeagueTrend[]
}

/** The design's trend lists: label, unit, short unit, description, pill kind. */
const CATS: [string, string, string, string, string, string][] = [
  ['wins', 'Winning streaks', 'wins in a row', 'wins', 'Teams that have won their most recent league games in a row.', 'result'],
  ['unbeaten', 'Unbeaten', 'games unbeaten', 'unbeaten', 'Teams that have not lost a league game for a while.', 'result'],
  ['losing', 'Losing streaks', 'defeats in a row', 'defeats', 'Teams that have lost their most recent league games in a row.', 'result'],
  ['winless', 'Without a win', 'games without a win', 'no win', 'Teams still waiting for a league win.', 'result'],
  ['over', 'Over 2.5 goals', 'games in a row with 3+ goals', 'in a row', 'Teams whose league games keep ending with three goals or more.', 'over'],
  ['btts', 'Both teams score', 'games in a row with both teams scoring', 'in a row', 'Teams whose league games keep seeing goals at both ends.', 'yes'],
  ['clean', 'Clean sheets', 'games in a row without conceding', 'in a row', 'Teams that have kept their opponents off the scoresheet.', 'zero'],
  ['fts', 'Failed to score', 'games in a row without scoring', 'in a row', 'Teams that have not found the net lately.', 'zero'],
]

/** A pill's colour: a win, a loss, a hit for the trend, or neither. */
function pillClass(kind: string, v: string): string {
  if (kind === 'result') return v === 'W' ? 'good' : v === 'L' ? 'bad' : ''
  if (kind === 'over') return Number(v) >= 3 ? 'hit' : ''
  if (kind === 'yes') return v === 'Y' ? 'hit' : ''
  return v === '0' ? 'hit' : ''
}

export function Pills({ kind, list, gap = 3 }: { kind: string; list: string[]; gap?: number }) {
  return (
    <span aria-hidden="true" className="st-pills" style={{ gap }}>
      {list.map((v, i) => <span key={i} className={'st-pill ' + pillClass(kind, v)}>{v}</span>)}
    </span>
  )
}

export function TipCircle({ tip, size = 34, label }: { tip: string | null; size?: number; label?: string }) {
  const t = tip ?? '–'
  return <span role="img" aria-label={label ?? (tip ? `Our tip ${tip}` : 'No tip yet')} className={'st-tip' + (t.length > 1 ? ' long' : '')} style={{ width: size, height: size }}>{t}</span>
}

const ChevronDown = () => <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#111111" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>

export function Picker({ label, value, onChange, options, className }: { label: string; value: string; onChange: (v: string) => void; options: [string, string][]; className?: string }) {
  return (
    <label className={'st-sel ' + (className ?? '')}>
      <span className="sr-only">{label}</span>
      <select value={value} onChange={(e) => onChange(e.target.value)}>
        {options.map(([v, t]) => <option key={v} value={v}>{t}</option>)}
      </select>
      <ChevronDown />
    </label>
  )
}

export default function StatsView({ d }: { d: StatsData }) {
  const tz = useVisitorTz()
  const [cat, setCat] = useState('wins')
  const [scope, setScope] = useState<Scope>('all')
  const [league, setLeague] = useState('all')
  const [day, setDay] = useState('all')
  const [shown, setShown] = useState(20)
  const def = CATS.find((c) => c[0] === cat) ?? CATS[0]
  const [, label, unit, short, desc, kind] = def

  const scoped = (d.cats[cat] ?? [])
    .map((r) => ({ key: r.team, run: r[scope] }))
    .filter((x) => x.run[0] >= 2 && d.teams[x.key] && (day === 'all' || d.teams[x.key].next?.day === day))
  const all = scoped.filter((x) => league === 'all' || d.teams[x.key].code === league).sort((a, b) => b.run[0] - a.run[0])
  const rows = all.slice(0, shown)
  const left = all.length - rows.length
  const reset = () => setShown(20)

  // leagues in the trend lists, for the select and the phone chips
  const leagueNames = new Map<string, string>()
  for (const l of d.leagues) leagueNames.set(l.code, l.name)
  for (const t of Object.values(d.teams)) if (!leagueNames.has(t.code)) leagueNames.set(t.code, t.league)
  const chips = [...leagueNames.entries()].map(([code, name]) => ({ code, name, n: scoped.filter((x) => d.teams[x.key].code === code).length }))
    .filter((l) => l.n > 0 || l.code === league)

  const when = (n: Next) => `${dayText(n.kickoff, tz, d.today, true)} · ${timeText(n.kickoff, tz)}`
  const topNext = (t: TopTrend) => `${t.at_home ? 'v' : 'at'} ${t.opponent} · ${dayText(t.kickoff, tz, d.today)} ${timeText(t.kickoff, tz)}`

  // league trends: the highest value in each column from goals a game onwards is highlighted
  const LT = d.leagues
  const cols: [keyof LeagueTrend, string, string, boolean][] = [
    ['name', 'League', 'League', true], ['games', 'Games', '', false], ['goals', 'Goals a game', '', false], ['over', 'Over 2.5', 'O 2.5', true],
    ['btts', 'Both scored', 'BTTS', true], ['home', 'Home wins', 'Home', true], ['draw', 'Draws', 'Draw', true], ['away', 'Away wins', 'Away', true],
  ]
  const max = (k: keyof LeagueTrend) => Math.max(...LT.map((r) => Number(r[k])))
  const cell = (r: LeagueTrend, k: keyof LeagueTrend) => k === 'name' ? r.name : k === 'goals' ? r.goals.toFixed(2) : k === 'games' ? String(r.games) : `${r[k]}%`

  return (
    <>
      {d.top.length > 0 && (
        <section aria-labelledby="top-trends-h" className="st-top">
          <div className="st-top-h">
            <h2 id="top-trends-h">Top trends today</h2>
            <Link href="/trends" className="st-more-link">View all trends<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg></Link>
          </div>
          <div className="st-top-grid">
            {d.top.map((t) => (
              <Link key={t.cat} href={t.path} className="st-tcard" aria-label={`${t.title}. Next: ${topNext(t)}. Our tip ${t.tip ?? '–'} at ${t.odds?.toFixed(2) ?? '–'}.`}>
                <span className="k">{t.kind}</span>
                <span className="t">{t.title}</span>
                <Pills kind={t.cat === 'btts' ? 'yes' : 'result'} list={t.pills} gap={4} />
                <span className="f">
                  <span className="n">{topNext(t)}</span>
                  <span className="tp">{t.tip ?? '–'}</span>
                  <span className="o">{t.odds?.toFixed(2) ?? '–'}</span>
                </span>
              </Link>
            ))}
          </div>
        </section>
      )}

      <div role="group" aria-label="Trend type" className="st-cats">
        {CATS.map(([k, l]) => (
          <button key={k} type="button" aria-pressed={k === cat} onClick={() => { setCat(k); setLeague('all'); reset() }}>{l}</button>
        ))}
      </div>
      <div role="group" aria-label="League" className="st-lchips phone-flex">
        {chips.map((l) => (
          <button key={l.code} type="button" aria-pressed={league === l.code} onClick={() => { setLeague(league === l.code ? 'all' : l.code); reset() }}>
            <span aria-hidden="true" className="code-badge sm">{l.code}</span>{l.name} <span className="n">{l.n}</span>
          </button>
        ))}
      </div>

      <div className="st-body">
        <section className="st-card st-list">
          <div className="st-list-h">
            <div className="tt">
              <h2>{label}</h2>
              <p>{desc}</p>
            </div>
            <div role="group" aria-label="Filter streaks" className="st-pick">
              <Picker className="pk-day" label="Day of next match" value={day} onChange={(v) => { setDay(v); reset() }} options={[['all', 'All days'], ['today', 'Today'], ['tomorrow', 'Tomorrow']]} />
              <Picker className="pk-lg" label="League" value={league} onChange={(v) => { setLeague(v); reset() }} options={[['all', 'All leagues'], ...[...leagueNames.entries()]]} />
              <Picker className="pk-sc" label="Games counted" value={scope} onChange={(v) => { setScope(v as Scope); reset() }} options={[['all', 'All matches'], ['home', 'Home'], ['away', 'Away']]} />
            </div>
          </div>
          <div aria-hidden="true" className="st-rh desk-flex">
            <span className="c-team">Team</span><span className="c-run">Run</span><span className="c-next">Next match</span>
            <span className="c-odds"><span>1</span><span>X</span><span>2</span></span><span className="c-tip">Tip</span>
          </div>
          {rows.map(({ key, run }) => {
            const t = d.teams[key]
            const n = t.next
            const side = n ? (n.at_home ? 0 : 2) : -1
            const aria = `${t.name}, ${run[0]} ${unit}. ` + (n ? `Next: ${n.home} v ${n.away}, ${when(n)}. Our tip ${n.tip ?? '–'}.` : 'No match fixed yet.')
            const count = <span className="st-count"><b>{run[0]}</b><small>{short}</small></span>
            return (
              <Link key={key} href={n?.path ?? t.league_path} aria-label={aria} className="st-row">
                <span className="c-team">
                  <span aria-hidden="true" className="code-badge">{t.code}</span>
                  <span className="nm"><b>{t.name}</b><small>{t.league}</small></span>
                  <span className="phone-only st-count-m">{count}</span>
                </span>
                <span className="c-run">
                  <span className="desk-only st-count-d">{count}</span>
                  <Pills kind={kind} list={run[1]} />
                </span>
                <span className="c-next">
                  {n ? (
                    <>
                      <span className="mt"><span className={n.at_home ? 'me' : 'op'}>{n.home}</span> – <span className={n.at_home ? 'op' : 'me'}>{n.away}</span></span>
                      <span className="wh">{when(n)}</span>
                    </>
                  ) : <span className="wh">No match fixed yet</span>}
                </span>
                <span className="c-odds">
                  {[0, 1, 2].map((i) => <span key={i} className={i === side ? 'on' : ''}>{n?.odds[i]?.toFixed(2) ?? '–'}</span>)}
                </span>
                <TipCircle tip={n?.tip ?? null} />
              </Link>
            )
          })}
          {all.length === 0 && <p className="st-none">No teams match these filters right now. Try another day, league or trend.</p>}
          {left > 0 && (
            <div className="st-showmore">
              <button type="button" onClick={() => setShown(shown + 20)}>Show more ({left} more)<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></button>
              <span>Showing {rows.length} of {all.length} teams</span>
            </div>
          )}
        </section>

        {LT.length > 0 && (
          <section className="st-card st-pad st-lt">
            <h2>League trends this season</h2>
            <p className="sub">Share of games in each league. Highest in each column highlighted.</p>
            <div aria-hidden="true" className="st-lt-h">
              {cols.map(([k, l, m, onPhone]) => <span key={k} className={(k === 'name' ? 'nm' : 'v') + (onPhone ? '' : ' desk-only')}><span className="desk-only">{l}</span><span className="phone-only">{m}</span></span>)}
            </div>
            <table className="sr-only">
              <caption>League trends this season</caption>
              <thead><tr>{cols.map(([k, l]) => <th key={k} scope="col">{l}</th>)}</tr></thead>
              <tbody>{LT.map((r) => <tr key={r.code}>{cols.map(([k]) => <td key={k}>{cell(r, k)}</td>)}</tr>)}</tbody>
            </table>
            {LT.map((r) => (
              <div key={r.code} aria-hidden="true" className="st-lt-r">
                {cols.map(([k, , , onPhone]) => {
                  const top = k !== 'name' && k !== 'games' && Number(r[k]) === max(k)
                  return <span key={k} className={(k === 'name' ? 'nm' : 'v') + (top ? ' top' : '') + (onPhone ? '' : ' desk-only')}>{cell(r, k)}</span>
                })}
              </div>
            ))}
          </section>
        )}

        <section className="st-card st-pad st-prose">
          <h2>How we count streaks</h2>
          <p>Streaks count league games only, newest first, and end the moment the run breaks: a draw ends a winning streak but not an unbeaten run. Home and Away count only games at that venue.</p>
          <p>A long run is not a promise. Our tip for each match comes from our model and an analyst check, and is the same tip you see on the match page.</p>
        </section>
      </div>
    </>
  )
}
