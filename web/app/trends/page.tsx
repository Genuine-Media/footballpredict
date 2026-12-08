import Link from 'next/link'
import { api } from '@/lib/api'
import { COPY } from '@/lib/content'
import { odds, shortDate } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { matchName, tipLabel, tipShort } from '@/lib/tips'
import type { Base, Trend } from '@/lib/types'
import { EmptyState, Prose, SubHead } from '@/components/Blocks'
import KickTime from '@/components/KickTime'
import { withSeo } from '@/lib/overrides'

export async function generateMetadata() {
  return meta(COPY.trends.title, COPY.trends.description, COPY.trends.path)
}

const CATS: [string, string][] = [['form', 'Form: winning and losing runs'], ['goals', 'Goals: Over 2.5, GG and scoring runs'], ['defence', 'Defence: clean sheets']]

export default async function Page() {
  const d = await api<Base & { dates: string[]; trends: Trend[] }>('trends', {}, 300)
  const c = await withSeo(COPY.trends, COPY.trends.path)
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SubHead h1={`${c.h1} – ${shortDate(d.dates[0])} & ${shortDate(d.dates[1])}`} intro={c.intro}>
        <nav className="tabs" aria-label="Trend types">{CATS.map(([k, t]) => <a key={k} href={`#${k}`}>{t.split(':')[0]}</a>)}</nav>
      </SubHead>
      {d.trends.length === 0 && <div style={{ marginTop: 16 }}><EmptyState title="No stand-out runs yet" text="Trends appear once today's and tomorrow's fixtures and team statistics are in." /></div>}
      {CATS.map(([k, title]) => {
        const list = d.trends.filter((t) => t.category === k)
        if (!list.length) return null
        return (
          <section key={k} id={k} style={{ marginTop: 20 }}>
            <h2 className="list-h">{title}</h2>
            <div className="ov-cards">
              {list.map((t, i) => (
                <Link key={i} href={t.fixture.path} className="trend-card">
                  <span className="st">{t.stat}</span>
                  <span className="tx">{t.text}</span>
                  <span className="ft">
                    <span className="mt">{matchName(t.fixture)} · <KickTime iso={t.fixture.kickoff} withDay /></span>
                    {t.tip && <><span className="tp" title={tipLabel(t.fixture, t.tip)}>{tipShort(t.tip)}</span><span className="od">{odds(t.tip.odds)}</span></>}
                  </span>
                </Link>
              ))}
            </div>
          </section>
        )
      })}
      <Prose title={c.bodyTitle} body={c.body} related />
    </main>
  )
}
