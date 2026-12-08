import { notFound } from 'next/navigation'
import { api } from '@/lib/api'
import { SITE_URL } from '@/lib/format'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import type { Base } from '@/lib/types'
import ArticleView, { type ArticleData } from '@/components/ArticleView'

type Props = { params: Promise<{ slug: string }> }

async function load(slug: string) {
  if (!/^[a-z0-9-]+-\d{4}-\d{2}-\d{2}$/.test(slug)) notFound()
  return api<Base & { article: ArticleData }>('preview', { slug }, 300)
}

export async function generateMetadata({ params }: Props) {
  const { article: a } = await load((await params).slug)
  return meta(a.title, a.dek, a.path)
}

export default async function Page({ params }: Props) {
  const { article: a, today } = await load((await params).slug)
  const url = `${SITE_URL}${a.path}`
  return (
    <main className="wrap st ar-page">
      <JsonLd data={[
        breadcrumbs([['Home', '/'], ['Match Previews', '/match-previews'], [`${a.h} vs ${a.a}`, a.path]]),
        { '@context': 'https://schema.org', '@type': 'NewsArticle', headline: a.title, description: a.dek, datePublished: a.published, mainEntityOfPage: url,
          author: { '@type': 'Organization', name: a.author }, publisher: { '@type': 'Organization', name: 'FootballPredict', url: SITE_URL } },
      ]} />
      <div aria-hidden="true" className="ar-crumb"><br /></div>
      <ArticleView a={a} url={url} today={today} />
    </main>
  )
}
