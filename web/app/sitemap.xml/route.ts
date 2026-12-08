import { SITE_URL } from '@/lib/format'
import { sitemapData, xml } from '@/lib/sitemap'

export const dynamic = 'force-dynamic'

/** Sitemap index: static pages, league pages, match previews, blog posts, and match pages by month (indexable ones only). */
export async function GET() {
  const d = await sitemapData()
  const months = d.months ?? []
  const now = new Date().toISOString()
  const maps = ['static', 'leagues', ...(d.previews?.length ? ['previews'] : []), ...(d.posts?.length ? ['blog'] : []), ...months.map((m) => `matches-${m}`)]
  const body = maps.map((m) => `<sitemap><loc>${SITE_URL}/sitemaps/${m}.xml</loc><lastmod>${now}</lastmod></sitemap>`).join('')
  return xml(`<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${body}</sitemapindex>`)
}
