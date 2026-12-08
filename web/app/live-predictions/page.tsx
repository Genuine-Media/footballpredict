import Link from 'next/link'
import { api } from '@/lib/api'
import { COPY } from '@/lib/content'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import type { Base, Group } from '@/lib/types'
import { Prose, SubHead } from '@/components/Blocks'
import MatchBoard from '@/components/MatchBoard'
import { withSeo } from '@/lib/overrides'

export async function generateMetadata() {
  return meta(COPY.live.title, COPY.live.description, COPY.live.path)
}

export default async function Page() {
  const d = await api<Base & { groups: Group[]; count: number }>('live', {}, 20)
  const c = await withSeo(COPY.live, COPY.live.path)
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SubHead h1={c.h1} intro={c.intro} />
      <MatchBoard sections={[{ groups: d.groups }]} markets sort autoRefresh initialTab="all"
        emptyText="No match in our leagues is being played right now." />
      {d.count === 0 && <p className="fine" style={{ textAlign: 'center' }}>See <Link href="/today-predictions">today&apos;s matches</Link> for kick-off times.</p>}
      <Prose title={c.bodyTitle} body={c.body} />
    </main>
  )
}
