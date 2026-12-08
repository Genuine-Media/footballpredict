import type { Card, Tip } from './types'

export const MARKET_NAMES: Record<string, string> = {
  MAIN: 'Our tip', FAV: '1X2', DC: 'Double chance', OU25: 'Over/Under 2.5', BTTS: 'Both teams to score (GG)', CS: 'Correct score',
}

/** Words for a pick: "Arsenal to win", "Liverpool or draw", "Over 2.5 goals". */
export function tipLabel(card: Pick0, tip: Pick0Tip): string {
  const h = card.home.name
  const a = card.away.name
  switch (`${tip.market === 'FAV' ? 'MAIN' : tip.market}:${tip.selection}`) {
    case 'MAIN:1': return `${h} to win`
    case 'MAIN:2': return `${a} to win`
    case 'MAIN:X': return 'Draw'
    case 'MAIN:1X': case 'DC:1X': return `${h} or draw`
    case 'MAIN:X2': case 'DC:X2': return `${a} or draw`
    case 'MAIN:12': case 'DC:12': return 'Either team to win'
    case 'OU25:O': return 'Over 2.5 goals'
    case 'OU25:U': return 'Under 2.5 goals'
    case 'BTTS:GG': return 'Both teams score'
    case 'BTTS:NG': return 'Not both teams score'
    default: return tip.market === 'CS' ? `${h} ${tip.selection} ${a}` : tip.selection
  }
}
type Pick0 = Pick<Card, 'home' | 'away'>
type Pick0Tip = Pick<Tip, 'market' | 'selection'>

/** Short tip text for the round badge: 1, X2, O, GG, 2-1 */
export function tipShort(tip: Pick0Tip): string {
  if (tip.market === 'OU25') return tip.selection === 'O' ? 'O2.5' : 'U2.5'
  return tip.selection
}

/** Which of 1, X, 2 a selection covers. */
export function covers(sel: string): number[] {
  return ({ '1': [0], X: [1], '2': [2], '1X': [0, 1], X2: [1, 2], '12': [0, 2] } as Record<string, number[]>)[sel] ?? []
}

export function matchName(card: Pick0): string {
  return `${card.home.name} v ${card.away.name}`
}

export function isLive(card: Pick<Card, 'state'>): boolean {
  return card.state === 'live' || card.state === 'ht'
}
