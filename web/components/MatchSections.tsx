'use client'
import { useState } from 'react'
import { Chevron } from './Icons'
import { useVisitorTz } from './KickTime'

// The match page's interactive parts, word for word from the design (MatchV2):
// last results with their filters, head to head and the league table views.

export interface ResultRow {
  date: string; path: string; competition: string; same: boolean
  home: string; away: string; hs: number; as: number; side: 'H' | 'A'; result: 'W' | 'D' | 'L'; odds: [number, number, number] | null
}
export interface H2HRow {
  date: string; path: string; competition: string; home_id: number; home: string; away: string
  hs: number; as: number; hths: number | null; htas: number | null; odds: [number, number, number] | null
}
export interface TableRow {
  team: { id: number; name: string; code: string | null }
  P: number; W: number; D: number; L: number; GF: number; GA: number; GD: number; Pts: number
  form: string; fW: number; fD: number; fL: number; fPts: number; O: number; ou: string
}

const f2 = (v: number) => v.toFixed(2)

function dmy(iso: string, tz: string | undefined, short = false) {
  const p = new Intl.DateTimeFormat('en-GB', { timeZone: tz, day: '2-digit', month: '2-digit', year: 'numeric' }).formatToParts(new Date(iso))
  const get = (t: string) => p.find((x) => x.type === t)?.value ?? ''
  return short ? `${get('day')}.${get('month')}` : `${get('day')}.${get('month')}.${get('year')}`
}

function Select({ label, value, onChange, children, grow }: { label: string; value: string; onChange: (v: string) => void; children: React.ReactNode; grow?: boolean }) {
  return (
    <label className={'mv-select' + (grow ? ' grow' : '')}>
      <span className="sr-only">{label}</span>
      <select value={value} onChange={(e) => onChange(e.target.value)}>{children}</select>
      <Chevron size={14} />
    </label>
  )
}

/** "Last results: Chelsea" with Show: competition · Last 5, the score badge and the 1 X 2 odds. */
export function FormBlocks({ teams, competition }: { teams: { code: string; name: string; color: string; rows: ResultRow[] }[]; competition: string }) {
  return (
    <div className="mv-forms">
      {teams.map((t) => <FormBlock key={t.name} team={t} competition={competition} />)}
    </div>
  )
}

function FormBlock({ team, competition }: { team: { code: string; name: string; color: string; rows: ResultRow[] }; competition: string }) {
  const [comp, setComp] = useState('pl')
  const [n, setN] = useState('5')
  const tz = useVisitorTz()
  const list = team.rows.filter((r) => comp === 'all' || r.same)
  const rows = n === 'all' ? list : list.slice(0, Number(n))
  let W = 0, D = 0, L = 0, gf = 0, ga = 0
  for (const r of rows) {
    if (r.result === 'W') W++; else if (r.result === 'D') D++; else L++
    gf += r.side === 'H' ? r.hs : r.as
    ga += r.side === 'H' ? r.as : r.hs
  }
  const shown = rows.length
  return (
    <div>
      <div className="mv-fhead">
        <span className="mv-crest sm" aria-hidden style={{ background: team.color }}>{team.code}</span>
        <h3>Last results: {team.name}</h3>
      </div>
      <div className="mv-show">
        <span className="lab">Show:</span>
        <Select label={`${team.name} competition`} value={comp} onChange={setComp} grow>
          <option value="pl">{competition}</option>
          <option value="all">All competitions</option>
        </Select>
        <Select label={`Number of ${team.name} results`} value={n} onChange={setN}>
          <option value="5">Last 5</option>
          <option value="10">Last 10</option>
          <option value="15">Last 15</option>
          <option value="all">All</option>
        </Select>
      </div>
      <div style={{ marginTop: 4 }}>
        {rows.map((r) => {
          const home = r.side === 'H'
          const resIdx = r.result === 'D' ? 1 : (r.result === 'W') === home ? 0 : 2
          const sc = `${r.hs} - ${r.as}`
          return (
            <a key={r.path + r.date} href={r.path} className="mv-frow">
              <span className="dt">
                <span className="desk-only">{dmy(r.date, tz)}</span><span className="phone-only">{dmy(r.date, tz, true)}</span>
                {comp === 'all' && !r.same && <span className="cp">{r.competition.toUpperCase()}</span>}
              </span>
              <span className={'h' + (home ? ' me' : '')}>{r.home}</span>
              <span className={'sc ' + r.result} role="img" aria-label={`${sc}, ${team.name} ${r.result === 'W' ? 'won' : r.result === 'L' ? 'lost' : 'drew'}`}>{sc}</span>
              <span className={'a' + (home ? '' : ' me')}>{r.away}</span>
              <span className="od">
                {(r.odds ?? [null, null, null]).map((o, i) => <span key={i} className={i === resIdx ? 'on' : ''}>{o ? f2(o) : '–'}</span>)}
              </span>
            </a>
          )
        })}
      </div>
      {shown > 0 && <p className="mv-sum">Last {shown}: W{W} D{D} L{L} · {f2((W * 3 + D) / shown)} points a game · scored {gf}, conceded {ga}</p>}
    </div>
  )
}

/** Head to head: summary bar, meetings grouped by competition with 1 X 2 odds, then goals in these meetings. */
export function HeadToHead({ rows, homeId, home, away }: { rows: H2HRow[]; homeId: number; home: string; away: string }) {
  const [all, setAll] = useState(false)
  const [gs, setGs] = useState<'ft' | '1h' | '2h'>('ft')
  const tz = useVisitorTz()
  const n = rows.length
  let hw = 0, dr = 0, aw = 0
  for (const m of rows) {
    if (m.hs === m.as) { dr++; continue }
    const winnerHome = m.hs > m.as
    if ((m.home_id === homeId) === winnerHome) hw++; else aw++
  }
  const pc = (k: number) => `${Math.round((k / (n || 1)) * 100)}%`
  let last = ''
  const shown = rows.slice(0, all ? n : 6)
  const goalsOf = (m: H2HRow): [number, number] | null => {
    if (gs === 'ft') return [m.hs, m.as]
    if (m.hths === null || m.htas === null) return null
    return gs === '1h' ? [m.hths, m.htas] : [m.hs - m.hths, m.as - m.htas]
  }
  // goals as [our home side, our away side]
  const ours = (m: H2HRow): [number, number] | null => {
    const g = goalsOf(m)
    if (!g) return null
    return m.home_id === homeId ? g : [g[1], g[0]]
  }
  const GS: [string, (g: [number, number]) => boolean][] = [
    ['Over 0.5 goals', (g) => g[0] + g[1] > 0], ['Over 1.5 goals', (g) => g[0] + g[1] > 1], ['Over 2.5 goals', (g) => g[0] + g[1] > 2], ['Over 3.5 goals', (g) => g[0] + g[1] > 3],
    ['Both teams scored', (g) => g[0] > 0 && g[1] > 0],
    [`${home} failed to score`, (g) => g[0] === 0], [`${away} failed to score`, (g) => g[1] === 0],
    [`${home} clean sheet`, (g) => g[1] === 0], [`${away} clean sheet`, (g) => g[0] === 0],
  ]
  const counted = rows.map(ours).filter((g): g is [number, number] => g !== null)
  return (
    <>
      <div className="mv-h2hsum">
        <span><i style={{ background: '#111111' }} /><strong>{home}</strong> {hw} wins</span>
        <span><i style={{ background: '#98A2B3' }} />{dr} draws</span>
        <span>{aw} wins <strong>{away}</strong><i className="brand" /></span>
      </div>
      <div className="mv-h2hbar" aria-hidden>
        {hw > 0 && <span style={{ flex: `${hw} 1 0`, background: '#111111', color: '#FFFFFF' }}>{pc(hw)}</span>}
        {dr > 0 && <span style={{ flex: `${dr} 1 0`, background: '#D0D5DD', color: '#111111' }}>{pc(dr)}</span>}
        {aw > 0 && <span className="brand" style={{ flex: `${aw} 1 0` }}>{pc(aw)}</span>}
      </div>
      <div style={{ marginTop: 12 }}>
        {shown.map((m) => {
          const head = m.competition !== last
          last = m.competition
          const res = m.hs > m.as ? 0 : m.hs === m.as ? 1 : 2
          return (
            <div key={m.path + m.date}>
              {head && (
                <div className="mv-h2hhead"><span>{m.competition}</span><span className="o desk-only">1</span><span className="o desk-only">X</span><span className="o desk-only">2</span></div>
              )}
              <a href={m.path} className="mv-h2hrow">
                <span className="dt">{dmy(m.date, tz)}</span>
                <span className={'h' + (res === 0 ? ' me' : '')}>{m.home}</span>
                <span className="sc">{m.hs} - {m.as}</span>
                <span className={'a' + (res === 2 ? ' me' : '')}>{m.away}</span>
                {(m.odds ?? [null, null, null]).map((o, i) => <span key={i} className={'o desk-only' + (i === res ? ' on' : '')}>{o ? f2(o) : '–'}</span>)}
              </a>
            </div>
          )
        })}
      </div>
      {n > 6 && (
        <div className="mv-more">
          <button type="button" aria-expanded={all} onClick={() => setAll(!all)}>{all ? 'Show fewer meetings' : `Show all ${n} meetings`}<Chevron size={14} className={all ? 'flip' : ''} /></button>
        </div>
      )}
      <h3 className="mv-h3">Goals in these meetings</h3>
      <div className="mv-segs" role="group" aria-label="Match period">
        {([['ft', 'Full time'], ['1h', 'First half'], ['2h', 'Second half']] as const).map(([k, label]) => (
          <button key={k} type="button" aria-pressed={gs === k} onClick={() => setGs(k)}>{label}</button>
        ))}
      </div>
      <div style={{ marginTop: 8 }}>
        {GS.map(([label, test]) => {
          const hits = counted.filter(test).length
          const total = counted.length
          const p = total ? Math.round((hits / total) * 100) : 0
          return (
            <div key={label} className="mv-gs">
              <span className="l">{label}</span>
              <span className="bar">
                <span aria-hidden className="fill" style={{ width: `${p}%`, background: `color-mix(in srgb, var(--brand) ${p >= 60 ? 90 : p >= 35 ? 55 : 30}%, #FFFFFF)` }} />
                <span className="t"><strong>{p}%</strong>&nbsp;<span>({hits}/{total})</span></span>
              </span>
            </div>
          )
        })}
      </div>
    </>
  )
}

/** League table: Overall · Home · Away, and Table · Form · Over/Under 2.5. */
export function LeagueTable({ name, tables, ids }: { name: string; tables: Record<'all' | 'home' | 'away', TableRow[]>; ids: [number, number] }) {
  const [scope, setScope] = useState<'all' | 'home' | 'away'>('all')
  const [tab, setTab] = useState<'table' | 'form' | 'ou'>('table')
  const [full, setFull] = useState(false)
  const rows = [...tables[scope]]
  if (tab === 'form') rows.sort((a, b) => b.fPts - a.fPts || b.GD - a.GD)
  else if (tab === 'ou') rows.sort((a, b) => b.O - a.O || b.GF + b.GA - (a.GF + a.GA))
  const COLS: Record<typeof tab, [string, string, string][]> = {
    table: [['#', 'pos', ''], ['Team', 'name', ''], ['P', 'P', 'd'], ['W', 'W', 'dk'], ['D', 'D', 'dk'], ['L', 'L', 'dk'], ['Goals', 'G', 'dk'], ['GD', 'GDs', ''], ['Pts', 'Pts', '']],
    form: [['#', 'pos', ''], ['Team', 'name', ''], ['W', 'fW', 'dk'], ['D', 'fD', 'dk'], ['L', 'fL', 'dk'], ['Pts', 'fPts', '']],
    ou: [['#', 'pos', ''], ['Team', 'name', ''], ['P', 'P', 'dk'], ['Over', 'O', ''], ['Under', 'U', ''], ['Goals', 'G', 'dk'], ['Goals/game', 'GM', '']],
  }
  const cols = COLS[tab]
  const head = (c: [string, string, string]) => (tab === 'ou' && c[1] === 'O' ? ['Over', 'O'] : tab === 'ou' && c[1] === 'U' ? ['Under', 'U'] : tab === 'ou' && c[1] === 'GM' ? ['Goals/game', 'G/M'] : [c[0], c[0]])
  const shown = rows.map((r, i) => ({ r, i })).filter(({ r, i }) => full || i < 8 || ids.includes(r.team.id))
  const pos = (id: number) => rows.findIndex((r) => r.team.id === id)
  const [a, b] = [pos(ids[0]), pos(ids[1])]
  const above = a >= 0 && b >= 0 ? (a < b ? [rows[a], rows[b], b - a] as const : [rows[b], rows[a], a - b] as const) : null
  const places = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten']
  return (
    <>
      <div className="mv-tblhead">
        <h2>{name} table</h2>
        <div className="mv-scopes" role="group" aria-label="Games counted">
          {([['all', 'Overall'], ['home', 'Home'], ['away', 'Away']] as const).map(([k, label]) => (
            <button key={k} type="button" aria-pressed={scope === k} onClick={() => setScope(k)}>{label}</button>
          ))}
        </div>
      </div>
      <div className="mv-segs" role="group" aria-label="Table type" style={{ marginTop: 10 }}>
        {([['table', 'Table'], ['form', 'Form'], ['ou', 'Over/Under 2.5']] as const).map(([k, label]) => (
          <button key={k} type="button" aria-pressed={tab === k} onClick={() => setTab(k)}>{label}</button>
        ))}
      </div>
      <div className={'mv-tbl ' + tab}>
        <div className="hd" aria-hidden>
          {cols.map((c) => { const [d, m] = head(c); return <span key={c[1]} className={`c-${c[1]} ${c[2]}`}><span className="desk-only">{d}</span><span className="phone-only">{m}</span></span> })}
          <span className={'pills' + (tab === 'form' ? '' : ' desk-only')}>{tab === 'ou' ? 'Last 5 O/U' : 'Last 5'}</span>
        </div>
        {shown.map(({ r, i }) => {
          const val: Record<string, string | number> = {
            pos: i + 1, name: r.team.name, P: r.P, W: r.W, D: r.D, L: r.L, G: `${r.GF}:${r.GA}`, GDs: (r.GD > 0 ? '+' : '') + r.GD, Pts: r.Pts,
            fW: r.fW, fD: r.fD, fL: r.fL, fPts: r.fPts, O: r.O, U: r.P - r.O, GM: r.P ? f2((r.GF + r.GA) / r.P) : '0.00',
          }
          const mine = ids.includes(r.team.id)
          const pills = tab === 'ou' ? r.ou.split('').map((x) => [x === '+' ? '+' : '−', x === '+' ? 'good' : 'bad']) : r.form.split('').map((x) => [x, x === 'W' ? 'good' : x === 'L' ? 'bad' : ''])
          return (
            <div key={r.team.id} className={'rw' + (mine ? ' mine' : '')}>
              {cols.map((c) => <span key={c[1]} className={`c-${c[1]} ${c[2]}`}>{val[c[1]]}</span>)}
              <span className={'pills' + (tab === 'form' ? '' : ' desk-only')}>{pills.map(([t, k], j) => <span key={j} className={'tp ' + k}>{t}</span>)}</span>
            </div>
          )
        })}
      </div>
      {rows.length > 8 && (
        <div className="mv-more">
          <button type="button" aria-expanded={full} onClick={() => setFull(!full)}>{full ? 'Show less' : 'Show full table'}<Chevron size={14} className={full ? 'flip' : ''} /></button>
        </div>
      )}
      {above && above[2] > 0 && (
        <p className="mv-sum">{above[0].team.name} sit {places[above[2]] ?? above[2]} {above[2] === 1 ? 'place' : 'places'} above {above[1].team.name}{above[0].Pts - above[1].Pts > 0 ? `, with a ${above[0].Pts - above[1].Pts}-point lead` : ''}.</p>
      )}
    </>
  )
}
