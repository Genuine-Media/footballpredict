import Link from 'next/link'
import { breadcrumbs, JsonLd } from '@/lib/seo'
import type { Base, Card, League, LeagueStats, Pick, StatLine } from '@/lib/types'
import { Prose } from './Blocks'
import LeagueView, { type LeaguePanelData, type LeagueTab } from './LeagueView'
import { withSeo } from '@/lib/overrides'
import { SHOW_PAGE_TEXT } from '@/lib/site'
import { LeagueBadge } from './LeagueBadge'
export interface LeagueData extends Base {
  league: League
  days: { date: string; matches: Card[] }[]
  top: Pick[]
  last_week: Card[]
  table: StatLine[]
  league_stats: LeagueStats | null
  leagues: League[]
  page: LeaguePanelData
}

export function leagueCopy(l: League, d?: LeagueData) {
  const npfl = l.code === 'NGA'
  const md = d?.days.flatMap((x) => x.matches).find((m) => m.matchday)?.matchday
  return {
    title: npfl ? 'NPFL Predictions – Nigeria Premier Football League Tips' : `${l.name} Predictions This Week – Tips & Correct Scores`,
    description: npfl
      ? 'NPFL predictions for this matchday: tips, odds and predicted scores for every Nigeria Premier Football League match, plus the table and form.'
      : `${l.name} predictions for this week: tips, odds and predicted scores for every match, with the ${l.name} table and each team's form.`,
    h1: npfl ? `NPFL Predictions${md ? ` – Matchday ${md}` : ''}` : `${l.name} Predictions${md ? ` – Round ${md}` : ' This Week'}`,
    intro: npfl
      ? 'Tips for every Nigeria Premier Football League match this matchday, with odds, predicted scores, the table and each team\'s last six results.'
      : `Tips for every ${l.name} match this week, with odds, predicted scores, the table and each team's last six results.`,
    bodyTitle: `How we predict the ${npfl ? 'NPFL' : l.name}`,
    body: npfl
      ? [
          'NPFL tips come from the same engine as the rest of the site: each team\'s last six league matches, turned into points per game, with the gap between the teams deciding the tip. In the first two matchdays of a season there isn\'t enough form yet, so our team picks those games by hand.',
          'Home form matters a lot in Nigerian football, so every preview shows the home side\'s record at home this season next to our tip. Weigh it alongside the odds.',
        ]
      : [
          `Every tip comes from each team's last six matches in the ${l.name} this season, turned into points per game. The gap between the two teams decides the tip. Last week's results sit at the bottom of the page, won or lost.`,
          ...(['UCL', 'UEL'].includes(l.code) ? ['Teams play few European games, so early in the competition some teams have fewer than two matches to go on and get no tip.'] : []),
        ],
    faq: npfl
      ? [
          { q: 'How many teams are in the NPFL?', a: '20 clubs.' },
          { q: 'Do you cover the NNL or Nigerian cup matches?', a: 'Not yet. NPFL league matches only.' },
          { q: 'Where are NPFL correct score predictions?', a: 'Each match row shows our predicted score. Tap the match for the full page.' },
        ]
      : [
          { q: `Where can I find ${l.name} correct score predictions?`, a: 'Each match row shows our predicted score. Tap the match for the full page.' },
          { q: `Which ${l.name} tip is strongest this week?`, a: `The top 3 list ranks this week's ${l.name} tips, strongest first.` },
          { q: `Do you post ${l.name} predictions every week?`, a: 'Yes, up to three days before each match, refreshed until kick-off.' },
        ],
  }
}

/** A league page's own search title, description, heading and intro (shown as the defaults in the admin's SEO page). */
export function leagueSeo(l: League) {
  const c = leagueCopy(l)
  return {
    title: c.title,
    description: c.description,
    h1: `${l.name} Predictions`,
    intro: `Free ${l.name} predictions for every match this round, with our tip and its odds, the chance those odds imply, a predicted score, and Over 2.5 and GG picks.`,
  }
}

export default async function LeaguePage({ d, tab = 'predictions' }: { d: LeagueData; tab?: LeagueTab }) {
  const l = d.league
  const own = leagueSeo(l)
  const c = await withSeo({ ...leagueCopy(l, d), h1: own.h1, intro: own.intro }, l.path)
  const top = d.leagues.filter((x) => x.featured)
  const nav = (top.length ? top : d.leagues).slice(0, 20)
  if (!nav.some((x) => x.code === l.code)) nav.unshift(l)
  const hero = (
    <>
      <div className="lg-top">
        <LeagueBadge code={l.code} className="lg-badge" />
        <div>
          <p className="lg-kick">{l.country}{d.page.season ? ` · Season ${d.page.season}` : ''}</p>
          <h1 id="lg-title">{c.h1}</h1>
        </div>
      </div>
      <p className="lg-intro">{c.intro}</p>
    </>
  )
  const aside = (
    <nav aria-label="Leagues" className="lg-aside">
      <div className="kicker">Top Leagues</div>
      {nav.map((x) => (
        <Link key={x.code} href={x.path} aria-current={x.code === l.code ? 'page' : undefined}>
          <LeagueBadge code={x.code} /><span className="nm">{x.name}</span>
        </Link>
      ))}
    </nav>
  )
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, l.path]])} />
      <LeagueView league={l} today={d.today} days={d.days} data={d.page} hero={hero} aside={aside} initialTab={tab} />
      {SHOW_PAGE_TEXT && <Prose title={c.bodyTitle} body={c.body} faq={c.faq} />}
    </main>
  )
}
