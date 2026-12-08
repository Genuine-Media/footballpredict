import { redirect } from 'next/navigation'
import { meta } from '@/lib/seo'
import { memberApi, memberToken } from '@/lib/member'
import AccountView, { type MeData } from '@/components/AccountView'

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }
const TABS = ['overview', 'profile', 'prefs', 'membership', 'security'] as const

export async function generateMetadata() {
  return meta('My account', 'Your FootballPredict account: saved matches, leagues, alerts, membership and security.', '/account', { index: false })
}

export default async function Page({ searchParams }: Props) {
  const token = await memberToken()
  if (!token) redirect('/login')
  let res: Awaited<ReturnType<typeof memberApi>> | null = null
  try {
    res = await memberApi('me', { method: 'GET', token })
  } catch {
    res = null
  }
  // a session the API no longer knows: clear the cookies, then sign in again
  if (res?.status === 401) redirect('/api/auth/expired')
  const tab = (await searchParams).tab
  const initial = TABS.find((t) => t === tab) ?? 'overview'
  return (
    <main className="wrap ac-page">
      {res && res.status < 400
        ? <AccountView d={res.data as unknown as MeData} initialTab={initial} />
        : <p className="ac-err">We can’t load your account right now. Please try again in a minute.</p>}
    </main>
  )
}
