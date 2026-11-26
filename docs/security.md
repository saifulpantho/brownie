# Security: pairing, access and privacy

[← Back to README](../README.md)

### Authentication, Pairing & Access Control

- **60-Second One-Time Pairing (`brownie1:...`):**
  Instead of manually copying long Application Passwords into chat prompts, administrators can generate a one-time pairing key in **Brownie → Connections → AI connections**. The key expires in **60 seconds**, is hashed with HMAC-SHA256 using `wp_salt('auth')`, uses an atomic `add_option()` claim so it can only be redeemed once, requires HTTPS, and is rate-limited (`5` attempts per 15 minutes; `5` successful pairings per IP per hour). The pairing key never contains the Application Password itself.
- **`brownie-ai` Editor Account Flow:**
  Brownie includes a one-click helper to create the `brownie-ai` user with the **Editor** role. Pairing refuses to run if `brownie-ai` is missing the Editor role or has Administrator privileges.
- **Scoped Application Passwords (`/brownie/v1/*`):**
  Every Brownie-created Application Password is tagged with `BROWNIE_DSH_APP_ID`. A `rest_pre_dispatch` guard blocks that credential from calling any core WordPress or third-party REST route outside `/brownie/v1/*` (returning HTTP `403`).
- **Trusted Proxy Header Selection:**
  In **Brownie → Settings → Advanced**, administrators explicitly choose whether client IPs come directly from `REMOTE_ADDR` (`None`, the default) or from `X-Forwarded-For` / `CF-Connecting-IP`. Keeping `None` by default prevents visitors from spoofing forwarded headers.
- **Secret-Free Access History & Connected AIs Dashboard:**
  **Brownie → Connections → AI connections** displays active Brownie connections, per-connection daily and 7-day call counts, device labels, self-reported AI names, last seen IPs, unused pairing codes (with Cancel buttons), one-click Revoke buttons, and recent access events (`wp_brownie_ai_access`). Credentials and request bodies are never stored in logs or access history.

---


