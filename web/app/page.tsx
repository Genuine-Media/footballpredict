import Link from 'next/link'
import { api, dateParam } from '@/lib/api'
import { COPY, fill } from '@/lib/content'
import { longDate, odds, SITE_URL } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { matchName, tipLabel, tipShort } from '@/lib/tips'
import type { Analysis, Base, Group, HitStats, Leader, League, Pick, Slip, Trend } from '@/lib/types'
import { Prose } from '@/components/Blocks'
import BookingCode from '@/components/BookingCode'
import DayStrip, { type Day } from '@/components/DayStrip'
import HeroSlider, { type Slide } from '@/components/HeroSlider'
import { Arrow, PathIcon, Right, TAB_ICONS } from '@/components/Icons'
import KickTime from '@/components/KickTime'
import MatchBoard from '@/components/MatchBoard'
import { withSeo } from '@/lib/overrides'

interface Home extends Base {
  date: string
  days: Day[]
  groups: Group[]
  top_match: { label: string; pick: Pick; analysis: Analysis | null } | null
  staff_picks: number
  desk_picks: { tag: string; label: string; pick: Pick; checked: boolean }[]
  sure2: Slip | null
  slips: { type: string; name: string; total_odds: number; legs: number; status: string; page: string }[]
  trends: Trend[]
  leaders: { wins: Leader[]; over25: Leader[] }
  leagues: League[]
  stats: HitStats
}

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
  const count = d.groups.reduce((n, g) => n + g.matches.length, 0)

  const slides: Slide[] = []
  if (d.sure2) slides.push({ tag: 'Sure 2 odds', title: `Today's 2-odds slip: ${d.sure2.legs.length} picks at ${odds(d.sure2.total_odds)}`, href: '/sure-2-odds' })
  const banker = d.slips.find((s) => s.type === 'banker')
  if (banker) slides.push({ tag: 'Banker', title: `Banker of the day at ${odds(banker.total_odds)}`, href: '/banker-of-the-day' })
  slides.push({ tag: 'Straight wins', title: 'Six straight wins with the biggest form edge today', href: '/sure-six-straight-win-today' })
  slides.push({ tag: 'NPFL', title: 'NPFL predictions: our picks for every game', href: '/npfl-predictions' })
  if (slides.length < 4) slides.push({ tag: 'Correct score', title: 'Two sure correct score: our daily double', href: '/two-sure-correct-score' })

  const deskPicks = (
    <div className="hero-r">
      <h2 className="desk-h">Free Expert Tips</h2>
      <div className="desk-list">
        {d.desk_picks.length === 0 && <p className="lead" style={{ textAlign: 'center' }}>Today&apos;s strongest picks appear here once the day&apos;s fixtures are in.</p>}
        {d.desk_picks.map((dp, i) => {
          const f = dp.pick.fixture
          const started = f.state !== 'up'
          return (
            <Link key={dp.tag} href={f.path} className="desk">
              <span className="top">
                <span className="tag">{i + 1}. {dp.tag}{dp.checked && <span className="chk"> · Checked</span>}</span>
                <span className="when">
                  {started ? f.minute : <KickTime iso={f.kickoff} />}
                  {f.score && <> · <span style={{ color: f.state === 'live' ? '#FF5A4F' : '#D4D4D4', fontWeight: 800 }}>{f.score.home}-{f.score.away}</span></>}
                </span>
              </span>
              <span className="m">{matchName(f)}</span>
              <span className="row">
                <span className="tp" style={{ color: dp.pick.result === 'won' ? '#4ADE80' : dp.pick.result === 'lost' ? '#FF8A80' : '#FFF' }}>{tipShort(dp.pick)}</span>
                <span className="lb">{dp.label}</span>
                <span className="od">{odds(dp.pick.odds)}</span>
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
        {d.sure2 ? (
          <>
            {d.sure2.legs.map((l) => (
              <Link key={l.fixture.id} href={l.fixture.path} className={'sleg' + (l.result ? ' ' + l.result : '')}>
                <span className="w">{l.fixture.state === 'up' ? <KickTime iso={l.fixture.kickoff} /> : l.fixture.minute}</span>
                <span className="m">{matchName(l.fixture)}</span>
                <span className="t" title={l.label}>{tipShort(l)}</span>
                <span className="o">{odds(l.odds)}</span>
              </Link>
            ))}
            <div className="slip-total"><span style={{ fontWeight: 600 }}>Total odds</span><b>{odds(d.sure2.total_odds)}</b></div>
            <BookingCode codes={d.sure2.codes} />
          </>
        ) : (
          <p style={{ margin: 0, padding: '14px', color: 'var(--soft)', fontSize: 'var(--s13)' }}>No 2-odds slip today: our strongest picks didn&apos;t add up to one. See <Link href="/sure-win-predictions-today" style={{ fontWeight: 700 }}>Sure Win Predictions</Link>.</p>
        )}
        <Link href="/sure-2-odds" className="linkrow">Full slip and 7-day record<Arrow size={16} /></Link>
      </section>
      {d.slips.length > 0 && (
        <section className="card morecard">
          <h2>More Bet Slips Today</h2>
          {d.slips.map((s) => (
            <Link key={s.type} href={s.page}>
              <span className="n">{s.name} <span style={{ color: 'var(--muted)', fontWeight: 500 }}>· {s.legs} {s.legs === 1 ? 'pick' : 'picks'}</span></span>
              {s.status !== 'published' && <span className={'status-pill ' + s.status}>{s.status}</span>}
              <span className="o">{odds(s.total_odds)}</span>
              <Right size={16} />
            </Link>
          ))}
        </section>
      )}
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
                <span className="code-badge sm" aria-hidden>{r.league.code}</span>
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

  const tm = d.top_match
  const topMatch = tm && (
    <section className="card topmatch" aria-labelledby="tm-h">
      <div className="tm-l">
        <span className="tm-tag">Top Match of the Day</span>
        <h2 id="tm-h"><Link href={tm.pick.fixture.path}>{matchName(tm.pick.fixture)}</Link></h2>
        <p className="tm-meta">{tm.pick.fixture.league.name} · {tm.pick.fixture.state === 'up' ? <KickTime iso={tm.pick.fixture.kickoff} /> : tm.pick.fixture.minute ?? 'Full time'}</p>
        <p className="tm-tip"><span className="tp">{tipShort(tm.pick)}</span><span className="lb">{tm.label}</span><span className="od">{odds(tm.pick.odds)}</span></p>
      </div>
      <div className="tm-r">
        {tm.analysis?.headline && <h3>{tm.analysis.headline}</h3>}
        {tm.analysis?.summary && <p>{tm.analysis.summary}</p>}
        <p className="tm-by">{tm.analysis?.analyst ? <>Expert analysis by <b>{tm.analysis.analyst}</b></> : 'Chosen by our analysts'} · <Link href={tm.pick.fixture.path + (tm.analysis ? '#analysis' : '')}>{tm.analysis ? 'Read the full analysis' : 'Match preview'}<Arrow size={14} /></Link></p>
      </div>
    </section>
  )

  const c = await withSeo(COPY.home, '/')
  return (
    <main className="wrap">
      <JsonLd data={[
        { '@context': 'https://schema.org', '@type': 'Organization', name: 'FootballPredict', url: SITE_URL, logo: `${SITE_URL}/favicon.svg` },
        breadcrumbs([['Home', '/']]),
      ]} />
      <section className="hero" aria-label="Today's picks">
        <div className="hero-l">
          <h1 className="h1">{c.h1} – {longDate(d.date, false)}</h1>
          <HeroSlider slides={slides} />
          <p className="tagline">{c.intro}</p>
        </div>
        {deskPicks}
      </section>
      <nav aria-label="Sections" className="sections">
        <Link href="/today-predictions" className="cur">Today&apos;s Predictions</Link>
        <Link href="/sure-win-predictions-today"><PathIcon d={TAB_ICONS.sure} />Sure Wins</Link>
        <Link href="/statistics"><PathIcon d={TAB_ICONS.stats} />Statistics</Link>
        <Link href="/results"><PathIcon d={TAB_ICONS.results} />Results</Link>
      </nav>
      {topMatch}
      <MatchBoard
        featured
        sections={[{ groups: d.groups }]}
        leagues={d.leagues}
        top={<DayStrip days={d.days} current={d.date} liveCount={d.live_count} />}
        heading={<div style={{ textAlign: 'center' }}><h2 className="h2c">Football Expert Predictions for {isToday ? 'Today' : longDate(d.date, false)}</h2><p className="ov-sub">{d.staff_picks > 0 ? 'Picked by our analysts first, then the likeliest 1, X or 2 in each top-league match' : 'The likeliest 1, X or 2 in each top-league match, at odds from 1.10 to 1.50'} · {count} {count === 1 ? 'pick' : 'picks'}</p></div>}
        emptyText={isToday ? 'No top-league match today has a 1, X or 2 priced between 1.10 and 1.50. See every match on Today Match Predictions.' : 'Pick another day or open Today Match Predictions.'}
        after={<><Link href="/today-predictions" className="cta">All Today&apos;s Tips<Arrow /></Link>{overview}</>}
        right={right}
      />
      <Prose title={c.bodyTitle} body={c.body} faq={c.faq} related />
    </main>
  )
}
