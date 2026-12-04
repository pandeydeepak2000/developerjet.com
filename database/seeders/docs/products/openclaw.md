---
title: OpenClaw
excerpt: Your own OpenClaw assistant with its Control UI on a VPS used only by you, behind a private login token.
order: 4
---
OpenClaw is an open-source personal AI assistant. DeveloperJet installs it on a VPS used only by you, runs it as its own unprivileged user, and publishes its **Control UI** on your own HTTPS address behind a private login token.

## Who it is for

Anyone who wants a private assistant on a server of their own. You should know how to create an API key with an AI provider and paste a few commands over SSH.

## What is included

- A VPS assigned to your order and used only by you.
- OpenClaw installed with its official installer and restarted automatically if it stops.
- The OpenClaw Control UI on your HTTPS address, protected by a login token only you can see.
- Full root access to the server, with your login in the service panel.

**Not included:** AI model usage (bring your own key), custom integrations and backups.

## Getting started

1. Order an OpenClaw plan and wait for the service to become **Active**.
2. In the service panel press **Open OpenClaw**.
3. Press **Show login token**, copy it and paste it into the **Gateway secret** field on the OpenClaw login screen.
4. The first time you use a browser, OpenClaw asks to approve it. Press **Approve my browser** in the panel, then reload the OpenClaw page.
5. Add your AI key: connect over SSH with the login from **Login & SSH** and run the commands under **Add your AI API key** on the Overview (they switch to the `openclaw` user, ask for your key, then restart OpenClaw). See [API provider configuration](/docs/api-provider-configuration).

## Keeping access safe

- Treat the login token like a password. Do not share it.
- Lost it or shared it by mistake? In the **Manage** tab press **Lost the login token? Make a new one**. The old token stops working.
- Each new browser or device has to be approved once with **Approve my browser**.

## Privacy

Your server is used only by you. Your provider key stays on your server. Conversations are processed by the AI provider whose key you supply, under that provider's terms.

## Troubleshooting

- **The login screen says the token is wrong.** Press **Show login token** again and paste it without spaces. If you made a new token, use the new one.
- **It keeps asking to approve this browser.** Enter the token first, then press **Approve my browser** and reload the page.
- **The assistant does not respond.** Check your provider key and your provider account's balance or limits, then use **Restart OpenClaw** in the Manage tab.
