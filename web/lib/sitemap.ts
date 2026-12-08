import { api } from './api'
import { SITE_URL } from './format'
import { ALL_PAGES } from './site'
import type { Base, League } from './types'

export interface SitemapData extends Base { leagues: League[]; months?: string[]; previews?: { path: string; lastmod: string }[]; posts?: { path: string; lastmod: string }[] }

export const sitemapData = () => api<SitemapData>('sitemap', {}, 3600)

/** One month's match pages (the API reads them a month at a time). */
export const sitemapMatches = (month: string) => api<Base & { matches: { path: string; lastmod: string }[] }>('sitemap-matches', { month }, 3600)

export function urlset(urls: { loc: string; lastmod?: string }[]) {
  const body = urls.map((u) => `<url><loc>${SITE_URL}${u.loc}</loc>${u.lastmod ? `<lastmod>${u.lastmod}</lastmod>` : ''}</url>`).join('')
  return `<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${body}</urlset>`
}

export const STATIC_PATHS = ['/', ...ALL_PAGES.map(([, p]) => p)].filter((p, i, a) => a.indexOf(p) === i)

export const xml = (s: string) => new Response(s, { headers: { 'Content-Type': 'application/xml; charset=utf-8', 'Cache-Control': 'public, max-age=3600' } })
