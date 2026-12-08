import { api } from '@/lib/api'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import { withSeo } from '@/lib/overrides'
import BlogView, { type BlogData } from '@/components/BlogView'

const COPY = {
  path: '/blog',
  title: 'Football Betting Blog: Guides, African Football and Slips',
  description: 'Betting guides, African football, slip breakdowns and the thinking behind our tips.',
  h1: 'Blog',
  intro: 'Betting guides, African football, slip breakdowns and the thinking behind our tips.',
}

export async function generateMetadata() {
  return meta(COPY.title, COPY.description, COPY.path)
}

export default async function Page() {
  const d = await api<BlogData>('blog', {}, 300)
  const c = await withSeo(COPY, COPY.path)
  return (
    <main className="wrap st bl-page">
      <JsonLd data={breadcrumbs([['Home', '/'], [c.h1, c.path]])} />
      <div className="st-head">
        <h1>{c.h1}</h1>
        <p>{c.intro}</p>
      </div>
      <BlogView d={d} />
    </main>
  )
}
