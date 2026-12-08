import 'server-only'
import { cookies } from 'next/headers'
import { NextResponse } from 'next/server'
import { API_HEADERS } from './api'

const API = (process.env.API_URL || 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

/** The member's session: an httpOnly token, plus their initials for the header (not secret). */
export const TOKEN_COOKIE = 'fp_token'
export const MEMBER_COOKIE = 'fp_member'
const AGE = 60 * 60 * 24 * 60

export async function memberToken(): Promise<string | undefined> {
  return (await cookies()).get(TOKEN_COOKIE)?.value
}

/** Calls the API's member endpoints from the site's server, passing on the visitor's address. */
export async function memberApi(path: string, init: { method?: string; body?: unknown; token?: string; ip?: string | null } = {}) {
  const res = await fetch(`${API}/member/${path}`, {
    method: init.method ?? 'POST', cache: 'no-store',
    headers: { ...API_HEADERS, 'Content-Type': 'application/json', ...(init.token ? { Authorization: `Bearer ${init.token}` } : {}), ...(init.ip ? { 'X-Forwarded-For': init.ip } : {}) },
    body: init.body === undefined ? undefined : JSON.stringify(init.body),
  })
  const data = await res.json().catch(() => ({}))
  return { status: res.status, data: data as Record<string, unknown> }
}

/** A JSON answer for the browser: the first validation message, or the API's own. */
export function answer(status: number, data: Record<string, unknown>) {
  if (status >= 400) {
    const errs = data.errors as Record<string, string[]> | undefined
    const first = errs ? Object.values(errs)[0]?.[0] : undefined
    const busy = status === 429 ? 'Too many tries. Please wait a minute and try again.' : undefined
    return NextResponse.json({ message: busy ?? first ?? data.message ?? 'Something went wrong. Please try again.', field: errs ? Object.keys(errs)[0] : undefined }, { status: status === 401 ? 401 : status === 429 ? 429 : 422 })
  }
  const { token: _t, ...rest } = data
  return NextResponse.json(rest, { headers: { 'Cache-Control': 'no-store' } })
}

export function setSession(res: NextResponse, token: string, initials: string, name: string) {
  const secure = process.env.NODE_ENV === 'production'
  res.cookies.set(TOKEN_COOKIE, token, { httpOnly: true, secure, sameSite: 'lax', path: '/', maxAge: AGE })
  res.cookies.set(MEMBER_COOKIE, encodeURIComponent(`${initials}|${name}`), { httpOnly: false, secure, sameSite: 'lax', path: '/', maxAge: AGE })
}

export function clearSession(res: NextResponse) {
  res.cookies.set(TOKEN_COOKIE, '', { path: '/', maxAge: 0 })
  res.cookies.set(MEMBER_COOKIE, '', { path: '/', maxAge: 0 })
}
