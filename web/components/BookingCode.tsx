'use client'
import { useState } from 'react'
import { Check, Copy } from './Icons'

const BOOKS: [string, string, React.ReactNode][] = [
  ['sportybet', 'SportyBet', 'SportyBet'],
  ['bet9ja', 'Bet9ja', <><span key="a" className="a">Bet</span><span key="b" className="b">9ja</span></>],
  ['1xbet', '1xBet', '1xBet'],
]

/**
 * Bookmaker buttons, the code and a Copy button. Codes are added by staff in
 * the admin; a bookmaker without a code is hidden.
 */
export default function BookingCode({ codes }: { codes: Record<string, string> }) {
  const books = BOOKS.filter(([k]) => codes[k])
  const [book, setBook] = useState(0)
  const [copied, setCopied] = useState(false)
  if (books.length === 0) {
    return (
      <div className="codebox">
        <div className="lab">Booking code</div>
        <p style={{ margin: 0, fontSize: 'var(--s13)', color: 'var(--muted)' }}>Booking codes for SportyBet, Bet9ja and 1xBet appear here once our team has loaded this slip.</p>
      </div>
    )
  }
  const key = books[Math.min(book, books.length - 1)][0]
  const code = codes[key]
  const copy = async () => {
    if (!code) return
    try { await navigator.clipboard.writeText(code); setCopied(true); setTimeout(() => setCopied(false), 2000) } catch { /* clipboard blocked */ }
  }
  return (
    <div className="codebox">
      <div className="lab">Booking code</div>
      <div className="books" role="group" aria-label="Bookmaker">
        {books.map(([k, name, label], i) => (
          <button key={k} type="button" aria-label={name} aria-pressed={key === k} className={'book ' + (k === '1xbet' ? 'onexbet' : k)} onClick={() => { setBook(i); setCopied(false) }}>{label}</button>
        ))}
      </div>
      <div className="code">
        <code>{code}</code>
        <button type="button" className={'copybtn' + (copied ? ' ok' : '')} onClick={copy} disabled={!code} aria-label={copied ? 'Booking code copied' : 'Copy booking code'}>
          {copied ? <Check /> : <Copy />}
        </button>
      </div>
    </div>
  )
}
