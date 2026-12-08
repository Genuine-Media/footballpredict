import Link from 'next/link'
import { api, dateParam } from '@/lib/api'
import { COPY, fill, HOME_ARTICLE } from '@/lib/content'
import { dateVars, longDate, odds, SITE_URL } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { matchName, tipLabel, tipShort } from '@/lib/tips'
import type { Base, Group, HitStats, Leader, League, Pick, Slip, Trend } from '@/lib/types'
import { Prose } from '@/components/Blocks'
import BookingCode from '@/components/BookingCode'
import DayStrip, { type Day } from '@/components/DayStrip'
import HeroSlider, { type Slide } from '@/components/HeroSlider'
import { Arrow, PathIcon, Right, TAB_ICONS } from '@/components/Icons'
import KickTime from '@/components/KickTime'
import MatchBoard from '@/components/MatchBoard'
import { seoFor, withSeo } from '@/lib/overrides'
import SeoArticle from '@/components/SeoArticle'
import { SHOW_PAGE_TEXT } from '@/lib/site'
import { LeagueBadge } from '@/components/LeagueBadge'

interface Home extends Base {
  date: string
  days: Day[]
  groups: Group[]
  articles?: { title: string; path: string }[]
  desk_picks: { tag: string; label: string; pick: Pick; checked: boolean }[]
  sure2: Slip | null
  slips: { type: string; name: string; total_odds: number; legs: number; status: string; page: string }[]
  trends: Trend[]
  leaders: { wins: Leader[]; over25: Leader[] }
  leagues: League[]
  stats: HitStats
}

/** Standing articles for the slider until newer previews and posts fill it. */
const GUIDES: Slide[] = [
  { title: 'NPFL weekend: our picks for every game', href: '/npfl-predictions' },
  { title: 'How to read 1X2 chances before you bet', href: '/how-we-predict' },
  { title: "Inside today's Sure 2 odds slip", href: '/sure-2-odds' },
  { title: 'Six straight wins: the biggest form edges today', href: '/sure-six-straight-win-today' },
]

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }

export async function generateMetadata({ searchParams }: Props) {
  const date = dateParam((await searchParams).date)
  const today = (await api<Base>('meta', {}, 300)).today
  const c = COPY.home
  // other days of the strip are views of this page: canonical stays "/"
  return meta(c.title, fill(c.description, { date: longDate(date ?? today) }), '/', { index: !date })
}

export default async function HomePage({ searchParams }: Props) {
  const date = dateParam((await searchParams).date)
  const d = await api<Home>('home', { date })
  const isToday = d.date === d.today
  const picks = d.groups.reduce((n, g) => n + g.matches.length, 0)
  
  // "Latest articles": newest previews and blog posts, then the standing guides
  const slides: Slide[] = (d.articles ?? []).slice(0, 4).map((x) => ({ title: x.title, href: x.path }))
  for (const g of GUIDES) if (slides.length < 4 && !slides.some((x) => x.href === g.href)) slides.push(g)

  const deskPicks = (
    <div className="hero-r">
      <h2 className="desk-h">Free Expert Tips</h2>
      <div className="desk-list">
        {d.desk_picks.map((dp, i) => {
          const f = dp.pick.fixture
          const started = f.state !== 'up'
          return (
            <Link key={dp.tag} href={f.path} className="desk">
              <span className="top">
                <span className="tag"><span className="phone-only">{i + 1}. </span>{dp.tag}{dp.checked && <span className="chk"> · Checked</span>}</span>
                <span className="when">
                  {started ? f.minute : <KickTime iso={f.kickoff} />}
                  {f.score && <> · <span style={{ color: f.state === 'live' ? '#FF5A4F' : '#D4D4D4', fontWeight: 800 }}>{f.score.home}-{f.score.away}</span></>}
                </span>
              </span>
              <span className="bd">
              <span className="m">{matchName(f)}</span>
              <span className="row">
                <span className="tp" aria-label={`Tip ${tipShort(dp.pick)}${dp.pick.result ? ', ' + dp.pick.result : ''}`}>{tipShort(dp.pick)}</span>
                <span className="lb">{dp.label}</span>
                <span className="od">{odds(dp.pick.odds)}</span>
              </span>
              </span>
            </Link>
          )
        })}
      </div>
    </div>
  )

  const right = (
    <>
      <section className="card slipcard">
        <div className="hd"><h2>Sure 2 odds Today</h2></div>
        {d.sure2 && d.sure2.legs.map((l) => (
          <Link key={l.fixture.id} href={l.fixture.path} className="sleg">
            <span className="w"><KickTime iso={l.fixture.kickoff} /></span>
            <span className="m">{matchName(l.fixture)}</span>
            <span className="t" title={l.label}>{tipShort(l)}</span>
            <span className="o">{odds(l.odds)}</span>
          </Link>
        ))}
        <div className="slip-total"><span style={{ fontWeight: 600 }}>Total odds</span><b>{odds(d.sure2?.total_odds)}</b></div>
        <BookingCode codes={d.sure2?.codes ?? {}} />
        <Link href="/sure-2-odds" className="linkrow">Full slip and 7-day record<Arrow size={16} /></Link>
      </section>
      <section className="card morecard">
        <h2>More Bet Slips Today</h2>
        {d.slips.map((s) => (
          <Link key={s.type} href={s.page}>
            <span className="n">{s.name}</span>
            <span className="o">{odds(s.total_odds)}</span>
            <Right size={16} />
          </Link>
        ))}
      </section>
    </>
  )

  const overview = (
    <section className="card overview" aria-labelledby="overview-h">
      <h2 id="overview-h" className="h2c">Stats &amp; Trends Today</h2>
      <p className="ov-sub">The stand-out numbers behind today&apos;s tips.</p>
      {d.trends.length > 0 && (
        <div className="ov-cards">
          {d.trends.map((t, i) => (
            <Link key={i} href={t.fixture.path} className="trend-card" aria-label={`${t.text} ${matchName(t.fixture)}${t.tip ? `, our tip ${tipLabel(t.fixture, t.tip)} at ${odds(t.tip.odds)}` : ''}.`}>
              <span className="st">{t.stat}</span>
              <span className="tx">{t.text}</span>
              <span className="ft">
                <span className="mt">{matchName(t.fixture)}</span>
                {t.tip && <><span className="tp">{tipShort(t.tip)}</span><span className="od">{odds(t.tip.odds)}</span></>}
              </span>
            </Link>
          ))}
        </div>
      )}
      <div className="ov-lists">
        {([['Longest winning runs', d.leaders.wins, 'wins'], ['Over 2.5 goals in a row', d.leaders.over25, 'games']] as [string, Leader[], string][]).map(([title, rows, unit]) => (
          <div key={title} className="ov-list">
            <h3>{title}</h3>
            {rows.map((r) => (
              <Link key={r.team.id} href={r.league.stats_path}>
                <LeagueBadge code={r.league.code} className="code-badge sm" />
                <span className="tm">{r.team.name}</span>
                <span className="ct">{r.count}</span>
                <span className="un">{unit}</span>
              </Link>
            ))}
          </div>
        ))}
      </div>
      <div className="btn-row">
        <Link href="/trends" className="btn-dark">View all trends<Arrow size={16} /></Link>
        <Link href="/statistics" className="btn-line">Statistics &amp; streaks</Link>
      </div>
    </section>
  )

  const c = await withSeo(COPY.home, '/')
  // the SEO article at the bottom: the admin's (SEO → Homepage → Page article) or the site's own
  const article = (await seoFor('/')).body ?? HOME_ARTICLE
  return (
    <main className="wrap">
      <JsonLd data={[
        { '@context': 'https://schema.org', '@type': 'WebSite', name: 'FootballPredict', alternateName: 'FootballPredict.com', url: `${SITE_URL}/`, inLanguage: 'en' },
        { '@context': 'https://schema.org', '@type': 'Organization', name: 'FootballPredict', url: `${SITE_URL}/`, logo: `${SITE_URL}/logo.png` },
        breadcrumbs([['Home', '/']]),
      ]} />
      <section className="hero" aria-label="Today's picks">
        <div className="hero-l">
          <h1 className="h1">{c.h1}&nbsp;</h1>
          <HeroSlider slides={slides} />
          <p className="tagline">{c.intro}</p>
        </div>
        {deskPicks}
      </section>
      <nav aria-label="Sections" className="sections">
        <Link href="/today-predictions">Today&apos;s Predictions</Link>
        <Link href="/convert-booking-code"><PathIcon d={TAB_ICONS.slip} />Convert Code</Link>
        <Link href="/statistics"><PathIcon d={TAB_ICONS.stats} />Statistics</Link>
        <Link href="/match-previews"><PathIcon d={TAB_ICONS.score} />Preview</Link>
      </nav>
      <MatchBoard
        featured
        sections={[{ groups: d.groups }]}
        leagues={d.leagues}
        top={<DayStrip days={d.days} current={d.date} liveCount={d.live_count} />}
        heading={<div style={{ textAlign: 'center' }}><h2 className="h2c">Football Expert Predictions for {isToday ? 'Today' : longDate(d.date, false)}</h2>{picks > 0 && <p className="ov-sub">The {picks} strongest tips of the day, at odds 1.15 to 1.65.</p>}</div>}
        emptyText="Pick another day or open All Competitions."
        after={<><Link href="/today-predictions" className="cta">All Today&apos;s Tips<Arrow /></Link>{overview}</>}
        right={right}
      />
      {SHOW_PAGE_TEXT && <Prose title={c.bodyTitle} body={c.body} faq={c.faq} related />}
      <SeoArticle text={fill(article, dateVars())} />
    </main>
  )
}
