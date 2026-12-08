import LeaguePage, { type LeagueData, leagueCopy } from '@/components/LeaguePage'
import { api } from '@/lib/api'
import { meta } from '@/lib/seo'

const load = () => api<LeagueData>('league', { code: 'NGA' })

export async function generateMetadata() {
  const d = await load()
  const c = leagueCopy(d.league, d)
  return meta(c.title, c.description, '/npfl-predictions')
}

export default async function Page() {
  return <LeaguePage d={await load()} />
}
