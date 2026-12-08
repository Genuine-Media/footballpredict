import { NextResponse } from 'next/server'
import { API_HEADERS } from '@/lib/api'

const API = (process.env.API_URL || 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

/** Header search box → API search (teams and leagues). */
export async function GET(req: Request) {
  const q = new URL(req.url).searchParams.get('q')?.slice(0, 60) ?? ''
  if (q.trim().length < 2) return NextResponse.json({ results: [] })
  try {
    const r = await fetch(`${API}/search?q=${encodeURIComponent(q)}`, { next: { revalidate: 300 }, headers: API_HEADERS })
    const d = await r.json()
    return NextResponse.json({ results: d.results ?? [] }, { headers: { 'Cache-Control': 'public, max-age=300' } })
  } catch {
    return NextResponse.json({ results: [] })
  }
}
