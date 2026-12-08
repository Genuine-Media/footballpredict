import type { Metadata, Viewport } from 'next'
import Script from 'next/script'
import Header from '@/components/Header'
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

/** WhatsApp and Telegram buttons, set in the admin (Contact links). The site still renders if the API is down. */
async function contactLinks(): Promise<Contact> {
  try {
    return (await api<Base & { contact?: Contact }>('meta', {}, 300)).contact ?? { whatsapp: null, telegram: null }
  } catch {
    return { whatsapp: null, telegram: null }
  }
}

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const contact = await contactLinks()
  return (
    <html lang="en">
      <head>
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="" />
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" />
      </head>
      <body>
        <Header />
        {children}
        <Footer contact={contact} />
        <TabBar />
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
