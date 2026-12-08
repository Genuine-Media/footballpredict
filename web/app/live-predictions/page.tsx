import { api } from '@/lib/api'
import { COPY } from '@/lib/content'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { Prose, SubHead } from '@/components/Blocks'
import type { Matches } from '@/components/ListPage'
import MatchBoard from '@/components/MatchBoard'
import { withSeo } from '@/lib/overrides'
import { SHOW_PAGE_TEXT } from '@/lib/site'

export async function generateMetadata() {
  return meta(COPY.live.title, COPY.live.description, COPY.live.path)
}

/** Today's matches with the Live tab open (as in the design). */
export default async function Page() {
  const d = await api<Matches>('matches', { page: 'today' }, 20)
  const c = await withSeo(COPY.live, COPY.live.path)
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SubHead h1={c.h1} intro={c.intro} />
      <MatchBoard sections={d.days.map((day) => ({ groups: day.groups, date: day.date }))} leagues={d.leagues} markets statusTabs sort autoRefresh initialTab="live"
        emptyText="Pick another day or open All Competitions." />
      {SHOW_PAGE_TEXT && <Prose title={c.bodyTitle} body={c.body} />}
    </main>
  )
}
