import LeaguePage, { type LeagueData } from '@/components/LeaguePage'
import { api } from '@/lib/api'
import { meta } from '@/lib/seo'

type Props = { params: Promise<{ country: string; league: string }> }
const load = async (p: Awaited<Props['params']>) => api<LeagueData>('league', { country: p.country, league: p.league })

export async function generateMetadata({ params }: Props) {
  const d = await load(await params)
  const l = d.league
  return meta(`${l.name} Statistics – Over 2.5, BTTS, Form & Goals Tables`,
    `${l.name} statistics ${d.page.season ?? ''}: every team's form, goals for and against, Over 2.5 and BTTS rates, the table, home and away.`, l.stats_path)
}

/** The league page with its Stats tab open. */
export default async function Page({ params }: Props) {
  return <LeaguePage d={await load(await params)} tab="stats" />
}
