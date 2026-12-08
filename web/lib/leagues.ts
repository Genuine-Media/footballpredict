/** Leagues grouped by country, countries A–Z (league order kept within a country). */
export function byCountry<T extends { country: string }>(list: T[]): [string, T[]][] {
  const m = new Map<string, T[]>()
  for (const l of list) m.set(l.country, [...(m.get(l.country) ?? []), l])
  return Array.from(m.entries()).sort(([a], [b]) => a.localeCompare(b))
}
