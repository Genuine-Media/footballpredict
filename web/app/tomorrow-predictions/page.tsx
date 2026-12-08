import ListPage, { type Matches, vars } from '@/components/ListPage'
import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { meta } from '@/lib/seo'

export async function generateMetadata() {
  const d = await api<Matches>('matches', { page: 'tomorrow' })
  const c = COPY.tomorrow
  const v = vars(d)
  return meta(fill(c.title, v), fill(c.description, v), c.path, { vars: v })
}

export default function Page() {
  return <ListPage kind="tomorrow" />
}
