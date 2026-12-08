import { api } from '@/lib/api'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import PreviewsView, { type PreviewsData } from '@/components/PreviewsView'

const COPY = {
  path: '/match-previews',
  title: 'Match Previews Today: Top 10 Leagues, NPFL, Kenya, Uganda and Ghana',
  description: 'A preview for every match in 14 leagues: the top 10 plus NPFL, Kenya, Uganda and Ghana, written from our data 24 hours before kick-off and checked by an analyst.',
  h1: 'Match Previews',
  intro: 'A preview for every match in 14 leagues: the top 10 plus NPFL, Kenya, Uganda and Ghana. Each one is written from our data 24 hours before kick-off and checked by an analyst.',
}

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
