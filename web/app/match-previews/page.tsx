import { api } from '@/lib/api'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import { PREVIEWS_COPY as COPY } from '@/lib/content'
import PreviewsView, { type PreviewsData } from '@/components/PreviewsView'

export async function generateMetadata() {
  return meta(COPY.title, COPY.description, COPY.path)
}

export default async function Page() {
  const d = await api<PreviewsData>('previews', {}, 300)
  const c = await withSeo(COPY, COPY.path)
  return (
    <main className="wrap st pv-page">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <div className="st-head">
        <h1>{c.h1}</h1>
        <p>{c.intro}</p>
      </div>
      <PreviewsView d={d} />
    </main>
  )
}
