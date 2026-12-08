import { NextResponse } from 'next/server'
import { API_HEADERS } from '@/lib/api'

const API = (process.env.API_URL || 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

/** A read of a blog post, for "Most read this week". */
export async function POST(req: Request) {
  try {
    const { slug } = await req.json()
    if (typeof slug !== 'string' || !/^[a-z0-9-]{1,170}$/.test(slug)) return NextResponse.json({ ok: false }, { status: 422 })
    await fetch(`${API}/blog-view`, { method: 'POST', cache: 'no-store', headers: { ...API_HEADERS, 'Content-Type': 'application/json' }, body: JSON.stringify({ slug }) })
  } catch { /* counting a read is a nice-to-have */ }
  return NextResponse.json({ ok: true }, { headers: { 'Cache-Control': 'no-store' } })
}
