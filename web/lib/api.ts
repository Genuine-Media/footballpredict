import 'server-only'
import { notFound } from 'next/navigation'

const API = (process.env.API_URL || 'http://127.0.0.1:8000/api/v1').replace(/\/$/, '')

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
    res = await fetch(url, { next: { revalidate, tags: ['fp'] }, headers: { Accept: 'application/json' } })
  } catch (e) {
    throw new ApiError(`API unreachable: ${url}`)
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
