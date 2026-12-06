---
title: Connect Claude, ChatGPT or Cline to Your Account (AI Connectors)
excerpt: Let an AI assistant read your services, invoices and tickets over MCP — read-only by default, revocable any time.
order: 6
---
An **AI connector** lets an AI assistant that supports the Model Context Protocol (MCP) look at your DeveloperJet account for you. You can then ask things like *"Which of my invoices are unpaid?"*, *"Is my n8n service active?"* or *"Summarise my open support tickets."*

## What the assistant can and cannot see

You choose the permissions when you create a connector:

| Permission | What it allows |
| --- | --- |
| Account summary | Your name and counts of services, open tickets and unpaid invoices |
| Services | Your services, status, product, web address and renewal date |
| Billing | Orders, invoices and wallet balance |
| Support tickets (read) | Your tickets and the public replies |
| Support tickets (open & reply) | Lets the assistant open a ticket or reply for you. **Off by default** |
| Documentation | Search these help articles |

The assistant **never** sees passwords, server logins, AI API keys or internal staff notes, and it only ever sees **your** account. It cannot pay, cancel, delete or change services.

## Create a connector

1. Open **Dashboard → AI connectors**.
2. Give it a name (for example *Cline on my laptop*), pick your AI app and tick the permissions.
3. Keep **Allow token in the URL** ticked if you use claude.ai or ChatGPT (they only accept a URL). Cline and Claude Code send the token in a header, so you can untick it for them.
4. Press **Create connector**. Your token (it starts with `djmcp_`) is shown **once** with ready-to-paste settings. Copy it now.

## Set it up in your AI app

**Cline (VS Code):** Cline panel → *MCP Servers* → *Installed* → *Configure MCP Servers*, then add:

```json
{
  "mcpServers": {
    "developerjet": {
      "type": "streamableHttp",
      "url": "https://developerjet.com/mcp",
      "headers": { "Authorization": "Bearer djmcp_YOUR_TOKEN" },
      "disabled": false
    }
  }
}
```

**Claude Code:**

```bash
claude mcp add --transport http developerjet https://developerjet.com/mcp --header "Authorization: Bearer djmcp_YOUR_TOKEN"
```

**Claude (claude.ai / Desktop):** *Settings → Connectors → Add custom connector*, and paste the URL shown on the AI connectors page (`https://developerjet.com/mcp/djmcp_…`). Leave the OAuth fields empty.

**ChatGPT:** turn on *Developer mode* in the connector settings, create a connector with the same URL and choose **No authentication**.

The exact address for your account is always shown on the AI connectors page.

## Keep it safe

- Treat the token and the URL like a password. Anyone who has them can read what the connector allows.
- If a token leaks, press **New token** (the old one stops working at once) or **Revoke**.
- You can set an expiry date, and the **Recent activity** list shows every request the assistant made.
- Each connector has a request limit per minute, and opening or replying to tickets is limited per hour.

## Troubleshooting

| Problem | Fix |
| --- | --- |
| "Invalid token" | The token was rotated or mistyped. Create a new token and paste it again. |
| "This connection was revoked / is suspended / has expired" | Create a new connector, or contact support if it was suspended. |
| "Rate limit reached" | Wait a minute. Ask fewer questions at once. |
| The assistant says it is "not allowed" to do something | That permission is not ticked. Revoke the connector and create a new one with the permission you need. |
| Cline shows the server in red | Check that `type` is `streamableHttp` and the `Authorization` header starts with `Bearer `. |
