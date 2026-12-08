import { permanentRedirect } from 'next/navigation'
import LeaguePage, { type LeagueData, leagueCopy } from '@/components/LeaguePage'
import { api } from '@/lib/api'
import { meta } from '@/lib/seo'

type Props = { params: Promise<{ country: string; league: string }> }

const load = async (p: Awaited<Props['params']>) => api<LeagueData>('league', { country: p.country, league: p.league })

export async function generateMetadata({ params }: Props) {
  const d = await load(await params)
  const c = leagueCopy(d.league, d)
  return meta(c.title, c.description, d.league.path)
}

export default async function Page({ params }: Props) {
  const d = await load(await params)
  // a league with its own page (NPFL) has one URL only
  if (d.league.path !== `/${d.league.country_slug}/${d.league.league_slug}/predictions`) permanentRedirect(d.league.path)
  return <LeaguePage d={d} />
}
