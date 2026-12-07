import ListPage, { type Matches, vars } from '@/components/ListPage'
import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { meta } from '@/lib/seo'

export async function generateMetadata() {
  const d = await api<Matches>('matches', { page: 'tomorrow' })
  const c = COPY.tomorrow
  return meta(fill(c.title, vars(d)), fill(c.description, vars(d)), c.path)
}

export default function Page() {
  return <ListPage kind="tomorrow" />
}
