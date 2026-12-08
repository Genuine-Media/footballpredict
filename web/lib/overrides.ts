import 'server-only'
import { api } from './api'

export interface SeoOverride {
  title?: string
  description?: string
  h1?: string
  intro?: string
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

/** A page's copy with the heading and intro from the admin, when set. */
export async function withSeo<T extends { h1: string; intro?: string }>(c: T, path: string): Promise<T> {
  const o = await seoFor(path)
  return { ...c, ...(o.h1 ? { h1: o.h1 } : {}), ...(o.intro ? { intro: o.intro } : {}) }
}
