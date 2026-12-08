import Link from 'next/link'
import { odds } from '@/lib/format'
import { isLive, matchName, tipLabel, tipShort } from '@/lib/tips'
import type { Pick } from '@/lib/types'
import KickTime from './KickTime'
import { LeagueBadge } from './LeagueBadge'

export function dot(text: string, result?: string | null, extra = '') {
  return 'tipdot' + (text.length > 2 ? ' l3' : text.length > 1 ? ' l2' : '') + (result ? ' ' + result : '') + (extra ? ' ' + extra : '')
}

/** Numbered pick list with chance bars (design: Sure wins). */
export function PickRows({ picks, labels }: { picks: Pick[]; labels?: string[] }) {
  return (
    <>
      {picks.map((p, i) => {
        const f = p.fixture
        const live = isLive(f)
        const t = tipShort(p)
        return (
          <Link key={f.id + p.market} href={f.path} className="prow">
            <span className="rk">{i + 1}</span>
            <span className="bd">
              <span className="mt">
                <LeagueBadge code={f.league.code} className="code-badge sm" />
                {labels?.[i] && <b style={{ color: 'var(--ink)' }}>{labels[i]} ·</b>}
                <span className={'st' + (live ? ' live' : '')}>{f.state === 'up' ? <KickTime iso={f.kickoff} withDay /> : f.minute}</span>
              </span>
              <span className="nm">{matchName(f)}</span>
              <span className="bar"><i><b style={{ width: `${p.chance ?? 0}%` }} /></i>{p.chance ? `${p.chance}% · ` : ''}{tipLabel(f, p)}</span>
            </span>
            {f.score && <span className={'sc' + (live ? ' live' : '')}>{f.score.home}-{f.score.away}</span>}
            <span className={dot(t, p.result)} aria-label={`Tip ${tipLabel(f, p)}${p.result ? ', ' + p.result : ''}`}>{t}</span>
            <span className="od">{odds(p.odds)}</span>
          </Link>
        )
      })}
    </>
  )
}

/** The first pick, big (design: Sure wins top card). */
export function TopPick({ p, label }: { p: Pick; label: string }) {
  const f = p.fixture
  const t = tipShort(p)
  return (
    <Link href={f.path} className="pick-top">
      <span className="l">
        <span className="lab">{label}</span>
        <span className="m">{matchName(f)}</span>
        <span className="meta">{f.league.name} · {f.state === 'up' ? <KickTime iso={f.kickoff} withDay /> : f.score ? `${f.minute} ${f.score.home}-${f.score.away}` : f.minute} · {tipLabel(f, p)}</span>
      </span>
      <span className="r">
        <span className="pc"><b>{p.chance ?? '–'}%</b><span>chance</span></span>
        <span className="tp"><span className={dot(t, p.result)}>{t}</span><span>{odds(p.odds)}</span></span>
      </span>
    </Link>
  )
}
