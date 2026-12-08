import { sitemapData, STATIC_PATHS, urlset, xml } from '@/lib/sitemap'

export async function GET(_req: Request, ctx: { params: Promise<{ name: string }> }) {
  const name = (await ctx.params).name.replace(/\.xml$/, '')
  const d = await sitemapData()
  const today = new Date().toISOString().slice(0, 10)
  if (name === 'static') return xml(urlset(STATIC_PATHS.filter((p) => p !== '/npfl-predictions').map((loc) => ({ loc, lastmod: today }))))
  if (name === 'leagues') return xml(urlset(d.leagues.flatMap((l) => [{ loc: l.path, lastmod: today }, { loc: l.stats_path, lastmod: today }])))
  if (name === 'previews') return xml(urlset((d.previews ?? []).map((x) => ({ loc: x.path, lastmod: x.lastmod }))))
  const m = name.match(/^matches-(\d{4}-\d{2})$/)
  if (m) return xml(urlset(d.matches.filter((x) => x.month === m[1]).map((x) => ({ loc: x.path, lastmod: x.lastmod }))))
  return new Response('Not found', { status: 404 })
}
