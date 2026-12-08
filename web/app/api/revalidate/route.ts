import { revalidateTag } from 'next/cache'
import { NextResponse } from 'next/server'

/** Called by the API's jobs (WebCache::flush) so pages show fresh picks and results at once. */
export async function POST(req: Request) {
  const body = await req.json().catch(() => ({}))
  if (!process.env.REVALIDATE_SECRET || body.secret !== process.env.REVALIDATE_SECRET) {
    return NextResponse.json({ ok: false }, { status: 401 })
  }
  revalidateTag('fp', { expire: 0 })
  return NextResponse.json({ ok: true, reason: body.reason ?? null })
}
