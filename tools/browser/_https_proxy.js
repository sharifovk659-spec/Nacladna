#!/usr/bin/env node
// Tiny HTTPS → HTTP proxy for the scratch 8001 server. Isolated test use only.
// Does NOT change the app; lets us verify Secure cookie flag over TLS.
const https = require('https');
const http  = require('http');
const fs    = require('fs');
const path  = require('path');

const CERT_DIR = path.join(__dirname, '.tls');
const KEY  = path.join(CERT_DIR, 'key.pem');
const CRT  = path.join(CERT_DIR, 'cert.pem');
const UPSTREAM_PORT = parseInt(process.env.UPSTREAM_PORT || '8001', 10);
const LISTEN_PORT   = parseInt(process.env.LISTEN_PORT   || '8443', 10);

const server = https.createServer({ key: fs.readFileSync(KEY), cert: fs.readFileSync(CRT) }, (req, res) => {
  const headers = { ...req.headers, 'x-forwarded-proto': 'https', 'x-forwarded-for': req.socket.remoteAddress };
  const up = http.request({ host: '::1', port: UPSTREAM_PORT, path: req.url, method: req.method, headers }, (ur) => {
    res.writeHead(ur.statusCode || 500, ur.headers);
    ur.pipe(res);
  });
  up.on('error', (e) => { res.writeHead(502); res.end(String(e)); });
  req.pipe(up);
});
server.listen(LISTEN_PORT, '127.0.0.1', () => console.log('HTTPS proxy on ' + LISTEN_PORT + ' → 127.0.0.1:' + UPSTREAM_PORT));
