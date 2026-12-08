'use client'
import Link from 'next/link'
import { useState } from 'react'

/* Sign in, create an account, check the code, reset a password (design: Auth). */

type Mode = 'signin' | 'signup' | 'verify' | 'forgot' | 'reset' | 'done'
type Done = 'signin' | 'signup' | 'reset'

const TEXT: Record<Exclude<Mode, 'done'>, [string, string, string, string, string]> = {
  signin: ['Sign in', 'Welcome back. Sign in to see your leagues, saved matches and alerts.', 'Sign in', 'New to FootballPredict?', 'Create a free account'],
  signup: ['Create your free account', 'Follow your leagues, save matches and get tips on WhatsApp.', 'Create account', 'Already have an account?', 'Sign in'],
  verify: ['Check your messages', '', 'Verify', 'Wrong number?', 'Change it'],
  forgot: ['Reset your password', 'Enter the phone number or email on your account and we will send you a code.', 'Send code', 'Remembered it?', 'Sign in'],
  reset: ['Choose a new password', 'Use at least 8 characters. Avoid one you use on a bookmaker account.', 'Save password', 'Changed your mind?', 'Sign in'],
}
const DONE: Record<Done, [string, string, string]> = {
  signin: ['You’re signed in', 'Your leagues and saved matches are ready.', 'Go to my account'],
  signup: ['Your account is ready', 'Pick your leagues next, so their tips show first.', 'Set up my account'],
  reset: ['Password changed', 'Sign in with your new password.', 'Sign in'],
}
const PERKS = [
  'Follow your leagues, from the Premier League to the NPFL, and see their tips first.',
  'Get today’s tips and booking codes on WhatsApp or Telegram.',
  'Save matches and get a reminder before kick-off.',
  'Free to join. VIP picks are optional.',
]
const EYE = 'M2 12c1-2 5-7 10-7s9 5 10 7c-1 2-5 7-10 7S3 14 2 12zM12 9a3 3 0 1 0 0 6a3 3 0 1 0 0-6'
const EYE_OFF = 'M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.1A9.9 9.9 0 0 1 12 5c5 0 9 5 10 7a13 13 0 0 1-3 3.9M6.6 6.6A13 13 0 0 0 2 12c1 2 5 7 10 7a9.7 9.7 0 0 0 4-.9'
const Check = () => <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3.2" strokeLinecap="round" strokeLinejoin="round"><path d="M5 12l5 5 9-10" /></svg>

export default function AuthView({ initial = 'signin' }: { initial?: 'signin' | 'signup' }) {
  const [mode, setMode] = useState<Mode>(initial)
  const [done, setDone] = useState<Done>('signin')
  const [verifyFor, setVerifyFor] = useState<'signup' | 'reset'>('signup')
  const [via, setVia] = useState<'phone' | 'email'>('phone')
  const [cc, setCc] = useState('234')
  const [phone, setPhone] = useState('')
  const [email, setEmail] = useState('')
  const [name, setName] = useState('')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [show, setShow] = useState(false)
  const [adult, setAdult] = useState(false)
  const [wa, setWa] = useState(false)
  const [sentTo, setSentTo] = useState('')
  const [sent, setSent] = useState(false)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [form, setForm] = useState('')
  const [busy, setBusy] = useState(false)

  const go = (m: Mode) => { setMode(m); setErrors({}); setForm(''); setCode(''); setSent(false); if (m !== 'verify') setPassword('') }
  const who = { via, cc, phone, email }

  const check = (): Record<string, string> => {
    const e: Record<string, string> = {}
    const needContact = mode === 'signin' || mode === 'signup' || mode === 'forgot'
    if (needContact && via === 'phone' && phone.replace(/\D/g, '').length < 9) e.phone = 'Enter your phone number without the first 0, for example 803 123 4567.'
    if (needContact && via === 'email' && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.trim())) e.email = 'Enter an email address like you@example.com.'
    if (mode === 'signup' && name.trim().length < 2) e.name = 'Enter your name.'
    if (mode === 'signin' && !password) e.password = 'Enter your password.'
    if ((mode === 'signup' || mode === 'reset') && password.length < 8) e.password = 'Use at least 8 characters.'
    if (mode === 'signup' && !adult) e.adult = 'You need to be 18 or older to create an account.'
    if (mode === 'verify' && !/^\d{6}$/.test(code)) e.code = 'Enter the 6 digits from the message.'
    return e
  }

  const call = async (action: string, body: Record<string, unknown>) => {
    const r = await fetch(`/api/auth/${action}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
    const d = await r.json().catch(() => ({}))
    if (!r.ok) {
      const field = typeof d.field === 'string' && ['name', 'phone', 'email', 'password', 'code', 'adult'].includes(d.field) ? d.field : ''
      if (field) setErrors({ [field]: d.message }); else setForm(d.message ?? 'Something went wrong. Please try again.')
      return null
    }
    return d as Record<string, unknown>
  }

  const submit = async () => {
    if (busy) return
    const e = check()
    setErrors(e); setForm('')
    if (Object.keys(e).length) return
    setBusy(true)
    try {
      if (mode === 'signin') {
        const d = await call('signin', { ...who, password })
        if (d?.verify) { setSentTo(String(d.sent_to)); setVerifyFor('signup'); go('verify') } else if (d) { setDone('signin'); setMode('done') }
      } else if (mode === 'signup') {
        const d = await call('signup', { ...who, name, password, adult, whatsapp: wa })
        if (d) { setSentTo(String(d.sent_to)); setVerifyFor('signup'); go('verify') }
      } else if (mode === 'forgot') {
        const d = await call('forgot', who)
        if (d) { setSentTo(String(d.sent_to)); setVerifyFor('reset'); go('verify') }
      } else if (mode === 'verify') {
        const d = await call('verify', { ...who, code, purpose: verifyFor })
        if (d) {
          if (verifyFor === 'reset') { setMode('reset'); setErrors({}); setPassword('') } else { setDone('signup'); setMode('done') }
        }
      } else if (mode === 'reset') {
        const d = await call('reset', { ...who, code, password })
        if (d) { setDone('reset'); setMode('done'); setPassword('') }
      }
    } finally { setBusy(false) }
  }

  const resend = async () => {
    const d = await call('resend', { ...who, purpose: verifyFor })
    if (d) setSent(true)
  }

  const t = mode === 'done' ? null : TEXT[mode]
  const title = mode === 'done' ? DONE[done][0] : t![0]
  const sub = mode === 'done' ? DONE[done][1] : mode === 'verify' ? `We sent a 6-digit code to ${sentTo || 'your phone'}.` : t![1]
  const switchGo = () => (mode === 'signin' ? go('signup') : mode === 'verify' ? go(verifyFor === 'reset' ? 'forgot' : 'signup') : go('signin'))
  const back = () => go(mode === 'reset' ? 'forgot' : mode === 'verify' ? (verifyFor === 'reset' ? 'forgot' : 'signup') : 'signin')
  const err = (k: string) => errors[k] ? <span role="alert" className="au-err">{errors[k]}</span> : null
  const passMode = mode === 'signin' || mode === 'signup' || mode === 'reset'
  const contact = mode === 'signin' || mode === 'signup' || mode === 'forgot'

  return (
    <div className="au">
      <section aria-labelledby="auth-h" className="au-card">
        {(mode === 'verify' || mode === 'forgot' || mode === 'reset') && (
          <button type="button" className="au-back" onClick={back}><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6" /></svg>Back</button>
        )}
        <h1 id="auth-h">{title}</h1>
        <p className="sub">{sub}</p>

        {mode !== 'done' && (
          <>
            {contact && (
              <div role="group" aria-label="Use" className="au-via">
                {(['phone', 'email'] as const).map((v) => <button key={v} type="button" aria-pressed={via === v} onClick={() => { setVia(v); setErrors({}) }}>{v === 'phone' ? 'Phone' : 'Email'}</button>)}
              </div>
            )}
            <form className="au-form" onSubmit={(e) => { e.preventDefault(); submit() }} noValidate>
              {mode === 'signup' && (
                <label><span className="l">Full name</span><input type="text" value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" placeholder="As on your bookmaker account" aria-invalid={!!errors.name} className={errors.name ? 'bad' : ''} />{err('name')}</label>
              )}
              {contact && via === 'phone' && (
                <label><span className="l">Phone number</span>
                  <span className="ph">
                    <span className="ccw"><select value={cc} onChange={(e) => setCc(e.target.value)} aria-label="Country code"><option value="234">NG +234</option><option value="233">GH +233</option><option value="254">KE +254</option><option value="256">UG +256</option></select><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#111111" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></span>
                    <input type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} autoComplete="tel-national" inputMode="tel" placeholder="803 123 4567" aria-invalid={!!errors.phone} className={errors.phone ? 'bad' : ''} />
                  </span>{err('phone')}
                </label>
              )}
              {contact && via === 'email' && (
                <label><span className="l">Email</span><input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" placeholder="you@example.com" aria-invalid={!!errors.email} className={errors.email ? 'bad' : ''} />{err('email')}</label>
              )}
              {mode === 'verify' && (
                <label><span className="l">6-digit code</span><input type="text" value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))} autoComplete="one-time-code" inputMode="numeric" maxLength={6} placeholder="••••••" aria-invalid={!!errors.code} className={'code' + (errors.code ? ' bad' : '')} />{err('code')}
                  <span className="rs">{sent ? 'New code sent.' : 'Didn’t get it?'} <button type="button" onClick={resend}>{sent ? 'Send again' : 'Resend code'}</button></span>
                </label>
              )}
              {passMode && (
                <label><span className="lr"><span className="l">{mode === 'reset' ? 'New password' : 'Password'}</span>{mode === 'signin' && <button type="button" onClick={() => go('forgot')}>Forgot password?</button>}</span>
                  <span className="pw">
                    <input type={show ? 'text' : 'password'} value={password} onChange={(e) => setPassword(e.target.value)} autoComplete={mode === 'signin' ? 'current-password' : 'new-password'} placeholder={mode === 'signin' ? 'Your password' : 'At least 8 characters'} aria-invalid={!!errors.password} className={errors.password ? 'bad' : ''} />
                    <button type="button" onClick={() => setShow(!show)} aria-label={show ? 'Hide password' : 'Show password'}><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={show ? EYE_OFF : EYE} /></svg></button>
                  </span>{err('password')}
                </label>
              )}
              {mode === 'signup' && (
                <div className="au-consent">
                  <button type="button" role="checkbox" aria-checked={adult} onClick={() => setAdult(!adult)}><span aria-hidden="true" className={'bx' + (adult ? ' on' : '')}>{adult && <Check />}</span><span>I am 18 or older</span></button>
                  {err('adult')}
                  <button type="button" role="checkbox" aria-checked={wa} onClick={() => setWa(!wa)}><span aria-hidden="true" className={'bx' + (wa ? ' on' : '')}>{wa && <Check />}</span><span>Send me today’s tips and booking codes on WhatsApp</span></button>
                </div>
              )}
              {form && <p role="alert" className="au-form-err">{form}</p>}
              <button type="submit" className="au-go" aria-disabled={busy}>{busy ? 'Please wait…' : t![2]}</button>
              {(mode === 'signin' || mode === 'signup') && (
                <>
                  <div aria-hidden="true" className="au-or"><span />or<span /></div>
                  <button type="button" className="au-google" onClick={() => setForm('Google sign-in is not switched on yet. Use your phone number or email for now.')}>Continue with Google</button>
                </>
              )}
              {mode === 'signup' && <p className="au-terms">By creating an account you agree to our <b>terms</b> and <b>privacy policy</b>.</p>}
            </form>
            <p className="au-switch">{t![3]} <button type="button" onClick={switchGo}>{t![4]}</button></p>
          </>
        )}

        {mode === 'done' && (
          <div className="au-done">
            <span aria-hidden="true" className="ok"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round"><path d="M5 12l5 5 9-10" /></svg></span>
            {done === 'reset'
              ? <button type="button" className="au-go" onClick={() => go('signin')}>{DONE[done][2]}<Arrow /></button>
              : <a href={done === 'signup' ? '/account?tab=prefs' : '/account'} className="au-go">{DONE[done][2]}<Arrow /></a>}
          </div>
        )}
      </section>

      <aside aria-labelledby="why-h" className="au-why desk-flex">
        <div>
          <span className="k">Free account</span>
          <h2 id="why-h">More from your tips, in one place</h2>
          <ul>{PERKS.map((p) => <li key={p}><span aria-hidden="true"><Check /></span><span>{p}</span></li>)}</ul>
        </div>
        <p><span aria-hidden="true">18+</span>Accounts are for people aged 18 and over. Bet only what you can afford to lose.</p>
      </aside>
    </div>
  )
}

const Arrow = () => <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
