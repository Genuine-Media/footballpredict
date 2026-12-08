'use client'
import { useEffect, useState } from 'react'

const fmt = (iso: string, tz?: string) =>
  new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date(iso))

/**
 * Kick-off time. The server renders Lagos time; once open, the page switches
 * to the visitor's own time zone (no picker needed).
 */
export default function KickTime({ iso, withDay = false }: { iso: string; withDay?: boolean }) {
  const [tz, setTz] = useState<string | undefined>('Africa/Lagos')
  useEffect(() => setTz(undefined), [])
  const day = withDay ? new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short' }).format(new Date(iso)) + ' ' : ''
  return <time dateTime={iso}>{day}{fmt(iso, tz)}</time>
}

/** The visitor's time zone, after the page has opened (Lagos before). */
export function useVisitorTz(): string | undefined {
  const [tz, setTz] = useState<string | undefined>('Africa/Lagos')
  useEffect(() => setTz(undefined), [])
  return tz
}

export function timeText(iso: string, tz: string | undefined): string {
  return fmt(iso, tz)
}

const ymd = (d: Date, tz?: string) => new Intl.DateTimeFormat('en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' }).format(d)

/**
 * "Today", or the weekday ("Sat"), or with long the date too ("Sat 5 Dec"),
 * in the visitor's time zone once the page has opened. Before that it reads
 * the site's own day (siteToday, Lagos), so the first render matches the server.
 */
export function dayText(iso: string, tz: string | undefined, siteToday: string, long = false): string {
  const today = tz === 'Africa/Lagos' ? siteToday : ymd(new Date(), tz)
  if (ymd(new Date(iso), tz) === today) return 'Today'
  return new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short', ...(long ? { day: 'numeric', month: 'short' } : {}) }).format(new Date(iso))
}
