import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { addDays, longDate } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import type { Base, Pick } from '@/lib/types'
import SureWinsView from '@/components/SureWinsView'

const KEY = 'sure-win-predictions'
type PageData = Base & { date: string; picks: Pick[] }

export async function generateMetadata() {
  const { today } = await api<Base>('meta', {}, 300)
  const c = await withSeo(COPY[KEY], COPY[KEY].path)
  return meta(c.title, fill(c.description, { date: longDate(today) }), c.path)
}

export default async function Page() {
  const t = await api<PageData>(`pages/${KEY}`, {}, 120)
  const m = await api<PageData>(`pages/${KEY}`, { date: addDays(t.today, 1) }, 120)
  const c = COPY[KEY]
  return (
    <main className="wrap st slip-page">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SureWinsView d={{ ...t, days: [{ key: 'today', date: t.date, picks: t.picks }, { key: 'tomorrow', date: m.date, picks: m.picks }] }} />
    </main>
  )
}
