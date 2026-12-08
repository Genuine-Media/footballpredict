import { api } from '@/lib/api'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import type { SlipViewData } from '@/components/SlipView'
import ConvertView, { type TodaySlip } from '@/components/ConvertView'
import { CONVERT_FAQ } from '@/lib/content'

const COPY = {
  path: '/convert-booking-code',
  title: 'Convert Booking Codes: 1xBet, SportyBet, Bet9ja and More',
  description: 'Turn a booking code from one bookmaker into a code for another, for example 1xBet to SportyBet or SportyBet to Bet9ja. Free, and no account needed.',
  h1: 'Convert Booking Codes',
  intro: 'Turn a booking code from one bookmaker into a code for another, for example 1xBet to SportyBet or SportyBet to Bet9ja. Free, and no account needed.',
}

export async function generateMetadata() {
  return meta(COPY.title, COPY.description, COPY.path)
}

/** Today's slips for the side panel; a slip whose data can't load is left out. */
async function todaySlips(): Promise<TodaySlip[]> {
  const list: [string, string, string][] = [['sure2', 'Sure 2 Odds', '/sure-2-odds'], ['five', '5 Odds', '/5-sure-odds'], ['six', 'Six Straight Win', '/sure-six-straight-win-today'], ['banker', 'Banker of the day', '/banker-of-the-day']]
  const out = await Promise.all(list.map(async ([key, name, path]) => {
    try {
      const d = await api<SlipViewData>(`slip-view/${key}`, {}, 120)
      const legs = d.days.today.legs
      return { name, path, picks: legs.length, total: legs.length ? Math.round(legs.reduce((t, l) => t * (l.odds ?? 1), 1) * 100) / 100 : null }
    } catch {
      return null
    }
  }))
  return out.filter((x): x is TodaySlip => x !== null)
}

export default async function Page() {
  const c = await withSeo(COPY, COPY.path)
  const slips = await todaySlips()
  return (
    <main className="wrap st cv-page">
      <JsonLd data={[
        breadcrumbs([['Home', '/'], [c.h1, c.path]]),
        { '@context': 'https://schema.org', '@type': 'FAQPage', mainEntity: CONVERT_FAQ.map(([q, a]) => ({ '@type': 'Question', name: q, acceptedAnswer: { '@type': 'Answer', text: a } })) },
      ]} />
      <div className="st-head">
        <h1>{c.h1}</h1>
        <p>{c.intro}</p>
      </div>
      <ConvertView slips={slips} />
    </main>
  )
}
