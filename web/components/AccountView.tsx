'use client'
import Link from 'next/link'
import { useEffect, useRef, useState } from 'react'
import { timeText, useVisitorTz } from './KickTime'

/* My account (design: Account): overview, profile, leagues and alerts,
   membership and security. */

export interface MeData {
  member: {
    name: string; initials: string; email: string | null; phone: string | null; phone_verified: boolean; email_verified: boolean
    country: string; plan: string; since: string; whatsapp: boolean; two_step: boolean
    leagues: string[]; alerts: Record<string, boolean>; odds: 'dec' | 'frac' | 'us'; pause_until: string | null
  }
  saved: { id: number; kickoff: string; match: string; league: string; path: string; tip: string | null; odds: number | null }[]
  devices: { id: number; device: string; last_used_at: string | null; current: boolean }[]
  leagues: { code: string; name: string }[]
  vip_price: string | null
}
type Tab = 'overview' | 'profile' | 'prefs' | 'membership' | 'security'

const TABS: [Tab, string, string][] = [
  ['overview', 'Overview', 'M3 11l9-7 9 7M5 10v10h14V10'],
  ['profile', 'Profile', 'M12 12a4 4 0 1 0 0-8a4 4 0 1 0 0 8M4 21c1-4 4-6 8-6s7 2 8 6'],
  ['prefs', 'Leagues and alerts', 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21h4'],
  ['membership', 'Membership', 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z'],
  ['security', 'Security', 'M12 3l8 3v6c0 5-3.5 8-8 9c-4.5-1-8-4-8-9V6z'],
]
const ALERTS: [string, string, string][] = [
  ['wa', 'Daily tips on WhatsApp', 'Your leagues’ tips and booking codes, around 9:00 each morning.'],
  ['tg', 'Daily tips on Telegram', 'The same message, in our Telegram channel.'],
  ['ko', 'Kick-off reminders', '30 minutes before each match you’ve saved.'],
  ['mail', 'Weekly email', 'Last week’s results and the weekend’s best previews.'],
]
const ODDS: ['dec' | 'frac' | 'us', string, string][] = [['dec', 'Decimal', '1.50'], ['frac', 'Fractional', '1/2'], ['us', 'American', '-200']]
const FREE = ['All daily predictions and statistics', 'Bet slips and booking codes', 'Follow leagues and save matches', 'Tips on WhatsApp or Telegram']
const VIP = ['Everything in Free', 'VIP picks from our analysts each day', 'Booking codes an hour earlier', 'Correct score and HT/FT picks', 'No ads']
const PAY: [string, string, string][] = [['card', 'Card', 'Visa, Mastercard, Verve'], ['bank', 'Bank transfer', 'Pay from your bank app'], ['ussd', 'USSD', 'Dial a code, no internet needed']]
const Arrow = () => <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
const Tick = ({ size = 14, w = 3 }: { size?: number; w?: number }) => <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={w} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10" /></svg>

async function post(action: string, body: unknown): Promise<{ ok: boolean; data: Record<string, unknown> }> {
  try {
    const r = await fetch(`/api/account/${action}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
    const data = await r.json().catch(() => ({}))
    if (r.status === 401) window.location.href = '/login'
    return { ok: r.ok, data }
  } catch {
    return { ok: false, data: { message: 'We can’t reach our servers right now. Please try again in a minute.' } }
  }
}

export default function AccountView({ d, initialTab = 'overview' }: { d: MeData; initialTab?: Tab }) {
  const tz = useVisitorTz()
  const m = d.member
  const [tab, setTab] = useState<Tab>(initialTab)
  const [toast, setToast] = useState('')
  const [err, setErr] = useState('')
  const [name, setName] = useState(m.name)
  const [pname, setPname] = useState(m.name)
  const [pemail, setPemail] = useState(m.email ?? '')
  const [pcountry, setPcountry] = useState(m.country)
  const [follow, setFollow] = useState<string[]>(m.leagues)
  const [alerts, setAlerts] = useState<Record<string, boolean>>({ wa: m.whatsapp, ...m.alerts })
  const [odds, setOdds] = useState(m.odds)
  const [pause, setPause] = useState(m.pause_until)
  const [saved, setSaved] = useState(d.saved)
  const [devices, setDevices] = useState(d.devices)
  const [twoStep, setTwoStep] = useState(m.two_step)
  const [pay, setPay] = useState(false)
  const [payWay, setPayWay] = useState('card')
  const [cur, setCur] = useState('')
  const [npw, setNpw] = useState('')
  const [delPw, setDelPw] = useState('')
  const [delOpen, setDelOpen] = useState(false)
  const [phone, setPhone] = useState(m.phone)
  const [phoneOk, setPhoneOk] = useState(m.phone_verified)
  const [chg, setChg] = useState<string | null>(null)
  const [cc, setCc] = useState('234')
  const [sent, setSent] = useState('')
  const [code, setCode] = useState('')

  const nav = useRef<HTMLElement>(null)
  // on phones the tabs scroll sideways: keep the current one in view
  useEffect(() => {
    const el = nav.current
    const cur = el?.querySelector<HTMLElement>('[aria-current="page"]')
    if (el && cur && el.scrollWidth > el.clientWidth) el.scrollTo({ left: Math.max(0, cur.offsetLeft - el.offsetLeft - 12) })
  }, [tab])
  const pick = (t: Tab) => { setTab(t); setToast(''); setErr('') }
  const done = (r: { ok: boolean; data: Record<string, unknown> }, okText: string) => {
    if (r.ok) { setToast(okText); setErr('') } else { setErr(String(r.data.message ?? 'Something went wrong. Please try again.')); setToast('') }
    return r.ok
  }
  const savePrefs = (body: Record<string, unknown>, text = 'Saved.') => post('prefs', body).then((r) => done(r, text))
  const longDate = (iso: string) => new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short', day: 'numeric', month: 'long' }).format(new Date(iso))
  const ago = (iso: string | null) => {
    if (!iso) return ''
    const mins = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
    return mins < 15 ? 'active now' : mins < 60 * 24 ? `${Math.round(mins / 60) || 1} hours ago` : `${Math.round(mins / 1440)} days ago`
  }
  const firstName = name.split(' ')[0]
  const vip = m.plan === 'vip'

  return (
    <>
      <div className="ac-head">
        <div className="who">
          <span aria-hidden="true" className="av">{m.initials}</span>
          <span><h1>My account</h1><span className="nm">{name}<span className="pl">{vip ? 'VIP member' : 'Free member'}</span></span></span>
        </div>
        <button type="button" className="ac-out" onClick={async () => { await fetch('/api/auth/signout', { method: 'POST' }).catch(() => null); window.location.href = '/' }}>
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10" /></svg>Sign out
        </button>
      </div>

      <div className="ac-cols">
        <nav aria-label="Account" className="ac-nav" ref={nav}>
          {TABS.map(([k, l, icon]) => (
            <button key={k} type="button" aria-current={tab === k ? 'page' : undefined} onClick={() => pick(k)}><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={icon} /></svg>{l}</button>
          ))}
        </nav>
        <div className="ac-main">
          {toast && <p role="status" className="ac-toast"><Tick size={18} w={2.6} />{toast}</p>}
          {err && <p role="alert" className="ac-err">{err}</p>}

          {tab === 'overview' && (
            <>
              <section aria-labelledby="mem-h" className="ac-hero">
                <span>
                  <span className="pl">{vip ? 'VIP member' : 'Free member'}</span>
                  <h2 id="mem-h">Welcome back, {firstName}</h2>
                  <span className="sub">Member since {m.since}{phoneOk ? ' · phone verified' : m.email_verified ? ' · email verified' : ''}</span>
                </span>
                {!vip && <button type="button" onClick={() => pick('membership')}>Upgrade to VIP<Arrow /></button>}
              </section>
              <div className="ac-stats">
                {([[String(follow.length), 'leagues followed', 'prefs'], [String(saved.length), 'saved matches', 'overview'], [alerts.wa ? 'On' : 'Off', 'WhatsApp tips', 'prefs']] as [string, string, Tab][]).map(([v, l, t]) => (
                  <button key={l} type="button" onClick={() => pick(t)}><b>{v}</b><span>{l}</span></button>
                ))}
              </div>
              <section aria-labelledby="saved-h" className="ac-card ac-saved">
                <div className="h"><h2 id="saved-h">Your saved matches</h2><Link href="/today-predictions">Today’s tips</Link></div>
                {saved.map((s) => (
                  <div key={s.id} className="r">
                    <span className="tm">{timeText(s.kickoff, tz)}</span>
                    <Link href={s.path} className="mt"><b>{s.match}</b><small>{s.league} · reminder 30 min before</small></Link>
                    <span className="tp">{s.tip ?? '–'}</span>
                    <span className="od">{s.odds?.toFixed(2) ?? '–'}</span>
                    <button type="button" aria-label={`Remove ${s.match} from saved matches`} onClick={async () => { const r = await post('saved', { fixture_id: s.id, on: false }); if (r.ok) setSaved(saved.filter((x) => x.id !== s.id)) }}>
                      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                    </button>
                  </div>
                ))}
                {saved.length === 0 && <p className="none">No saved matches. Tap the bookmark on any match to save it here.</p>}
              </section>
            </>
          )}

          {tab === 'profile' && (
            <section aria-labelledby="prof-h" className="ac-card ac-pad">
              <h2 id="prof-h">Profile</h2>
              <div className="ac-fields">
                <label><span>Full name</span><input type="text" value={pname} onChange={(e) => setPname(e.target.value)} autoComplete="name" /></label>
                <label><span>Email</span><input type="email" value={pemail} onChange={(e) => setPemail(e.target.value)} autoComplete="email" placeholder="Add an email for receipts" /></label>
                <div><span>Phone number</span><span className="ph"><span className="n">{phone ?? 'No phone number yet'}</span>{phone && phoneOk && <span className="ok">Verified</span>}<button type="button" aria-expanded={chg !== null} onClick={() => { setChg(chg === null ? '' : null); setSent(''); setCode('') }}>{phone ? 'Change' : 'Add'}</button></span></div>
                {chg !== null && (
                  <div className="ac-chg">
                    {!sent ? (
                      <>
                        <label><span>New phone number</span>
                          <span className="row">
                            <span className="ccw"><select value={cc} onChange={(e) => setCc(e.target.value)} aria-label="Country code"><option value="234">NG +234</option><option value="233">GH +233</option><option value="254">KE +254</option><option value="256">UG +256</option></select><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#111111" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></span>
                            <input type="tel" value={chg} onChange={(e) => setChg(e.target.value)} autoComplete="tel-national" inputMode="tel" placeholder="803 123 4567" />
                          </span>
                        </label>
                        <button type="button" className="ac-btn2" onClick={async () => { const r = await post('phone', { cc, phone: chg }); if (done(r, '')) { setToast(''); setSent(String(r.data.sent_to)) } }}>Send code</button>
                      </>
                    ) : (
                      <>
                        <label><span>We sent a 6-digit code to {sent}.</span><input type="text" value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))} autoComplete="one-time-code" inputMode="numeric" placeholder="123456" className="code" /></label>
                        <button type="button" className="ac-btn2" onClick={async () => { const r = await post('phone', { cc, phone: chg, code }); if (done(r, 'Phone number changed.')) { setPhone(String(r.data.phone)); setPhoneOk(true); setChg(null); setSent('') } }}>Confirm</button>
                      </>
                    )}
                  </div>
                )}
                <label><span>Country</span><span className="sel"><select value={pcountry} onChange={(e) => setPcountry(e.target.value)}><option value="ng">Nigeria</option><option value="gh">Ghana</option><option value="ke">Kenya</option><option value="ug">Uganda</option><option value="other">Somewhere else</option></select><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#111111" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></span></label>
              </div>
              <button type="button" className="ac-btn" onClick={async () => { const r = await post('profile', { name: pname, email: pemail, country: pcountry }); if (done(r, 'Profile saved.')) setName(pname) }}>Save changes</button>
            </section>
          )}

          {tab === 'prefs' && (
            <>
              <section aria-labelledby="lg-h" className="ac-card ac-pad">
                <h2 id="lg-h">Leagues you follow</h2>
                <p className="ac-sub">Their tips show first on the homepage and in your alerts.</p>
                <div role="group" aria-label="Leagues" className="ac-chips">
                  {d.leagues.map((l) => {
                    const on = follow.includes(l.code)
                    return <button key={l.code} type="button" aria-pressed={on} onClick={() => { const next = on ? follow.filter((x) => x !== l.code) : [...follow, l.code]; setFollow(next); savePrefs({ leagues: next }) }}>{on && <Tick />}{l.name}</button>
                  })}
                </div>
              </section>
              <section aria-labelledby="nt-h" className="ac-card ac-list">
                <h2 id="nt-h">Alerts</h2>
                {ALERTS.map(([k, l, n]) => (
                  <div key={k} className="ac-sw">
                    <span><b>{l}</b><small>{n}</small></span>
                    <button type="button" role="switch" aria-checked={!!alerts[k]} aria-label={l} onClick={() => { const next = { ...alerts, [k]: !alerts[k] }; setAlerts(next); savePrefs({ alerts: next }) }}><span aria-hidden="true" /></button>
                  </div>
                ))}
              </section>
              <section aria-labelledby="od-h" className="ac-card ac-pad">
                <h2 id="od-h">Odds format</h2>
                <div role="group" aria-label="Odds format" className="ac-seg">
                  {ODDS.map(([k, l, eg]) => <button key={k} type="button" aria-pressed={odds === k} onClick={() => { setOdds(k); savePrefs({ odds: k }) }}><b>{l}</b><small>{eg}</small></button>)}
                </div>
              </section>
              <section aria-labelledby="br-h" className="ac-card ac-pad">
                <h2 id="br-h">Take a break</h2>
                <p className="ac-sub">Pause every tip, alert and booking code we send you. You can still read the site.</p>
                {!pause ? (
                  <div className="ac-breaks">
                    {([[1, '24 hours'], [7, '7 days'], [30, '30 days']] as [number, string][]).map(([n, l]) => (
                      <button key={n} type="button" onClick={async () => { const r = await post('prefs', { pause_days: n }); if (done(r, 'Tips paused.')) setPause(String(r.data.pause_until)) }}>Pause for {l}</button>
                    ))}
                  </div>
                ) : (
                  <p className="ac-paused"><span>Tips are paused until {longDate(pause)}.</span><button type="button" onClick={async () => { const r = await post('prefs', { pause_days: 0 }); if (done(r, 'Tips are back on.')) setPause(null) }}>Undo</button></p>
                )}
              </section>
            </>
          )}

          {tab === 'membership' && (
            <>
              <div className="ac-plans">
                <section className="ac-plan">
                  <span className="t"><h2>Free</h2>{!vip && <span className="cur">Your plan</span>}</span>
                  <span className="pr">₦0</span>
                  <ul>{FREE.map((x) => <li key={x}><Tick size={16} w={2.8} /><span>{x}</span></li>)}</ul>
                </section>
                <section className="ac-plan vip">
                  <span className="t"><h2>VIP</h2>{vip && <span className="cur">Your plan</span>}</span>
                  <span className="pr">{d.vip_price ? <>₦{d.vip_price}<span> a month</span></> : <span className="soon">Coming soon</span>}</span>
                  <ul>{VIP.map((x) => <li key={x}><Tick size={16} w={2.8} /><span>{x}</span></li>)}</ul>
                  {!vip && <button type="button" onClick={() => setPay(true)}>Upgrade to VIP</button>}
                </section>
              </div>
              {pay && (
                <section aria-labelledby="pay-h" className="ac-card ac-pad">
                  <h2 id="pay-h">How would you like to pay?</h2>
                  <div className="ac-pay">
                    {PAY.map(([k, l, n]) => <button key={k} type="button" aria-pressed={payWay === k} onClick={() => setPayWay(k)}><b>{l}</b><small>{n}</small></button>)}
                  </div>
                  <button type="button" className="ac-btn" onClick={() => { setErr('VIP payments open soon. We’ll let you know on WhatsApp or by email when they do.'); setToast('') }}>Continue to payment</button>
                  <p className="ac-fine">Payments are handled by our payment partner. We never see or store your card details. Cancel any time from this page.</p>
                </section>
              )}
              <section aria-labelledby="hist-h" className="ac-card ac-pad">
                <h2 id="hist-h" className="sm">Payment history</h2>
                <p className="ac-sub">No payments yet.</p>
              </section>
            </>
          )}

          {tab === 'security' && (
            <>
              <section aria-labelledby="pw-h" className="ac-card ac-pad">
                <h2 id="pw-h">Change password</h2>
                <div className="ac-fields">
                  <label><span>Current password</span><input type="password" value={cur} onChange={(e) => setCur(e.target.value)} autoComplete="current-password" /></label>
                  <label><span>New password</span><input type="password" value={npw} onChange={(e) => setNpw(e.target.value)} autoComplete="new-password" placeholder="At least 8 characters" /></label>
                </div>
                <button type="button" className="ac-btn" onClick={async () => {
                  if (npw.length < 8) { setErr('Use at least 8 characters.'); return }
                  const r = await post('password', { current: cur, password: npw })
                  if (done(r, 'Password updated. Other devices have been signed out.')) { setCur(''); setNpw(''); setDevices(devices.filter((x) => x.current)) }
                }}>Update password</button>
              </section>
              <section aria-labelledby="tfa-h" className="ac-card ac-list">
                <div className="ac-sw top">
                  <span><h2 id="tfa-h" className="sm">Two-step sign-in</h2><small>We text you a code when you sign in on a new device.</small></span>
                  <button type="button" role="switch" aria-checked={twoStep} aria-label="Two-step sign-in" onClick={async () => { const r = await post('two-step', { on: !twoStep }); if (done(r, !twoStep ? 'Two-step sign-in is on.' : 'Two-step sign-in is off.')) setTwoStep(!twoStep) }}><span aria-hidden="true" /></button>
                </div>
              </section>
              <section aria-labelledby="dev-h" className="ac-card ac-list dev">
                <h2 id="dev-h" className="sm">Where you’re signed in</h2>
                {devices.map((dv) => (
                  <div key={dv.id} className="ac-dev">
                    <span><b>{dv.device}</b><small>{dv.current ? 'active now · this device' : ago(dv.last_used_at)}</small></span>
                    {!dv.current && <button type="button" onClick={async () => { const r = await post('device', { id: dv.id }); if (done(r, `Signed out of ${dv.device}.`)) setDevices(devices.filter((x) => x.id !== dv.id)) }}>Sign out</button>}
                  </div>
                ))}
              </section>
              <section aria-labelledby="del-h" className="ac-card ac-pad ac-danger">
                <h2 id="del-h" className="sm">Delete account</h2>
                <p className="ac-sub">This removes your profile, leagues and saved matches. It can’t be undone.</p>
                {!delOpen ? <button type="button" className="ac-del" onClick={() => setDelOpen(true)}>Delete my account</button> : (
                  <div className="ac-fields">
                    <label><span>Enter your password to confirm</span><input type="password" value={delPw} onChange={(e) => setDelPw(e.target.value)} autoComplete="current-password" /></label>
                    <button type="button" className="ac-del" onClick={async () => { const r = await post('delete', { password: delPw }); if (r.ok) window.location.href = '/'; else done(r, '') }}>Delete my account for good</button>
                  </div>
                )}
              </section>
            </>
          )}
        </div>
      </div>
    </>
  )
}
