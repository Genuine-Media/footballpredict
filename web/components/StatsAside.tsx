import Link from 'next/link'
import type { HitStats } from '@/lib/types'

const LINKS: [string, string][] = [
  ['Sure win predictions', '/sure-win-predictions-today'],
  ['Six straight win', '/sure-six-straight-win-today'],
  ['Sure 2 odds', '/sure-2-odds'],
  ['5 sure odds', '/5-sure-odds'],
  ['Correct score', '/correct-score-predictions'],
  ['Banker of the day', '/banker-of-the-day'],
  ['How we predict', '/how-we-predict'],
]

/** Right column on tip pages: this page's record and links to the other tip pages. */
export default function StatsAside({ stats, path, unit = 'picks' }: { stats?: HitStats; path: string; unit?: string }) {
  return (
    <>
      <section className="card aside-card">
        <h2>This page&apos;s record</h2>
        <table className="hit-table">
          <thead><tr><th>Window</th><th className="r">Won</th><th className="r">Win rate</th></tr></thead>
          <tbody>
            {['7', '30', '90'].map((w) => {
              const s = stats?.[w]
              return <tr key={w}><td>Last {w} days</td><td className="r">{s && s.settled ? `${s.won} / ${s.settled}` : '–'}</td><td className="r">{s?.rate != null ? `${s.rate}%` : '–'}</td></tr>
            })}
          </tbody>
        </table>
        <p className="fine">Counted from the {unit} this page showed at kick-off. <Link href="/results" style={{ fontWeight: 700 }}>All results</Link></p>
      </section>
      <section className="card aside-card">
        <h2>More picks today</h2>
        {LINKS.filter(([, h]) => h !== path).map(([l, h]) => <Link key={h} href={h} className="lk">{l}<span aria-hidden>›</span></Link>)}
      </section>
    </>
  )
}
