'use client'
import Link from 'next/link'
import { useEffect, useRef } from 'react'
import { Calendar, Left, Live, Right } from './Icons'

export interface Day { date: string; weekday: string; day: string; is_today: boolean }

/** Homepage day list: Live · earlier and later days · Other (predictions by date). */
export default function DayStrip({ days, current, liveCount }: { days: Day[]; current: string; liveCount: number }) {
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const el = ref.current
    const b = el?.querySelector<HTMLElement>('[aria-current="date"]')
    if (el && b) { el.style.scrollBehavior = 'auto'; el.scrollLeft = b.offsetLeft - (el.clientWidth - b.offsetWidth) / 2; el.style.scrollBehavior = '' }
  }, [current])
  return (
    <div className="daystrip">
      <Link href="/live-predictions" className="side live" aria-label={`Live predictions: ${liveCount} matches live`}>
        <span style={{ position: 'relative', display: 'flex' }}><Live /><span className="badge">{liveCount}</span></span>
        <span className="l">Live</span>
      </Link>
      <button type="button" className="arrow" aria-label="Earlier days" onClick={() => ref.current?.scrollBy({ left: -296 })}><Left /></button>
      <div className="days" ref={ref} role="group" aria-label="Choose a day">
        {days.map((d) => (
          <Link key={d.date} href={d.is_today ? '/' : `/?date=${d.date}`} className="day" aria-current={d.date === current ? 'date' : undefined}
            aria-label={(d.is_today ? 'Today, ' : '') + d.weekday + ' ' + d.day} scroll={false}>
            <b>{d.is_today ? 'Today' : d.weekday}</b><span>{d.day}</span>
          </Link>
        ))}
      </div>
      <button type="button" className="arrow" aria-label="Later days" onClick={() => ref.current?.scrollBy({ left: 296 })}><Right /></button>
      <Link href={`/predictions/${current}`} className="side other" aria-label="Predictions by date">
        <Calendar /><span className="l">Other</span>
      </Link>
    </div>
  )
}
