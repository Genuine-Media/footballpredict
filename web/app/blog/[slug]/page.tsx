import Link from 'next/link'
import { notFound } from 'next/navigation'
import { api } from '@/lib/api'
import { SITE_URL } from '@/lib/format'
import { breadcrumbs, JsonLd, meta, OG_IMAGE, PUBLISHER } from '@/lib/seo'
import type { Base } from '@/lib/types'
import Rich from '@/components/Rich'
import Cover from '@/components/BlogCovers'
import BlogPing from '@/components/BlogPing'
import { ShareRow } from '@/components/ArticleParts'
import type { PostCard } from '@/components/BlogView'
import { postDate } from '@/lib/format'

type Props = { params: Promise<{ slug: string }> }
type Post = PostCard & { body: string; updated_at: string | null }

async function load(slug: string) {
  if (!/^[a-z0-9-]{1,170}$/.test(slug)) notFound()
  return api<Base & { post: Post; more: PostCard[] }>('blog-post', { slug }, 300)
}

export async function generateMetadata({ params }: Props) {
  const { post } = await load((await params).slug)
  return meta(post.title, post.excerpt ?? post.title, post.path)
}

/** Body text: blank lines between paragraphs, "## " headings, "- " list items. */
function Body({ text }: { text: string }) {
  const blocks = text.replace(/\r/g, '').split(/\n\s*\n/).map((b) => b.trim()).filter(Boolean)
  return (
    <>
      {blocks.map((b, i) => {
        if (b.startsWith('## ')) return <h2 key={i}>{b.slice(3)}</h2>
        const lines = b.split('\n')
        if (lines.every((l) => l.trim().startsWith('- '))) return <ul key={i}>{lines.map((l, j) => <li key={j}><Rich text={l.trim().slice(2)} /></li>)}</ul>
        return <p key={i}><Rich text={lines.join(' ')} /></p>
      })}
    </>
  )
}

export default async function Page({ params }: Props) {
  const { post: p, more } = await load((await params).slug)
  const url = `${SITE_URL}${p.path}`
  return (
    <main className="wrap st ar-page">
      <JsonLd data={[
        breadcrumbs([['Home', '/'], ['Blog', '/blog'], [p.title, p.path]]),
        { '@context': 'https://schema.org', '@type': 'BlogPosting', headline: p.title, description: p.excerpt ?? undefined, datePublished: p.published_at, dateModified: p.updated_at ?? p.published_at,
          mainEntityOfPage: url, image: [OG_IMAGE.url], author: { '@type': 'Organization', name: p.author, url: `${SITE_URL}/` }, publisher: PUBLISHER },
      ]} />
      <BlogPing slug={p.slug} />
      <div aria-hidden="true" className="ar-crumb"><br /></div>
      <div className="ar-cols">
        <article className="ar">
          <header>
            <span className="ar-kick">{p.category_label}</span>
            <h1>{p.title}</h1>
            {p.excerpt && <p className="dek">{p.excerpt}</p>}
            <div className="ar-by">
              <div className="who">
                <span aria-hidden="true" className="fp">FP</span>
                <span><b>{p.author}</b><small>{postDate(p.published_at)} · {p.read_min} min read</small></span>
              </div>
              <ShareRow url={url} title={p.title} />
            </div>
          </header>
          <figure className="ar-hero"><div className="pitch" aria-hidden="true"><Cover kind={p.cover} /></div></figure>
          <div className="ar-body bl-body"><Body text={p.body} /></div>
          <p className="ar-18"><span aria-hidden="true">18+</span><span>Betting involves risk. Only bet what you can afford to lose, and take a break if it stops being fun.</span></p>
          <div className="ar-tags"><Link href="/blog">{p.category_label}</Link><Link href="/blog">Blog</Link><Link href="/match-previews">Match previews</Link></div>
          <div className="ar-about">
            <span aria-hidden="true" className="fp">FP</span>
            <span><b>About the FootballPredict Desk</b><span>Our analysts check every prediction our model makes before it goes live, and we grade every tip after full time on our <Link href="/results">results page</Link>.</span></span>
          </div>
          {more.length > 0 && (
            <section aria-labelledby="more-h" className="ar-more">
              <h2 id="more-h">More to read</h2>
              <div className="g">
                {more.map((m) => (
                  <Link key={m.slug} href={m.path}>
                    <span aria-hidden="true" className="im"><Cover kind={m.cover} /></span>
                    <span className="tx"><small>{m.category_label} · {m.read_min} min read</small><b>{m.title}</b></span>
                  </Link>
                ))}
              </div>
            </section>
          )}
        </article>
      </div>
    </main>
  )
}
