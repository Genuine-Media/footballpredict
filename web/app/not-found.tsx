import Link from 'next/link'

export default function NotFound() {
  return (
    <main className="wrap">
      <div className="empty" style={{ marginTop: 20 }}>
        <b>We couldn&apos;t find that page</b>
        <p>The match may have moved to a new date, or the link is wrong.</p>
        <p style={{ display: 'flex', flexWrap: 'wrap', gap: 8, justifyContent: 'center', marginTop: 12 }}>
          <Link href="/" className="chip">Home</Link><Link href="/today-predictions" className="chip">Today predictions</Link><Link href="/results" className="chip">Results</Link>
        </p>
      </div>
    </main>
  )
}
