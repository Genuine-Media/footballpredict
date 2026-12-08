'use client'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { useEffect, useMemo, useState } from 'react'
import type { Card, Group, League, Tip } from '@/lib/types'
import { byCountry } from '@/lib/leagues'
import { covers, isLive, tipLabel, tipShort } from '@/lib/tips'
import { Chevron, Down, Sort, Up } from './Icons'
import { timeText, useVisitorTz } from './KickTime'
import { LeagueBadge } from './LeagueBadge'

export type MarketKey = '1x2' | 'gg' | 'ou' | 'dc' | 'corners' | 'cs'
type Tab = 'all' | 'live' | 'up' | 'ft'

export const MARKETS: [MarketKey, string][] = [['1x2', '1X2'], ['gg', 'Both teams to score'], ['ou', 'Over/Under 2.5'], ['dc', 'Double chance'], ['corners', 'Corners'], ['cs', 'Correct score']]
export const MK_LABEL: Record<MarketKey, string> = { '1x2': '1X2', gg: 'Both teams to score', ou: 'Over/Under 2.5', dc: 'Double chance', corners: 'Corners 9.5', cs: 'Correct score' }

export interface Section { title?: string; count?: string; groups: Group[]; date?: string }

const WD = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const MO = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
function dayTab(date: string) {
  const [y, m, d] = date.split('-').map(Number)
  const wd = WD[new Date(Date.UTC(y, m - 1, d)).getUTCDay()]
  return { long: `${wd} ${d} ${MO[m - 1]}`, short: wd }
}

interface View {
  heads: string[]
  boxes: { text: string; on: boolean }[]
  odds: (number | undefined)[]
  tip: Tip | null
  tipText: string
  tipName: string
}

function pctOf(o?: number) { return o ? `${Math.round(100 / o)}%` : '–' }
/** The model's chance when the match has one, else the chance the odds imply. */
function pct(p: number | undefined, o?: number) { return p != null ? `${Math.round(p)}%` : pctOf(o) }

/** What the chance boxes, tip and odds show for one market (design: marketView). */
export function view(c: Card, mk: MarketKey, featured: boolean): View {
  const o = c.odds
  if (mk === 'gg' || mk === 'ou') {
    const book = mk === 'gg' ? o.BTTS : o.OU25
    const keys = mk === 'gg' ? ['GG', 'NG'] : ['O', 'U']
    const tip = (mk === 'gg' ? c.tips.BTTS : c.tips.OU25) ?? null
    const probs = mk === 'gg' ? c.probs?.btts : c.probs?.ou25
    return {
      heads: mk === 'gg' ? ['Yes', 'No'] : ['Over', 'Under'],
      boxes: keys.map((k, i) => ({ text: pct(probs?.[i], book?.[k]), on: tip?.selection === k })),
      odds: keys.map((k) => book?.[k]), tip,
      tipText: tip ? (mk === 'ou' ? tip.selection : tip.selection) : '–',
      tipName: tip ? tipLabel(c, tip) : 'no tip',
    }
  }
  if (mk === 'dc') {
    const keys = ['1X', '12', 'X2']
    const tip = c.tips.DC ?? null
    return {
      heads: keys, boxes: keys.map((k, i) => ({ text: pct(c.probs?.dc?.[i], o.DC?.[k]), on: tip?.selection === k })),
      odds: keys.map((k) => o.DC?.[k]), tip, tipText: tip?.selection ?? '–', tipName: tip ? tipLabel(c, tip) : 'no tip',
    }
  }
  if (mk === 'corners') {
    // no engine tip for corners: the likelier side by the odds
    const book = o.CRN95
    const keys = ['O', 'U']
    const side = book?.O && book?.U ? (book.O <= book.U ? 'O' : 'U') : null
    const tip: Tip | null = side ? { market: 'CORNERS', selection: side, odds: book?.[side] ?? null, chance: book?.[side] ? Math.round(100 / (book[side] as number)) : null, result: null, checked_by: null, note: null } : null
    return {
      heads: ['O 9.5', 'U 9.5'], boxes: keys.map((k) => ({ text: pctOf(book?.[k]), on: side === k })),
      odds: keys.map((k) => book?.[k]), tip, tipText: side ?? '–', tipName: side === 'O' ? 'Over 9.5 corners' : side === 'U' ? 'Under 9.5 corners' : 'no tip',
    }
  }
  if (mk === 'cs') {
    // 1st, 2nd and 3rd likeliest scores: our score tip, then the usual scores for the favourite
    const tip = c.tips.CS ?? null
    const pred = c.predicted_score ?? tip?.selection ?? null
    const p = o['1X2']
    const fav = p?.['1'] && p?.['2'] ? (p['1'] <= Math.min(p['2'], p.X ?? 99) ? 0 : p['2'] <= Math.min(p['1'], p.X ?? 99) ? 2 : 1) : 0
    const pool = fav === 0 ? ['1-0', '2-0', '2-1', '1-1'] : fav === 2 ? ['0-1', '0-2', '1-2', '1-1'] : ['1-1', '0-0', '2-2', '1-0']
    const list = pred ? [pred, ...pool.filter((x) => x !== pred)].slice(0, 3) : ['–', '–', '–']
    return {
      heads: ['1st', '2nd', '3rd'], boxes: list.map((x, i) => ({ text: x, on: i === 0 && !!pred })),
      odds: [tip?.odds ?? undefined], tip, tipText: pred ?? '–', tipName: pred ? `correct score ${pred}` : 'no tip',
    }
  }
  // 1X2: the main tip as the engine gives it (1, X, 2, or a double chance 1X, X2, 12 lighting two boxes);
  // a homepage pick from another market (GG, Over 2.5) shows as it is
  const keys = ['1', 'X', '2']
  const tip: Tip | null = (featured ? c.pick : c.tips.MAIN) ?? null
  const on = tip && ['MAIN', 'FAV', 'DC'].includes(tip.market) ? covers(tip.selection) : []
  return {
    heads: keys, boxes: keys.map((k, i) => ({ text: pct(c.probs?.['1x2']?.[i], o['1X2']?.[k]), on: on.includes(i) })),
    odds: keys.map((k) => o['1X2']?.[k]), tip, tipText: tip ? tipShort(tip) : '–', tipName: tip ? tipLabel(c, tip) : 'no tip',
  }
}

function stateText(c: Card, tz: string | undefined): string {
  if (c.state === 'up') return timeText(c.kickoff, tz)
  if (c.state === 'ft') return 'FT'
  if (c.state === 'pst') return c.minute ?? 'PST'
  if (c.state === 'ht') return 'HT'
  return c.minute ?? 'Live'
}

function dotClass(tip: Tip | null, text: string): string {
  const len = text.length > 2 ? ' l3' : text.length > 1 ? ' l2' : ''
  return 'tipdot' + len + (tip?.result ? ' ' + tip.result : '')
}

export function Row({ c, mk, featured, tz, mob }: { c: Card; mk: MarketKey; featured: boolean; tz: string | undefined; mob: boolean }) {
  const [open, setOpen] = useState(false)
  const [pop, setPop] = useState(false)
  const v = view(c, mk, featured)
  const live = isLive(c)
  const onIdx = v.boxes.findIndex((b) => b.on)
  const tipOdds = v.tip?.odds
  const opening = mk === '1x2' && v.tip && v.tip.selection.length === 1 ? c.opening['1X2']?.[v.tip.selection] : undefined
  const move = opening && tipOdds && opening !== tipOdds && c.state === 'up' ? (tipOdds > opening ? 'up' : 'down') : null
  const st = stateText(c, tz)
  const scoreTip = c.predicted_score ? c.predicted_score.replace('-', ' - ') : ''
  const aria = `${c.home.name} v ${c.away.name}, ${c.state === 'up' ? 'kick-off ' + st : (live ? 'live ' : 'full time ') + (c.score ? `${c.score.home}-${c.score.away}` : '')}`

  return (
    <div className="mrow">
      <div className="mrow-in">
        <Link href={c.path} className="mrow-link" aria-label={aria}>
          <span className={'mtime' + (live ? ' live' : c.state === 'ft' || c.state === 'pst' ? ' ft' : '')}>{st}</span>
          <span className="teams"><span>{c.home.name}</span><span>{c.away.name}</span></span>
        </Link>
        <div className="mrow-right">
          <span className="boxes">
            {v.boxes.map((b, i) => <span key={i} className={'cbox' + (b.on && c.state !== 'ft' ? ' on' : '') + (mk === 'cs' ? ' wide' : '')}>{b.text}</span>)}
          </span>
          <button type="button" className="tipbtn" aria-expanded={open} onClick={() => setOpen(!open)}
            aria-label={`Tip ${v.tipName}${tipOdds ? ` at odds ${tipOdds.toFixed(2)}` : ''}${v.tip?.result ? ', ' + v.tip.result : ''}${mk !== 'cs' && c.predicted_score ? ', score tip ' + c.predicted_score : ''}. ${open ? 'Hide' : 'Show'} odds`}>
            <span className={dotClass(v.tip, v.tipText)}>{v.tipText}</span>
            {mk !== 'cs' && scoreTip && <span className="pl">{scoreTip}</span>}
          </button>
          {!mob && <span className="cscol">{mk !== 'cs' ? scoreTip : ''}</span>}
          {!mob && (
            <span className="oddswrap">
              <button type="button" className={'oddsbtn' + (c.state === 'ft' ? ' done' : '')} aria-expanded={pop}
                onMouseEnter={() => setPop(true)} onMouseLeave={() => setPop(false)} onFocus={() => setPop(true)} onBlur={() => setPop(false)} onClick={() => setPop(!pop)}
                aria-label={`Odds ${tipOdds?.toFixed(2) ?? 'not available'} for tip ${v.tipName}. ${MK_LABEL[mk]} odds: ${v.heads.map((h, i) => `${h} ${v.odds[i]?.toFixed(2) ?? '–'}`).join(', ')}`}>
                {tipOdds ? tipOdds.toFixed(2) : '–'}
              </button>
              {pop && (
                <span role="tooltip" className="oddspop">
                  <span className="ttl">{MK_LABEL[mk]} odds</span>
                  <span className="cells">
                    {(mk === 'cs' ? ['Score'] : v.heads).map((h, i) => (
                      <span key={h} className={'cell' + (i === onIdx ? ' on' : '')}>
                        <span>{mk === 'cs' ? c.predicted_score : h}</span><b>{v.odds[i]?.toFixed(2) ?? '–'}</b>
                      </span>
                    ))}
                  </span>
                  {move && <span className="move">{move === 'up' ? 'Odds up since opening' : 'Odds down since opening'} <span className={move === 'up' ? 'up-c' : 'down-c'}>{move === 'up' ? <Up /> : <Down />}</span></span>}
                </span>
              )}
            </span>
          )}
          <span className="scorecol">
            <span aria-hidden className={'scorebox' + (c.state === 'up' || c.state === 'pst' ? ' up' : live ? ' live' : '')}>
              {c.score ? <><span>{c.score.home}</span><span>{c.score.away}</span></> : <span>-</span>}
            </span>
          </span>
        </div>
      </div>
      {open && (
        <div className="mrow-more">
          <span className="lbl">{v.tip ? tipLabel(c, v.tip) : 'No tip for this market'}</span>
          {v.tip?.chance ? <span>· {v.tip.chance}% chance</span> : null}
          <span style={{ marginLeft: 'auto', display: 'inline-flex', alignItems: 'center', gap: 8 }} className="tnum">
            {MK_LABEL[mk]} odds {v.heads.map((h, i) => <span key={h}>{mk === 'cs' ? '' : h + ' '}<span className="tn">{v.odds[i]?.toFixed(2) ?? '–'}</span></span>)}
            {move && <span className={move === 'up' ? 'up-c' : 'down-c'} aria-label={`Odds ${move} from ${opening?.toFixed(2)}`}>{move === 'up' ? <Up size={12} /> : <Down size={12} />}</span>}
          </span>
          <Link href={c.path} style={{ fontWeight: 700 }}>Match page →</Link>
        </div>
      )}
      {open && v.tip?.note && <span className="note"><i>AN</i><span>{v.tip.note}</span></span>}
    </div>
  )
}

export function useIsPhone() {
  const [mob, setMob] = useState(false)
  useEffect(() => {
    const mq = window.matchMedia('(max-width: 759px)')
    const set = () => setMob(mq.matches)
    set()
    mq.addEventListener('change', set)
    return () => mq.removeEventListener('change', set)
  }, [])
  return mob
}

export default function MatchBoard(props: {
  sections: Section[]
  leagues?: League[]
  featured?: boolean
  markets?: boolean
  statusTabs?: boolean
  /** weekend: Both days · Sat · Sun tabs over the sections */
  dayTabs?: boolean
  tabsNote?: React.ReactNode
  sort?: boolean
  initialTab?: Tab
  emptyText?: string
  top?: React.ReactNode
  heading?: React.ReactNode
  after?: React.ReactNode
  right?: React.ReactNode
  autoRefresh?: boolean
  /** only the filters and the groups (the page draws its own columns) */
  bare?: boolean
  /** the sort box on the market row (league pages) */
  inlineSort?: boolean
}) {
  const { sections, leagues = [], featured = false } = props
  const [mk, setMk] = useState<MarketKey>('1x2')
  const [tab, setTab] = useState<Tab>(props.initialTab ?? 'all')
  const [league, setLeague] = useState('all')
  const [sort, setSort] = useState<'time' | 'pct' | 'odds'>('time')
  const [closed, setClosed] = useState<Record<string, boolean>>({})
  const [wday, setWday] = useState<'both' | number>('both')
  const [allOpen, setAllOpen] = useState(false)
  const tz = useVisitorTz()
  const mob = useIsPhone()
  const router = useRouter()

  const all = useMemo(() => sections.flatMap((s) => s.groups.flatMap((g) => g.matches)), [sections])
  const anyLive = all.some(isLive)
  useEffect(() => {
    if (!props.autoRefresh || !anyLive) return
    const t = setInterval(() => router.refresh(), 60000)
    return () => clearInterval(t)
  }, [props.autoRefresh, anyLive, router])

  const counts = { all: all.length, live: all.filter(isLive).length, up: all.filter((c) => c.state === 'up').length, ft: all.filter((c) => c.state === 'ft').length }
  const inTab = (c: Card) => tab === 'all' || (tab === 'live' ? isLive(c) : c.state === tab)
  const leagueCounts: Record<string, number> = {}
  for (const c of all) leagueCounts[c.league.code] = (leagueCounts[c.league.code] ?? 0) + 1
  // "Top Leagues": the leagues marked for the homepage in the admin (all of them when none are)
  const top = leagues.filter((l) => l.featured)
  const navLeagues = top.length ? top : leagues.length ? leagues : Array.from(new Map(sections.flatMap((s) => s.groups.map((g) => [g.league.code, g.league] as const))).values())
  // "All Competitions": every other league with matches coming up, by country
  const others = leagues.filter((l) => !navLeagues.some((n) => n.code === l.code))

  const sortRows = (rows: Card[]) => {
    const key = (c: Card) => {
      const v = view(c, mk, featured)
      return { pct: v.tip?.chance ?? 0, odds: v.tip?.odds ?? 99, time: c.kickoff }
    }
    const r = [...rows]
    if (sort === 'pct') r.sort((a, b) => key(b).pct - key(a).pct)
    else if (sort === 'odds') r.sort((a, b) => key(a).odds - key(b).odds)
    else r.sort((a, b) => a.kickoff.localeCompare(b.kickoff))
    return r
  }

  const visible = props.dayTabs && wday !== 'both' ? sections.map((s, si) => (si === wday ? { ...s, title: undefined } : { ...s, groups: [] })) : sections
  const shown = visible.map((s, si) => ({
    ...s,
    groups: s.groups
      .filter((g) => league === 'all' || g.league.code === league)
      .map((g) => ({ ...g, key: `${si}-${g.label ?? g.league.code}`, rows: sortRows(g.matches.filter(inTab)) }))
      .filter((g) => g.rows.length > 0),
  }))
  const nothing = shown.every((s) => s.groups.length === 0)

  const leagueList = (
    <>
      {navLeagues.map((l) => {
        const on = league === l.code
        const n = l.count ?? leagueCounts[l.code] ?? 0
        return (
          <Link key={l.code} href={l.path} className="lrow" aria-current={on ? 'page' : undefined}>
            <LeagueBadge code={l.code} /><span className="nm">{l.name}</span><span className="ct">{n}</span>
          </Link>
        )
      })}
    </>
  )

  const sortBox = (
    <label className="sortbox">
                  <Sort />
                  <span className="desk-only">Sort by</span>
                  <select value={sort} onChange={(e) => setSort(e.target.value as typeof sort)} aria-label="Sort matches by">
                    <option value="time">Time</option>
                    <option value="pct">Percentage</option>
                    <option value="odds">Odds</option>
                  </select>
                  <Chevron size={14} className="chev" />
                </label>
  )

  const main = (
        <div className={props.bare ? 'board-bare' : 'col-main board'}>
          {props.heading}
          {shown.map((s, si) => (
            <div key={si} style={{ display: 'contents' }}>
              {s.title && s.groups.length > 0 && <h2 className="dayhead">{s.title}<span>{s.count}</span></h2>}
              {s.groups.map((g) => {
                const open = !closed[g.key]
                return (
                  <section key={g.key} className="lg">
                    {g.label ? (
                      <h2>
                        <button type="button" className="lg-head" aria-expanded={open} onClick={() => setClosed({ ...closed, [g.key]: open })}>
                          <LeagueBadge code={g.league.code} text={g.badge} />
                          <span className="t">{g.label}</span>
                          <span className="n">{g.rows.length} {g.rows.length === 1 ? 'match' : 'matches'}</span>
                          <Chevron />
                        </button>
                      </h2>
                    ) : (
                      // the league's name opens its page; the count and arrow fold the group
                      <h2 className="lg-head lg-head2">
                        <Link href={g.league.path} className="lg-link">
                          <LeagueBadge code={g.league.code} />
                          <span className="t">{g.league.country} - {g.league.name}</span>
                        </Link>
                        <button type="button" className="lg-toggle" aria-expanded={open} aria-label={`${open ? 'Hide' : 'Show'} ${g.league.name} matches`} onClick={() => setClosed({ ...closed, [g.key]: open })}>
                          <span className="n">{g.rows.length} {g.rows.length === 1 ? 'match' : 'matches'}</span>
                          <Chevron />
                        </button>
                      </h2>
                    )}
                    {open && (
                      <>
                        <div className="cols-head" aria-hidden>
                          <span className="c-time" /><span className="c-match">Match</span>
                          <span className="boxes">{view(g.rows[0], mk, featured).heads.map((h) => <span key={h}>{h}</span>)}</span>
                          <span className="c-tip">Tip</span>
                          {!mob && <span className="c-cs">{mk === 'cs' ? '' : 'Score tip'}</span>}
                          {!mob && <span className="c-odds">Odds</span>}
                          <span className="c-score">{mob ? '' : 'Score'}</span>
                        </div>
                        {g.rows.map((c) => <Row key={c.id} c={c} mk={mk} featured={featured} tz={tz} mob={mob} />)}
                      </>
                    )}
                  </section>
                )
              })}
            </div>
          ))}
          {nothing && (
            <div className="empty">
              <b>No matches here for this day</b>
              <p>{league === 'all' ? props.emptyText ?? 'Pick another day or open All Competitions.' : 'Tap the league again to see every league, or pick another one.'}</p>
            </div>
          )}
          {props.after}
        </div>
  )

  return (
    <>
      {(props.top || props.markets || props.statusTabs || props.sort || navLeagues.length > 0) && (
        <div className="filters">
          {props.top}
          {props.markets && (
            <div className={props.inlineSort ? 'filter-row' : undefined} style={{ display: props.inlineSort ? 'flex' : 'contents' }}>
              <div className="chips" role="group" aria-label="Market">
                {MARKETS.map(([k, label]) => (
                  <button key={k} type="button" className="mchip" aria-pressed={mk === k} onClick={() => setMk(k)}>{label}</button>
                ))}
              </div>
              {props.inlineSort && props.sort && sortBox}
            </div>
          )}
          {(props.statusTabs || props.dayTabs || (props.sort && !props.inlineSort) || props.tabsNote) && (
            <div className="filter-row">
              {props.dayTabs && (
                <div className="chips" role="group" aria-label="Day">
                  {([['both', mob ? 'All' : 'Both days', all.length] as const, ...sections.map((x, i) => [i, x.date ? (mob ? dayTab(x.date).short : dayTab(x.date).long) : String(i + 1), x.groups.reduce((n, g) => n + g.matches.length, 0)] as const)]).map(([k, label, n]) => (
                    <button key={String(k)} type="button" className="chip" aria-pressed={wday === k} onClick={() => { setWday(k); setClosed({}) }}>
                      {label}<span className="n">{n}</span>
                    </button>
                  ))}
                </div>
              )}
              {props.tabsNote && <p style={{ flex: '1 1 auto', minWidth: 0, margin: 0, fontSize: 'var(--s14)', fontWeight: 600, color: 'var(--body)' }}>{props.tabsNote}</p>}
              {props.statusTabs && (
                <div className="chips" role="group" aria-label="Match status">
                  {([['all', 'All'], ['live', 'Live'], ['up', 'Upcoming'], ['ft', 'Finished']] as [Tab, string][]).map(([k, label]) => (
                    <button key={k} type="button" className="chip" aria-pressed={tab === k} onClick={() => setTab(k)}>
                      {k === 'live' && <span className="livedot" aria-hidden />}{label}<span className="n">{counts[k]}</span>
                    </button>
                  ))}
                </div>
              )}
              {props.sort && !props.inlineSort && sortBox}
            </div>
          )}
          {navLeagues.length > 1 && (
            <div className="chips lchips" role="group" aria-label="League">
              {navLeagues.map((l) => (
                <button key={l.code} type="button" className="chip" aria-pressed={league === l.code} onClick={() => setLeague(league === l.code ? 'all' : l.code)}>
                  <LeagueBadge code={l.code} className="code-badge sm" />{l.name} <span className="n">{l.count ?? leagueCounts[l.code] ?? 0}</span>
                </button>
              ))}
              <Link href="/competitions" className="chip">All Competitions</Link>
            </div>
          )}
        </div>
      )}
      {props.bare ? main : <div className="cols">
        {navLeagues.length > 1 && (
          <aside className="col-left leagues-aside" aria-label="Leagues">
            <div className="kicker">Top Leagues</div>
            {leagueList}
            <button type="button" className="all" aria-expanded={allOpen} aria-controls="all-comps" onClick={() => setAllOpen(!allOpen)}>
              All Competitions<Chevron size={16} className={'chev' + (allOpen ? ' up' : '')} />
            </button>
            {allOpen && (
              <div id="all-comps" className="all-comps">
                {byCountry(others).map(([country, list]) => (
                  <div key={country} className="ac-group">
                    <div className="ac-country">{country}</div>
                    {list.map((l) => (
                      <Link key={l.code} href={l.path} className="lrow">
                        <LeagueBadge code={l.code} /><span className="nm">{l.name}</span><span className="ct">{l.count ?? leagueCounts[l.code] ?? 0}</span>
                      </Link>
                    ))}
                  </div>
                ))}
                <Link href="/competitions" className="ac-more">Every competition A–Z</Link>
              </div>
            )}
          </aside>
        )}
        {main}
        {props.right && <aside className="col-right">{props.right}</aside>}
      </div>}
    </>
  )
}
