import { redirect } from 'next/navigation'
import { meta } from '@/lib/seo'
import { memberToken } from '@/lib/member'
import AuthView from '@/components/AuthView'

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> }

export async function generateMetadata() {
  return meta('Sign in or create an account', 'Sign in to FootballPredict, or create a free account to follow your leagues, save matches and get tips on WhatsApp.', '/login', { index: false })
}

export default async function Page({ searchParams }: Props) {
  if (await memberToken()) redirect('/account')
  const mode = (await searchParams).mode === 'signup' ? 'signup' : 'signin'
  return (
    <main className="wrap au-page">
      <AuthView initial={mode} />
    </main>
  )
}
