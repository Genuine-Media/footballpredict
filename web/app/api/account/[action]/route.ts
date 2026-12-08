import { NextResponse } from 'next/server'
import { answer, clearSession, memberApi, memberToken, setSession } from '@/lib/member'

const ACTIONS = ['profile', 'phone', 'prefs', 'password', 'two-step', 'saved', 'delete', 'device']

/** Changes on the account page (design: Account), with the visitor's session cookie. */
export async function POST(req: Request, ctx: { params: Promise<{ action: string }> }) {
  const action = (await ctx.params).action
  if (!ACTIONS.includes(action)) return NextResponse.json({ message: 'Not found' }, { status: 404 })
  const token = await memberToken()
  if (!token) return NextResponse.json({ message: 'Please sign in again.' }, { status: 401 })
  let body: Record<string, unknown> = {}
  try { body = await req.json() } catch { /* empty body */ }
  const path = action === 'device' ? `devices/${Number(body.id) || 0}/signout` : action
  try {
    const { status, data } = await memberApi(path, { body, token, ip: req.headers.get('x-forwarded-for') })
    const res = answer(status, data)
    if (status === 401 || (action === 'delete' && status < 400)) clearSession(res)
    if (action === 'profile' && status < 400) setSession(res, token, String(data.initials ?? 'FP'), String(data.name ?? ''))
    return res
  } catch {
    return NextResponse.json({ message: 'We can’t reach our servers right now. Please try again in a minute.' }, { status: 502 })
  }
}
