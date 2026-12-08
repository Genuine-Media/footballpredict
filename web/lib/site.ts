// Navigation, word for word from the design canvas (Version 2).

export const TIP_NAV: [string, string][] = [
  ["Today’s Tip", '/today-predictions'],
  ['Tomorrow', '/tomorrow-predictions'],
  ['Weekend', '/weekend-predictions'],
  ['Sure Wins', '/sure-win-predictions-today'],
  ['Odds Betslip', '/sure-2-odds'],
  ['Preview', '/match-previews'],
  ['Convert Code', '/convert-booking-code'],
]

/** The bet slip pages (design: Slip); the Odds Betslip link is current on each. */
export const SLIP_PATHS = ['/sure-2-odds', '/5-sure-odds', '/sure-six-straight-win-today', '/banker-of-the-day', '/two-sure-correct-score']

export const SITE_NAV: [string, string][] = [
  ['Predictions', '/today-predictions'],
  ['Statistics', '/statistics'],
  ['Blog', '/blog'],
  ['Results', '/results'],
]

export const AUTH_PATH = '/login'
export const ACCOUNT_PATH = '/account'

/**
 * The design keeps the page text below the matches (about, FAQ) hidden for
 * now ("showSeo: false" in the canvas). Set to true to bring it back.
 */
export const SHOW_PAGE_TEXT = false

/** Every tip page, for the phone "More" menu and the footer. */
export const ALL_PAGES: [string, string][] = [
  ['Today predictions', '/today-predictions'],
  ['Tomorrow predictions', '/tomorrow-predictions'],
  ['Weekend predictions', '/weekend-predictions'],
  ['Live predictions', '/live-predictions'],
  ['Sure win predictions', '/sure-win-predictions-today'],
  ['Six straight win', '/sure-six-straight-win-today'],
  ['100 sure predictions', '/100-sure-predictions'],
  ['Two sure correct score', '/two-sure-correct-score'],
  ['Correct score', '/correct-score-predictions'],
  ['Draw predictions', '/draw-predictions'],
  ['Home win predictions', '/home-win-predictions'],
  ['Over 2.5 predictions', '/over-2-5-predictions'],
  ['GG predictions', '/both-teams-to-score-predictions'],
  ['Sure 2 odds', '/sure-2-odds'],
  ['4 sure odds', '/4-sure-odds'],
  ['5 sure odds', '/5-sure-odds'],
  ['10 sure odds', '/10-sure-odds'],
  ['Big odds', '/big-odds'],
  ['Accumulator tips', '/accumulator-tips'],
  ['Banker of the day', '/banker-of-the-day'],
  ['Booking codes', '/booking-codes-today'],
  ['Convert booking code', '/convert-booking-code'],
  ['Match previews', '/match-previews'],
  ['Blog', '/blog'],
  ['NPFL predictions', '/npfl-predictions'],
  ['All competitions', '/competitions'],
  ['Statistics', '/statistics'],
  ['Trends', '/trends'],
  ['Results', '/results'],
  ['How we predict', '/how-we-predict'],
  ['Responsible gambling', '/responsible-gambling'],
]
