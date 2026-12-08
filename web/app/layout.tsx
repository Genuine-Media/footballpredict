import type { Metadata, Viewport } from 'next'
import Script from 'next/script'
import Header from '@/components/Header'
import { LogoProvider } from '@/components/LeagueBadge'
import { Footer, TabBar } from '@/components/Footer'
import { api } from '@/lib/api'
import { SITE_URL } from '@/lib/format'
import type { Base, Contact } from '@/lib/types'
import './globals.css'

export const metadata: Metadata = {
  metadataBase: new URL(SITE_URL),
  title: 'FootballPredict.com - Football Predictions & Free Tips Today',
  description: 'Free football predictions, tips, statistics and odds for every match today.',
  applicationName: 'FootballPredict',
  icons: { icon: '/favicon.svg' },
}

export const viewport: Viewport = { themeColor: '#FFE57B', width: 'device-width', initialScale: 1 }

const GA = process.env.NEXT_PUBLIC_GA_ID

// Render on request (API responses are cached for a minute and cleared by the API's jobs),
// so building the site never depends on the API being up.
export const dynamic = 'force-dynamic'

/**
 * WhatsApp and Telegram buttons (admin: Contact links) and the league logos for badges.
 * The site still renders if the API is down: no buttons, and badges show the league code.
 */
async function siteMeta(): Promise<{ contact: Contact; logos: Record<string, string> }> {
  try {
    const m = await api<Base & { contact?: Contact; logos?: Record<string, string> | [] }>('meta', {}, 300)
    return { contact: m.contact ?? { whatsapp: null, telegram: null }, logos: Array.isArray(m.logos) ? {} : (m.logos ?? {}) }
  } catch {
    return { contact: { whatsapp: null, telegram: null }, logos: {} }
  }
}

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const { contact, logos } = await siteMeta()
  return (
    <html lang="en">
      <head>
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="" />
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" />
      </head>
      <body>
        <LogoProvider logos={logos}>
          <Header />
          {children}
          <Footer contact={contact} />
          <TabBar />
        </LogoProvider>
        {GA && (
          <>
            <Script src={`https://www.googletagmanager.com/gtag/js?id=${GA}`} strategy="afterInteractive" />
            <Script id="ga" strategy="afterInteractive">{`window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','${GA}');`}</Script>
          </>
        )}
      </body>
    </html>
  )
}
