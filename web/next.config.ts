import type { NextConfig } from 'next'

const config: NextConfig = {
  // One self-contained server (node .next/standalone/server.js) for cPanel's Node.js app.
  output: 'standalone',
  poweredByHeader: false,
  trailingSlash: false,
  // don't write AGENTS.md into the repo
  agentRules: false,
  async redirects() {
    return [
      // The NPFL league page lives at its own short URL.
      { source: '/nigeria/npfl/predictions', destination: '/npfl-predictions', permanent: true },
      { source: '/sure-six-straight-win', destination: '/sure-six-straight-win-today', permanent: true },
      { source: '/sure-win-predictions', destination: '/sure-win-predictions-today', permanent: true },
    ]
  },
}

export default config
