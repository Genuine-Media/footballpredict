import { notFound } from 'next/navigation'
import ListPage, { type Matches, vars } from '@/components/ListPage'
import { api, dateParam } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { meta } from '@/lib/seo'

type Props = { params: Promise<{ date: string }> }

export async function generateMetadata({ params }: Props) {
  const date = dateParam((await params).date)
  if (!date) notFound()
  const d = await api<Matches>('matches', { page: 'today', date })
  const c = COPY.date
  // date pages help visitors but are near-copies of Today/Tomorrow, so they stay out of the index
  return meta(fill(c.title, vars(d)), fill(c.description, vars(d)), `/predictions/${date}`, { index: false })
}

export default async function Page({ params }: Props) {
  const date = dateParam((await params).date)
  if (!date) notFound()
  return <ListPage kind="date" date={date} />
}
