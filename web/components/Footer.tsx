'use client'
import Link from 'next/link'
import { usePathname } from 'next/navigation'
import { useState } from 'react'
import { PathIcon, TAB_ICONS } from './Icons'
import { ALL_PAGES } from '@/lib/site'
import type { Contact } from '@/lib/types'

export function Footer({ contact }: { contact?: Contact }) {
  return (
    <footer className="foot">
      <div className="foot-in">
        <div className="age">
          <span>18+</span>
          <p><strong style={{ color: '#FFF' }}>18+ only.</strong> Betting involves risk – only stake what you can afford to lose. Need help? Read our <Link href="/responsible-gambling">responsible gambling page</Link>.</p>
        </div>
        <div className="links">
          <Link href="/how-we-predict">How we predict</Link>
          <Link href="/results">Results</Link>
          <Link href="/statistics">Statistics</Link>
          <Link href="/responsible-gambling">Responsible gambling</Link>
        </div>
        {(contact?.whatsapp || contact?.telegram) && (
          <div className="contact">
            {contact.whatsapp && <a className="wa" href={contact.whatsapp} target="_blank" rel="noopener noreferrer">WhatsApp us</a>}
            {contact.telegram && <a className="tg" href={contact.telegram} target="_blank" rel="noopener noreferrer">Join us on Telegram</a>}
          </div>
        )}
        <div className="copy">© {new Date().getFullYear()} FootballPredict.com</div>
      </div>
    </footer>
  )
}

const TABS: [string, string, string][] = [
  ['Home', TAB_ICONS.home, '/'],
  ['Today', TAB_ICONS.today, '/today-predictions'],
  ['Sure picks', TAB_ICONS.sure, '/sure-2-odds'],
  ['Results', TAB_ICONS.results, '/results'],
]

/** Phone bottom tabs: Home, Today, Sure picks, Results, More. */
export function TabBar() {
  const path = usePathname()
  const [more, setMore] = useState(false)
  return (
    <>
      {more && (
        <div className="morepanel" id="more-menu">
          {ALL_PAGES.map(([label, href]) => <Link key={href} href={href} onClick={() => setMore(false)}>{label}</Link>)}
        </div>
      )}
      <nav aria-label="App" className="tabbar">
        {TABS.map(([label, icon, href]) => (
          <Link key={href} href={href} aria-current={path === href ? 'page' : undefined} onClick={() => setMore(false)}>
            <PathIcon d={icon} /><span>{label}</span>
          </Link>
        ))}
        <button type="button" aria-expanded={more} aria-controls="more-menu" onClick={() => setMore(!more)}>
          <PathIcon d={TAB_ICONS.more} /><span>More</span>
        </button>
      </nav>
    </>
  )
}
