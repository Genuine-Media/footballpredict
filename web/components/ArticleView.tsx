import Link from 'next/link'
import { ArticleBanner, ShareRow } from './ArticleParts'

/* A match preview (design: Article), written from our data by the API. */

export interface ArticleData {
  slug: string; path: string; match_path: string
  league: { code: string; name: string; path: string }
  kickoff: string; state: string; minute: string | null; score: { home: number; away: number } | null
  auto: boolean; title: string; dek: string; author: string; byline: string; published: string
  h: string; a: string; h_code: string; a_code: string; h_color: string; a_color: string
  banner: { kind: 'ft' | 'up' | 'live'; strong: string | null; text: string }
  tip: string; tip_long: string; tip_odds: number; odds: [number, number, number]
  score_tip: string | null; goals_name: string | null
  short: string[]; form_text: string; forms: { team: string; games: string }[]
  h2h_text: string | null; h2h: { hw: number; d: number; aw: number } | null
  goals_text: string; stats: [string, string][]
  pred: { t: string; b?: boolean }[][]
  bets: { tip: string; name: string; note: string; odds: number | null; res: 'won' | 'lost' | null }[]
  about_title: string; about_text: string
}

const COVERS: Record<string, number[]> = { '1': [0], X: [1], '2': [2], '1X': [0, 1], X2: [1, 2], '12': [0, 2] }

function Pitch() {
  return (
    <svg viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice" width="100%" height="100%" aria-hidden="true" style={{ display: 'block' }}>
      <rect width="400" height="225" fill="#166534" />
      <g fill="#15803D"><rect x="0" y="0" width="50" height="225" /><rect x="100" y="0" width="50" height="225" /><rect x="200" y="0" width="50" height="225" /><rect x="300" y="0" width="50" height="225" /></g>
      <g fill="none" stroke="#FFFFFF" strokeOpacity="0.85" strokeWidth="2"><rect x="12" y="12" width="376" height="201" /><line x1="200" y1="12" x2="200" y2="213" /><circle cx="200" cy="112.5" r="30" /><rect x="12" y="62" width="44" height="101" /><rect x="344" y="62" width="44" height="101" /></g>
      <circle cx="258" cy="92" r="9" fill="#FFE57B" stroke="#111111" strokeWidth="2" />
    </svg>
  )
}

/** "More to read": standing reads until the blog fills this. */
const MORE: { href: string; kicker: string; title: string; art: React.ReactNode }[] = [
  { href: '/npfl-predictions', kicker: 'NPFL · 4 min read', title: 'NPFL weekend: our picks for every game', art: (
    <svg viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice" width="100%" height="100%" style={{ display: 'block' }}><rect width="400" height="225" fill="#0B0B0B" /><polygon points="40,0 90,0 230,225 150,225" fill="#FFE57B" fillOpacity="0.12" /><polygon points="310,0 360,0 250,225 170,225" fill="#FFE57B" fillOpacity="0.12" /><g fill="#FFE57B"><circle cx="65" cy="14" r="7" /><circle cx="335" cy="14" r="7" /></g><g stroke="#2A2A2A" strokeWidth="3"><line x1="0" y1="62" x2="400" y2="62" /><line x1="0" y1="78" x2="400" y2="78" /><line x1="0" y1="94" x2="400" y2="94" /></g><polygon points="40,225 360,225 300,110 100,110" fill="#166534" /><g fill="none" stroke="#FFFFFF" strokeOpacity="0.7" strokeWidth="1.5"><polygon points="52,220 348,220 294,116 106,116" /><line x1="200" y1="116" x2="200" y2="220" /></g></svg>
  ) },
  { href: '/how-we-predict', kicker: 'Guide · 2 min read', title: 'How to read 1X2 chances before you bet', art: (
    <svg viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice" width="100%" height="100%" style={{ display: 'block' }}><rect width="400" height="225" fill="#111111" /><g stroke="#262626" strokeWidth="1"><line x1="40" y1="60" x2="360" y2="60" /><line x1="40" y1="100" x2="360" y2="100" /><line x1="40" y1="140" x2="360" y2="140" /></g><rect x="80" y="95" width="56" height="65" rx="6" fill="#3A3A3A" /><rect x="172" y="103" width="56" height="57" rx="6" fill="#FFE57B" /><rect x="264" y="64" width="56" height="96" rx="6" fill="#FFE57B" /><g fontFamily="Inter, sans-serif" fontWeight="800" fontSize="15" textAnchor="middle" fill="#FFFFFF"><text x="108" y="86">32%</text><text x="200" y="94">28%</text><text x="292" y="55">47%</text></g><g fontFamily="Inter, sans-serif" fontWeight="700" fontSize="14" textAnchor="middle" fill="#A3A3A3"><text x="108" y="178">1</text><text x="200" y="178">X</text><text x="292" y="178">2</text></g></svg>
  ) },
  { href: '/sure-2-odds', kicker: 'Slips · 2 min read', title: 'Inside today’s Sure 2 odds slip', art: (
    <svg viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice" width="100%" height="100%" style={{ display: 'block' }}><rect width="400" height="225" fill="#FFE57B" /><g transform="rotate(-8 200 100)"><rect x="125" y="18" width="160" height="150" rx="12" fill="#FFFFFF" stroke="#111111" strokeWidth="3" /><g stroke="#111111" strokeWidth="3" strokeLinecap="round"><line x1="145" y1="46" x2="255" y2="46" /><line x1="145" y1="70" x2="235" y2="70" /><line x1="145" y1="94" x2="245" y2="94" /></g><line x1="137" y1="114" x2="273" y2="114" stroke="#111111" strokeWidth="2" strokeDasharray="6 6" /><text x="145" y="152" fontFamily="Space Grotesk, Inter, sans-serif" fontSize="30" fontWeight="700" fill="#111111">2.24</text></g></svg>
  ) },
]

export default function ArticleView({ a, url, today }: { a: ArticleData; url: string; today: string }) {
  const covers = COVERS[a.tip] ?? []
  return (
    <div className="ar-cols">
      <article className="ar">
        <header>
          <span className="ar-kick">Match preview</span>
          {a.auto && <span className="ar-auto">Auto preview · checked by an analyst</span>}
          <h1>{a.title}</h1>
          <p className="dek">{a.dek}</p>
          <div className="ar-by">
            <div className="who">
              <span aria-hidden="true" className="fp">FP</span>
              <span><b>{a.author}</b><small>{a.byline}</small></span>
            </div>
            <ShareRow url={url} title={a.title} />
          </div>
        </header>

        <figure className="ar-hero">
          <div className="pitch">
            <Pitch />
            <div className="ar-teams">
              <span className="ar-tm"><span aria-hidden="true" className="crest" style={{ background: a.h_color }}>{a.h_code}</span>{a.h}</span>
              <span className="vs">vs</span>
              <span className="ar-tm">{a.a}<span aria-hidden="true" className="crest" style={{ background: a.a_color }}>{a.a_code}</span></span>
            </div>
          </div>
        </figure>

        <ArticleBanner banner={a.banner} kickoff={a.kickoff} h={a.h} a={a.a} score={a.score} today={today} />

        <section aria-labelledby="pick-h" className="ar-pick">
          <div className="top">
            <span>
              <h2 id="pick-h">Our prediction</h2>
              <span className="tl">{a.tip_long} <span>@ {a.tip_odds.toFixed(2)}</span></span>
            </span>
            <span className="ch">
              {['1', 'X', '2'].map((l, i) => (
                <span key={l} className={covers.includes(i) ? 'on' : ''}><small>{l}</small><b>{Math.round(100 / a.odds[i])}%</b></span>
              ))}
            </span>
          </div>
          <div className="ft">
            {a.score_tip && <><span>Score tip <strong>{a.score_tip}</strong></span><span aria-hidden="true">·</span></>}
            {a.goals_name && <><span>Goals <strong>{a.goals_name}</strong></span><span aria-hidden="true">·</span></>}
            <Link href={a.match_path}>Full stats and odds</Link>
          </div>
        </section>

        <div className="ar-body">
          <h2 id="short">The short version</h2>
          <ul>{a.short.map((t) => <li key={t}>{t}</li>)}</ul>

          <h2 id="form">Form</h2>
          <p>{a.form_text}</p>
          <div className="ar-box ar-form">
            {a.forms.map((f) => (
              <div key={f.team} className="r">
                <span className="t">{f.team}</span>
                <span className="g">{f.games.split('').map((r, i) => <span key={i} role="img" aria-label={r === 'W' ? 'Won' : r === 'D' ? 'Draw' : 'Lost'} className={r}>{r}</span>)}</span>
              </div>
            ))}
            <small>Last five games, oldest on the left.</small>
          </div>

          {a.h2h_text && a.h2h && (
            <>
              <h2 id="h2h">Head to head</h2>
              <p>{a.h2h_text}</p>
              <div className="ar-box ar-h2h">
                <div className="l"><span>{a.h} {a.h2h.hw}</span><span>Draws {a.h2h.d}</span><span>{a.a} {a.h2h.aw}</span></div>
                <div aria-hidden="true" className="bar">
                  <span style={{ flex: `${a.h2h.hw} 1 0`, background: a.h_color }} /><span style={{ flex: `${a.h2h.d} 1 0`, background: '#98A2B3' }} /><span style={{ flex: `${a.h2h.aw} 1 0`, background: a.a_color }} />
                </div>
              </div>
            </>
          )}

          <h2 id="goals">Goals</h2>
          <p>{a.goals_text}</p>
          <div className="ar-stats">
            {a.stats.map(([v, l]) => <div key={l}><b>{v}</b><small>{l}</small></div>)}
          </div>

          <h2 id="prediction">Our prediction</h2>
          {a.pred.map((p, i) => <p key={i}>{p.map((s, j) => s.b ? <strong key={j}>{s.t}</strong> : <span key={j}>{s.t}</span>)}</p>)}

          <h2 id="bets">Best bets</h2>
        </div>
        <div className="ar-bets">
          {a.bets.map((b) => (
            <div key={b.name}>
              <span role="img" aria-label={`Tip ${b.tip}${b.res ? ', ' + b.res : ''}`} className={'tp ' + (b.res ?? '') + (b.tip.length > 2 ? ' l3' : b.tip.length > 1 ? ' l2' : '')}>{b.tip}</span>
              <span className="nm"><b>{b.name}</b><small>{b.note}</small></span>
              <span className="od">{b.odds?.toFixed(2) ?? '–'}</span>
              <span className={'rs ' + (b.res ?? '')}>{b.res === 'won' ? 'Won' : b.res === 'lost' ? 'Lost' : 'Pending'}</span>
            </div>
          ))}
        </div>
        <p className="ar-18"><span aria-hidden="true">18+</span><span>Predictions are our opinion, not a promise. Only bet what you can afford to lose, and take a break if it stops being fun.</span></p>

        <div className="ar-tags">
          {[[a.league.name, a.league.path], [a.h, a.match_path], [a.a, a.match_path], ['Match previews', '/match-previews']].map(([t, h]) => <Link key={t} href={h}>{t}</Link>)}
        </div>

        <div className="ar-about">
          <span aria-hidden="true" className="fp">FP</span>
          <span><b>{a.about_title}</b><span>{a.about_text} <Link href="/results">results page</Link>.</span></span>
        </div>

        <section aria-labelledby="more-h" className="ar-more">
          <h2 id="more-h">More to read</h2>
          <div className="g">
            {MORE.map((m) => (
              <Link key={m.href} href={m.href}>
                <span aria-hidden="true" className="im">{m.art}</span>
                <span className="tx"><small>{m.kicker}</small><b>{m.title}</b></span>
              </Link>
            ))}
          </div>
        </section>
      </article>
    </div>
  )
}
