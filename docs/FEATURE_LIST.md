# Feature and button list with test results

Test round of 2026-12-31 on a local copy with an isolated database and faked payments, mail, servers and blockchain. Built from the real route list and the forms and buttons found in the views. Most rows were tested by sending their request, not by clicking. How the features work: `docs/03_COMPLETE_WORKFLOW.md`; open points: `docs/HANDOFF.md`.

| Area | Pass | Fail | Not tested |
|---|---|---|---|
| Scenarios | 22 | 1 | 1 |
| Routes: public | 50 | 2 | 1 |
| Routes: client | 63 | 0 | 1 |
| Routes: admin | 150 | 0 | 2 |
| Routes: staff | 13 | 0 | 0 |
| Forms and buttons in the views | 346 | 3 | 27 |


## Scenarios

| ID | Feature / button | Result |
|---|---|---|
| S01 | All 41 purchasable plans, online with GST: cart, checkout, signed fake Razorpay payment + webhook + repeated webhook, invoice page/view, accept, setup or delivery, client pages | Pass |
| S02 | The same 41 plans by wallet: as S01 | Pass |
| S03 | 15 quote-only plans (WordPress, Laravel, web, SEO, maintenance): cart refused, request, quote 15,000.50, 12 accepted, 3 declined, second decision refused | Pass |
| S04 | 3 Business Automation plans: request, assign, quote, send, accept, convert twice | Pass |
| S05 | Seller, buyer, GSTIN rules, lines, period, tax, total, number, date: every invoice of S01/S02 as page and PDF view; a sample as real PDF | Pass |
| S06 | Admin edits an unpaid invoice, client pays: browser: 1,199 -> 800, then wallet payment | Pass |
| S07 | Edit a paid invoice: text and amount posted | Pass |
| S08 | Two numbers at the same moment: 9 real processes, 7 orders, SQLite file (with retry on lock) | Pass |
| S09 | The same on MySQL row locks: - | Not tested (no MySQL test database allowed) |
| S10 | Unpaid order activated; short wallet; zero invoice; changed price, coupon, status; double refund: posted directly | Pass |
| S11 | Same transaction ID (also other case, spaces, dashes): add funds, adjustment, order payment | Pass |
| S12 | Second payment on a failed order; refund; cancelled and withdrawn renewals; missed webhook: MoneyBugsTest 01-04, 08 | Pass |
| S13 | Plan stock: stock 1, three buyers | Fail (open point, see docs/HANDOFF.md) |
| S14 | Wrong amount, fake token, wrong receiver, same transfer twice, typed ID: faked chain | Pass |
| S15 | Another client opens or posts 41 client routes with foreign IDs: order, invoice, ticket, service, USDT, project, attachment | Pass |
| S16 | Six staff roles on every admin write route: posted directly | Pass |
| S17 | Impersonation read-only; disabled client: posts, open session | Pass |
| S18 | CSRF: 12 POST routes without token on 8001 | Pass |
| S19 | Expired, changed, used reset and invitation tokens; svg/html/php/exe uploads on 6 forms; script text on all pages: posted directly | Pass |
| S20 | Rate limits: named limits per route | Pass |
| S21 | About 2,600 changed submissions, 858 settings submissions: empty, long, script, negative, huge, array | Pass |
| S22 | 29 public and 24 client pages, 72 admin pages, 9 guest/staff pages at 360 and 1280 px: loaded in frames | Pass |
| S23 | Login, reject cookies, cart, checkout, wallet order: clicked at 360 px | Pass |
| S24 | Add funds, USDT request, ticket and reply, admin add funds, admin settings: filled and sent | Pass |

## Routes: public

| ID | Feature / button | Result |
|---|---|---|
| R001 | GET / [home] | Pass |
| R002 | GET /about [about] | Pass |
| R003 | GET /ai-all-access [ai-all-access] | Not tested (page is hidden by owner decision (404 seen); its content was not tested) |
| R004 | GET /ai-applications [ai-app-hosting] | Pass |
| R005 | GET /ai-connectors [ai-connectors] | Pass |
| R006 | GET /business-automation [business-automation] | Pass |
| R007 | POST /business-automation [business-automation.store] | Pass |
| R008 | GET /business-automation/thank-you [business-automation.thanks] | Pass |
| R009 | GET /cart [cart.index] | Fail (open point, see docs/HANDOFF.md) |
| R010 | POST /cart [cart.store] | Pass |
| R011 | DELETE /cart/{item} [cart.destroy] | Pass |
| R012 | GET /chat/sales [chat.sales] | Pass |
| R013 | GET /checkout [checkout] | Pass |
| R014 | POST /checkout [checkout.store] | Fail (open point, see docs/HANDOFF.md) |
| R015 | GET /compare [compare.index] | Pass |
| R016 | GET /compare/{slug} [compare.show] | Pass |
| R017 | GET /contact [contact] | Pass |
| R018 | GET /digital-services [digital-services] | Pass |
| R019 | GET /docs [docs.index] | Pass |
| R020 | GET /docs/{slug} [docs.show] | Pass |
| R021 | GET /email/verify [verification.notice] | Pass |
| R022 | POST /email/verify [verification.verify] | Pass |
| R023 | POST /email/verify/resend [verification.send] | Pass |
| R024 | GET /forgot-password [password.request] | Pass |
| R025 | POST /forgot-password [password.email] | Pass |
| R026 | GET /hermes [hermes] | Pass |
| R027 | GET /hermes-cli [hermes.cli] | Pass |
| R028 | GET /hermes-workspace [hermes.workspace] | Pass |
| R029 | GET /login [login] | Pass |
| R030 | POST /login [] | Pass |
| R031 | POST /logout [logout] | Pass |
| R032 | GET /mcp [mcp.endpoint] | Pass |
| R033 | GET /mcp/{token} [mcp.endpoint.token] | Pass |
| R034 | GET /n8n [n8n] | Pass |
| R035 | GET /plans [plans] | Pass |
| R036 | GET /privacy [privacy] | Pass |
| R037 | GET /refund [refund] | Pass |
| R038 | GET /register [register] | Pass |
| R039 | POST /register [] | Pass |
| R040 | POST /reset-password [password.update] | Pass |
| R041 | GET /reset-password/{token} [password.reset] | Pass |
| R042 | GET /services/ecommerce-development [services.ecommerce] | Pass |
| R043 | GET /services/mobile-app-development [services.mobile-app] | Pass |
| R044 | GET /services/webdevelopment [services.webdevelopment] | Pass |
| R045 | GET /services/wordpress-plan [services.wordpress-plan] | Pass |
| R046 | GET /services/{page} [services.show] | Pass |
| R047 | GET /services/{plan}/request [services.request.create] | Pass |
| R048 | POST /services/{plan}/request [services.request.store] | Pass |
| R049 | GET /sitemap.xml [sitemap] | Pass |
| R050 | GET /terms [terms] | Pass |
| R051 | GET /web-dev-pricing [web-dev-pricing] | Pass |
| R052 | POST /webhooks/{gateway} [webhooks] | Pass |
| R053 | GET /{product} [product.show] | Pass |

## Routes: client

| ID | Feature / button | Result |
|---|---|---|
| R206 | GET /dashboard [dashboard] | Pass |
| R207 | GET /dashboard/ai-connectors [dashboard.mcp] | Pass |
| R208 | POST /dashboard/ai-connectors [dashboard.mcp.store] | Pass |
| R209 | POST /dashboard/ai-connectors/{connection}/revoke [dashboard.mcp.revoke] | Pass |
| R210 | POST /dashboard/ai-connectors/{connection}/rotate [dashboard.mcp.rotate] | Pass |
| R211 | GET /dashboard/api-keys [dashboard.keys] | Pass |
| R212 | POST /dashboard/api-keys [dashboard.keys.store] | Pass |
| R213 | DELETE /dashboard/api-keys/{key} [dashboard.keys.destroy] | Pass |
| R214 | GET /dashboard/automation [dashboard.automation] | Pass |
| R215 | GET /dashboard/automation/{lead} [dashboard.automation.show] | Pass (failed as B18, fixed in the newest tree) |
| R216 | POST /dashboard/automation/{lead}/decision [dashboard.automation.decide] | Pass |
| R217 | GET /dashboard/invoices [dashboard.invoices] | Pass |
| R218 | GET /dashboard/invoices/{invoice} [dashboard.invoices.show] | Pass |
| R219 | GET /dashboard/invoices/{invoice}/pdf [dashboard.invoices.download] | Pass |
| R220 | GET /dashboard/orders [dashboard.orders] | Pass |
| R221 | GET /dashboard/orders/{order} [dashboard.orders.show] | Pass |
| R222 | DELETE /dashboard/orders/{order} [dashboard.orders.cancel] | Pass |
| R223 | POST /dashboard/orders/{order}/pay-wallet [dashboard.orders.pay-wallet] | Pass |
| R224 | GET /dashboard/orders/{order}/return/{gateway} [dashboard.orders.return] | Pass |
| R225 | POST /dashboard/orders/{order}/verify/{gateway} [dashboard.orders.verify] | Pass |
| R226 | GET /dashboard/payments [dashboard.payments] | Pass |
| R227 | GET /dashboard/profile [dashboard.profile] | Pass |
| R228 | PUT /dashboard/profile [dashboard.profile.update] | Pass |
| R229 | PUT /dashboard/profile/billing [dashboard.profile.billing] | Pass |
| R230 | PUT /dashboard/profile/password [dashboard.profile.password] | Pass |
| R231 | GET /dashboard/projects [dashboard.projects] | Pass |
| R232 | GET /dashboard/projects/{project} [dashboard.projects.show] | Pass (failed as B18, fixed in the newest tree) |
| R233 | GET /dashboard/projects/{project}/attachments/{attachment} [dashboard.projects.attachment] | Pass |
| R234 | POST /dashboard/projects/{project}/messages [dashboard.projects.message] | Pass |
| R235 | POST /dashboard/projects/{project}/milestones/{milestone} [dashboard.projects.milestone] | Pass |
| R236 | GET /dashboard/projects/{project}/reports/{report} [dashboard.projects.report] | Pass |
| R237 | POST /dashboard/projects/{project}/seo-tasks/{task} [dashboard.projects.seo-task] | Pass |
| R238 | GET /dashboard/requests [dashboard.requests] | Pass |
| R239 | GET /dashboard/requests/{serviceRequest} [dashboard.requests.show] | Pass (failed as B18, fixed in the newest tree) |
| R240 | POST /dashboard/requests/{serviceRequest}/accept [dashboard.requests.accept] | Pass |
| R241 | POST /dashboard/requests/{serviceRequest}/decline [dashboard.requests.decline] | Pass |
| R242 | GET /dashboard/services [dashboard.services] | Pass |
| R243 | GET /dashboard/services/{service} [dashboard.services.show] | Pass |
| R244 | POST /dashboard/services/{service}/action/{action} [dashboard.services.action] | Pass |
| R245 | POST /dashboard/services/{service}/ai [dashboard.services.ai] | Pass |
| R246 | POST /dashboard/services/{service}/app-secret [dashboard.services.app-secret] | Pass |
| R247 | POST /dashboard/services/{service}/domain [dashboard.services.domain] | Pass |
| R248 | GET /dashboard/services/{service}/progress [dashboard.services.progress] | Pass |
| R249 | POST /dashboard/services/{service}/reinstall [dashboard.services.reinstall] | Pass |
| R250 | POST /dashboard/services/{service}/root-password [dashboard.services.root-password] | Pass |
| R251 | GET /dashboard/services/{service}/stats [dashboard.services.stats] | Pass |
| R252 | POST /dashboard/services/{service}/verify-domain [dashboard.services.verify-domain] | Not tested (needs a real DNS lookup (only the refusal to another client was tested)) |
| R253 | GET /dashboard/subscriptions [dashboard.subscriptions] | Pass |
| R254 | GET /dashboard/subscriptions/{subscription} [dashboard.subscriptions.show] | Pass |
| R255 | POST /dashboard/subscriptions/{subscription}/cancel [dashboard.subscriptions.cancel] | Pass |
| R256 | POST /dashboard/subscriptions/{subscription}/cancel/{cancellation}/withdraw [dashboard.subscriptions.cancel.withdraw] | Pass |
| R257 | GET /dashboard/tickets [dashboard.tickets] | Pass |
| R258 | POST /dashboard/tickets [dashboard.tickets.store] | Pass |
| R259 | GET /dashboard/tickets/new [dashboard.tickets.create] | Pass |
| R260 | GET /dashboard/tickets/{ticket} [dashboard.tickets.show] | Pass (failed as B18, fixed in the newest tree) |
| R261 | GET /dashboard/tickets/{ticket}/attachments/{attachment} [dashboard.tickets.attachment] | Pass |
| R262 | POST /dashboard/tickets/{ticket}/close [dashboard.tickets.close] | Pass |
| R263 | POST /dashboard/tickets/{ticket}/reply [dashboard.tickets.reply] | Pass |
| R264 | POST /dashboard/usdt [dashboard.usdt.store] | Pass |
| R265 | GET /dashboard/usdt/{usdt} [dashboard.usdt.show] | Pass |
| R266 | POST /dashboard/usdt/{usdt}/sent [dashboard.usdt.sent] | Pass |
| R267 | GET /dashboard/usdt/{usdt}/status [dashboard.usdt.status] | Pass |
| R268 | GET /dashboard/wallet [dashboard.wallet] | Pass |
| R269 | POST /dashboard/wallet/topup [dashboard.wallet.topup] | Pass |

## Routes: admin

| ID | Feature / button | Result |
|---|---|---|
| R054 | GET /admin [admin.dashboard] | Pass |
| R055 | GET /admin/ai-connectors [admin.mcp.index] | Pass |
| R056 | POST /admin/ai-connectors [admin.mcp.store] | Pass |
| R057 | POST /admin/ai-connectors/server [admin.mcp.toggle] | Pass |
| R058 | GET /admin/ai-connectors/{connection} [admin.mcp.show] | Pass |
| R059 | PUT /admin/ai-connectors/{connection} [admin.mcp.update] | Pass |
| R060 | POST /admin/ai-connectors/{connection}/revoke [admin.mcp.revoke] | Pass |
| R061 | POST /admin/ai-connectors/{connection}/rotate [admin.mcp.rotate] | Pass |
| R062 | POST /admin/ai-connectors/{connection}/status [admin.mcp.status] | Pass |
| R063 | GET /admin/billing [admin.billing.index] | Pass |
| R064 | GET /admin/billing-ops [admin.billing-ops] | Pass |
| R065 | POST /admin/billing-ops/reconcile [admin.billing-ops.reconcile] | Pass |
| R066 | POST /admin/billing/cancellations/{cancellation} [admin.billing.cancellations.review] | Pass |
| R067 | POST /admin/billing/reminders/{reminder}/retry [admin.billing.reminders.retry] | Pass |
| R068 | GET /admin/billing/subscriptions/{subscription} [admin.billing.show] | Pass |
| R069 | POST /admin/billing/subscriptions/{subscription}/action [admin.billing.action] | Pass |
| R070 | POST /admin/billing/subscriptions/{subscription}/addons [admin.billing.addons.store] | Pass |
| R071 | DELETE /admin/billing/subscriptions/{subscription}/addons/{addon} [admin.billing.addons.destroy] | Pass |
| R072 | POST /admin/billing/subscriptions/{subscription}/retry [admin.billing.retry] | Pass |
| R073 | GET /admin/confirm-access [admin.confirm-access] | Pass |
| R074 | POST /admin/confirm-access [admin.confirm-access.store] | Pass |
| R075 | GET /admin/deployments/{deployment} [admin.deployments.show] | Pass |
| R076 | GET /admin/deployments/{deployment}/log [admin.deployments.log] | Pass |
| R077 | GET /admin/exports [admin.exports] | Pass |
| R078 | GET /admin/exports/{type} [admin.exports.download] | Pass |
| R079 | POST /admin/impersonation/exit [admin.impersonation.exit] | Pass |
| R080 | GET /admin/infrastructure [admin.infrastructure] | Pass |
| R081 | GET /admin/invoices/{invoice} [admin.invoices.show] | Pass (failed as B19, fixed in the newest tree) |
| R082 | PUT /admin/invoices/{invoice} [admin.invoices.update] | Pass |
| R083 | GET /admin/invoices/{invoice}/pdf [admin.invoices.download] | Pass |
| R084 | GET /admin/leads [admin.leads.index] | Pass |
| R085 | GET /admin/leads/{lead} [admin.leads.show] | Pass |
| R086 | POST /admin/leads/{lead}/assign [admin.leads.assign] | Pass |
| R087 | POST /admin/leads/{lead}/convert [admin.leads.convert] | Pass |
| R088 | POST /admin/leads/{lead}/follow-up [admin.leads.follow-up] | Pass |
| R089 | POST /admin/leads/{lead}/link-account [admin.leads.link-account] | Pass |
| R090 | POST /admin/leads/{lead}/note [admin.leads.note] | Pass |
| R091 | POST /admin/leads/{lead}/quote [admin.leads.quote] | Pass |
| R092 | POST /admin/leads/{lead}/request-info [admin.leads.request-info] | Pass |
| R093 | POST /admin/leads/{lead}/status [admin.leads.status] | Pass |
| R094 | POST /admin/logout [admin.logout] | Pass |
| R095 | POST /admin/notifications/{log}/retry [admin.notifications.retry] | Pass |
| R096 | GET /admin/orders [admin.orders.index] | Pass |
| R097 | GET /admin/orders/{order} [admin.orders.show] | Pass |
| R098 | POST /admin/orders/{order}/accept [admin.orders.accept] | Pass |
| R099 | POST /admin/orders/{order}/assign [admin.orders.assign] | Pass |
| R100 | POST /admin/orders/{order}/cancel [admin.orders.cancel] | Pass |
| R101 | POST /admin/orders/{order}/note [admin.orders.note] | Pass |
| R102 | POST /admin/orders/{order}/payment [admin.orders.payment] | Pass |
| R103 | POST /admin/orders/{order}/refund-complete [admin.orders.refund-complete] | Pass |
| R104 | POST /admin/orders/{order}/refund-request [admin.orders.refund-request] (button "Request refund", VpsRefundRequestTest) | Pass |
| R105 | POST /admin/orders/{order}/refund-reverse [admin.orders.refund-reverse] | Pass |
| R106 | GET /admin/plans [admin.plans.index] | Pass |
| R107 | POST /admin/plans [admin.plans.store] | Pass |
| R108 | GET /admin/plans/create [admin.plans.create] | Pass |
| R109 | PUT /admin/plans/{plan} [admin.plans.update] | Pass |
| R110 | DELETE /admin/plans/{plan} [admin.plans.destroy] | Pass |
| R111 | GET /admin/plans/{plan}/edit [admin.plans.edit] | Pass |
| R112 | GET /admin/profile [admin.profile] | Pass |
| R113 | PUT /admin/profile [admin.profile.update] | Pass |
| R114 | PUT /admin/profile/password [admin.profile.password] | Pass |
| R115 | POST /admin/profile/sessions [admin.profile.sessions] | Pass |
| R116 | GET /admin/projects [admin.projects.index] | Pass |
| R117 | GET /admin/projects/{project} [admin.projects.show] | Pass |
| R118 | PUT /admin/projects/{project} [admin.projects.update] | Pass |
| R119 | GET /admin/projects/{project}/attachments/{attachment} [admin.projects.attachment] | Pass |
| R120 | POST /admin/projects/{project}/messages [admin.projects.message] | Pass |
| R121 | POST /admin/projects/{project}/milestones [admin.projects.milestones.store] | Pass |
| R122 | PUT /admin/projects/{project}/milestones/{milestone} [admin.projects.milestones.update] | Pass |
| R123 | POST /admin/projects/{project}/tasks [admin.projects.tasks.store] | Pass |
| R124 | PUT /admin/projects/{project}/tasks/{task} [admin.projects.tasks.update] | Pass |
| R125 | POST /admin/provisioning-mode [admin.provisioning.mode] | Pass |
| R126 | GET /admin/r/{resource} [admin.resource.index] | Pass |
| R127 | POST /admin/r/{resource} [admin.resource.store] | Pass |
| R128 | GET /admin/r/{resource}/create [admin.resource.create] | Pass |
| R129 | PUT /admin/r/{resource}/{id} [admin.resource.update] | Pass |
| R130 | DELETE /admin/r/{resource}/{id} [admin.resource.destroy] | Pass |
| R131 | GET /admin/r/{resource}/{id}/edit [admin.resource.edit] | Pass |
| R132 | GET /admin/requests/{serviceRequest} [admin.requests.show] | Pass |
| R133 | GET /admin/requests/{serviceRequest}/attachments/{attachment} [admin.requests.attachment] | Pass |
| R134 | POST /admin/requests/{serviceRequest}/quote [admin.requests.quote] | Pass |
| R135 | POST /admin/roles [admin.roles.create] | Pass |
| R136 | POST /admin/roles/{role} [admin.roles.save] | Pass |
| R137 | DELETE /admin/roles/{role} [admin.roles.destroy] | Pass |
| R138 | GET /admin/security [admin.security] | Pass |
| R139 | POST /admin/security/confirm [admin.security.confirm] | Pass |
| R140 | POST /admin/security/disable [admin.security.disable] | Not tested (cannot be switched off: two-step login is mandatory for all staff) |
| R141 | POST /admin/security/recovery-codes [admin.security.recovery-codes] | Pass |
| R142 | POST /admin/security/start [admin.security.start] | Pass |
| R143 | GET /admin/seo [admin.seo.index] | Pass |
| R144 | GET /admin/seo/{project} [admin.seo.show] | Pass |
| R145 | POST /admin/seo/{project}/audits [admin.seo.audit] | Pass |
| R146 | POST /admin/seo/{project}/reports [admin.seo.report] | Pass |
| R147 | POST /admin/seo/{project}/reports/{report}/publish [admin.seo.publish] | Pass |
| R148 | POST /admin/seo/{project}/tasks [admin.seo.task] | Pass |
| R149 | PUT /admin/seo/{project}/tasks/{task} [admin.seo.task-status] | Pass |
| R150 | POST /admin/servers/{server}/request-suspension [admin.servers.suspend] | Pass |
| R151 | POST /admin/services/{service}/access [admin.services.access] | Pass |
| R152 | POST /admin/services/{service}/access-status [admin.services.access-status] | Pass |
| R153 | POST /admin/services/{service}/action/{action} [admin.services.action] | Pass |
| R154 | POST /admin/services/{service}/assign-server [admin.services.assign] | Pass |
| R155 | POST /admin/services/{service}/delivered [admin.services.delivered] | Pass |
| R156 | POST /admin/services/{service}/deploy [admin.services.deploy] | Pass |
| R157 | POST /admin/services/{service}/domain [admin.services.domain] | Pass |
| R158 | GET /admin/services/{service}/reboot-status [admin.services.reboot-status] | Pass |
| R159 | POST /admin/services/{service}/reinstall [admin.services.reinstall] | Pass |
| R160 | POST /admin/services/{service}/reset [admin.services.reset] | Pass |
| R161 | POST /admin/services/{service}/setup [admin.services.setup] | Pass |
| R162 | GET /admin/settings [admin.settings.edit] | Pass |
| R163 | PUT /admin/settings [admin.settings.update] | Pass (failed as B20, fixed in the newest tree) |
| R164 | POST /admin/settings/invoice-number [admin.settings.invoice-number] | Pass |
| R165 | POST /admin/settings/recaptcha [admin.settings.recaptcha] | Pass |
| R166 | GET /admin/settings/staff-portal [admin.settings.staff-portal] | Pass |
| R167 | PUT /admin/settings/staff-portal [admin.settings.staff-portal.update] | Pass |
| R168 | GET /admin/settings/staff-portal/check [admin.settings.staff-portal.check] | Pass |
| R169 | POST /admin/settings/test-notification [admin.settings.test-notification] | Pass |
| R170 | POST /admin/settings/test-smtp [admin.settings.test-smtp] | Not tested (a real SMTP connection is out of bounds; only the permission check and the re-confirm step were tested) |
| R171 | POST /admin/settings/usdt-test [admin.settings.usdt-test] | Pass |
| R172 | GET /admin/staff [admin.staff.index] | Pass |
| R173 | POST /admin/staff [admin.staff.store] | Pass |
| R174 | POST /admin/staff/invitations [admin.staff.invite] | Pass |
| R175 | POST /admin/staff/invitations/{invitation}/revoke [admin.staff.invitations.revoke] | Pass |
| R176 | PUT /admin/staff/{user} [admin.staff.update] | Pass |
| R177 | GET /admin/staff/{user} [admin.staff.show] | Pass |
| R178 | POST /admin/staff/{user}/reactivate [admin.staff.reactivate] | Pass |
| R179 | POST /admin/staff/{user}/reset-access [admin.staff.reset-access] | Pass |
| R180 | POST /admin/staff/{user}/reset-mfa [admin.staff.reset-mfa] | Pass |
| R181 | POST /admin/staff/{user}/revoke-sessions [admin.staff.revoke-sessions] | Pass |
| R182 | POST /admin/staff/{user}/suspend [admin.staff.suspend] | Pass |
| R183 | GET /admin/tickets [admin.tickets.index] | Pass |
| R184 | GET /admin/tickets/{ticket} [admin.tickets.show] | Pass |
| R185 | POST /admin/tickets/{ticket}/assign [admin.tickets.assign] | Pass |
| R186 | GET /admin/tickets/{ticket}/attachments/{attachment} [admin.tickets.attachment] | Pass |
| R187 | POST /admin/tickets/{ticket}/escalate [admin.tickets.escalate] | Pass |
| R188 | POST /admin/tickets/{ticket}/priority [admin.tickets.priority] | Pass |
| R189 | POST /admin/tickets/{ticket}/reply [admin.tickets.reply] | Pass |
| R190 | POST /admin/tickets/{ticket}/status [admin.tickets.status] | Pass |
| R191 | POST /admin/tickets/{ticket}/transfer [admin.tickets.transfer] | Pass |
| R192 | GET /admin/usdt [admin.usdt.index] | Pass |
| R193 | POST /admin/usdt/{transfer}/approve [admin.usdt.approve] | Pass |
| R194 | POST /admin/usdt/{transfer}/reject [admin.usdt.reject] | Pass |
| R195 | GET /admin/users [admin.users.index] | Pass |
| R196 | POST /admin/users [admin.users.store] | Pass |
| R197 | GET /admin/users/{user} [admin.users.show] | Pass |
| R198 | POST /admin/users/{user}/email [admin.users.email] | Pass |
| R199 | POST /admin/users/{user}/impersonate [admin.users.impersonate] | Pass |
| R200 | GET /admin/wallet [admin.wallet.index] | Pass |
| R201 | POST /admin/wallet/add-funds [admin.wallet.add-funds] | Pass |
| R202 | POST /admin/wallet/adjust [admin.wallet.adjust] | Pass |
| R203 | GET /admin/wallet/customers [admin.wallet.customers] | Pass |
| R204 | POST /admin/wallet/topups/{topup}/approve [admin.wallet.approve] | Pass |
| R205 | POST /admin/wallet/topups/{topup}/reject [admin.wallet.reject] | Pass |

## Routes: staff

| ID | Feature / button | Result |
|---|---|---|
| R270 | GET /staff/{portal}/forgot-password [staff.password.request] | Pass |
| R271 | POST /staff/{portal}/forgot-password [staff.password.email] | Pass |
| R272 | GET /staff/{portal}/invitation/{token} [staff.invitation] | Pass |
| R273 | POST /staff/{portal}/invitation/{token} [staff.invitation.accept] | Pass |
| R274 | GET /staff/{portal}/login [staff.login] | Pass |
| R275 | POST /staff/{portal}/login [staff.login.store] | Pass |
| R276 | POST /staff/{portal}/reset-password [staff.password.update] | Pass |
| R277 | GET /staff/{portal}/reset-password/{token} [staff.password.reset] | Pass |
| R278 | GET /staff/{portal}/two-factor [staff.two-factor] | Pass |
| R279 | POST /staff/{portal}/two-factor [staff.two-factor.verify] | Pass |
| R280 | GET /staff/{portal}/verify-email [staff.verify-email] | Pass |
| R281 | POST /staff/{portal}/verify-email [staff.verify-email.verify] | Pass |
| R282 | POST /staff/{portal}/verify-email/resend [staff.verify-email.resend] | Pass (StaffPortalTest) |

## Forms and buttons in the views

| ID | Feature / button | Result |
|---|---|---|
| F001 | admin\confirm-access.blade.php:9 form | Pass |
| F002 | admin\confirm-access.blade.php:13 Confirm | Pass |
| F003 | admin\exports.blade.php:12 form | Pass |
| F004 | admin\exports.blade.php:21 Download CSV | Pass |
| F005 | admin\profile.blade.php:18 form | Pass |
| F006 | admin\profile.blade.php:20 Save name | Pass |
| F007 | admin\profile.blade.php:26 form | Pass |
| F008 | admin\profile.blade.php:32 Change password | Pass |
| F009 | admin\profile.blade.php:38 form Sign out other sessions | Pass |
| F010 | admin\security.blade.php:21 form | Pass |
| F011 | admin\security.blade.php:24 Generate new recovery codes | Pass |
| F012 | admin\security.blade.php:31 form | Not tested (see R140) |
| F013 | admin\security.blade.php:34 Turn off | Not tested (see R140) |
| F014 | admin\security.blade.php:44 form | Pass |
| F015 | admin\security.blade.php:47 Confirm and turn on | Pass |
| F016 | admin\security.blade.php:51 form Set up | Pass |
| F017 | admin\settings.blade.php:35 form | Pass |
| F018 | admin\settings.blade.php:37 ($canEdit) Save number | Pass |
| F019 | admin\settings.blade.php:59 form | Pass |
| F020 | admin\settings.blade.php:61 Send test | Pass |
| F021 | admin\settings.blade.php:64 form Test SMTP conn | Not tested (see R170) |
| F022 | admin\settings.blade.php:78 form | Pass |
| F023 | admin\settings.blade.php:82 | Pass |
| F024 | admin\settings.blade.php:85 form | Pass |
| F025 | admin\settings.blade.php:95 form Test saved add | Pass |
| F026 | admin\settings.blade.php:100 form | Pass |
| F027 | admin\settings.blade.php:131 ($canEdit) Save | Pass |
| F028 | admin\billing\index.blade.php:55 form | Pass |
| F029 | admin\billing\index.blade.php:57 Approve | Pass |
| F030 | admin\billing\index.blade.php:58 Reject | Pass |
| F031 | admin\billing\index.blade.php:68 form | Pass |
| F032 | admin\billing\index.blade.php:71 Search | Pass |
| F033 | admin\billing\index.blade.php:119 form Retry | Pass |
| F034 | admin\billing\ops.blade.php:32 form Run reconciliation now | Pass |
| F035 | admin\billing\show.blade.php:42 form | Pass |
| F036 | admin\billing\show.blade.php:45 form suspension_exempt ? 'unexempt' : 'exempt' } | Pass |
| F037 | admin\billing\show.blade.php:48 form | Pass |
| F038 | admin\billing\show.blade.php:51 Queue suspension | Pass |
| F039 | admin\billing\show.blade.php:55 form | Pass |
| F040 | admin\billing\show.blade.php:58 Confirm suspended | Pass |
| F041 | admin\billing\show.blade.php:59 form | Pass |
| F042 | admin\billing\show.blade.php:61 Suspend via adapter | Pass |
| F043 | admin\billing\show.blade.php:65 form | Pass |
| F044 | admin\billing\show.blade.php:66 form | Pass |
| F045 | admin\billing\show.blade.php:69 Confirm reactivated | Pass |
| F046 | admin\billing\show.blade.php:73 form | Pass |
| F047 | admin\billing\show.blade.php:76 Cancel subscription | Pass |
| F048 | admin\billing\show.blade.php:80 form | Pass |
| F049 | admin\billing\show.blade.php:83 Change agreed price | Pass |
| F050 | admin\billing\show.blade.php:108 form ($a->status === 'active' && $canEdit) ('DEL | Pass |
| F051 | admin\billing\show.blade.php:112 form | Pass |
| F052 | admin\billing\show.blade.php:116 Add add-on | Pass |
| F053 | admin\billing\show.blade.php:131 form Run renewal processing now | Pass |
| F054 | admin\invoices\show.blade.php:27 form | Pass |
| F055 | admin\invoices\show.blade.php:42 Save invoice | Pass |
| F056 | admin\leads\index.blade.php:16 form | Pass |
| F057 | admin\leads\index.blade.php:25 Filter | Pass |
| F058 | admin\leads\show.blade.php:34 form Link to | Pass |
| F059 | admin\leads\show.blade.php:52 form | Pass |
| F060 | admin\leads\show.blade.php:57 Save assignment | Pass |
| F061 | admin\leads\show.blade.php:62 form | Pass |
| F062 | admin\leads\show.blade.php:68 Save follow-up | Pass |
| F063 | admin\leads\show.blade.php:95 form | Pass |
| F064 | admin\leads\show.blade.php:98 Change status | Pass |
| F065 | admin\leads\show.blade.php:106 form | Pass |
| F066 | admin\leads\show.blade.php:107 user_id)>Convert to project | Pass |
| F067 | admin\leads\show.blade.php:123 form | Pass |
| F068 | admin\leads\show.blade.php:126 | Pass |
| F069 | admin\leads\show.blade.php:136 form | Pass |
| F070 | admin\leads\show.blade.php:142 Save (never shown to the customer) | Pass |
| F071 | admin\leads\show.blade.php:147 form | Pass |
| F072 | admin\leads\show.blade.php:150 Send request | Pass |
| F073 | admin\mcp\index.blade.php:23 form | Pass |
| F074 | admin\mcp\index.blade.php:25 | Pass |
| F075 | admin\mcp\index.blade.php:32 form | Pass |
| F076 | admin\mcp\index.blade.php:38 Filter | Pass |
| F077 | admin\mcp\index.blade.php:64 form | Pass |
| F078 | admin\mcp\index.blade.php:79 Create connector | Pass |
| F079 | admin\mcp\index.blade.php:87 form | Pass |
| F080 | admin\mcp\index.blade.php:92 Filter | Pass |
| F081 | admin\mcp\show.blade.php:36 form | Pass |
| F082 | admin\mcp\show.blade.php:38 Suspend | Pass |
| F083 | admin\mcp\show.blade.php:41 form Reactivate | Pass |
| F084 | admin\mcp\show.blade.php:43 form | Pass |
| F085 | admin\mcp\show.blade.php:44 form | Pass |
| F086 | admin\mcp\show.blade.php:46 Revoke | Pass |
| F087 | admin\mcp\show.blade.php:53 form | Pass |
| F088 | admin\mcp\show.blade.php:67 Save changes | Pass |
| F089 | admin\mcp\_token.blade.php:5 Copy | Not tested (script button, not clicked) |
| F090 | admin\orders\index.blade.php:7 form | Pass |
| F091 | admin\orders\index.blade.php:13 Filter | Pass |
| F092 | admin\orders\show.blade.php:21 form | Pass |
| F093 | admin\orders\show.blade.php:23 Assign | Pass |
| F094 | admin\orders\show.blade.php:35 form | Pass |
| F095 | admin\orders\show.blade.php:99 form | Pass |
| F096 | admin\orders\show.blade.php:145 ▶ &amp; deploy now | Pass |
| F097 | admin\orders\show.blade.php:147 | Pass |
| F098 | admin\orders\show.blade.php:177 ⏳ Installing… | Pass |
| F099 | admin\orders\show.blade.php:179 form | Pass |
| F100 | admin\orders\show.blade.php:180 ▶ | Pass |
| F101 | admin\orders\show.blade.php:184 form | Pass |
| F102 | admin\orders\show.blade.php:185 I installed it myself — mark delivered | Pass |
| F103 | admin\orders\show.blade.php:202 form | Pass |
| F104 | admin\orders\show.blade.php:203 Reset setup | Pass |
| F105 | admin\orders\show.blade.php:234 form | Pass |
| F106 | admin\orders\show.blade.php:235 | Pass |
| F107 | admin\orders\show.blade.php:239 form | Pass |
| F108 | admin\orders\show.blade.php:240 Suspend | Pass |
| F109 | admin\orders\show.blade.php:242 form | Pass |
| F110 | admin\orders\show.blade.php:243 Unsuspend | Pass |
| F111 | admin\orders\show.blade.php:250 form | Pass |
| F112 | admin\orders\show.blade.php:251 Delete app &amp; reinstall fresh | Pass |
| F113 | admin\orders\show.blade.php:302 form | Pass |
| F114 | admin\orders\show.blade.php:306 Record payment | Pass |
| F115 | admin\orders\show.blade.php:316 form | Pass |
| F116 | admin\orders\show.blade.php:317 Cancel order | Pass |
| F117 | admin\orders\show.blade.php:321 form @ | Pass |
| F118 | admin\orders\show.blade.php:322 Credit customer wallet Refunded at gateway (manual) | Pass |
| F119 | admin\orders\show.blade.php:325 form Wit | Pass |
| F120 | admin\orders\show.blade.php:335 form | Pass |
| F121 | admin\orders\show.blade.php:338 Add note | Pass |
| F122 | admin\orders\_ai_access.blade.php:40 form | Pass |
| F123 | admin\orders\_ai_access.blade.php:57 | Pass |
| F124 | admin\orders\_ai_access.blade.php:63 form | Pass |
| F125 | admin\orders\_ai_access.blade.php:65 status === 'active' ? 'admin-btn-danger' : '' }}" type="subm | Pass |
| F126 | admin\plans\form.blade.php:13 form exists ? route('admin.plans.update', $plan) : route('ad | Pass |
| F127 | admin\plans\form.blade.php:95 Save plan Cancel | Pass |
| F128 | admin\plans\index.blade.php:8 form | Pass |
| F129 | admin\plans\index.blade.php:12 Filter | Pass |
| F130 | admin\plans\index.blade.php:28 form ('DEL | Pass |
| F131 | admin\projects\index.blade.php:7 form | Pass |
| F132 | admin\projects\index.blade.php:11 Filter | Pass |
| F133 | admin\projects\show.blade.php:14 form | Pass |
| F134 | admin\projects\show.blade.php:19 Save | Pass |
| F135 | admin\projects\show.blade.php:26 form | Pass |
| F136 | admin\projects\show.blade.php:30 form | Pass |
| F137 | admin\projects\show.blade.php:42 form | Pass |
| F138 | admin\projects\show.blade.php:43 ($m->status === 'pending') Start | Pass |
| F139 | admin\projects\show.blade.php:45 Upload & request client approval | Pass |
| F140 | admin\projects\show.blade.php:51 form | Pass |
| F141 | admin\projects\show.blade.php:60 form Message to customer | Pass |
| F142 | admin\requests\show.blade.php:22 form | Pass |
| F143 | admin\requests\show.blade.php:25 | Pass |
| F144 | admin\resource\form.blade.php:16 form exists ? route('admin.resource.update', [$resource, $ro | Pass |
| F145 | admin\resource\form.blade.php:50 Save Cance | Pass |
| F146 | admin\resource\index.blade.php:13 form | Pass |
| F147 | admin\resource\index.blade.php:22 Filter | Pass |
| F148 | admin\resource\index.blade.php:50 form Retry | Pass |
| F149 | admin\resource\index.blade.php:54 form id]) }}" onsubmit="return confirm('Delete this record?' | Pass |
| F150 | admin\seo\show.blade.php:14 form | Pass |
| F151 | admin\seo\show.blade.php:18 Record audit | Pass |
| F152 | admin\seo\show.blade.php:25 form | Pass |
| F153 | admin\seo\show.blade.php:29 form | Pass |
| F154 | admin\seo\show.blade.php:34 ($project->seoReports as $r) ($r->published_at) | Pass |
| F155 | admin\seo\show.blade.php:36 form | Pass |
| F156 | admin\seo\show.blade.php:40 Upload report | Pass |
| F157 | admin\settings\staff-portal.blade.php:17 form | Pass |
| F158 | admin\settings\staff-portal.blade.php:30 Save changes | Pass |
| F159 | admin\staff\index.blade.php:53 form ($inv->status() === 'pending') | Pass |
| F160 | admin\staff\index.blade.php:64 form | Pass |
| F161 | admin\staff\index.blade.php:70 Send invitation | Pass |
| F162 | admin\staff\index.blade.php:76 form | Pass |
| F163 | admin\staff\index.blade.php:83 Create staff account | Pass |
| F164 | admin\staff\index.blade.php:105 form | Pass |
| F165 | admin\staff\index.blade.php:108 Save role | Pass |
| F166 | admin\staff\index.blade.php:111 form name }}?')"> | Pass |
| F167 | admin\staff\index.blade.php:126 form | Pass |
| F168 | admin\staff\index.blade.php:130 Create role | Pass |
| F169 | admin\staff\show.blade.php:30 form | Pass |
| F170 | admin\staff\show.blade.php:35 Save role &amp; access | Pass |
| F171 | admin\staff\show.blade.php:45 form | Pass |
| F172 | admin\staff\show.blade.php:47 Suspend | Pass |
| F173 | admin\staff\show.blade.php:50 form Reactivate | Pass |
| F174 | admin\staff\show.blade.php:52 form Sign out all sessions | Pass |
| F175 | admin\staff\show.blade.php:53 form | Pass |
| F176 | admin\staff\show.blade.php:56 Reset access | Pass |
| F177 | admin\staff\show.blade.php:59 form | Pass |
| F178 | admin\tickets\index.blade.php:12 form | Pass |
| F179 | admin\tickets\index.blade.php:24 Filter | Pass |
| F180 | admin\tickets\show.blade.php:23 form | Pass |
| F181 | admin\tickets\show.blade.php:25 Unassigned ($staff as $s) id }}" ($ticket->assigned_to === $ | Pass |
| F182 | admin\tickets\show.blade.php:26 form | Pass |
| F183 | admin\tickets\show.blade.php:28 ($departments as $d) id }}" > | Pass |
| F184 | admin\tickets\show.blade.php:31 form | Pass |
| F185 | admin\tickets\show.blade.php:33 ($statuses as $s) status === $s)> | Pass |
| F186 | admin\tickets\show.blade.php:34 form | Pass |
| F187 | admin\tickets\show.blade.php:36 ($priorities as $p) priority === $p)> | Pass |
| F188 | admin\tickets\show.blade.php:40 form | Pass |
| F189 | admin\tickets\show.blade.php:43 Escalate | Pass |
| F190 | admin\tickets\show.blade.php:61 form | Pass |
| F191 | admin\tickets\show.blade.php:65 Send | Pass |
| F192 | admin\usdt\index.blade.php:23 form | Pass |
| F193 | admin\usdt\index.blade.php:26 Approve | Pass |
| F194 | admin\usdt\index.blade.php:27 form | Pass |
| F195 | admin\usdt\index.blade.php:36 form | Not tested (script button, not clicked) |
| F196 | admin\users\index.blade.php:19 form | Pass |
| F197 | admin\users\index.blade.php:26 Create customer | Pass |
| F198 | admin\users\index.blade.php:38 form | Pass |
| F199 | admin\users\index.blade.php:46 Filter | Pass |
| F200 | admin\users\show.blade.php:30 form name }}? Read-only aur audit log mein | Pass |
| F201 | admin\users\show.blade.php:31 View as client | Pass |
| F202 | admin\users\show.blade.php:85 form | Pass |
| F203 | admin\users\show.blade.php:88 Save email | Pass |
| F204 | admin\wallet\index.blade.php:11 form | Pass |
| F205 | admin\wallet\index.blade.php:23 Add funds | Pass |
| F206 | admin\wallet\index.blade.php:39 form | Pass |
| F207 | admin\wallet\index.blade.php:43 Add funds | Pass |
| F208 | admin\wallet\index.blade.php:44 form | Pass |
| F209 | admin\wallet\index.blade.php:54 form | Pass |
| F210 | admin\wallet\index.blade.php:68 Record adjustment | Pass |
| F211 | admin\wallet\index.blade.php:74 form | Not tested (script button, not clicked) |
| F212 | admin\wallet\index.blade.php:82 form | Not tested (script button, not clicked) |
| F213 | components\auth-card.blade.php:10 form | Pass |
| F214 | components\auth-card.blade.php:59 | Pass |
| F215 | components\auth-card.blade.php:68 | Pass |
| F216 | components\auth-card.blade.php:74 Create account | Pass |
| F217 | components\auth-card.blade.php:82 form | Pass |
| F218 | components\auth-card.blade.php:88 Send reset link | Pass |
| F219 | components\auth-card.blade.php:96 form | Pass |
| F220 | components\auth-card.blade.php:105 | Pass |
| F221 | components\auth-card.blade.php:113 | Pass |
| F222 | components\auth-card.blade.php:118 Reset password | Pass |
| F223 | components\auth-card.blade.php:124 form | Pass |
| F224 | components\auth-card.blade.php:129 Verify email | Pass |
| F225 | components\auth-card.blade.php:131 form | Pass |
| F226 | components\auth-card.blade.php:133 Didn’t get it? Resend code | Pass |
| F227 | components\auth-card.blade.php:135 form | Pass |
| F228 | components\auth-card.blade.php:137 Use a different account | Pass |
| F229 | components\auth-card.blade.php:143 form | Pass |
| F230 | components\auth-card.blade.php:151 | Pass |
| F231 | components\auth-card.blade.php:157 Log in | Pass |
| F232 | components\plan-card.blade.php:132 form | Pass |
| F233 | components\plan-card.blade.php:147 Add to cart | Pass |
| F234 | components\plan-grid.blade.php:12 &larr; | Not tested (script button, not clicked) |
| F235 | components\plan-grid.blade.php:13 &rarr; | Not tested (script button, not clicked) |
| F236 | dashboard\ai-connectors.blade.php:17 Token | Not tested (script button, not clicked) |
| F237 | dashboard\ai-connectors.blade.php:43 form name) }}? The current token stops working i | Pass |
| F238 | dashboard\ai-connectors.blade.php:44 New token | Pass |
| F239 | dashboard\ai-connectors.blade.php:46 form name) }}? The AI app will lose access to your account.' | Pass |
| F240 | dashboard\ai-connectors.blade.php:47 Revoke | Pass |
| F241 | dashboard\ai-connectors.blade.php:63 form | Pass |
| F242 | dashboard\ai-connectors.blade.php:96 Create connector | Pass |
| F243 | dashboard\ai-connectors.blade.php:104 Endpoint | Pass |
| F244 | dashboard\keys.blade.php:19 form | Pass |
| F245 | dashboard\keys.blade.php:21 Remove | Pass |
| F246 | dashboard\keys.blade.php:35 form | Pass |
| F247 | dashboard\keys.blade.php:49 Save key | Pass |
| F248 | dashboard\order-show.blade.php:39 form Pay {{ \App\Support\Mo | Pass |
| F249 | dashboard\order-show.blade.php:41 Pay from wallet | Pass |
| F250 | dashboard\order-show.blade.php:62 form | Pass |
| F251 | dashboard\order-show.blade.php:66 Pay | Pass |
| F252 | dashboard\order-show.blade.php:115 form | Pass |
| F253 | dashboard\order-show.blade.php:117 Cancel order | Pass |
| F254 | dashboard\profile.blade.php:16 form | Pass |
| F255 | dashboard\profile.blade.php:28 Save details | Pass |
| F256 | dashboard\profile.blade.php:40 form | Pass |
| F257 | dashboard\profile.blade.php:53 Change password | Pass |
| F258 | dashboard\service-ai.blade.php:62 Base URL Copy | Not tested (script button, not clicked) |
| F259 | dashboard\service-ai.blade.php:64 Anthropic URL Copy | Not tested (script button, not clicked) |
| F260 | dashboard\service-ai.blade.php:68 Show | Not tested (script button, not clicked) |
| F261 | dashboard\service-ai.blade.php:69 Copy | Not tested (script button, not clicked) |
| F262 | dashboard\service-show.blade.php:58 form | Pass |
| F263 | dashboard\service-show.blade.php:59 | Pass |
| F264 | dashboard\service-show.blade.php:85 ($active && $srv) ip_address }}">Copy | Pass |
| F265 | dashboard\service-show.blade.php:181 | Pass |
| F266 | dashboard\service-show.blade.php:182 Copy | Pass |
| F267 | dashboard\service-show.blade.php:186 form | Pass |
| F268 | dashboard\service-show.blade.php:187 Approve my browser | Pass |
| F269 | dashboard\service-show.blade.php:212 Copy | Pass |
| F270 | dashboard\service-show.blade.php:221 Copy | Pass |
| F271 | dashboard\service-show.blade.php:263 Host / IP ip_address }}">Copy | Pass |
| F272 | dashboard\service-show.blade.php:264 Username ssh_user }}">Copy | Pass |
| F273 | dashboard\service-show.blade.php:268 Show | Pass |
| F274 | dashboard\service-show.blade.php:269 Copy | Pass |
| F275 | dashboard\service-show.blade.php:280 Copy | Pass |
| F276 | dashboard\service-show.blade.php:288 form | Pass |
| F277 | dashboard\service-show.blade.php:292 Show | Pass |
| F278 | dashboard\service-show.blade.php:296 Change password | Pass |
| F279 | dashboard\service-show.blade.php:299 form | Pass |
| F280 | dashboard\service-show.blade.php:300 Generate a strong password for me | Pass |
| F281 | dashboard\service-show.blade.php:323 form | Pass |
| F282 | dashboard\service-show.blade.php:324 {{ match ($key) { 'reboot' => $rebooting ? 'Rebooting…' : 'R | Pass |
| F283 | dashboard\service-show.blade.php:362 form | Pass |
| F284 | dashboard\service-show.blade.php:364 Save domain | Pass |
| F285 | dashboard\service-show.blade.php:370 form Verify domain | Not tested (see R252) |
| F286 | dashboard\service-show.blade.php:380 form | Pass |
| F287 | dashboard\service-show.blade.php:382 Delete everything and reinstall | Pass |
| F288 | dashboard\services.blade.php:24 form | Pass |
| F289 | dashboard\services.blade.php:28 Search | Pass |
| F290 | dashboard\subscription-show.blade.php:47 form | Pass |
| F291 | dashboard\subscription-show.blade.php:48 Keep my subscription (withdraw request) | Pass |
| F292 | dashboard\subscription-show.blade.php:55 form | Pass |
| F293 | dashboard\subscription-show.blade.php:63 Request cancellation | Pass |
| F294 | dashboard\usdt.blade.php:39 Exact amount USDT amountText() }}">Copy | Pass |
| F295 | dashboard\usdt.blade.php:40 Address address }}">Copy | Pass |
| F296 | dashboard\usdt.blade.php:54 form | Pass |
| F297 | dashboard\usdt.blade.php:56 | Pass |
| F298 | dashboard\wallet.blade.php:16 form | Pass |
| F299 | dashboard\wallet.blade.php:19 Continue | Pass |
| F300 | dashboard\wallet.blade.php:41 form | Pass |
| F301 | dashboard\wallet.blade.php:43 Search | Pass |
| F302 | dashboard\wallet.blade.php:52 displayId() }}" aria-label="Copy tra | Pass |
| F303 | dashboard\automation\show.blade.php:18 form | Pass |
| F304 | dashboard\automation\show.blade.php:19 form | Pass |
| F305 | dashboard\projects\show.blade.php:23 form | Pass |
| F306 | dashboard\projects\show.blade.php:25 Approve | Pass |
| F307 | dashboard\projects\show.blade.php:39 form | Pass |
| F308 | dashboard\projects\show.blade.php:40 Approve Decline | Pass |
| F309 | dashboard\projects\show.blade.php:51 form | Pass |
| F310 | dashboard\projects\show.blade.php:53 Send | Pass |
| F311 | dashboard\requests\create.blade.php:8 form | Pass |
| F312 | dashboard\requests\create.blade.php:28 | Pass |
| F313 | dashboard\requests\show.blade.php:15 form Accept quote | Pass |
| F314 | dashboard\requests\show.blade.php:16 form | Pass |
| F315 | dashboard\tickets\create.blade.php:8 form | Pass |
| F316 | dashboard\tickets\create.blade.php:22 Submit ticket | Pass |
| F317 | dashboard\tickets\show.blade.php:10 form Close ticket | Pass |
| F318 | dashboard\tickets\show.blade.php:25 form | Pass |
| F319 | dashboard\tickets\show.blade.php:29 Send reply | Pass |
| F320 | docs\_search.blade.php:3 form | Pass |
| F321 | docs\_search.blade.php:8 Search | Pass |
| F322 | layouts\admin.blade.php:25 | Not tested (script button, not clicked) |
| F323 | layouts\admin.blade.php:52 | Not tested (script button, not clicked) |
| F324 | layouts\admin.blade.php:53 | Not tested (script button, not clicked) |
| F325 | layouts\admin.blade.php:55 form | Pass |
| F326 | layouts\admin.blade.php:76 form Log out | Pass |
| F327 | layouts\admin.blade.php:82 (session('success')) | Pass |
| F328 | layouts\admin.blade.php:83 (session('error')) (session('error_order')) | Pass |
| F329 | layouts\admin.blade.php:84 ($errors->any()) &t | Pass |
| F330 | layouts\app.blade.php:35 | Pass |
| F331 | layouts\app.blade.php:78 form | Pass |
| F332 | layouts\app.blade.php:80 Log out | Pass |
| F333 | layouts\app.blade.php:85 | Pass |
| F334 | layouts\app.blade.php:117 form | Pass |
| F335 | layouts\app.blade.php:119 Log out | Pass |
| F336 | layouts\dashboard.blade.php:54 | Pass |
| F337 | layouts\dashboard.blade.php:86 | Pass |
| F338 | layouts\dashboard.blade.php:94 form | Pass |
| F339 | layouts\dashboard.blade.php:101 form You are viewing as () — read-only. | Not tested (script button, not clicked) |
| F340 | pages\ai-connectors.blade.php:97 Server Copy | Not tested (script button, not clicked) |
| F341 | pages\business-automation.blade.php:205 form | Pass |
| F342 | pages\business-automation.blade.php:314 Submit requirements | Pass |
| F343 | pages\cart.blade.php:33 form id) }}" data-loading-form> | Pass |
| F344 | pages\cart.blade.php:35 name }} from cart">Remove | Pass |
| F345 | pages\checkout.blade.php:8 form | Fail (open point, see docs/HANDOFF.md) |
| F346 | pages\checkout.blade.php:179 Place order | Fail (open point, see docs/HANDOFF.md) |
| F347 | pages\checkout.blade.php:182 Order unavailable | Fail (open point, see docs/HANDOFF.md) |
| F348 | pages\product.blade.php:103 Monthly | Pass |
| F349 | pages\product.blade.php:104 Yearly | Pass |
| F350 | partials\billing-form.blade.php:3 form | Pass |
| F351 | partials\billing-form.blade.php:38 Save billing details | Pass |
| F352 | partials\cookie-bar.blade.php:8 Reject all cookies | Pass |
| F353 | partials\cookie-bar.blade.php:9 Accept all cookies | Pass |
| F354 | partials\mcp-setup.blade.php:29 Copy | Not tested (script button, not clicked) |
| F355 | partials\mcp-setup.blade.php:36 Copy | Not tested (script button, not clicked) |
| F356 | partials\mcp-setup.blade.php:47 URL Copy | Not tested (script button, not clicked) |
| F357 | partials\mcp-setup.blade.php:52 Copy | Not tested (script button, not clicked) |
| F358 | partials\mcp-setup.blade.php:63 URL Copy | Not tested (script button, not clicked) |
| F359 | partials\mcp-setup.blade.php:72 Endpoint Copy | Not tested (script button, not clicked) |
| F360 | partials\mcp-setup.blade.php:73 Header Authorization: Bearer | Not tested (script button, not clicked) |
| F361 | partials\theme-toggle.blade.php:2 | Pass |
| F362 | partials\usdt-buttons.blade.php:4 form | Pass |
| F363 | partials\usdt-buttons.blade.php:11 {{ isset($order) ? 'Pay '.\App\Support\Money::inr($order->pa | Pass |
| F364 | staff\forgot-password.blade.php:6 form | Pass |
| F365 | staff\forgot-password.blade.php:11 Send reset link | Pass |
| F366 | staff\invitation.blade.php:6 form $token]) }}" data-loading-form> | Pass |
| F367 | staff\invitation.blade.php:12 Create my staff account | Pass |
| F368 | staff\login.blade.php:6 form | Pass |
| F369 | staff\login.blade.php:12 Sign in | Pass |
| F370 | staff\reset-password.blade.php:6 form | Pass |
| F371 | staff\reset-password.blade.php:14 Reset password | Pass |
| F372 | staff\two-factor.blade.php:6 form | Pass |
| F373 | staff\two-factor.blade.php:10 Verify | Pass |
| F374 | staff\verify-email.blade.php:7 form | Pass |
| F375 | staff\verify-email.blade.php:11 Verify and continue | Pass |
| F376 | staff\verify-email.blade.php:13 form Send a new code | Pass (StaffPortalTest) |
