# SOAP Tunnel Testing Results

## Tested Tunnels (November 2026)

### ✅ Working from Russia:
1. **CloudPub** (`https://comely-profound-jennet.cloudpub.ru`)
   - Status: ✓ Stable
   - Speed: Fast
   - Uptime: Excellent
   - Notes: Best option, Russian service

### ❌ Unstable/Blocked from Russia:
1. **LocalTunnel** (loca.lt)
   - Status: ✗ Unreliable
   - Issues: Frequent timeouts, random disconnects
   - Notes: Works sometimes but not stable enough

2. **Serveo** (serveo.net)
   - Status: ✗ Connection issues
   - Issues: Port forwarding expires quickly
   - Notes: SSH tunnel but unreliable from Russia

3. **localhost.run**
   - Status: ✗ Hangs on interactive screen
   - Issues: Requires interaction, no clean URL output
   - Notes: Not suitable for automation

4. **Pinggy** (pinggy.io)
   - Status: ✗ Hangs after connection
   - Issues: No URL returned, timeout
   - Notes: Might be blocked or rate-limited

5. **Bore** (bore.pub)
   - Status: ✗ Connection timeout
   - Error: "timed out waiting for initial message"
   - Notes: bore.pub server unavailable or blocked

### 🔄 Not Tested Yet:
- **Tailscale Funnel** (requires Tailscale account + setup)
- **ZeroTier** (requires VPN setup)
- **ngrok** (requires account, may have Russia restrictions)

## Recommendation

**For local development:**
Use **CloudPub** only — it's stable and works from Russia.

**For production 24/7 uptime:**
Deploy to **VPS** (see `VPS_DEPLOY_TUTORIAL.md`):
- **Oracle Cloud Free Tier** — best option (free forever)
- **Render.com** — easy GitHub autodeploy
- **Railway.app** — $5/month free credits
- **Fly.io** — 3 free VMs

## Current Configuration

`search.html` now uses only CloudPub:
```javascript
var SEARCH_APIS = [
  'https://comely-profound-jennet.cloudpub.ru'
];
```

After VPS deployment, add VPS URL:
```javascript
var SEARCH_APIS = [
  'http://YOUR_VPS_IP:8090',              // Primary (Oracle Cloud)
  'https://comely-profound-jennet.cloudpub.ru'  // Backup (local)
];
```

## Search Sources (Priority Order)

Backend now queries:
1. Google (primary)
2. Bing (Russian results)
3. Brave Search
4. DuckDuckGo
5. mwmbl.org
6. r.jina.ai (fallback)

Wikipedia removed per user request.
