import Link from 'next/link'
import { api } from '@/lib/api'
import { COPY } from '@/lib/content'
import { longDate, odds, shortDate, dayMonth } from '@/lib/format'
import { breadcrumbs, JsonLd } from '@/lib/seo'
import { isLive, matchName, tipShort } from '@/lib/tips'
import type { Base, HitStats, Pick, Slip, SlipRecord } from '@/lib/types'
import BookingCode from './BookingCode'
import { EmptyState, HitBadge, Honesty, Prose, SubHead } from './Blocks'
import KickTime from './KickTime'
import { dot, TopPick } from './PickRows'
import Stake from './Stake'
import StatsAside from './StatsAside'
import { withSeo } from '@/lib/overrides'
import { LeagueBadge } from './LeagueBadge'

interface SlipPageData extends Base {
  page: string
  date: string
  slips: { type: string; name: string; slip: Slip | null; record: SlipRecord[] }[]
  stats: HitStats
  single?: Pick | null
}

const RANGES: Record<string, string> = {
  odds2: '1.90–2.20', odds4: '3.80–4.50', odds5: '4.50–5.50', odds10: '9–11', odds20: '18–25', odds50: '45–60',
  acca_safe: 'about 2.00, Very High picks only', acca_medium: 'about 5.00', acca_bold: '10.00 or more', banker: 'one pick at 1.20 or more',
}

export function SlipCard({ slip, showStake = true }: { slip: Slip; showStake?: boolean }) {
  return (
    <section className="card slip-main" aria-labelledby={`slip-${slip.type}`}>
      <div className="sh">
        <h2 id={`slip-${slip.type}`}>{slip.name}</h2>
        <span>{slip.legs.length} {slip.legs.length === 1 ? 'pick' : 'picks'} · {longDate(slip.date, false)} {slip.status !== 'published' && <span className={'status-pill ' + slip.status}>{slip.status}</span>}</span>
      </div>
      <div className="slip-head" aria-hidden><span style={{ flex: '0 0 48px' }}>Time</span><span style={{ flex: '1 1 auto' }}>Match and pick</span><span style={{ width: 34, textAlign: 'center' }}>Tip</span><span style={{ width: 48, textAlign: 'right' }}>Odds</span><span style={{ width: 22 }} /></div>
      {slip.legs.map((l) => {
        const f = l.fixture
        const t = tipShort(l)
        return (
          <div key={f.id} className="lrow2">
            <span className={'tm' + (isLive(f) ? ' live' : '')}>
              {f.state === 'up' ? <KickTime iso={f.kickoff} /> : f.minute}
              {f.score && <b>{f.score.home}-{f.score.away}</b>}
            </span>
            <span className="bd">
              <Link href={f.path}>{matchName(f)}</Link>
              <span><LeagueBadge code={f.league.code} className="code-badge sm" />{l.label} · {l.chance}% chance</span>
            </span>
            <span className={dot(t, l.result)}>{t}</span>
            <span className="od">{odds(l.odds)}</span>
            <span className="rs" aria-label={l.result ?? 'not settled'}>{l.result === 'won' ? '✓' : l.result === 'lost' ? '✗' : ''}</span>
          </div>
        )
      })}
      <div className="slip-total"><span style={{ fontWeight: 600 }}>Total odds <span style={{ color: 'var(--muted)', fontWeight: 500 }}>· bookmaker chance {slip.chance}%</span></span><b>{odds(slip.total_odds)}</b></div>
      {showStake && slip.status === 'published' && <Stake total={slip.total_odds} />}
      <BookingCode codes={slip.codes} />
      <p className="fine" style={{ padding: '0 14px 14px', margin: 0 }}>Odds can change before kick-off; check them on your bookmaker before you place the bet. 18+ only. Never stake more than you can afford to lose.</p>
    </section>
  )
}

function Record({ name, record }: { name: string; record: SlipRecord[] }) {
  if (!record.length) return null
  return (
    <section className="card aside-card">
      <h2>{name}: last 7 days</h2>
      <div className="recdots" aria-label={`${name} results`}>
        {[...record].reverse().map((r) => (
          <span key={r.date} className={r.status} title={`${shortDate(r.date)}: ${odds(r.total_odds)} ${r.status}`}>{r.status === 'won' ? 'W' : r.status === 'lost' ? 'L' : '–'}</span>
        ))}
      </div>
      <table className="hit-table" style={{ marginTop: 8 }}>
        <tbody>{record.map((r) => <tr key={r.date}><td>{dayMonth(r.date)}</td><td className="r">{odds(r.total_odds)}</td><td className="r"><span className={'status-pill ' + r.status}>{r.status === 'published' ? 'open' : r.status}</span></td></tr>)}</tbody>
      </table>
    </section>
  )
}

export default async function SlipPage({ page, day }: { page: string; day?: string }) {
  const yesterday = day === 'yesterday'
  const d = await api<SlipPageData>(`slip-pages/${page}`, { date: yesterday ? 'yesterday' : 'today' })
  const c = await withSeo(COPY[page], COPY[page].path)
  const built = d.slips.filter((s) => s.slip)
  const codesPage = page === 'booking-codes-today'

  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <SubHead h1={yesterday ? `${c.h1.replace(/ Today$/, '').replace(/ of the Day$/, ' of the Day')} – Yesterday, ${longDate(d.date, false)}` : `${c.h1} – ${longDate(d.date, false)}`} intro={c.intro}>
        <Honesty />
        <HitBadge stats={d.stats} label={page === 'banker-of-the-day' ? 'bankers' : 'slips'} />
        <div className="tabs" role="group" aria-label="Day">
          <Link href={c.path} aria-current={!yesterday ? 'page' : undefined}>Today</Link>
          <Link href={`${c.path}?day=yesterday`} aria-current={yesterday ? 'page' : undefined}>Yesterday&apos;s result</Link>
        </div>
      </SubHead>
      <div className="cols">
        <div className="col-main">
          {built.length === 0 && (
            <EmptyState
              title={codesPage ? 'No booking codes yet today' : `No ${d.slips.map((s) => s.name.toLowerCase()).join(' or ')} slip ${yesterday ? 'yesterday' : 'today'}`}
              text={codesPage ? 'Codes go up once our team has loaded the day\'s slips on each bookmaker. The slips themselves are ready:' : `Our strongest picks didn't add up to ${d.slips.map((s) => RANGES[s.type]).filter(Boolean).join(' / ')} ${yesterday ? 'yesterday' : 'today'}, so we didn't force one. These pages have picks:`}
              links={[['Sure 2 odds', '/sure-2-odds'], ['5 sure odds', '/5-sure-odds'], ['Sure win predictions', '/sure-win-predictions-today'], ['Banker of the day', '/banker-of-the-day']].filter(([, h]) => h !== c.path) as [string, string][]} />
          )}
          {d.slips.map((s) => s.slip && <SlipCard key={s.type} slip={s.slip} showStake={s.type !== 'banker'} />)}
          {d.single && (
            <>
              <h2 className="list-h">Single match around 2 odds</h2>
              <TopPick p={d.single} label="One game, about 2.00" />
            </>
          )}
          <Prose title={c.bodyTitle} body={c.body} faq={c.faq} related />
        </div>
        <aside className="col-right">
          {d.slips.map((s) => <Record key={s.type} name={s.name} record={s.record} />)}
          <StatsAside stats={d.stats} path={c.path} unit="slips" />
        </aside>
      </div>
    </main>
  )
}
