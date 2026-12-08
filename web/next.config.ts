import type { NextConfig } from 'next'

const config: NextConfig = {
  poweredByHeader: false,
  trailingSlash: false,
  // don't write AGENTS.md into the repo
  agentRules: false,
  async redirects() {
    return [
      // One address for the whole site: www.footballpredict.com moves to footballpredict.com.
      { source: '/:path*', has: [{ type: 'host', value: 'www.footballpredict.com' }], destination: 'https://footballpredict.com/:path*', permanent: true },
      // The NPFL league page lives at its own short URL.
      { source: '/nigeria/npfl/predictions', destination: '/npfl-predictions', permanent: true },
      { source: '/sure-six-straight-win', destination: '/sure-six-straight-win-today', permanent: true },
      { source: '/sure-win-predictions', destination: '/sure-win-predictions-today', permanent: true },
    ]
  },
}

export default config
