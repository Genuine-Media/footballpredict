// Startup file for cPanel "Setup Node.js App" (CloudLinux / Passenger).
// cPanel keeps node_modules in its own virtual environment (a symlink in this
// folder), so the site runs through Next's own server here instead of the
// standalone build. Build first: npm install --include=dev && npm run build
const { createServer } = require('http')
const dns = require('dns')
const next = require('next')

// The hosting server's own DNS can still answer with the domain's old records (from
// before it moved to Cloudflare), so the API's name leads somewhere that rejects it
// ("tlsv1 unrecognized name"). API_IP sends the API's name straight to this server's
// address; the connection still uses the name, so HTTPS checks pass as normal.
const apiIp = (process.env.API_IP || '').trim()
const apiHost = (() => {
  try {
    return new URL(process.env.API_URL || '').hostname
  } catch {
    return ''
  }
})()
if (apiIp && apiHost) {
  const lookup = dns.lookup
  const family = apiIp.includes(':') ? 6 : 4
  dns.lookup = function (hostname, options, callback) {
    if (hostname !== apiHost) return lookup.apply(this, arguments)
    if (typeof options === 'function') [callback, options] = [options, {}]
    const all = typeof options === 'object' && options !== null && options.all
    process.nextTick(() => (all ? callback(null, [{ address: apiIp, family }]) : callback(null, apiIp, family)))
  }
  console.log(`API ${apiHost} → ${apiIp}`)
}

const port = parseInt(process.env.PORT || '3000', 10)
const app = next({ dev: false, dir: __dirname })
const handle = app.getRequestHandler()

app.prepare().then(() => {
  createServer((req, res) => handle(req, res)).listen(port, () => {
    console.log(`footballpredict.com ready on port ${port}`)
  })
})
