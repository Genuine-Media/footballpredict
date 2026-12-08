'use client'
import Link from 'next/link'
import { useState } from 'react'
import type { Base } from '@/lib/types'
import { longDate } from '@/lib/format'
import BookingCode from './BookingCode'
import { timeText, useVisitorTz } from './KickTime'
import { LeagueBadge } from './LeagueBadge'

/* The bet slip page (design: Slip): five slips, each for yesterday, today and
   tomorrow, with the legs, total odds, a stake and the booking codes. */

export type SlipKey = 'sure2' | 'five' | 'six' | 'banker' | 'cs'
type DayKey = 'yesterday' | 'today' | 'tomorrow'
interface Leg {
  kickoff: string; state: 'up' | 'live' | 'ht' | 'ft' | 'pst'; minute: string | null; score: string | null
  match: string; path: string; code: string; league: string; pick: string; market: string; tip: string; odds: number | null
  status: 'won' | 'lost' | 'live' | 'pending'
}
export interface SlipViewData extends Base {
  type: SlipKey
  days: Record<DayKey, { date: string; legs: Leg[]; codes: Record<string, string> }>
}

export const SLIPS: [SlipKey, string, string, Record<DayKey, string>][] = [
  ['sure2', 'Sure 2 Odds', '/sure-2-odds', { yesterday: 'Sure 2 Odds: Yesterday’s Slip', today: 'Sure 2 Odds Today', tomorrow: 'Sure 2 Odds for Tomorrow' }],
  ['five', '5 Odds', '/5-sure-odds', { yesterday: '5 Odds Slip: Yesterday', today: '5 Sure Odds Today', tomorrow: '5 Sure Odds for Tomorrow' }],
  ['six', 'Six Straight Win', '/sure-six-straight-win-today', { yesterday: 'Six Straight Win: Yesterday', today: 'Six Straight Win Today', tomorrow: 'Six Straight Win for Tomorrow' }],
  ['banker', 'Banker', '/banker-of-the-day', { yesterday: 'Banker of the Day: Yesterday', today: 'Banker of the Day', tomorrow: 'Banker for Tomorrow' }],
  ['cs', 'Two Sure Correct Score', '/two-sure-correct-score', { yesterday: 'Two Correct Scores: Yesterday', today: 'Two Sure Correct Scores Today', tomorrow: 'Two Correct Scores for Tomorrow' }],
]

const ICON: Record<Leg['status'], [string, string]> = {
  won: ['M5 12l5 5 9-10', 'Won'], lost: ['M6 6l12 12M18 6L6 18', 'Lost'], live: ['M9 7l8 5-8 5z', 'In play'], pending: ['M8 12h8', 'Not started'],
}

const naira = (v: number) => '₦' + Math.round(v).toLocaleString('en-US')

export default function SlipView({ d, initialDay = 'today' }: { d: SlipViewData; initialDay?: DayKey }) {
  const tz = useVisitorTz()
  const [day, setDay] = useState<DayKey>(initialDay)
  const [stake, setStake] = useState(1000)
  const cfg = SLIPS.find((s) => s[0] === d.type) ?? SLIPS[0]
  const slip = d.days[day]
  const legs = slip.legs
  const total = legs.reduce((t, l) => t * (l.odds ?? 1), 1)
  const status = legs.some((l) => l.status === 'lost') ? 'lost' : legs.length && legs.every((l) => l.status === 'won') ? 'won' : 'open'
  const n = legs.length
  const picks = `${n} ${n === 1 ? 'pick' : 'picks'}`

  return (
    <>
      <div className="st-head"><h1>{cfg[3][day]}</h1></div>

      <div role="group" aria-label="Slip" className="st-cats slip-types">
        {SLIPS.map(([k, label, href]) => <Link key={k} href={href} aria-current={k === d.type ? 'page' : undefined} className="mchip">{label}</Link>)}
      </div>
      <div role="group" aria-label="Day" className="slip-days">
        {([['yesterday', 'Yesterday'], ['today', 'Today'], ['tomorrow', 'Tomorrow']] as [DayKey, string][]).map(([k, l]) => (
          <button key={k} type="button" aria-pressed={k === day} onClick={() => setDay(k)}>{l}</button>
        ))}
      </div>

      <div className="sv-cols">
        <div className="sv-main">
          <section aria-labelledby="slip-h" className="slip-card">
            <div className="slip-top">
              <h2 id="slip-h">{cfg[1]}</h2>
              <span>{longDate(slip.date, false)} · {picks}</span>
            </div>
            <div aria-hidden="true" className="slip-th">
              <span className="c-t">Time</span><span className="c-m">Match and pick</span><span className="c-tip">Tip</span><span className="c-o">Odds</span><span className="c-s" />
            </div>
            {legs.map((l) => {
              const done = l.status === 'won' || l.status === 'lost'
              const live = l.state === 'live' || l.state === 'ht'
              const tip = l.tip
              return (
                <div key={l.path} className="slip-leg">
                  <span className="c-t">
                    <span className={'tm' + (live ? ' live' : done || l.state === 'ft' ? ' done' : '')}>{live ? (l.state === 'ht' ? 'HT' : l.minute ?? 'Live') : l.state === 'ft' ? 'FT' : l.state === 'pst' ? 'PST' : timeText(l.kickoff, tz)}</span>
                    {l.score && <span className={'sc' + (live ? ' live' : '')}>{l.score}</span>}
                  </span>
                  <span className="c-m">
                    <Link href={l.path}>{l.match}</Link>
                    <span className="pk"><LeagueBadge code={l.code} className="cb" /><span className="tx"><span className="desk-only">{l.pick} · {l.league}</span><span className="phone-only">{l.pick}</span></span></span>
                  </span>
                  <span className="c-tip"><span role="img" aria-label={`Tip ${tip}`} className={'st-tip' + (tip.length > 2 ? ' l3' : tip.length > 1 ? ' long' : '')} style={{ width: 32, height: 32 }}>{tip}</span></span>
                  <span className="c-o">{l.odds?.toFixed(2) ?? '–'}</span>
                  <span role="img" aria-label={ICON[l.status][1]} className={'c-s ' + l.status}><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={ICON[l.status][0]} /></svg></span>
                </div>
              )
            })}
            {n === 0 && <p className="slip-none">{day === 'tomorrow' ? 'Tomorrow’s slip goes up once the fixtures and odds are in.' : 'No slip for this day.'}</p>}
            <div className="sv-total">
              <span className="l">Total odds <span>· {picks}</span></span>
              <span className="v">{n ? total.toFixed(2) : '–'}</span>
            </div>
            <div className="slip-stake">
              <div role="group" aria-label="Stake" className="sb">
                <span>Stake</span>
                {[500, 1000, 2000, 5000].map((v) => <button key={v} type="button" aria-pressed={v === stake} onClick={() => setStake(v)}>{naira(v)}</button>)}
              </div>
              <span className="ret">
                <span>{status === 'won' ? 'Returned on ' : status === 'lost' ? 'Would have returned on ' : 'Possible return on '}{naira(stake)}</span>
                <b>{n ? naira(stake * Number(total.toFixed(2))) : '–'}</b>
              </span>
            </div>
            <div className="slip-code">
              <BookingCode codes={slip.codes} />
              <p>Odds can change before kick-off; check them on your bookmaker before you place the bet. 18+ only. Never stake more than you can afford to lose.</p>
            </div>
          </section>
          <section aria-hidden="true" className="st-card st-pad slip-spare" />
        </div>
        <aside className="sv-aside" />
      </div>
    </>
  )
}
