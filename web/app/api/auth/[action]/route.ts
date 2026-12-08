import { NextResponse } from 'next/server'
import { answer, clearSession, memberApi, memberToken, setSession } from '@/lib/member'

const ACTIONS = ['signup', 'verify', 'resend', 'signin', 'forgot', 'reset', 'signout']

/** A session the API no longer knows (signed out elsewhere, password changed): clear the cookies and sign in again. */
export async function GET(req: Request, ctx: { params: Promise<{ action: string }> }) {
  if ((await ctx.params).action !== 'expired') return NextResponse.json({ message: 'Not found' }, { status: 404 })
  // a relative address, so it works behind the host's proxy whatever req.url says
  const res = new NextResponse(null, { status: 307, headers: { Location: '/login', 'Cache-Control': 'no-store' } })
  clearSession(res)
  return res
}

/** Sign up, verify, sign in, reset a password and sign out (design: Auth). The session lives in cookies. */
export async function POST(req: Request, ctx: { params: Promise<{ action: string }> }) {
  const action = (await ctx.params).action
  if (!ACTIONS.includes(action)) return NextResponse.json({ message: 'Not found' }, { status: 404 })
  const ip = req.headers.get('x-forwarded-for')
  if (action === 'signout') {
    const token = await memberToken()
    if (token) await memberApi('signout', { token, ip }).catch(() => null)
    const res = NextResponse.json({ ok: true })
    clearSession(res)
    return res
  }
  let body: Record<string, unknown> = {}
  try { body = await req.json() } catch { /* empty body */ }
  body.device = (req.headers.get('user-agent') ?? '').slice(0, 300)
  try {
    const { status, data } = await memberApi(action, { body, ip })
    const res = answer(status, data)
    if (status < 400 && typeof data.token === 'string') setSession(res, data.token, String(data.initials ?? 'FP'), String(data.name ?? ''))
    return res
  } catch {
    return NextResponse.json({ message: 'We can’t reach our servers right now. Please try again in a minute.' }, { status: 502 })
  }
}
