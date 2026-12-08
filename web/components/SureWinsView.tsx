'use client'
import Link from 'next/link'
import { useState } from 'react'
import type { Base, Pick } from '@/lib/types'
import { tipLabel } from '@/lib/tips'
import { dayText, timeText, useVisitorTz } from './KickTime'
import { LeagueBadge } from './LeagueBadge'

/* The Sure Wins page (design: SureWins): today's and tomorrow's straight-win
   picks, highest chance first, with the pick of the day on top. */

export interface SureWinsData extends Base {
  days: { key: 'today' | 'tomorrow'; date: string; picks: Pick[] }[]
}

const pct = (o: number | null) => (o ? Math.round(100 / o) : 0)

function result(p: Pick): 'won' | 'lost' | '' {
  if (p.result === 'won' || p.result === 'lost') return p.result
  const c = p.fixture
  if (c.state !== 'ft' || !c.score) return ''
  const out = c.score.home > c.score.away ? '1' : c.score.home === c.score.away ? 'X' : '2'
  return out === p.selection ? 'won' : 'lost'
}

export default function SureWinsView({ d }: { d: SureWinsData }) {
  const tz = useVisitorTz()
  const [day, setDay] = useState<'today' | 'tomorrow'>('today')
  const cur = d.days.find((x) => x.key === day) ?? d.days[0]
  const list = [...cur.picks].sort((a, b) => (a.odds ?? 99) - (b.odds ?? 99))
  const top = list.find((p) => p.fixture.state === 'up') ?? list[0]
  const name = (p: Pick) => tipLabel(p.fixture, p)
  const weekdayLong = (iso: string) => new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'long' }).format(new Date(iso))
  const short = (date: string) => { const [y, m, dd] = date.split('-').map(Number); return new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(Date.UTC(y, m - 1, dd))) }

  return (
    <>
      <div className="st-head"><h1>{day === 'today' ? 'Sure Win Predictions Today' : 'Sure Win Predictions for Tomorrow'}</h1></div>

      <div role="group" aria-label="Choose a day" className="sw-days">
        {d.days.map((x) => (
          <button key={x.key} type="button" aria-pressed={x.key === day} onClick={() => setDay(x.key)}>
            <span className="t">{x.key === 'today' ? 'Today' : 'Tomorrow'}</span><span className="b">{short(x.date)} · {x.picks.length} {x.picks.length === 1 ? 'pick' : 'picks'}</span>
          </button>
        ))}
      </div>

      <div className="sv-cols">
        <div className="sv-main">
          {top && (
            <Link href={top.fixture.path} className="sw-hero" aria-label={`${day === 'today' ? 'Sure win of the day' : 'Tomorrow’s top pick'}: ${top.fixture.home.name} v ${top.fixture.away.name}, ${name(top)} at ${top.odds?.toFixed(2)}, ${pct(top.odds)}% chance`}>
              <span className="l">
                <span className="lab">{day === 'today' ? 'Sure win of the day' : 'Tomorrow’s top pick'}</span>
                <span className="m">{top.fixture.home.name} v {top.fixture.away.name}</span>
                <span className="mt">{name(top)} · {dayText(top.fixture.kickoff, tz, d.today) === 'Today' ? 'Today' : weekdayLong(top.fixture.kickoff)} {timeText(top.fixture.kickoff, tz)} · {top.fixture.league.name}</span>
              </span>
              <span className="r">
                <span className="pc"><b>{pct(top.odds)}%</b><small>chance</small></span>
                <span aria-hidden="true" className="dv" />
                <span className="tp"><b>{top.selection}</b><small>{top.odds?.toFixed(2)}</small></span>
              </span>
            </Link>
          )}

          <div className="sw-lh"><h2>{day === 'today' ? 'Today’s sure wins, highest chance first' : 'Tomorrow’s sure wins, highest chance first'}</h2></div>

          <section aria-label="Sure win picks" className="sw-list">
            {list.map((p, i) => {
              const c = p.fixture
              const res = result(p)
              const live = c.state === 'live' || c.state === 'ht'
              const st = c.state === 'up' ? `${dayText(c.kickoff, tz, d.today)} ${timeText(c.kickoff, tz)}` : live ? `Live ${c.state === 'ht' ? 'HT' : c.minute ?? ''}` : c.state === 'pst' ? 'Postponed' : 'Full time'
              return (
                <Link key={c.id} href={c.path} className="sw-row" aria-label={`${c.home.name} v ${c.away.name}, ${name(p)} at ${p.odds?.toFixed(2)}, ${pct(p.odds)}% chance${res ? ', ' + res : ''}`}>
                  <span aria-hidden="true" className="rk">{i + 1}</span>
                  <span className="bd">
                    <span className="mt"><LeagueBadge code={c.league.code} className="cd" /><span className={'st' + (live ? ' live' : '')}>{st}</span></span>
                    <span className="m">{c.home.name} v {c.away.name}</span>
                    <span className="br">
                      <span aria-hidden="true" className="bar"><span className={res} style={{ width: `${pct(p.odds)}%` }} /></span>
                      <span className="tx">{pct(p.odds)}% · {name(p)}</span>
                    </span>
                  </span>
                  {c.state !== 'up' && c.score && <span className={'sc' + (live ? ' live' : '')}>{c.score.home} - {c.score.away}</span>}
                  <span role="img" aria-label={`Tip ${name(p)}${res ? ', ' + res : live ? ', in play' : ''}`} className={'tp ' + res}>{p.selection}</span>
                  <span className="od">{p.odds?.toFixed(2) ?? '–'}</span>
                </Link>
              )
            })}
            {list.length === 0 && <p className="sw-none">{day === 'today' ? 'No sure wins today: no match has a straight result at odds of 1.10 to 1.55.' : 'Tomorrow’s sure wins go up once the fixtures and odds are in.'}</p>}
          </section>

          <section aria-labelledby="sw-how-h" className="st-card st-pad sw-how">
            <h2 id="sw-how-h">How we choose sure wins</h2>
            <ul>
              <li>One straight result (home win, draw or away win) with at least a 65% chance in our model.</li>
              <li>Odds between 1.10 and 1.55, from the 14 leagues we cover, including the NPFL, Kenya, Uganda and Ghana.</li>
              <li>An analyst checks each pick against team news before kick-off, and drops it if a key player is out.</li>
              <li>Even a 75% chance loses one time in four. Stake small, and never chase a loss.</li>
            </ul>
          </section>
        </div>
        <aside className="sv-aside" />
      </div>
    </>
  )
}
