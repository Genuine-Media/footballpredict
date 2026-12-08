import 'server-only'
import { api } from './api'
import { fill } from './content'
import { dateVars } from './format'

export interface SeoOverride {
  title?: string
  description?: string
  h1?: string
  intro?: string
  /** the SEO article at the bottom of the page (homepage) */
  body?: string
}

/** Per-page SEO text set in the admin (SEO), keyed by path. A page never breaks if the API is down. */
export async function seoFor(path: string): Promise<SeoOverride> {
  try {
    const d = await api<{ pages: Record<string, SeoOverride> }>('seo', {}, 300)
    return d.pages?.[path] ?? {}
  } catch {
    return {}
  }
}

/**
 * A page's copy with the heading and intro from the admin, when set. Admin text can use the
 * same {placeholders} as the site's own copy ({date}, {short_date}…), filled for the page's day.
 */
export async function withSeo<T extends { h1: string; intro?: string }>(c: T, path: string, vars: Record<string, string | number> = dateVars()): Promise<T> {
  const o = await seoFor(path)
  return { ...c, ...(o.h1 ? { h1: fill(o.h1, vars) } : {}), ...(o.intro ? { intro: fill(o.intro, vars) } : {}) }
}
