import { NextResponse } from 'next/server'
import { API_HEADERS } from '@/lib/api'

const API = (process.env.API_URL || 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

/** Convert Code page → API converter. Passes on the visitor's address for the API's rate limit. */
export async function POST(req: Request) {
  let body: unknown
  try { body = await req.json() } catch { return NextResponse.json({ message: 'Enter a booking code to convert.' }, { status: 422 }) }
  try {
    const r = await fetch(`${API}/convert`, {
      method: 'POST', cache: 'no-store',
      headers: { ...API_HEADERS, 'Content-Type': 'application/json', 'X-Forwarded-For': req.headers.get('x-forwarded-for') ?? '' },
      body: JSON.stringify(body),
    })
    const d = await r.json().catch(() => ({}))
    if (r.status === 429) return NextResponse.json({ message: 'Too many conversions in a minute. Please wait a moment and try again.' }, { status: 429 })
    if (!r.ok) {
      const first = d.errors ? Object.values(d.errors as Record<string, string[]>)[0]?.[0] : undefined
      return NextResponse.json({ message: first ?? d.message ?? 'We could not convert that code. Please try again.' }, { status: r.status })
    }
    return NextResponse.json(d, { headers: { 'Cache-Control': 'no-store' } })
  } catch {
    return NextResponse.json({ message: 'The converter is not answering right now. Please try again in a minute.' }, { status: 502 })
  }
}
