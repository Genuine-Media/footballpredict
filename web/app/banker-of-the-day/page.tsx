import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { longDate } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import SlipView, { type SlipViewData } from '@/components/SlipView'

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }
const KEY = 'banker-of-the-day'

export async function generateMetadata({ searchParams }: Props) {
  const day = (await searchParams).day
  const d = await api<SlipViewData>('slip-view/banker', {}, 120)
  const c = await withSeo(COPY[KEY], COPY[KEY].path)
  // ?day=yesterday and ?day=tomorrow are views of this page: same canonical, not indexed on their own
  return meta(c.title, fill(c.description, { date: longDate(d.today) }), c.path, { index: !day })
}

export default async function Page({ searchParams }: Props) {
  const day = (await searchParams).day
  const d = await api<SlipViewData>('slip-view/banker', {}, 120)
  const c = COPY[KEY]
  return (
    <main className="wrap st slip-page">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SlipView d={d} initialDay={day === 'yesterday' || day === 'tomorrow' ? day : 'today'} />
    </main>
  )
}
