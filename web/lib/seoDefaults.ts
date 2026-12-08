import 'server-only'
import { leagueSeo } from '@/components/LeaguePage'
import { BLOG_COPY, CONVERT_COPY, COPY, HOME_ARTICLE, HOW_WE_PREDICT, PREVIEWS_COPY, RESPONSIBLE_COPY } from './content'
import { sitemapData } from './sitemap'

/**
 * A page's own SEO text, before anything set in the admin. h1/intro are null where the page's heading can't be
 * changed; body (the article at the bottom of the page) is null on pages that have none.
 */
export interface SeoDefault { title: string; description: string; h1: string | null; intro: string | null; body?: string | null }

/** The site's own title, description, heading and intro for a path, with {placeholders} left in. */
export async function seoDefault(path: string): Promise<SeoDefault | null> {
  const d = await ownText(path)
  return d ? { body: path === '/' ? HOME_ARTICLE : null, ...d } : null
}

async function ownText(path: string): Promise<SeoDefault | null> {
  const page = Object.entries(COPY).find(([key, c]) => key !== 'date' && c.path === path)?.[1]
  if (page) return { title: page.title, description: page.description, h1: page.h1, intro: page.intro }
  for (const c of [BLOG_COPY, PREVIEWS_COPY, CONVERT_COPY]) {
    if (c.path === path) return { title: c.title, description: c.description, h1: c.h1, intro: c.intro }
  }
  // these two pages have a fixed heading and intro; only the search title and description can change
  for (const c of [HOW_WE_PREDICT, RESPONSIBLE_COPY]) {
    if (c.path === path) return { title: c.title, description: c.description, h1: null, intro: null }
  }
  const league = (await sitemapData()).leagues.find((l) => l.path === path)
  return league ? leagueSeo(league) : null
}
