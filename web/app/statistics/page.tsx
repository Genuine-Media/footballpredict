import { api } from '@/lib/api'
import { COPY } from '@/lib/content'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import StatsView, { type StatsData } from '@/components/StatsView'

export async function generateMetadata() {
  const c = await withSeo(COPY.statistics, COPY.statistics.path)
  return meta(c.title, c.description, c.path)
}

export default async function Page() {
  const d = await api<StatsData>('statistics', {}, 600)
  const c = await withSeo(COPY.statistics, COPY.statistics.path)
  return (
    <main className="wrap st">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <div className="st-head">
        <h1>{c.h1}</h1>
        <p>{c.intro || <br />}</p>
      </div>
      <StatsView d={d} />
    </main>
  )
}
