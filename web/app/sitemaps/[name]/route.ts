import { sitemapData, sitemapMatches, STATIC_PATHS, urlset, xml } from '@/lib/sitemap'

export async function GET(_req: Request, ctx: { params: Promise<{ name: string }> }) {
  const name = (await ctx.params).name.replace(/\.xml$/, '')
  const m = name.match(/^matches-(\d{4}-\d{2})$/)
  if (m) {
    const { matches } = await sitemapMatches(m[1])
    return matches.length ? xml(urlset(matches.map((x) => ({ loc: x.path, lastmod: x.lastmod })))) : new Response('Not found', { status: 404 })
  }
  const d = await sitemapData()
  const today = new Date().toISOString().slice(0, 10)
  if (name === 'static') return xml(urlset(STATIC_PATHS.filter((p) => p !== '/npfl-predictions').map((loc) => ({ loc, lastmod: today }))))
  if (name === 'leagues') return xml(urlset(d.leagues.flatMap((l) => [{ loc: l.path, lastmod: today }, { loc: l.stats_path, lastmod: today }])))
  if (name === 'previews') return xml(urlset((d.previews ?? []).map((x) => ({ loc: x.path, lastmod: x.lastmod }))))
  if (name === 'blog') return xml(urlset((d.posts ?? []).map((x) => ({ loc: x.path, lastmod: x.lastmod }))))
  return new Response('Not found', { status: 404 })
}
