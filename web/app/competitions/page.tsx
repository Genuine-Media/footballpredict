import Link from 'next/link'
import { api } from '@/lib/api'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import type { Base, League } from '@/lib/types'
import { byCountry } from '@/lib/leagues'
import { LeagueBadge } from '@/components/LeagueBadge'

const PATH = '/competitions'
const TITLE = 'All Football Competitions: Predictions by League'
const DESC = 'Every league and cup we predict, country by country, with this week’s matches. Open a competition for its tips, table, results and statistics.'

export async function generateMetadata() {
  return meta(TITLE, DESC, PATH)
}

function Rows({ list }: { list: League[] }) {
  return (
    <>
      {list.map((l) => (
        <Link key={l.code} href={l.path} className="lrow">
          <LeagueBadge code={l.code} />
          <span className="nm">{l.name}</span>
          <span className="ct">{l.count ? `${l.count} ${l.count === 1 ? 'match' : 'matches'}` : ''}</span>
        </Link>
      ))}
    </>
  )
}

export default async function CompetitionsPage() {
  const d = await api<Base & { leagues: League[] }>('competitions', {}, 600)
  const top = d.leagues.filter((l) => l.featured)
  const rest = d.leagues.filter((l) => !l.featured)
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], ['All competitions', PATH]])} />
      <div className="comp-head">
        <h1>All Competitions</h1>
        <p>{d.leagues.length} leagues and cups. The number shows each one&apos;s matches in the next seven days.</p>
      </div>
      {top.length > 0 && (
        <section className="comp-card comp-top" aria-labelledby="top-h">
          <h2 id="top-h">Top Leagues</h2>
          <Rows list={top} />
        </section>
      )}
      <div className="comp-grid">
        {byCountry(rest).map(([country, list]) => (
          <section key={country} className="comp-card" aria-label={country}>
            <h2>{country}</h2>
            <Rows list={list} />
          </section>
        ))}
      </div>
    </main>
  )
}
