import type { Metadata } from 'next'
import { fill } from './content'
import { dateVars, SITE_URL } from './format'
import { seoFor } from './overrides'

/**
 * Title, description and canonical. Adds " | FootballPredict" except where the title already starts with the brand.
 * A title or description set in the admin (SEO) for this path wins; its {placeholders} are filled with
 * opts.vars (the page's own day), or today's.
 */
export async function meta(title: string, description: string, path: string, opts: { index?: boolean; vars?: Record<string, string | number> } = {}): Promise<Metadata> {
  const o = await seoFor(path)
  const vars = opts.vars ?? dateVars()
  title = o.title ? fill(o.title, vars) : title
  description = o.description ? fill(o.description, vars) : description
  const full = title.startsWith('FootballPredict') ? title : `${title} | FootballPredict`
  return {
    title: { absolute: full },
    description,
    alternates: { canonical: `${SITE_URL}${path}` },
    robots: opts.index === false ? { index: false, follow: true } : { index: true, follow: true },
    openGraph: { title: full, description, url: `${SITE_URL}${path}`, siteName: 'FootballPredict', type: 'website', locale: 'en_NG', images: [OG_IMAGE] },
    twitter: { card: 'summary_large_image', title: full, description, images: [OG_IMAGE.url] },
  }
}

/** The share picture for WhatsApp, Telegram, X and Facebook links (public/og.png). */
export const OG_IMAGE = { url: `${SITE_URL}/og.png`, width: 1200, height: 630, alt: 'FootballPredict – football predictions, tips and odds for every match today' }

export function breadcrumbs(items: [string, string][]) {
  return {
    '@context': 'https://schema.org',
    '@type': 'BreadcrumbList',
    itemListElement: items.map(([name, path], i) => ({ '@type': 'ListItem', position: i + 1, name, item: `${SITE_URL}${path}` })),
  }
}

export function JsonLd({ data }: { data: object | object[] }) {
  return <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(data).replace(/</g, '\\u003c') }} />
}

/** Publisher for article schema (previews and blog posts). */
export const PUBLISHER = { '@type': 'Organization', name: 'FootballPredict', url: `${SITE_URL}/`, logo: { '@type': 'ImageObject', url: `${SITE_URL}/logo.png`, width: 512, height: 512 } }
