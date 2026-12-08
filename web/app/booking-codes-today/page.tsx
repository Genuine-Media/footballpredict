import SlipPage from '@/components/SlipPage'
import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { longDate } from '@/lib/format'
import { meta } from '@/lib/seo'
import type { Base } from '@/lib/types'

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }
const KEY = 'booking-codes-today'

export async function generateMetadata({ searchParams }: Props) {
  const day = (await searchParams).day
  const { today } = await api<Base>('meta', {}, 300)
  const c = COPY[KEY]
  return meta(c.title, fill(c.description, { date: longDate(today) }), c.path, { index: day !== 'yesterday' })
}

export default async function Page({ searchParams }: Props) {
  const day = (await searchParams).day
  return <SlipPage page={KEY} day={day === 'yesterday' ? 'yesterday' : undefined} />
}
