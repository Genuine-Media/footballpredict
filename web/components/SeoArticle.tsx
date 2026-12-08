import Rich from './Rich'

/**
 * A page's SEO article (homepage): ## heading, ### sub-heading, - bullets, blank lines between
 * paragraphs, [text](/path) links. The text comes from the admin (SEO → Page article) or lib/content.
 */
export default function SeoArticle({ text }: { text: string }) {
  const blocks = text.replace(/\r\n/g, '\n').split(/\n\s*\n/).map((b) => b.trim()).filter(Boolean)
  if (!blocks.length) return null
  return (
    <section className="card prose seo-article" aria-label="About FootballPredict">
      <div>
        {blocks.map((b, i) => {
          if (b.startsWith('### ')) return <h3 key={i}>{b.slice(4)}</h3>
          if (b.startsWith('## ')) return <h2 key={i}>{b.slice(3)}</h2>
          const lines = b.split('\n').map((l) => l.trim())
          if (lines.every((l) => l.startsWith('- '))) {
            return <ul key={i}>{lines.map((l, j) => <li key={j}><Rich text={l.slice(2)} /></li>)}</ul>
          }
          return <p key={i}><Rich text={lines.join(' ')} /></p>
        })}
      </div>
    </section>
  )
}
