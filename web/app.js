// Startup file for cPanel "Setup Node.js App" (CloudLinux / Passenger).
// cPanel keeps node_modules in its own virtual environment (a symlink in this
// folder), so the site runs through Next's own server here instead of the
// standalone build. Build first: npm install --include=dev && npm run build
const { createServer } = require('http')
const next = require('next')

const port = parseInt(process.env.PORT || '3000', 10)
const app = next({ dev: false, dir: __dirname })
const handle = app.getRequestHandler()

app.prepare().then(() => {
  createServer((req, res) => handle(req, res)).listen(port, () => {
    console.log(`footballpredict.com ready on port ${port}`)
  })
})
