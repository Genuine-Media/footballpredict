import { NextResponse } from 'next/server'
import { dateVars } from '@/lib/format'
import { seoDefault } from '@/lib/seoDefaults'

/**
 * GET /api/seo-defaults?path=/sure-2-odds — a page's own SEO text, for the admin's SEO page
 * (admin.footballpredict.com reads it in the browser). The text is public, so any origin may read it.
 */
export async function GET(req: Request) {
  const path = new URL(req.url).searchParams.get('path') ?? ''
  const headers = { 'Access-Control-Allow-Origin': '*', 'Cache-Control': 'public, max-age=300' }
  try {
    const d = await seoDefault(path)
    if (!d) return NextResponse.json({ message: 'Not a page with SEO text' }, { status: 404, headers })
    // what each {placeholder} becomes today, so the admin can show it
    return NextResponse.json({ path, ...d, tokens: dateVars() }, { headers })
  } catch {
    return NextResponse.json({ message: 'Could not load the page text' }, { status: 502, headers })
  }
}
