'use client'
import Link from 'next/link'
import { useState } from 'react'
import { Check, Copy } from './Icons'
import { CONVERT_FAQ } from '@/lib/content'

/* The Convert Code page (design: Convert): pick two bookmakers, enter a code,
   convert, then copy the new code and see each selection on both bookmakers. */

type BookId = 'sportybet' | 'bet9ja' | '1xbet' | 'betking' | 'betway' | 'msport' | '22bet' | 'footballcom'
interface Leg { match: string; time: string | null; league: string | null; market: string | null; pick: string | null; from_odds: number | null; to_odds: number | null; converted: boolean; reason: string | null; path: string | null }
interface Result { code: string; from: BookId; to: BookId; from_total: number | null; to_total: number | null; legs: Leg[] }
export interface TodaySlip { name: string; path: string; picks: number; total: number | null }

/** id, name, colour, name parts in their colours, the bookmaker's site */
export const BOOKS: [BookId, string, string, [string, string][], string][] = [
  ['sportybet', 'SportyBet', '#D7141F', [['SportyBet', '#FFFFFF']], 'https://www.sportybet.com/'],
  ['bet9ja', 'Bet9ja', '#111111', [['Bet', '#FF4D4D'], ['9ja', '#22C55E']], 'https://sports.bet9ja.com/'],
  ['1xbet', '1xBet', '#1B5FA8', [['1xBet', '#FFFFFF']], 'https://1xbet.ng/'],
  ['betking', 'BetKing', '#344054', [['BetKing', '#FFFFFF']], 'https://www.betking.com/'],
  ['betway', 'Betway', '#344054', [['Betway', '#FFFFFF']], 'https://www.betway.com.ng/'],
  ['msport', 'MSport', '#344054', [['MSport', '#FFFFFF']], 'https://www.msport.com/'],
  ['22bet', '22Bet', '#344054', [['22Bet', '#FFFFFF']], 'https://22bet.ng/'],
  ['footballcom', 'Football.com', '#344054', [['Football.com', '#FFFFFF']], 'https://www.football.com/'],
]
const book = (id: string) => BOOKS.find((b) => b[0] === id) ?? BOOKS[0]
const Parts = ({ id }: { id: string }) => <>{book(id)[3].map(([t, c]) => <span key={t} style={{ color: c }}>{t}</span>)}</>

const POPULAR: [BookId, BookId][] = [['sportybet', 'bet9ja'], ['bet9ja', 'sportybet'], ['1xbet', 'sportybet'], ['sportybet', '1xbet'], ['bet9ja', '1xbet'], ['1xbet', 'bet9ja'], ['betking', 'sportybet'], ['sportybet', 'betking']]
const STEPS: [string, string][] = [
  ['Copy the code', 'Copy the booking code from your betslip, or from a tipster’s post.'],
  ['Pick both bookmakers', 'Choose where the code is from and where you want to bet, then your country.'],
  ['Convert and load', 'Tap Convert, copy the new code and load it on your bookmaker’s betslip.'],
]

const Chev = () => <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#111111" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className="chev"><path d="M6 9l6 6 6-6" /></svg>
const Arrow = ({ size = 14 }: { size?: number }) => <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>

function BookSelect({ label, value, onChange }: { label: string; value: BookId; onChange: (v: BookId) => void }) {
  return (
    <label className="cv-field">
      <span className="lab">{label}</span>
      <span className="cv-sel strong">
        <span aria-hidden="true" className="dot" style={{ background: book(value)[2] }} />
        <select value={value} onChange={(e) => onChange(e.target.value as BookId)}>
          {BOOKS.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
        </select>
        <Chev />
      </span>
    </label>
  )
}

export default function ConvertView({ slips }: { slips: TodaySlip[] }) {
  const [from, setFrom] = useState<BookId>('1xbet')
  const [to, setTo] = useState<BookId>('sportybet')
  const [code, setCode] = useState('')
  const [country, setCountry] = useState('ng')
  const [status, setStatus] = useState<'idle' | 'loading' | 'error' | 'done'>('idle')
  const [error, setError] = useState('')
  const [res, setRes] = useState<Result | null>(null)
  const [copied, setCopied] = useState(false)
  const [faq, setFaq] = useState(0)
  const busy = status === 'loading'
  const fromName = book(from)[1]
  const toName = book(to)[1]
  const reset = () => { if (status === 'error') { setStatus('idle'); setError('') } setCopied(false) }

  const paste = async () => {
    try { const t = await navigator.clipboard.readText(); setCode(String(t || '').trim()); reset() } catch { /* pasting is a nice-to-have */ }
  }
  const convert = async () => {
    if (busy) return
    const c = code.trim()
    if (!c) { setStatus('error'); setError('Enter a booking code to convert.'); return }
    if (from === to) { setStatus('error'); setError('Pick two different bookmakers.'); return }
    setStatus('loading'); setError(''); setCopied(false)
    try {
      const r = await fetch('/api/convert', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ from, to, code: c, country }) })
      const d = await r.json()
      if (!r.ok) { setStatus('error'); setError(d.message ?? 'We could not convert that code. Please try again.'); return }
      setRes(d as Result); setStatus('done')
    } catch {
      setStatus('error'); setError('The converter is not answering right now. Please try again in a minute.')
    }
  }
  const copy = async () => {
    if (!res) return
    try { await navigator.clipboard.writeText(res.code); setCopied(true) } catch { /* clipboard blocked */ }
  }

  const done = res ? res.legs.filter((l) => l.converted).length : 0
  const n = res ? res.legs.length : 0
  const missing = n - done
  const cFrom = res ? book(res.from)[1] : fromName
  const cTo = res ? book(res.to)[1] : toName
  const fromTotal = res?.from_total ?? (res ? res.legs.reduce((t, l) => t * (l.from_odds ?? 1), 1) : null)
  const toTotal = res?.to_total ?? (res ? res.legs.filter((l) => l.converted).reduce((t, l) => t * (l.to_odds ?? 1), 1) : null)

  return (
    <div className="sv-cols cv">
      <div className="sv-main">
        <section aria-labelledby="conv-h" className="cv-card">
          <h2 id="conv-h" className="sr-only">Booking code converter</h2>
          <div className="cv-pair">
            <BookSelect label="Convert from" value={from} onChange={(v) => { setFrom(v); reset() }} />
            <button type="button" className="cv-swap" aria-label={`Swap: convert from ${toName} to ${fromName}`} onClick={() => { setFrom(to); setTo(from); reset() }}>
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path className="desk-path" d="M4 7h16M16 3l4 4-4 4M20 17H4M8 13l-4 4 4 4" /><path className="phone-path" d="M7 4v16M3 16l4 4 4-4M17 20V4M13 8l4-4 4 4" /></svg>
            </button>
            <BookSelect label="Convert to" value={to} onChange={(v) => { setTo(v); reset() }} />
          </div>
          <div className="cv-row">
            <label className="cv-field cv-f-code">
              <span className="lab">{fromName} booking code</span>
              <span className={'cv-codebox' + (status === 'error' ? ' err' : '')}>
                <input type="text" value={code} onChange={(e) => { setCode(e.target.value); reset() }} onKeyDown={(e) => { if (e.key === 'Enter') convert() }} placeholder="Enter booking code" autoComplete="off" autoCapitalize="characters" spellCheck={false} aria-invalid={status === 'error'} maxLength={40} />
                <button type="button" onClick={paste}><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><rect x="8" y="3" width="8" height="4" rx="1" /><path d="M8 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" /></svg>Paste</button>
              </span>
            </label>
            <label className="cv-field cv-f-country">
              <span className="lab">Country</span>
              <span className="cv-sel">
                <select value={country} onChange={(e) => { setCountry(e.target.value); reset() }}>
                  <option value="ng">Nigeria</option>
                  <option value="gh">Ghana</option>
                  <option value="ke">Kenya</option>
                </select>
                <Chev />
              </span>
            </label>
          </div>
          {status === 'error' && (
            <p role="alert" className="cv-err"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 8v5M12 16.5v.5" /></svg>{error}</p>
          )}
          <button type="button" className="cv-go" onClick={convert} aria-disabled={busy} style={{ cursor: busy ? 'progress' : 'pointer' }}>
            {busy && <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" aria-hidden="true" className="spin"><path d="M12 3a9 9 0 1 0 9 9" /></svg>}
            {busy ? `Converting your ${fromName} code…` : `Convert to ${toName}`}
            {!busy && <Arrow size={18} />}
          </button>
        </section>

        {status === 'done' && res && (
          <section aria-labelledby="res-h" aria-live="polite" className="slip-card cv-res">
            <div className="slip-top cv-top">
              <span className="tt">
                <h2 id="res-h">Your {cTo} code is ready</h2>
                <span>From {cFrom} · {done} of {n} selections converted</span>
              </span>
              <span className={'chip' + (missing ? ' part' : '')}>{missing ? 'Partly converted' : 'All converted'}</span>
            </div>
            <div className="cv-newcode">
              <div className="lab">{cTo} booking code</div>
              <div className="r">
                <div className="code">
                  <code>{res.code}</code>
                  <button type="button" className={'copybtn' + (copied ? ' ok' : '')} aria-label={copied ? 'Booking code copied' : 'Copy booking code'} onClick={copy}>{copied ? <Check /> : <Copy />}</button>
                </div>
                <a href={book(res.to)[4]} target="_blank" rel="nofollow noopener noreferrer" className="open" style={{ background: book(res.to)[2] }}>
                  <span>Open</span><Parts id={res.to} />
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8" /></svg>
                </a>
              </div>
            </div>
            <div aria-hidden="true" className="cv-th"><span className="s">Selection</span><span className="o">{cFrom}</span><span className="o">{cTo}</span><span className="st" /></div>
            {res.legs.map((l, i) => (
              <div key={i} className={'cv-leg' + (l.converted ? '' : ' miss')}>
                <span className="s">
                  {l.path ? <Link href={l.path} className="m">{l.match}</Link> : <span className="m">{l.match}</span>}
                  {(l.time || l.league) && <span className="meta">{[l.time, l.league].filter(Boolean).join(' · ')}</span>}
                  <span className="pk">{l.market && <span className="mk">{l.market}</span>}{l.pick}</span>
                  {!l.converted && <span className="why">{l.reason}</span>}
                </span>
                <span className="o from">{l.from_odds?.toFixed(2) ?? '–'}</span>
                <span className="o to">{l.converted ? l.to_odds?.toFixed(2) ?? '–' : '–'}</span>
                <span role="img" aria-label={l.converted ? 'Converted' : 'Not converted'} className={'st ' + (l.converted ? 'ok' : 'no')}>
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={l.converted ? 'M5 12l5 5 9-10' : 'M6 6l12 12M18 6L6 18'} /></svg>
                </span>
              </div>
            ))}
            <div className="cv-total">
              <span className="s">Total odds <span>· {done} of {n} on {cTo}</span></span>
              <span className="o from">{fromTotal?.toFixed(2) ?? '–'}</span>
              <span className="o to">{toTotal?.toFixed(2) ?? '–'}</span>
              <span className="st" />
            </div>
            {missing > 0 && (
              <p className="cv-warn"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 3l10 18H2z" /><path d="M12 10v4M12 17.5v.5" /></svg>
                <span>{missing === 1 ? `1 selection is not offered on ${cTo}, so the new code has ${done} selections and lower total odds.` : `${missing} selections are not offered on ${cTo}.`}</span>
              </p>
            )}
            <p className="cv-fine">Odds and markets can change before kick-off. Check the slip on your bookmaker before you place it. 18+ only.</p>
          </section>
        )}

        <section aria-labelledby="pop-h" className="st-card st-pad cv-pop">
          <h2 id="pop-h">Popular conversions</h2>
          <div className="r">
            {POPULAR.map(([f, t]) => (
              <button key={f + t} type="button" aria-pressed={from === f && to === t} onClick={() => { setFrom(f); setTo(t); reset() }}>{book(f)[1]}<Arrow />{book(t)[1]}</button>
            ))}
          </div>
        </section>

        <section aria-labelledby="how-h" className="st-card st-pad cv-how">
          <h2 id="how-h">How to convert a booking code</h2>
          <ol>
            {STEPS.map(([t, x], i) => (
              <li key={t}><span aria-hidden="true" className="n">{i + 1}</span><span><b>{t}</b><span>{x}</span></span></li>
            ))}
          </ol>
        </section>

        <section aria-labelledby="faq-h" className="st-card cv-faq">
          <h2 id="faq-h">Questions about converting codes</h2>
          {CONVERT_FAQ.map(([q, a], i) => (
            <div key={q} className="q">
              <h3><button type="button" aria-expanded={faq === i} onClick={() => setFaq(faq === i ? -1 : i)}><span>{q}</span><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5B6577" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></button></h3>
              {faq === i && <p>{a}</p>}
            </div>
          ))}
        </section>
      </div>

      <aside className="sv-aside cv-aside">
        <section aria-labelledby="codes-h" className="cv-codes">
          <div className="hd">
            <h2 id="codes-h">Today’s booking codes</h2>
            <span>Our slips, ready for SportyBet, Bet9ja and 1xBet</span>
          </div>
          {slips.map((s) => (
            <Link key={s.path} href={s.path}>
              <span className="nm"><b>{s.name}</b><small>{s.picks} {s.picks === 1 ? 'pick' : 'picks'}</small></span>
              <span className="od">{s.total?.toFixed(2) ?? '–'}</span>
              <span className="get">Get code</span>
            </Link>
          ))}
        </section>
        <section aria-labelledby="books-h" className="cv-books">
          <h2 id="books-h">Supported bookmakers</h2>
          <p>Convert between any two of these.</p>
          <div className="r">{BOOKS.map(([id, , bg]) => <span key={id} style={{ background: bg }}><Parts id={id} /></span>)}</div>
        </section>
      </aside>
    </div>
  )
}
