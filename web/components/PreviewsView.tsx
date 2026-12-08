'use client'
import Link from 'next/link'
import { useState } from 'react'
import type { Base } from '@/lib/types'
import { timeText, useVisitorTz } from './KickTime'

/* The Match Previews page (design: Previews): today's and tomorrow's previews
   by league, with how they are made and the leagues we cover. */

interface Item {
  id: number; league: { code: string; name: string; country: string }; kickoff: string; state: string; minute: string | null
  score: { home: number; away: number } | null; home: string; away: string; tip: string | null; tip_odds: number | null
  result: string | null; desk: boolean; summary: string | null; path: string
}
interface CoverLeague { code: string; name: string; country: string; title: string; group: 'top' | 'africa'; n: number }
export interface PreviewsData extends Base {
  days: { key: 'today' | 'tomorrow'; date: string; items: Item[] }[]
  leagues: CoverLeague[]
}

const STEPS: [string, string][] = [
  ['Data in', 'Fixtures, table, form, head to head, goals and odds for every match.'],
  ['Written 24 hours before', 'Our template turns the numbers into a full preview with a tip.'],
  ['Checked by an analyst', 'Updated with team news two hours before kick-off.'],
  ['Graded at full time', 'Every tip lands on our results page, won or lost.'],
]

/** Won or lost once the match is over: the tip covers the full-time result. */
function graded(m: Item): 'won' | 'lost' | '' {
  if (m.result === 'won' || m.result === 'lost') return m.result
  if (m.state !== 'ft' || !m.score || !m.tip) return ''
  const out = m.score.home > m.score.away ? '1' : m.score.home === m.score.away ? 'X' : '2'
  return m.tip.includes(out) ? 'won' : 'lost'
}

const short = (date: string) => { const [y, m, d] = date.split('-').map(Number); return new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(Date.UTC(y, m - 1, d))) }

export default function PreviewsView({ d }: { d: PreviewsData }) {
  const tz = useVisitorTz()
  const [day, setDay] = useState(0)
  const [league, setLeague] = useState('all')
  const list = d.days[day]?.items ?? []
  const counts: Record<string, number> = {}
  for (const m of list) counts[m.league.code] = (counts[m.league.code] ?? 0) + 1
  const lg = league !== 'all' && counts[league] ? league : 'all'
  const groups = d.leagues.filter((l) => counts[l.code] && (lg === 'all' || lg === l.code)).map((l) => ({
    ...l, rows: list.filter((m) => m.league.code === l.code).sort((a, b) => a.kickoff.localeCompare(b.kickoff)),
  }))
  const pick = (code: string) => {
    const has = (i: number) => d.days[i]?.items.some((m) => m.league.code === code)
    setDay(has(day) ? day : has(0) ? 0 : has(1) ? 1 : day)
    setLeague(code)
  }

  return (
    <>
      <div className="pv-top">
        <div role="group" aria-label="Choose a day" className="sw-days">
          {d.days.map((x, i) => (
            <button key={x.key} type="button" aria-pressed={i === day} onClick={() => { setDay(i); setLeague('all') }}>
              <span className="t">{x.key === 'today' ? 'Today' : 'Tomorrow'}</span><span className="b">{short(x.date)} · {x.items.length} {x.items.length === 1 ? 'preview' : 'previews'}</span>
            </button>
          ))}
        </div>
        <div role="group" aria-label="League" className="pv-chips">
          <button type="button" aria-pressed={lg === 'all'} onClick={() => setLeague('all')}>All<span className="n">{list.length}</span></button>
          {d.leagues.filter((l) => counts[l.code]).map((l) => (
            <button key={l.code} type="button" aria-pressed={lg === l.code} onClick={() => setLeague(l.code)}>{l.name}<span className="n">{counts[l.code]}</span></button>
          ))}
        </div>
      </div>
    <div className="sv-cols pv">
      <div className="sv-main pv-main">
        {groups.map((g) => (
          <section key={g.code} className="pv-group">
            <h2><span aria-hidden="true" className="code-badge">{g.code}</span><span className="t">{g.title}</span><span className="n">{g.rows.length} {g.rows.length === 1 ? 'preview' : 'previews'}</span></h2>
            {g.rows.map((m) => {
              const res = graded(m)
              const live = m.state === 'live' || m.state === 'ht'
              const done = m.state === 'ft'
              const tip = m.tip ?? '–'
              return (
                <Link key={m.id} href={m.path} className="pv-row" aria-label={`${m.home} v ${m.away} preview${m.desk ? ' by our desk' : ''}, tip ${tip}${res ? ', ' + res : ''}`}>
                  <span className="tm">
                    <span className={'st' + (live ? ' live' : done ? ' done' : '')}>{live ? (m.state === 'ht' ? 'HT' : m.minute) : done ? 'FT' : m.state === 'pst' ? 'PST' : timeText(m.kickoff, tz)}</span>
                    {(live || done) && m.score && <span className={'sc' + (live ? ' live' : '')}>{m.score.home} - {m.score.away}</span>}
                  </span>
                  <span className="bd">
                    <span className="hd"><span className="m">{m.home} v {m.away}</span><span className={'ty' + (m.desk ? ' desk' : '')}>{m.desk ? 'Desk' : 'Auto'}</span></span>
                    {m.summary && <span className="sm">{m.summary}</span>}
                  </span>
                  <span className="tp">
                    <span role="img" aria-label={`Tip ${tip}${m.tip_odds ? ' at ' + m.tip_odds.toFixed(2) : ''}${res ? ', ' + res : ''}`} className={'dot ' + res + (tip.length > 1 ? ' long' : '')}>{tip}</span>
                    <span className="od">{m.tip_odds?.toFixed(2) ?? '–'}</span>
                  </span>
                  <span className="rd desk-only">Read preview<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg></span>
                  <svg className="phone-only pv-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5B6577" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                </Link>
              )
            })}
          </section>
        ))}
        {groups.length === 0 && <p className="tr-none" style={{ marginTop: 0 }}>{day === 0 ? 'No previews today yet. They go up 24 hours before kick-off.' : 'Tomorrow’s previews go up 24 hours before kick-off.'}</p>}
      </div>

      <aside className="sv-aside pv-aside">
        <section aria-labelledby="how-h" className="pv-how">
          <h2 id="how-h">How our previews are made</h2>
          <ol>
            {STEPS.map(([t, x], i) => <li key={t}><span aria-hidden="true" className="n">{i + 1}</span><span><b>{t}</b><span>{x}</span></span></li>)}
          </ol>
        </section>
        <section aria-labelledby="cover-h" className="pv-cover">
          <h2 id="cover-h">Leagues we cover</h2>
          <p>Previews today and tomorrow</p>
          {(['top', 'africa'] as const).map((grp) => (
            <div key={grp}>
              <div className="gh">{grp === 'top' ? 'Top 10 leagues' : 'Africa'}</div>
              {d.leagues.filter((l) => l.group === grp).map((l) => (
                <button key={l.code} type="button" onClick={() => pick(l.code)}>
                  <span aria-hidden="true" className="cb">{l.code}</span><span className="nm">{l.name}</span><span className="ct">{l.n}</span>
                </button>
              ))}
            </div>
          ))}
        </section>
      </aside>
    </div>
    </>
  )
}
