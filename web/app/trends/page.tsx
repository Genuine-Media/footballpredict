import { api } from '@/lib/api'
import { COPY } from '@/lib/content'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import TrendsView, { type TrendsData } from '@/components/TrendsView'

export async function generateMetadata() {
  const c = await withSeo(COPY.trends, COPY.trends.path)
  return meta(c.title, c.description, c.path)
}

export default async function Page() {
  const d = await api<TrendsData>('trends', {}, 300)
  const c = await withSeo(COPY.trends, COPY.trends.path)
  return (
    <main className="wrap st tr">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <div className="st-head">
        <h1>{c.h1}</h1>
        <p>{c.intro}</p>
      </div>
      <TrendsView d={d} />
    </main>
  )
}
