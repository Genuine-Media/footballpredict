'use client'
import { createContext, useContext, useState } from 'react'

/** Where FootyStats keeps its images; the API sends logo addresses without it (see SiteController::LOGO_BASE). */
const LOGO_BASE = 'https://cdn.footystats.org/img/'

const Logos = createContext<Record<string, string>>({})

/** League code => logo, from the API's meta, for every badge on the page. */
export function LogoProvider({ logos, children }: { logos: Record<string, string>; children: React.ReactNode }) {
  return <Logos.Provider value={logos}>{children}</Logos.Provider>
}

/**
 * A league's badge: its logo when FootyStats has one, otherwise the design's
 * black badge with the league code. The box keeps the badge's size either way.
 */
export function LeagueBadge({ code, className = 'code-badge', text }: { code: string; className?: string; text?: string }) {
  const logos = useContext(Logos)
  const [broken, setBroken] = useState(false)
  const raw = text ? undefined : logos[code]
  const src = raw && !broken ? (raw.startsWith('http') ? raw : LOGO_BASE + raw) : undefined
  return (
    <span aria-hidden="true" className={className + (src ? ' has-logo' : '')}>
      {src ? <img src={src} alt="" loading="lazy" decoding="async" onError={() => setBroken(true)} /> : (text ?? code)}
    </span>
  )
}
