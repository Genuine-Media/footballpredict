import type { Metadata, Viewport } from 'next'
import Script from 'next/script'
import Header from '@/components/Header'
import { LogoProvider } from '@/components/LeagueBadge'
import { Footer, TabBar } from '@/components/Footer'
import { api } from '@/lib/api'
import { SITE_URL } from '@/lib/format'
import { OG_IMAGE } from '@/lib/seo'
import type { Base, Contact } from '@/lib/types'
import './globals.css'

/** Site-wide defaults; each page sets its own title, description and canonical (lib/seo.tsx). */
export async function generateMetadata(): Promise<Metadata> {
  // Search Console's "HTML tag" check: set GOOGLE_SITE_VERIFICATION in Setup Node.js App, then restart
  const google = process.env.GOOGLE_SITE_VERIFICATION?.trim()
  return {
    metadataBase: new URL(SITE_URL),
    title: 'FootballPredict.com - Football Predictions & Free Tips Today',
    description: 'Free football predictions, tips, statistics and odds for every match today.',
    applicationName: 'FootballPredict',
    icons: { icon: '/favicon.svg', apple: '/logo.png' },
    openGraph: { siteName: 'FootballPredict', type: 'website', locale: 'en_NG', images: [OG_IMAGE] },
    twitter: { card: 'summary_large_image', images: [OG_IMAGE.url] },
    ...(google ? { verification: { google } } : {}),
  }
}

export const viewport: Viewport = { themeColor: '#FFE57B', width: 'device-width', initialScale: 1 }

/**
 * Google Analytics 4 measurement ID (G-XXXXXXX), read when the page is served, so setting GA_ID in
 * Setup Node.js App and restarting is enough (no rebuild). NEXT_PUBLIC_GA_ID still works, at build time.
 */
function gaId(): string | null {
  const id = (process.env.GA_ID || process.env.NEXT_PUBLIC_GA_ID || '').trim()
  return /^G-[A-Z0-9]{4,20}$/.test(id) ? id : null
}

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
  const GA = gaId()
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
