'use client'
import Link from 'next/link'
import { useState } from 'react'
import type { Base } from '@/lib/types'
import Cover from './BlogCovers'
import { postDate } from '@/lib/format'
import { useVisitorTz } from './KickTime'
import { LeagueBadge } from './LeagueBadge'

/* The blog (design: Blog): categories, the featured post, latest match
   previews, the posts, most read this week and categories. */

export interface PostCard {
  slug: string; path: string; title: string; excerpt: string | null; category: string; category_label: string
  cover: string; author: string; featured: boolean; published_at: string; read_min: number
}
interface LatestPreview { code: string; kickoff: string; state: string; score: { home: number; away: number } | null; match: string; desk: boolean; tip: string | null; path: string }
export interface BlogData extends Base {
  featured: PostCard | null
  posts: PostCard[]
  categories: { key: string; label: string; n: number }[]
  most_read: PostCard[]
  latest_previews: LatestPreview[]
  previews_count: number
}

const Arrow = ({ size = 14 }: { size?: number }) => <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg>

export default function BlogView({ d }: { d: BlogData }) {
  const tz = useVisitorTz()
  const [cat, setCat] = useState('all')
  const [shown, setShown] = useState(9)
  const isAll = cat === 'all'
  const feat = d.featured
  // on "All" the featured post is the big card, so the grid leaves it out
  const list = d.posts.filter((p) => (isAll ? p.slug !== feat?.slug : p.category === cat))
  const posts = list.slice(0, shown)
  const cats = [{ key: 'all', label: 'All posts', n: d.posts.length }, ...d.categories]
  const pick = (k: string) => { setCat(k); setShown(9) }
  const when = (p: LatestPreview) => {
    const day = new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short', day: 'numeric', month: 'short' }).format(new Date(p.kickoff))
    return p.state === 'ft' && p.score ? `${day} · FT ${p.score.home}-${p.score.away}` : day
  }

  return (
    <>
      <div role="group" aria-label="Category" className="bl-cats">
        {cats.map((c) => <button key={c.key} type="button" aria-pressed={cat === c.key} onClick={() => pick(c.key)}>{c.label}</button>)}
        <Link href="/match-previews" className="pv">Match previews<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8" /></svg></Link>
      </div>

      <div className="sv-cols bl">
        <div className="sv-main bl-main">
          {isAll && feat && (
            <Link href={feat.path} className="bl-feat">
              <span aria-hidden="true" className="im"><Cover kind={feat.cover} /></span>
              <span className="tx">
                <span className="k">Featured · {feat.category_label}</span>
                <span className="t">{feat.title}</span>
                {feat.excerpt && <span className="e">{feat.excerpt}</span>}
                <span className="m">{feat.author} · {postDate(feat.published_at)} · {feat.read_min} min read</span>
              </span>
            </Link>
          )}

          {isAll && d.latest_previews.length > 0 && (
            <section aria-labelledby="lp-h" className="bl-lp">
              <div className="h">
                <h2 id="lp-h">Latest match previews</h2>
                <Link href="/match-previews">All previews<Arrow /></Link>
              </div>
              <div className="g">
                {d.latest_previews.map((p) => (
                  <Link key={p.path} href={p.path}>
                    <span className="w"><LeagueBadge code={p.code} className="cd" />{when(p)}</span>
                    <span className="m">{p.match}</span>
                    <span className="f"><span className={'ty' + (p.desk ? ' desk' : '')}>{p.desk ? 'Desk' : 'Auto'}</span>Tip <strong>{p.tip ?? '–'}</strong></span>
                  </Link>
                ))}
              </div>
            </section>
          )}

          <section aria-labelledby="posts-h">
            <h2 id="posts-h" className="bl-ph">{isAll ? 'Latest posts' : cats.find((c) => c.key === cat)?.label}</h2>
            <div className="bl-grid">
              {posts.map((p) => (
                <Link key={p.slug} href={p.path}>
                  <span aria-hidden="true" className="im"><Cover kind={p.cover} /></span>
                  <span className="tx">
                    <span className="k">{p.category_label}</span>
                    <span className="t">{p.title}</span>
                    <span className="m">{postDate(p.published_at)} · {p.read_min} min read</span>
                  </span>
                </Link>
              ))}
            </div>
            {posts.length === 0 && <p className="tr-none" style={{ marginTop: 0 }}>No posts here yet. New guides and stories are on the way.</p>}
            {list.length > posts.length && (
              <button type="button" className="res-more bl-more" onClick={() => setShown(shown + 9)}>Load more posts<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg></button>
            )}
          </section>
        </div>

        <aside className="sv-aside bl-aside">
          {d.most_read.length > 0 && (
            <section aria-labelledby="mr-h" className="bl-box">
              <h2 id="mr-h">Most read this week</h2>
              {d.most_read.map((p, i) => (
                <Link key={p.slug} href={p.path} className="mr">
                  <span aria-hidden="true" className="n">{i + 1}</span>
                  <span><b>{p.title}</b><small>{p.category_label}</small></span>
                </Link>
              ))}
            </section>
          )}
          <section aria-labelledby="cat-h" className="bl-box">
            <h2 id="cat-h">Categories</h2>
            {d.categories.map((c) => <button key={c.key} type="button" onClick={() => pick(c.key)}><span>{c.label}</span><b>{c.n}</b></button>)}
            <Link href="/match-previews" className="cl"><span>Match previews</span><b>{d.previews_count}</b></Link>
          </section>
        </aside>
      </div>
    </>
  )
}
