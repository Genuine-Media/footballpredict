'use client'
import { useEffect } from 'react'

/** Counts one read of a post per visit (for "Most read this week"). */
export default function BlogPing({ slug }: { slug: string }) {
  useEffect(() => {
    const key = 'fp-read-' + slug
    try { if (sessionStorage.getItem(key)) return; sessionStorage.setItem(key, '1') } catch { /* storage blocked: count anyway */ }
    fetch('/api/blog-view', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ slug }) }).catch(() => {})
  }, [slug])
  return null
}
