import { api, dateParam } from '@/lib/api'
import { COPY } from '@/lib/content'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import ResultsView, { type ResultsData } from '@/components/ResultsView'

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }

export async function generateMetadata({ searchParams }: Props) {
  const date = dateParam((await searchParams).date)
  const c = await withSeo(COPY.results, COPY.results.path)
  return meta(c.title, c.description, c.path, { index: !date })
}

export default async function Page({ searchParams }: Props) {
  const asked = dateParam((await searchParams).date)
  const d = await api<ResultsData>('results', { date: asked }, 300)
  const c = await withSeo(COPY.results, COPY.results.path)
  return (
    <main className="wrap st res">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <ResultsView key={d.date} d={d} />
    </main>
  )
}
