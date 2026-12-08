// Dates and numbers. Site days follow Lagos time; kick-off times are shown in
// the visitor's own time zone by <KickTime> once the page is open.

export const SITE_TZ = 'Africa/Lagos'
export const SITE_URL = (process.env.NEXT_PUBLIC_SITE_URL || 'https://footballpredict.com').replace(/\/$/, '')

const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']

function parts(date: string) {
  const [y, m, d] = date.split('-').map(Number)
  const dt = new Date(Date.UTC(y, m - 1, d))
  return { y, m, d, wd: dt.getUTCDay() }
}

/** Friday 4 December 2026 */
export function longDate(date: string, withYear = true): string {
  const p = parts(date)
  return `${WEEKDAYS[p.wd]} ${p.d} ${MONTHS[p.m - 1]}${withYear ? ' ' + p.y : ''}`
}

/** Fri 4 Dec */
export function shortDate(date: string): string {
  const p = parts(date)
  return `${WEEKDAYS[p.wd].slice(0, 3)} ${p.d} ${MONTHS[p.m - 1].slice(0, 3)}`
}

/** 4 Dec */
export function dayMonth(date: string): string {
  const p = parts(date)
  return `${p.d} ${MONTHS[p.m - 1].slice(0, 3)}`
}

export function weekday(date: string, short = true): string {
  const w = WEEKDAYS[parts(date).wd]
  return short ? w.slice(0, 3) : w
}

export function addDays(date: string, n: number): string {
  const p = parts(date)
  const dt = new Date(Date.UTC(p.y, p.m - 1, p.d + n))
  return dt.toISOString().slice(0, 10)
}

/** Today in Lagos, YYYY-MM-DD. */
export function siteToday(): string {
  return siteDay(new Date().toISOString())
}

/** Saturday and Sunday of "this weekend" for a date (as the API's PageRules::weekendDates). */
export function weekendOf(date: string): [string, string] {
  const wd = parts(date).wd
  const sat = wd === 0 ? addDays(date, -1) : wd === 6 ? date : addDays(date, 6 - wd)
  return [sat, addDays(sat, 1)]
}

/** "Saturday 5 and Sunday 6 December" (both months when they differ) */
export function weekendLong(dates: string[]): string {
  if (dates.length !== 2) return dates[0] ? longDate(dates[0], false) : ''
  const [a, b] = [longDate(dates[0], false), longDate(dates[1], false)]
  const sameMonth = dates[0].slice(0, 7) === dates[1].slice(0, 7)
  return sameMonth ? `${a.split(' ').slice(0, 2).join(' ')} and ${b}` : `${a} and ${b}`
}

/**
 * The {placeholders} page copy can use, for a page's date (and its weekend). Text saved in
 * the admin can use them too: {date} → "Tuesday 8 December 2026", {short_date} → "Tue 8 Dec".
 */
export function dateVars(date: string = siteToday(), dates: string[] = weekendOf(date)): Record<string, string> {
  return {
    date: longDate(date),
    date_nameless: longDate(date, false),
    short_date: shortDate(date),
    tomorrow_date: longDate(date),
    weekend_dates: dates.length === 2 ? `${weekday(dates[0])} ${dayMonth(dates[0])} – ${weekday(dates[1])} ${dayMonth(dates[1])}` : '',
    weekend_long: weekendLong(dates),
  }
}

/** The site day (Lagos) of an ISO time. */
export function siteDay(iso: string): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: SITE_TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(iso))
}

export function timeIn(iso: string, tz: string = SITE_TZ): string {
  return new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date(iso))
}

export function odds(v: number | null | undefined): string {
  return v ? v.toFixed(2) : '–'
}

export function pct(v: number | null | undefined): string {
  return v === null || v === undefined ? '–' : `${Math.round(v)}%`
}

/** Bookmaker chance of a price: 100 ÷ odds. */
export function chance(o: number | null | undefined): number | null {
  return o ? Math.round(100 / o) : null
}

const WORDS = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten']
export function words(n: number): string {
  return WORDS[n] ?? String(n)
}

export function ordinal(n: number): string {
  const s = n % 100
  if (s >= 11 && s <= 13) return `${n}th`
  return `${n}${['th', 'st', 'nd', 'rd'][n % 10] ?? 'th'}`
}

/** A blog post's date: "3 Dec 2026" (Lagos). */
export const postDate = (iso: string) => new Intl.DateTimeFormat('en-GB', { timeZone: 'Africa/Lagos', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(iso))
