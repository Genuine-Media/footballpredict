import PicksPage, { PICK_PAGES } from '@/components/PicksPage'
import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { longDate } from '@/lib/format'
import { meta } from '@/lib/seo'
import type { Base } from '@/lib/types'

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }
const KEY = 'both-teams-to-score-predictions'

export async function generateMetadata({ searchParams }: Props) {
  const day = (await searchParams).day
  const { today } = await api<Base>('meta', {}, 300)
  const c = COPY[KEY]
  // the Tomorrow tab is a view of this page: same canonical, not indexed on its own
  return meta(c.title, fill(c.description, { date: longDate(today) }), c.path, { index: day !== 'tomorrow' })
}

export default async function Page({ searchParams }: Props) {
  const day = (await searchParams).day
  return <PicksPage cfg={PICK_PAGES[KEY]} day={day === 'tomorrow' ? 'tomorrow' : undefined} />
}
