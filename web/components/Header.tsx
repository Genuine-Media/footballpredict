'use client'
import Link from 'next/link'
import { usePathname, useRouter } from 'next/navigation'
import { useEffect, useRef, useState } from 'react'
import { Ball, Person, Search } from './Icons'
import { AUTH_PATH, SITE_NAV, SLIP_PATHS, TIP_NAV } from '@/lib/site'

interface Hit { type: string; name: string; sub: string; path: string }

function SearchBox({ autoFocus = false, onDone }: { autoFocus?: boolean; onDone?: () => void }) {
  const [q, setQ] = useState('')
  const [hits, setHits] = useState<Hit[]>([])
  const [open, setOpen] = useState(false)
  const router = useRouter()
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null)

  useEffect(() => {
    if (timer.current) clearTimeout(timer.current)
    if (q.trim().length < 2) { setHits([]); return }
    timer.current = setTimeout(async () => {
      try {
        const r = await fetch(`/api/search?q=${encodeURIComponent(q.trim())}`)
        const d = await r.json()
        setHits(d.results ?? [])
        setOpen(true)
      } catch { setHits([]) }
    }, 200)
  }, [q])

  return (
    <div className="search" onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node)) setOpen(false) }}>
      <label>
        <Search />
        <span className="sr-only">Search</span>
        <input
          type="search" placeholder="Search teams or leagues" value={q} autoFocus={autoFocus}
          onChange={(e) => setQ(e.target.value)} onFocus={() => setOpen(true)}
          onKeyDown={(e) => { if (e.key === 'Enter' && hits[0]) { router.push(hits[0].path); setOpen(false); onDone?.() } }}
          aria-autocomplete="list" aria-expanded={open && hits.length > 0}
        />
      </label>
      {open && hits.length > 0 && (
        // keep the box open while a result is pressed: Safari doesn't focus links, so the input's blur would close it before the click
        <div className="search-results" role="listbox" onMouseDown={(e) => e.preventDefault()}>
          {hits.map((h) => (
            <Link key={h.type + h.path + h.name} href={h.path} role="option" aria-selected={false} onClick={() => { setOpen(false); onDone?.() }}>
              <span>{h.name}</span><small>{h.type === 'league' ? 'League' : h.sub}</small>
            </Link>
          ))}
        </div>
      )}
    </div>
  )
}

/** The signed-in member's initials and name, from the readable cookie set at sign-in. */
function useMember(path: string): { initials: string; name: string } | null {
  const [m, setM] = useState<{ initials: string; name: string } | null>(null)
  useEffect(() => {
    const raw = document.cookie.split('; ').find((c) => c.startsWith('fp_member='))?.slice(10)
    if (!raw) { setM(null); return }
    try {
      const [initials, name] = decodeURIComponent(raw).split('|')
      setM(initials ? { initials, name: name ?? '' } : null)
    } catch { setM(null) }
  }, [path])
  return m
}

export default function Header() {
  const path = usePathname()
  const [searchOpen, setSearchOpen] = useState(false)
  const member = useMember(path)
  const onAccount = path === '/account' ? 'page' : undefined
  return (
    <>
      <div className="topbar"><p>Football Predictions, Tips, Statistics &amp; Odds</p></div>
      <header className="hdr">
        <div className="hdr-in">
          <Link href="/" className="logo" aria-label="FootballPredict home">
            <Ball /><span>Football<b>Predict</b></span>
          </Link>
          <div className="desk-only" style={{ flex: '1 1 auto', maxWidth: 420 }}><SearchBox /></div>
          <nav aria-label="Site" className="site-nav desk-only">
            {SITE_NAV.map(([label, href]) => (
              <Link key={href} href={href} aria-current={(label === 'Predictions' && /\/predictions$|^\/npfl-predictions$|\/statistics$/.test(path) && path !== '/statistics') || (label !== 'Predictions' && (path === href || (href === '/blog' && path.startsWith('/blog/')))) ? 'page' : undefined}>{label}</Link>
            ))}
          </nav>
          {member
            ? <Link href="/account" className="acct desk-only" aria-current={onAccount}><span aria-hidden="true">{member.initials}</span>My account</Link>
            : <Link href={AUTH_PATH} className="signin desk-only">Sign in</Link>}
          <button type="button" className="icon-btn phone-only phone-search" aria-label="Search teams or leagues" aria-expanded={searchOpen} onClick={() => setSearchOpen(!searchOpen)}>
            <Search size={20} />
          </button>
          {member
            ? <Link href="/account" className="icon-btn light phone-only" aria-label="My account" aria-current={onAccount}><Person /></Link>
            : <Link href={AUTH_PATH} className="icon-btn light phone-only" aria-label="Sign in or create an account"><Person /></Link>}
        </div>
        {searchOpen && <div className="phone-search-panel phone-only"><SearchBox autoFocus onDone={() => setSearchOpen(false)} /></div>}
      </header>
      <nav aria-label="Tip pages" className="tipnav">
        <div>
          {TIP_NAV.map(([label, href]) => (
            <Link key={href} href={href} aria-current={path === href || (href === '/sure-2-odds' && SLIP_PATHS.includes(path)) || (href === '/match-previews' && path.startsWith('/match-previews/')) ? 'page' : undefined}>{label}</Link>
          ))}
        </div>
      </nav>
    </>
  )
}
