'use client'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useState } from 'react'
import type { Base, Group } from '@/lib/types'
import { addDays, dayMonth, longDate, weekday } from '@/lib/format'
import { Chevron } from './Icons'
import { useVisitorTz } from './KickTime'
import { MARKETS, MK_LABEL, Row, useIsPhone, view, type MarketKey } from './MatchBoard'
import { LeagueBadge } from './LeagueBadge'

/* The Results page (design: Results): a day strip, the markets, then each day's
   finished matches by league, graded like the Today page, and the bet slips'
   last seven days. */

export interface ResultsData extends Base {
  date: string
  feed: { date: string; groups: Group[] }[]
  slips: { key: string; name: string; path: string; days: { date: string; r: 'W' | 'L' }[] }[]
}

export default function ResultsView({ d }: { d: ResultsData }) {
  const router = useRouter()
  const tz = useVisitorTz()
  const mob = useIsPhone()
  const yesterday = addDays(d.today, -1)
  const [from, setFrom] = useState(0)
  const [more, setMore] = useState(3)
  const [mk, setMk] = useState<MarketKey>('1x2')
  const [closed, setClosed] = useState<Record<string, boolean>>({})
  const jump = (i: number) => { setFrom(i); setMore(3) }
  const label = MK_LABEL[mk]

  const feed = d.feed.slice(from, from + more)
  const left = d.feed.length - from - feed.length

  const goTo = (v: string) => {
    const i = d.feed.findIndex((x) => x.date === v)
    if (i >= 0) jump(i)
    else if (/^\d{4}-\d{2}-\d{2}$/.test(v) && v <= yesterday) router.push(v === yesterday ? '/results' : `/results?date=${v}`)
  }

  return (
    <>
      <div className="res-head">
        <div className="res-h1">
          <h1>Football Prediction Results</h1>
          <label className="res-date">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#111111" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M3 10h18M8 3v4M16 3v4" /></svg>
            <span className="sr-only">Go to date</span>
            <input type="date" value={d.feed[from]?.date ?? d.date} min={addDays(d.today, -365)} max={yesterday} onChange={(e) => goTo(e.target.value)} />
          </label>
        </div>
        <p>Yesterday’s tips first, then every earlier day by date. Each tip is graded at full time and stays here, won or lost.</p>
      </div>

      <div role="group" aria-label="Choose a date" className="res-days">
        {d.feed.map((x, i) => {
          const isY = x.date === yesterday
          return (
            <button key={x.date} type="button" aria-pressed={i === from} aria-label={(isY ? 'Yesterday, ' : '') + longDate(x.date, false)} onClick={() => jump(i)}>
              <span className="t">{isY ? 'Yesterday' : weekday(x.date)}</span><span className="b">{dayMonth(x.date)}</span>
            </button>
          )
        })}
      </div>

      <div role="group" aria-label="Market" className="st-cats res-mk">
        {MARKETS.map(([k, l]) => <button key={k} type="button" aria-pressed={mk === k} onClick={() => setMk(k)}>{l}</button>)}
      </div>

      <div className="res-cols">
        <div className="res-main">
          {feed.map((day, fi) => {
            const rows = day.groups.flatMap((g) => g.matches)
            const graded = rows.map((c) => view(c, mk, false).tip?.result).filter((r) => r === 'won' || r === 'lost')
            const won = graded.filter((r) => r === 'won').length
            const pct = graded.length ? Math.round((won / graded.length) * 100) : null
            return (
              <div key={day.date} style={{ display: 'contents' }}>
                <div className={'res-dayh' + (fi === 0 ? ' first' : '')}>
                  <span className="tt">
                    <h2 id={`day-${day.date}`}>{day.date === yesterday ? 'Yesterday, ' : ''}{longDate(day.date, false)}</h2>
                    <span className="sub"><br /></span>
                  </span>
                  {pct !== null && <span role="img" aria-label={`${pct}% of tips won`} className={'res-pct ' + (pct >= 60 ? 'good' : pct >= 40 ? 'mid' : 'bad')} />}
                </div>
                {day.groups.map((g) => {
                  const key = `${day.date}-${g.league.code}`
                  const open = !closed[key]
                  const list = [...g.matches].sort((a, b) => a.kickoff.localeCompare(b.kickoff))
                  return (
                    <section key={key} className="lg">
                      <h2>
                        <button type="button" className="lg-head" aria-expanded={open} onClick={() => setClosed({ ...closed, [key]: open })}>
                          <LeagueBadge code={g.league.code} />
                          <span className="t">{g.league.country} - {g.league.name}</span>
                          <span className="n"><br /></span>
                          <Chevron />
                        </button>
                      </h2>
                      {open && (
                        <>
                          <div className="cols-head" aria-hidden>
                            <span className="c-time" /><span className="c-match">Match</span>
                            <span className="boxes">{view(list[0], mk, false).heads.map((h) => <span key={h}>{h}</span>)}</span>
                            <span className="c-tip">Tip</span>
                            {!mob && <span className="c-cs">{mk === 'cs' ? '' : 'Score tip'}</span>}
                            {!mob && <span className="c-odds">Odds</span>}
                            <span className="c-score">{mob ? '' : 'Score'}</span>
                          </div>
                          {list.map((c) => <Row key={c.id} c={c} mk={mk} featured={false} tz={tz} mob={mob} />)}
                        </>
                      )}
                    </section>
                  )
                })}
                {day.groups.length === 0 && <div className="res-empty">No {label} tips on this day.</div>}
              </div>
            )
          })}
          {left > 0 && (
            <button type="button" className="res-more" onClick={() => setMore(more + 3)}>
              Show earlier days<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
            </button>
          )}
        </div>

        <aside className="res-aside">
          <section aria-labelledby="slips-h" className="res-slips">
            <h2 id="slips-h">Bet slips</h2>
            <p>Last 7 days, oldest first</p>
            {d.slips.map((s) => {
              const won = s.days.filter((x) => x.r === 'W').length
              return (
                <Link key={s.key} href={s.path}>
                  <span className="nm"><b>{s.name}</b><small>{won} of {s.days.length} won</small></span>
                  <span className="sq">{s.days.map((x) => <span key={x.date} role="img" aria-label={`${longDate(x.date, false)}: ${x.r === 'W' ? 'Won' : 'Lost'}`} className={x.r === 'W' ? 'w' : 'l'}>{x.r}</span>)}</span>
                </Link>
              )
            })}
          </section>
        </aside>
      </div>
    </>
  )
}
