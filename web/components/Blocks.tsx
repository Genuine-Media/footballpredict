import Link from 'next/link'
import type { Faq } from '@/lib/content'
import { HONESTY, RELATED } from '@/lib/content'
import type { HitStats } from '@/lib/types'
import Rich from './Rich'

/** Text under the picks: a heading, 150–300 words, then a short FAQ. */
export function Prose({ title, body, faq = [], related = false }: { title?: string; body: string[]; faq?: Faq[]; related?: boolean }) {
  if (!body.length && !faq.length) return null
  return (
    <section className="card prose">
      <div>
        {title && <h2>{title}</h2>}
        {body.map((p, i) => <p key={i}><Rich text={p} /></p>)}
        {related && <p className="related">More picks: <Rich text={RELATED} /></p>}
        {faq.length > 0 && (
          <>
            <h2 className="faq">Frequently asked questions</h2>
            {faq.map((f, i) => (
              <details key={i} open={i === 0}>
                <summary>{f.q}</summary>
                <p><Rich text={f.a} /></p>
              </details>
            ))}
          </>
        )}
      </div>
    </section>
  )
}

/** "Last 30 days: 47 of 60 picks won (78%). See every result →" */
export function HitBadge({ stats, label = 'picks' }: { stats?: HitStats; label?: string }) {
  const s = stats?.['30']
  return (
    <p className="hitbadge">
      {s && s.settled > 0
        ? <span>Last 30 days: <b>{s.won} of {s.settled}</b> {label} won (<b>{s.rate}%</b>).</span>
        : <span>Our record for this page starts as soon as its first picks are settled.</span>}
      <Link href="/results">See every result →</Link>
    </p>
  )
}

export function Honesty() {
  return <p className="honesty">{HONESTY}</p>
}

/** Page title block for list and tip pages. */
export function SubHead({ h1, intro, right, children }: { h1: string; intro?: string; right?: React.ReactNode; children?: React.ReactNode }) {
  return (
    <section>
      <div className="subhead">
        <h1 className="h1">{h1}</h1>
        {right}
      </div>
      {intro && <p className="lead">{intro}</p>}
      {children}
    </section>
  )
}

export function EmptyState({ title, text, links = [] }: { title: string; text: string; links?: [string, string][] }) {
  return (
    <div className="empty">
      <b>{title}</b>
      <p>{text}</p>
      {links.length > 0 && (
        <p style={{ display: 'flex', flexWrap: 'wrap', gap: 8, justifyContent: 'center', marginTop: 12 }}>
          {links.map(([l, h]) => <Link key={h} href={h} className="chip">{l}</Link>)}
        </p>
      )}
    </div>
  )
}
