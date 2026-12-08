'use client'
import Link from 'next/link'
import { useState } from 'react'
import KickTime from './KickTime'
import { Picker, TipCircle } from './StatsView'
import type { Base } from '@/lib/types'
import { LeagueBadge } from './LeagueBadge'

/* The Trends page (design: Trends): each match's stand-out trends by day,
   the pick the trends point to and our tip. */

interface TrendLine { stat: string; text: string; type: 'result' | 'goals' | 'btts' | 'cs'; tag: string }
interface TrendMatch {
  day: string; kickoff: string; live: string | null; league: { code: string; name: string }
  home: string; away: string; path: string; tip: string | null; pick: string | null; pick_odds: number | null; trends: TrendLine[]
}
export interface TrendsData extends Base {
  dates: { date: string; key: 'today' | 'tomorrow' | 'later'; label: string }[]
  matches: TrendMatch[]
}

const MARKETS: [string, string][] = [['all', 'All trends'], ['result', 'Results (1X2)'], ['goals', 'Goals (Over/Under)'], ['btts', 'Both teams score'], ['cs', 'Clean sheets']]

export default function TrendsView({ d }: { d: TrendsData }) {
  const todayDate = d.dates.find((x) => x.key === 'today')?.date
  const tomorrowDate = d.dates.find((x) => x.key === 'tomorrow')?.date
  const [league, setLeague] = useState('all')
  const [market, setMarket] = useState('all')
  const [shown, setShown] = useState(20)
  const fit = (m: TrendMatch) => (league === 'all' || m.league.code === league) && (market === 'all' || m.trends.some((t) => t.type === market))
  const inDay = (m: TrendMatch, day: string) => day === 'all' || m.day === (day === 'today' ? todayDate : tomorrowDate)
  const countFor = (day: string) => d.matches.filter((m) => inDay(m, day) && fit(m)).length
  const [day, setDay] = useState(() => (d.matches.some((m) => m.day === todayDate) ? 'today' : 'all'))

  const matching = d.matches.filter((m) => inDay(m, day) && fit(m))
  const visible = matching.slice(0, shown)
  const left = matching.length - visible.length
  const lines = (m: TrendMatch) => m.trends.filter((t) => market === 'all' || t.type === market)
  const trendCount = matching.reduce((a, m) => a + lines(m).length, 0)
  const groups = d.dates.map((x) => ({ ...x, cards: visible.filter((m) => m.day === x.date) })).filter((g) => g.cards.length > 0)
  const reset = () => setShown(20)

  const leagues = new Map<string, string>()
  for (const m of d.matches) leagues.set(m.league.code, m.league.name)

  return (
    <>
      <div role="group" aria-label="Day" className="st-cats tr-days">
        {([['today', 'Today'], ['tomorrow', 'Tomorrow'], ['all', 'All']] as const).map(([k, l]) => (
          <button key={k} type="button" aria-pressed={k === day} onClick={() => { setDay(k); reset() }}>{l}<span className="n">{countFor(k)}</span></button>
        ))}
      </div>

      <div className="tr-bar">
        <p>{matching.length} {matching.length === 1 ? 'match' : 'matches'} · {trendCount} trends</p>
        <div role="group" aria-label="Filter trends" className="st-pick tr-pick">
          <Picker className="pk-lg" label="League" value={league} onChange={(v) => { setLeague(v); reset() }} options={[['all', 'All leagues'], ...leagues.entries()]} />
          <Picker className="pk-mk" label="Trend type" value={market} onChange={(v) => { setMarket(v); reset() }} options={MARKETS} />
        </div>
      </div>

      {groups.map((g) => (
        <section key={g.date} className="tr-group">
          <h2>{g.label}</h2>
          <div className="tr-grid">
            {g.cards.map((m) => (
              <article key={m.path} className="tr-card">
                <div className="tr-meta">
                  {m.live ? <span className="lv">LIVE {m.live}</span> : <span className="tm"><KickTime iso={m.kickoff} /></span>}
                  <LeagueBadge code={m.league.code} className="code-badge sm" />
                  <span className="lgn">{m.league.name}</span>
                </div>
                <h3><Link href={m.path}>{m.home} <span>v</span> {m.away}</Link></h3>
                <ul>
                  {lines(m).map((t, i) => (
                    <li key={i}>
                      <span className="stat">{t.stat}</span>
                      <span className="tx">{t.text} <span className="tag">· {t.tag}</span></span>
                    </li>
                  ))}
                </ul>
                <div className="tr-foot">
                  <span className="pk">
                    <span className="l">Trend pick</span>
                    <span className="v">{m.pick ?? '–'}{m.pick_odds ? <> <b>@ {m.pick_odds.toFixed(2)}</b></> : null}</span>
                  </span>
                  <span className="ours">Our tip<TipCircle tip={m.tip} size={32} /></span>
                </div>
              </article>
            ))}
          </div>
        </section>
      ))}

      {matching.length === 0 && <p className="tr-none">No trends match these filters. Try another day, league or trend type.</p>}

      {left > 0 && (
        <div className="tr-showmore">
          <button type="button" onClick={() => setShown(shown + 20)}>Show more ({left} more)<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></button>
          <span>Showing {visible.length} of {matching.length} matches</span>
        </div>
      )}

      <section className="st-card st-pad st-prose tr-read">
        <h2>How to read these trends</h2>
        <p>Each number is how often the trend held: 8/8 means it happened in all of the last eight games. Trends use league games only and are updated after every match.</p>
        <p>The trend pick is what the trend points to. Our tip comes from our model and an analyst check, so the two can differ. A trend is not a promise.</p>
      </section>
    </>
  )
}
