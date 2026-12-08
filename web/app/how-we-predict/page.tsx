import { HOW_WE_PREDICT as C } from '@/lib/content'
import { breadcrumbs, JsonLd, meta } from '@/lib/seo'
import Rich from '@/components/Rich'

export async function generateMetadata() {
  return meta(C.title, C.description, C.path)
}

export default function Page() {
  return (
    <main className="wrap">
      <JsonLd data={breadcrumbs([['Home', '/'], [C.h1, C.path]])} />
      <section className="card prose" style={{ marginTop: 0 }}>
        <div>
          <h1 className="h1">{C.h1}</h1>
          <p>{C.intro}</p>
          {C.sections.map(([h, p]) => (
            <div key={h}>
              <h2 style={{ marginTop: 24, fontSize: 'var(--s20)' }}>{h}</h2>
              <p><Rich text={p} /></p>
            </div>
          ))}
          <h2 style={{ marginTop: 24, fontSize: 'var(--s20)' }}>The rules in one table</h2>
          <table className="mini-table" style={{ marginTop: 10 }}>
            <thead><tr><th style={{ textAlign: 'left' }}>Gap in points per game</th><th>Tip</th></tr></thead>
            <tbody>
              <tr><td>0.24 or less</td><td>Draw</td></tr>
              <tr><td>0.25 to 0.49</td><td>Double chance for the stronger side</td></tr>
              <tr><td>0.50 or more</td><td>Win for the stronger side</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </main>
  )
}
