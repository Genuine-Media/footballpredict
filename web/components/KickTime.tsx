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
