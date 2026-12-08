'use client'
import Link from 'next/link'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Left, Pause, Play, Right } from './Icons'

export interface Slide { title: string; href: string }

const ART = [
  <svg key="0" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice"><rect width="400" height="225" fill="#166534" /><g fill="#15803D"><rect x="0" y="0" width="50" height="225" /><rect x="100" y="0" width="50" height="225" /><rect x="200" y="0" width="50" height="225" /><rect x="300" y="0" width="50" height="225" /></g><g fill="none" stroke="#FFFFFF" strokeOpacity="0.85" strokeWidth="2"><rect x="12" y="12" width="376" height="201" /><line x1="200" y1="12" x2="200" y2="213" /><circle cx="200" cy="112.5" r="30" /><rect x="12" y="62" width="44" height="101" /><rect x="344" y="62" width="44" height="101" /></g><circle cx="258" cy="92" r="9" fill="#FFE57B" stroke="#111111" strokeWidth="2" /></svg>,
  <svg key="1" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice"><rect width="400" height="225" fill="#0B0B0B" /><polygon points="40,0 90,0 230,225 150,225" fill="#FFE57B" fillOpacity="0.12" /><polygon points="310,0 360,0 250,225 170,225" fill="#FFE57B" fillOpacity="0.12" /><g fill="#FFE57B"><circle cx="65" cy="14" r="7" /><circle cx="335" cy="14" r="7" /></g><g stroke="#2A2A2A" strokeWidth="3"><line x1="0" y1="62" x2="400" y2="62" /><line x1="0" y1="78" x2="400" y2="78" /><line x1="0" y1="94" x2="400" y2="94" /></g><polygon points="40,225 360,225 300,110 100,110" fill="#166534" /><g fill="none" stroke="#FFFFFF" strokeOpacity="0.7" strokeWidth="1.5"><polygon points="52,220 348,220 294,116 106,116" /><line x1="200" y1="116" x2="200" y2="220" /></g></svg>,
  <svg key="2" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice"><rect width="400" height="225" fill="#111111" /><g stroke="#262626" strokeWidth="1"><line x1="40" y1="60" x2="360" y2="60" /><line x1="40" y1="100" x2="360" y2="100" /><line x1="40" y1="140" x2="360" y2="140" /></g><rect x="80" y="95" width="56" height="65" rx="6" fill="#3A3A3A" /><rect x="172" y="103" width="56" height="57" rx="6" fill="#FFE57B" /><rect x="264" y="64" width="56" height="96" rx="6" fill="#FFE57B" /><g fontFamily="Inter, sans-serif" fontWeight="800" fontSize="15" textAnchor="middle" fill="#FFFFFF"><text x="108" y="86">32%</text><text x="200" y="94">28%</text><text x="292" y="55">47%</text></g><g fontFamily="Inter, sans-serif" fontWeight="700" fontSize="14" textAnchor="middle" fill="#A3A3A3"><text x="108" y="178">1</text><text x="200" y="178">X</text><text x="292" y="178">2</text></g></svg>,
  <svg key="3" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice"><rect width="400" height="225" fill="#FFE57B" /><g transform="rotate(-8 200 100)"><rect x="125" y="18" width="160" height="150" rx="12" fill="#FFFFFF" stroke="#111111" strokeWidth="3" /><g stroke="#111111" strokeWidth="3" strokeLinecap="round"><line x1="145" y1="46" x2="255" y2="46" /><line x1="145" y1="70" x2="235" y2="70" /><line x1="145" y1="94" x2="245" y2="94" /></g><line x1="137" y1="114" x2="273" y2="114" stroke="#111111" strokeWidth="2" strokeDasharray="6 6" /><text x="145" y="152" fontFamily="Space Grotesk, Inter, sans-serif" fontSize="30" fontWeight="700" fill="#111111">2.24</text></g></svg>,
]

type Phase = 'in' | 'out' | 'pre'

/** "Latest articles": four slides, the title turning in word by word (from the design canvas). */
export default function HeroSlider({ slides }: { slides: Slide[] }) {
  const [i, setI] = useState(0)
  const [phase, setPhase] = useState<Phase>('in')
  const [paused, setPaused] = useState(false)
  const reduced = useRef(false)
  const busy = useRef(false)
  const n = slides.length

  const go = useCallback((to: number) => {
    const next = (to + n) % n
    if (next === i || busy.current) return
    if (reduced.current) { setI(next); return }
    busy.current = true
    setPhase('out')
    setTimeout(() => {
      setI(next)
      setPhase('pre')
      requestAnimationFrame(() => requestAnimationFrame(() => { busy.current = false; setPhase('in') }))
    }, 380)
  }, [i, n])

  useEffect(() => {
    reduced.current = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false
    const t = setInterval(() => { if (!paused && !reduced.current) go(i + 1) }, 5500)
    return () => clearInterval(t)
  }, [paused, i, go])

  if (!n) return null
  const cur = slides[i]
  return (
    <div className="slider" role="region" aria-roledescription="carousel" aria-label="Latest articles">
      {slides.map((_, k) => <div key={k} aria-hidden className={'slide' + (k === i ? ' on' : '')}>{ART[k % ART.length]}</div>)}
      <div className="slider-ctl">
        <div className="dots" role="group" aria-label="Choose article">
          {slides.map((s, k) => (
            <button key={k} type="button" className="dot" aria-label={`Article ${k + 1}: ${s.title}`} aria-current={k === i ? 'true' : undefined} onClick={() => go(k)}><span /></button>
          ))}
        </div>
        <div className="btns">
          <button type="button" className="rb" aria-label={paused ? 'Play slides' : 'Pause slides'} onClick={() => setPaused(!paused)}>{paused ? <Play /> : <Pause />}</button>
          <button type="button" className="rb" aria-label="Previous article" onClick={() => go(i - 1)}><Left size={18} /></button>
          <button type="button" className="rb" aria-label="Next article" onClick={() => go(i + 1)}><Right size={18} /></button>
        </div>
      </div>
      <Link href={cur.href} className="slide-cap">
        <span className={'ttl ' + phase}>
          {cur.title.split(' ').map((w, k) => <span key={i + '-' + k} style={{ transitionDelay: phase === 'out' ? `${(k + 2) * 20}ms` : phase === 'in' ? `${(k + 2) * 55}ms` : '0ms' }}>{w}</span>)}
        </span>
      </Link>
    </div>
  )
}
