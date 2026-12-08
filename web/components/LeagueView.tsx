'use client'
import Link from 'next/link'
import { useState } from 'react'
import type { Card, League } from '@/lib/types'
import { Arrow, Right } from './Icons'
import MatchBoard from './MatchBoard'
import type { TableRow } from './MatchSections'

// League page tabs, word for word from the design (League): Predictions,
// Table, Results and Stats.

export type LeagueTab = 'predictions' | 'table' | 'results' | 'stats'

export interface LeaguePanelData {
  season: string | null
  played: number
  tables: Record<'all' | 'home' | 'away', TableRow[]>
  zones: [number, number, string, string][]
  results: { date: string; matches: Card[] }[]
  tiles: { v: string; label: string }[]
  split: [number, number, number] | null
  leaders: { title: string; rows: { team: { name: string }; value: string }[] }[]
  trends: string[]
  record: { label: string; pct: number }[]
  previews?: { title: string; meta: string; path: string }[]
}

const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']

function dayGroup(l: League, date: string, today: string, matches: Card[]) {
  const [y, m, d] = date.split('-').map(Number)
  const wd = new Date(Date.UTC(y, m - 1, d)).getUTCDay()
  const long = `${WEEKDAYS[wd]} ${d} ${MONTHS[m - 1]}`
  return { league: l, matches, badge: WEEKDAYS[wd].slice(0, 3).toUpperCase(), label: date === today ? `Today, ${long}` : long }
}

export default function LeagueView({ league, today, days, data, hero, aside, initialTab = 'predictions' }: {
  league: League; today: string; days: { date: string; matches: Card[] }[]; data: LeaguePanelData
  hero: React.ReactNode; aside: React.ReactNode; initialTab?: LeagueTab
}) {
  const [tab, setTab] = useState<LeagueTab>(initialTab)
  const TABS: [LeagueTab, string][] = [['predictions', 'Predictions'], ['table', 'Table'], ['results', 'Results'], ['stats', 'Stats']]
  const name = league.name
  return (
    <>
      <section className="lg-hero" aria-labelledby="lg-title">
        {hero}
        <div className="lg-tabs" role="tablist" aria-label="League sections">
          {TABS.map(([k, label]) => <button key={k} type="button" role="tab" aria-selected={tab === k} onClick={() => setTab(k)}>{label}</button>)}
        </div>
      </section>
      <div className="lg-cols">
        {aside}
        <div role="tabpanel" aria-labelledby="lg-title" className="lg-panel">
          {tab === 'predictions' && (
            <>
              <MatchBoard bare markets sort inlineSort sections={[{ groups: days.map((d) => dayGroup(league, d.date, today, d.matches)) }]} emptyText="No matches to show." />
              {data.previews && data.previews.length > 0 && (
                <section className="lg-card list" aria-labelledby="lg-prev-h">
                  <h2 id="lg-prev-h">Match previews</h2>
                  {data.previews.map((p) => (
                    <Link key={p.path} href={p.path} className="lg-prev"><span><b>{p.title}</b><span>{p.meta}</span></span><Right size={18} /></Link>
                  ))}
                  <Link href="/match-previews" className="lg-all">All match previews<Arrow size={16} /></Link>
                </section>
              )}
            </>
          )}
          {tab === 'results' && (
            <>
              <MatchBoard bare markets sections={[{ groups: data.results.map((d) => dayGroup(league, d.date, today, d.matches)) }]} emptyText="No matches to show." />
              <Link href="/results" className="lg-pill">Results for every league<Arrow size={16} /></Link>
            </>
          )}
          {tab === 'table' && <TableTab name={name} data={data} />}
          {tab === 'stats' && <StatsTab name={name} data={data} />}
        </div>
      </div>
    </>
  )
}

function TableTab({ name, data }: { name: string; data: LeaguePanelData }) {
  const [scope, setScope] = useState<'all' | 'home' | 'away'>('all')
  const [tt, setTt] = useState<'table' | 'form' | 'ou'>('table')
  const rows = [...data.tables[scope]]
  const last5 = (r: TableRow) => r.form.split('').reverse().join('')
  const fPts = (r: TableRow) => { const f = r.form; return (f.split('W').length - 1) * 3 + (f.split('D').length - 1) }
  if (tt === 'form') rows.sort((a, b) => fPts(b) - fPts(a) || b.GD - a.GD)
  else if (tt === 'ou') rows.sort((a, b) => b.O - a.O || b.GF + b.GA - (a.GF + a.GA))
  const COLS: Record<typeof tt, [string, string, string][]> = {
    table: [['#', 'pos', ''], ['Team', 'name', ''], ['P', 'P', ''], ['W', 'W', 'dk'], ['D', 'D', 'dk'], ['L', 'L', 'dk'], ['Goals', 'G', 'dk'], ['GD', 'GDs', ''], ['Pts', 'Pts', '']],
    form: [['#', 'pos', ''], ['Team', 'name', ''], ['W', 'fW', 'dk'], ['D', 'fD', 'dk'], ['L', 'fL', 'dk'], ['Pts', 'fPts', '']],
    ou: [['#', 'pos', ''], ['Team', 'name', ''], ['P', 'P', 'dk'], ['Over', 'O', ''], ['Under', 'U', ''], ['Goals', 'G', 'dk'], ['Goals/game', 'GM', '']],
  }
  const cols = COLS[tt]
  const showZones = tt === 'table' && scope === 'all' && data.zones.length > 0
  const zoneOf = (pos: number) => (showZones ? data.zones.find((z) => pos >= z[0] && pos <= z[1]) : undefined)
  const pills = tt === 'form' ? '' : ' desk-only'
  const maxP = rows.length ? Math.max(...rows.map((r) => r.P)) : 0
  const note = tt === 'form' ? 'Sorted by points from the last 5 league games.'
    : tt === 'ou' ? 'Sorted by games with 3 or more goals. + means over 2.5, − means under.'
      : scope === 'all' ? `After ${maxP} games. Form shows the last 5 results, newest first.` : `Home and away splits after ${maxP} games each.`
  return (
    <section className="lg-card lg-table" aria-labelledby="lg-tbl-h">
      <div className="top">
        <h2 id="lg-tbl-h">{name} table</h2>
        <div className="scopes" role="group" aria-label="Home or away">
          {([['all', 'Overall'], ['home', 'Home'], ['away', 'Away']] as const).map(([k, label]) => <button key={k} type="button" aria-pressed={scope === k} onClick={() => setScope(k)}>{label}</button>)}
        </div>
      </div>
      <div className="views" role="group" aria-label="Table view">
        {([['table', 'Table'], ['form', 'Form'], ['ou', 'Over/Under 2.5']] as const).map(([k, label]) => <button key={k} type="button" aria-pressed={tt === k} onClick={() => setTt(k)}>{label}</button>)}
      </div>
      <div role="table" aria-label={`${name} table`} className="tbl">
        <div role="row" className="hd">
          <span className="zone" aria-hidden />
          {cols.map((c) => <span key={c[1]} role="columnheader" className={`c-${c[1]} ${c[2]}`}><span className="desk-only">{c[0]}</span><span className="phone-only">{c[1] === 'GM' ? 'G/M' : c[1] === 'O' ? 'O' : c[1] === 'U' ? 'U' : c[0]}</span></span>)}
          <span role="columnheader" className={'pills' + pills}>Last 5</span>
        </div>
        {rows.map((r, i) => {
          const z = zoneOf(i + 1)
          const f = r.form
          const fw = f.split('W').length - 1, fd = f.split('D').length - 1, fl = f.split('L').length - 1
          const val: Record<string, string | number> = {
            pos: i + 1, name: r.team.name, P: r.P, W: r.W, D: r.D, L: r.L, G: `${r.GF}:${r.GA}`, GDs: (r.GD > 0 ? '+' : '') + r.GD, Pts: r.Pts,
            fW: fw, fD: fd, fL: fl, fPts: fw * 3 + fd, O: r.O, U: r.P - r.O, GM: r.P ? ((r.GF + r.GA) / r.P).toFixed(2) : '0.00',
          }
          const list = tt === 'ou' ? r.ou.split('').reverse().map((x) => [x === '+' ? '+' : '−', x === '+' ? 'good' : 'bad']) : last5(r).split('').map((x) => [x, x === 'W' ? 'good' : x === 'L' ? 'bad' : ''])
          return (
            <div key={r.team.id} role="row" className="rw">
              <span className="zone" aria-hidden title={z?.[2] ?? ''} style={{ background: z ? z[3] : 'transparent' }} />
              {cols.map((c) => <span key={c[1]} role="cell" className={`c-${c[1]} ${c[2]}`}>{val[c[1]]}</span>)}
              <span role="cell" className={'pills' + pills}>{list.map(([t, k], j) => <span key={j} className={'tp ' + k}>{t}</span>)}</span>
            </div>
          )
        })}
      </div>
      <p className="note">{rows.length ? note : 'The table appears once the season’s first results are in.'}</p>
      {showZones && (
        <ul className="zones">{data.zones.map((z) => <li key={z[2]}><span aria-hidden style={{ background: z[3] }} />{z[2]}</li>)}</ul>
      )}
    </section>
  )
}

function StatsTab({ name, data }: { name: string; data: LeaguePanelData }) {
  const split = data.split
  return (
    <>
      <section className="lg-card pad" aria-labelledby="lg-season-h">
        <h2 id="lg-season-h">This season in numbers</h2>
        {data.tiles.length ? (
          <>
            <div className="lg-tiles">{data.tiles.map((t) => <div key={t.label}><div className="v">{t.v}</div><div className="l">{t.label}</div></div>)}</div>
            <h3 className="lg-h3">How matches end</h3>
            {split && (
              <>
                <div className="lg-split" aria-hidden>
                  <span style={{ flex: `0 0 ${split[0]}%`, background: '#111111', color: '#FFFFFF' }}>{split[0]}%</span>
                  <span style={{ flex: `0 0 ${split[1]}%`, background: '#98A2B3', color: '#111111' }}>{split[1]}%</span>
                  <span className="brand" style={{ flex: `0 0 ${split[2]}%` }}>{split[2]}%</span>
                </div>
                <ul className="lg-key">
                  <li><span style={{ background: '#111111' }} />Home win {split[0]}%</li>
                  <li><span style={{ background: '#98A2B3' }} />Draw {split[1]}%</li>
                  <li><span className="brand" />Away win {split[2]}%</li>
                </ul>
              </>
            )}
          </>
        ) : <p className="lg-empty">The numbers appear once the season&apos;s first results are in.</p>}
      </section>
      {data.leaders.length > 0 && (
        <div className="lg-leaders">
          {data.leaders.map((l) => (
            <section key={l.title} className="lg-card list">
              <h2>{l.title}</h2>
              <ol>{l.rows.map((r, i) => <li key={i}><span className="n">{i + 1}</span><span className="t">{r.team.name}</span><span className="v">{r.value}</span></li>)}</ol>
            </section>
          ))}
        </div>
      )}
      {data.trends.length > 0 && (
        <section className="lg-card list" aria-labelledby="lg-trends-h">
          <h2 id="lg-trends-h">Trends to know</h2>
          <ul className="lg-trends">{data.trends.map((t) => <li key={t}><span aria-hidden />{t}</li>)}</ul>
          <Link href="/trends" className="lg-all">All betting trends<Arrow size={16} /></Link>
        </section>
      )}
      <section className="lg-card pad" aria-labelledby="lg-rec-h">
        <h2 id="lg-rec-h" style={{ fontSize: 16 }}>Our record in the {name}</h2>
        <p className="lg-sub">Share of our tips that won, last 30 days</p>
        {data.record.length ? data.record.map((r) => (
          <div key={r.label} className="lg-rec"><span className="l">{r.label}</span><span className="b" aria-hidden><span style={{ width: `${r.pct}%` }} /></span><span className="v">{r.pct}%</span></div>
        )) : <p className="lg-empty">Our record here starts as soon as the first tips are settled.</p>}
      </section>
    </>
  )
}
