import Link from 'next/link'
import { api } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { longDate, odds, shortDate } from '@/lib/format'
import { breadcrumbs, JsonLd } from '@/lib/seo'
import type { Base, HitStats, Pick, Slip, SlipRecord } from '@/lib/types'
import { EmptyState, HitBadge, Honesty, Prose, SubHead } from './Blocks'
import { PickRows, TopPick } from './PickRows'
import StatsAside from './StatsAside'
import { withSeo } from '@/lib/overrides'

export interface PageData extends Base {
  page: string
  date: string
  picks: Pick[]
  stats: HitStats
  also?: Pick[]
  also_stats?: HitStats
  slip?: Slip | null
  record?: SlipRecord[]
}

export interface PicksConfig {
  key: string // API page key and COPY key
  tomorrowTab?: boolean
  topLabel: string
  listTitle: string
  labels?: (p: Pick) => string
}

const HUNDRED: Record<string, string> = { MAIN: 'Most confident win', DC: 'Most confident double chance', OU25: 'Most confident Over 2.5 goals', BTTS: 'Most confident GG' }

export const PICK_PAGES: Record<string, PicksConfig> = {
  'sure-win-predictions': { key: 'sure-win-predictions', tomorrowTab: true, topLabel: 'Strongest pick today', listTitle: 'Sure wins only, strongest first' },
  'sure-six-straight-win': { key: 'sure-six-straight-win', tomorrowTab: true, topLabel: 'Biggest form edge', listTitle: 'The six straight wins' },
  'two-sure-correct-score': { key: 'two-sure-correct-score', topLabel: 'Correct score 1', listTitle: 'Today\'s correct-score double' },
  'correct-score': { key: 'correct-score', tomorrowTab: true, topLabel: 'First kick-off', listTitle: 'Predicted score for every match' },
  '100-sure-predictions': { key: '100-sure-predictions', topLabel: 'Most confident win', listTitle: 'Most confident pick in each market', labels: (p) => HUNDRED[p.market] ?? '' },
  'draw-predictions': { key: 'draw-predictions', tomorrowTab: true, topLabel: 'Closest on form', listTitle: 'Draw tips, closest first' },
  'home-win-predictions': { key: 'home-win-predictions', topLabel: 'Strongest home win', listTitle: 'Home wins, strongest first' },
  'over-2-5-predictions': { key: 'over-2-5-predictions', topLabel: 'Strongest Over 2.5', listTitle: 'Over 2.5 goals, strongest first' },
  'both-teams-to-score-predictions': { key: 'both-teams-to-score-predictions', topLabel: 'Strongest GG', listTitle: 'GG picks, strongest first' },
}

export async function loadPicks(key: string, day?: string) {
  return api<PageData>(`pages/${key}`, { date: day === 'tomorrow' ? 'tomorrow' : 'today' })
}

export default async function PicksPage({ cfg, day }: { cfg: PicksConfig; day?: string }) {
  const tomorrow = cfg.tomorrowTab && day === 'tomorrow'
  const d = await loadPicks(cfg.key, tomorrow ? 'tomorrow' : undefined)
  const c = await withSeo(COPY[cfg.key], COPY[cfg.key].path)
  const h1 = tomorrow ? c.h1.replace(/Today\b/, 'Tomorrow').replace('for Today', 'for Tomorrow') : c.h1
  const picks = d.picks
  const labels = cfg.labels ? picks.map(cfg.labels) : undefined
  const total = picks.reduce((t, p) => t * (p.odds ?? 1), 1)
  const priced = picks.every((p) => p.odds)

  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SubHead h1={`${h1} – ${longDate(d.date, false)}`} intro={c.intro}>
        <Honesty />
        <HitBadge stats={d.stats} />
        {cfg.tomorrowTab && (
          <div className="tabs" role="group" aria-label="Day">
            <Link href={c.path} aria-current={!tomorrow ? 'page' : undefined}>Today · {shortDate(d.today)}</Link>
            <Link href={`${c.path}?day=tomorrow`} aria-current={tomorrow ? 'page' : undefined}>Tomorrow</Link>
          </div>
        )}
      </SubHead>
      <div className="cols">
        <div className="col-main">
          {picks.length === 0 ? (
            <EmptyState title={`No picks here ${tomorrow ? 'for tomorrow yet' : 'today'}`}
              text="None of the day's matches meets this page's rule. These pages have picks:"
              links={[['Today predictions', '/today-predictions'], ['Sure wins', '/sure-win-predictions-today'], ['Correct score', '/correct-score-predictions'], ['Tomorrow', '/tomorrow-predictions']]} />
          ) : (
            <>
              {cfg.key !== 'correct-score' && <TopPick p={picks[0]} label={labels?.[0] || cfg.topLabel} />}
              <h2 className="list-h">{cfg.listTitle}</h2>
              <section className="card picks" aria-label={cfg.listTitle}>
                <PickRows picks={picks} labels={labels} />
                {cfg.key === 'sure-six-straight-win' && picks.length > 1 && priced && (
                  <div className="combo"><span>If you combine all {picks.length}: total odds <b>{odds(total)}</b></span><span>Bookmaker chance <b>{Math.round(100 / total)}%</b></span></div>
                )}
                {cfg.key === 'two-sure-correct-score' && picks.length === 2 && (
                  <div className="combo">
                    <span>Odds for each score: <b>{odds(picks[0].odds)}</b> and <b>{odds(picks[1].odds)}</b></span>
                    <span>{priced ? <>Double odds: <b>{odds(total)}</b></> : 'Correct-score odds not available for every match yet'}</span>
                  </div>
                )}
              </section>
              {d.also && (
                <>
                  <h2 className="list-h">GG &amp; Over 2.5 today</h2>
                  <p className="lead" style={{ marginTop: 0 }}>Matches on both the GG and Over 2.5 lists.</p>
                  {d.also.length ? <section className="card picks"><PickRows picks={d.also} /></section>
                    : <EmptyState title="No match makes both lists today" text="Both picks have to be among our strongest for a match to show here." />}
                </>
              )}
            </>
          )}
          <Prose title={c.bodyTitle} body={c.body} faq={c.faq} related />
        </div>
        <aside className="col-right"><StatsAside stats={d.stats} path={c.path} /></aside>
      </div>
    </main>
  )
}

export function pickMeta(key: string, day?: string) {
  return { title: COPY[key].title, description: COPY[key].description, path: COPY[key].path, tomorrow: day === 'tomorrow' }
}

export { fill }
