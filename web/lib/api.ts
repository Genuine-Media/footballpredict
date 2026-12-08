import 'server-only'
import { notFound } from 'next/navigation'

const API = (process.env.API_URL || 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

/**
 * The hosting server's firewall turns away requests that look like scripts
 * (curl, node), including the site's own calls to the API on the same server,
 * so the site introduces itself like a browser.
 */
export const API_HEADERS = { Accept: 'application/json', 'User-Agent': 'Mozilla/5.0 (X11; Linux x86_64) FootballPredictSite/1.0' }

export class ApiError extends Error {}

/**
 * Server-side read from the Laravel API. Responses are cached for a short time
 * and tagged "fp", so the API's jobs can clear them through /api/revalidate.
 */
export async function api<T>(path: string, params: Record<string, string | undefined> = {}, revalidate = 60): Promise<T> {
  const qs = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) if (v) qs.set(k, v)
  const url = `${API}/${path}${qs.size ? `?${qs}` : ''}`
  let res: Response
  try {
    res = await fetch(url, { next: { revalidate, tags: ['fp'] }, headers: API_HEADERS })
  } catch (e) {
    // the reason (DNS, TLS, refused…) sits on the cause; keep it for the server log
    const cause = (e as { cause?: { code?: string; message?: string } }).cause
    throw new ApiError(`API unreachable: ${url} (${cause?.code ?? cause?.message ?? (e as Error).message})`)
  }
  if (res.status === 404) notFound()
  if (!res.ok) throw new ApiError(`API ${res.status} for ${url}`)
  return (await res.json()) as T
}

/** A YYYY-MM-DD query value, or undefined. */
export function dateParam(v: string | string[] | undefined): string | undefined {
  const s = Array.isArray(v) ? v[0] : v
  return s && /^\d{4}-\d{2}-\d{2}$/.test(s) ? s : undefined
}
