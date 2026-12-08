'use client'
import { useState } from 'react'
import { dayText, timeText, useVisitorTz } from './KickTime'

/** Share buttons: WhatsApp, Telegram, X and Copy link. */
export function ShareRow({ url, title }: { url: string; title: string }) {
  const [copied, setCopied] = useState(false)
  const u = encodeURIComponent(url)
  const t = encodeURIComponent(title)
  const copy = async () => { try { await navigator.clipboard.writeText(url); setCopied(true) } catch { /* clipboard blocked */ } }
  return (
    <div role="group" aria-label="Share" className="ar-share">
      <a href={`https://wa.me/?text=${t}%20${u}`} target="_blank" rel="noopener noreferrer" aria-label="Share on WhatsApp">WhatsApp</a>
      <a href={`https://t.me/share/url?url=${u}&text=${t}`} target="_blank" rel="noopener noreferrer" aria-label="Share on Telegram">Telegram</a>
      <a href={`https://twitter.com/intent/tweet?url=${u}&text=${t}`} target="_blank" rel="noopener noreferrer" aria-label="Share on X">X</a>
      <button type="button" onClick={copy} className={copied ? 'ok' : ''} aria-label={copied ? 'Link copied' : 'Copy link to this preview'}>{copied ? 'Link copied' : 'Copy link'}</button>
    </div>
  )
}

/** The note above our prediction: kick-off in the reader's time, in play, or full time. */
export function ArticleBanner({ banner, kickoff, h, a, score, today }: { banner: { kind: 'ft' | 'up' | 'live'; strong: string | null; text: string }; kickoff: string; h: string; a: string; score: { home: number; away: number } | null; today: string }) {
  const tz = useVisitorTz()
  const when = new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(kickoff))
  const day = dayText(kickoff, tz, today, false)
  const strong = banner.strong
    ?? (banner.kind === 'live' && score ? `In play: ${h} ${score.home}-${score.away} ${a}.` : `Kick-off ${day === 'Today' ? 'today' : when}, ${timeText(kickoff, tz)}.`)
  return (
    <div role="status" className={'ar-banner ' + banner.kind}>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={banner.kind === 'ft' ? 'M5 12l5 5 9-10' : 'M12 7v5l3 3M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18'} /></svg>
      <span><strong>{strong}</strong> {banner.text}</span>
    </div>
  )
}
