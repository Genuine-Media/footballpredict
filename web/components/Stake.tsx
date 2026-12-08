'use client'
import { useState } from 'react'

const STAKES = [500, 1000, 2000, 5000]

/** Stake buttons and the return if every leg wins (naira). */
export default function Stake({ total }: { total: number }) {
  const [s, setS] = useState(1000)
  return (
    <div className="stakes">
      <div className="sb" role="group" aria-label="Stake">
        <span>Stake</span>
        {STAKES.map((v) => <button key={v} type="button" aria-pressed={s === v} onClick={() => setS(v)}>₦{v.toLocaleString('en-NG')}</button>)}
      </div>
      <span className="ret"><span>Returns if every pick wins</span><b>₦{Math.round(s * total).toLocaleString('en-NG')}</b></span>
    </div>
  )
}
