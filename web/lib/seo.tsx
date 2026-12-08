import type { Metadata } from 'next'
import { SITE_URL } from './format'

/** Title, description and canonical. Adds " | FootballPredict" except where the title already starts with the brand. */
export function meta(title: string, description: string, path: string, opts: { index?: boolean } = {}): Metadata {
  const full = title.startsWith('FootballPredict') ? title : `${title} | FootballPredict`
  return {
    title: { absolute: full },
    description,
    alternates: { canonical: `${SITE_URL}${path}` },
    robots: opts.index === false ? { index: false, follow: true } : { index: true, follow: true },
    openGraph: { title: full, description, url: `${SITE_URL}${path}`, siteName: 'FootballPredict', type: 'website' },
  }
}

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
