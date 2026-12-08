// Line icons from the design canvas.
type P = { size?: number; className?: string }
const base = (size: number, sw = 2) => ({ width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: sw, strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const, 'aria-hidden': true })

export const Ball = ({ size = 26 }: P) => (
  <svg {...base(size, 2.2)}><circle cx="12" cy="12" r="10" /><path d="M12 7.5l4.3 3.1-1.6 5h-5.4l-1.6-5z" /><path d="M12 2v5.5M21.5 9.5l-5.2 1.1M2.5 9.5l5.2 1.1M14.7 15.6l3 5M9.3 15.6l-3 5" /></svg>
)
export const Search = ({ size = 18 }: P) => <svg {...base(size)}><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
export const Chevron = ({ size = 18, className }: P) => <svg {...base(size)} className={className}><path d="M6 9l6 6 6-6" /></svg>
export const Left = ({ size = 20 }: P) => <svg {...base(size, 2.2)}><path d="M15 6l-6 6 6 6" /></svg>
export const Right = ({ size = 20 }: P) => <svg {...base(size, 2.2)}><path d="M9 6l6 6-6 6" /></svg>
export const Arrow = ({ size = 18 }: P) => <svg {...base(size, 2.4)}><path d="M5 12h14M13 6l6 6-6 6" /></svg>
export const Calendar = ({ size = 20 }: P) => <svg {...base(size)}><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M3 10h18M8 3v4M16 3v4" /></svg>
export const Live = ({ size = 22 }: P) => (
  <svg {...base(size)} stroke="#C2410C"><circle cx="12" cy="12" r="2.5" /><path d="M8.2 8.2a5.4 5.4 0 0 0 0 7.6M15.8 8.2a5.4 5.4 0 0 1 0 7.6M5.4 5.4a9.3 9.3 0 0 0 0 13.2M18.6 5.4a9.3 9.3 0 0 1 0 13.2" /></svg>
)
export const Sort = ({ size = 16 }: P) => <svg {...base(size, 2.2)}><path d="M7 4v16M3 16l4 4 4-4M17 20V4M13 8l4-4 4 4" /></svg>
export const Copy = ({ size = 20 }: P) => <svg {...base(size)}><rect x="9" y="9" width="11" height="11" rx="2" /><path d="M5 15V6a2 2 0 0 1 2-2h9" /></svg>
export const Check = ({ size = 20 }: P) => <svg {...base(size, 2.4)}><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
export const Up = ({ size = 11 }: P) => <svg {...base(size, 3)}><path d="M12 19V5M6 11l6-6 6 6" /></svg>
export const Down = ({ size = 11 }: P) => <svg {...base(size, 3)}><path d="M12 5v14M6 13l6 6 6-6" /></svg>
export const Person = ({ size = 22 }: P) => <svg {...base(size)}><path d="M12 12a4 4 0 1 0 0-8a4 4 0 1 0 0 8M4 21c1-4 4-6 8-6s7 2 8 6" /></svg>
export const Play = ({ size = 16 }: P) => <svg width={size} height={size} viewBox="0 0 24 24" fill="currentColor" aria-hidden><path d="M8 5v14l11-7z" /></svg>
export const Pause = ({ size = 16 }: P) => <svg width={size} height={size} viewBox="0 0 24 24" fill="currentColor" aria-hidden><path d="M7 5h4v14H7zM13 5h4v14h-4z" /></svg>

export const TAB_ICONS = {
  home: 'M3 11l9-7 9 7M5 10v10h5v-6h4v6h5V10',
  today: 'M4 5h16v15H4zM4 10h16M9 3v4M15 3v4',
  sure: 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z',
  results: 'M9 6h11M9 12h11M9 18h11M4 6l1 1 2-2M4 12l1 1 2-2M4 18l1 1 2-2',
  more: 'M4 6h16M4 12h16M4 18h16',
  stats: 'M5 20V11M12 20V5M19 20v-7M3 20h18',
  slip: 'M4 8h13l-3-3M20 16H7l3 3',
  score: 'M5 4h11l3 3v13H5zM8 10h8M8 14h8M8 18h5',
}
export const PathIcon = ({ d, size = 22 }: { d: string; size?: number }) => <svg {...base(size)}><path d={d} /></svg>
