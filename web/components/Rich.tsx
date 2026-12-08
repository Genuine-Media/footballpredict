import Link from 'next/link'
import { Fragment } from 'react'

/** Text with [label](/path) links. */
export default function Rich({ text }: { text: string }) {
  const out: React.ReactNode[] = []
  const re = /\[([^\]]+)\]\(([^)]+)\)/g
  let last = 0
  let m: RegExpExecArray | null
  let i = 0
  while ((m = re.exec(text))) {
    if (m.index > last) out.push(<Fragment key={i++}>{text.slice(last, m.index)}</Fragment>)
    out.push(<Link key={i++} href={m[2]}>{m[1]}</Link>)
    last = m.index + m[0].length
  }
  if (last < text.length) out.push(<Fragment key={i++}>{text.slice(last)}</Fragment>)
  return <>{out}</>
}
