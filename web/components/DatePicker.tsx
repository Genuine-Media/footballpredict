'use client'
import { useRouter } from 'next/navigation'
import { Calendar } from './Icons'

/** "Pick a date" → /predictions/YYYY-MM-DD */
export default function DatePicker({ value, min = '2025-08-01', max }: { value: string; min?: string; max?: string }) {
  const router = useRouter()
  return (
    <label className="datepick">
      <Calendar size={18} />
      <span className="sr-only">Pick a date</span>
      <input type="date" value={value} min={min} max={max} onChange={(e) => e.target.value && router.push(`/predictions/${e.target.value}`)} />
    </label>
  )
}
