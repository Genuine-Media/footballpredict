'use client'
import Link from 'next/link'

export default function Error({ reset }: { error: Error; reset: () => void }) {
  return (
    <main className="wrap">
      <div className="empty" style={{ marginTop: 20 }}>
        <b>Our predictions are taking a moment to load</b>
        <p>Please try again in a few seconds.</p>
        <p style={{ display: 'flex', gap: 8, justifyContent: 'center', marginTop: 12 }}>
          <button type="button" className="chip" onClick={reset}>Try again</button><Link href="/" className="chip">Home</Link>
        </p>
      </div>
    </main>
  )
}
