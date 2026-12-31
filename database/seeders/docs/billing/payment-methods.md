---
title: Payment Methods
excerpt: Which payment methods are available, how payments are confirmed, and what to do if a payment looks stuck.
order: 3
---
## Available methods

Checkout lists only the payment methods that are switched on at the time you order. The methods DeveloperJet supports are:

| Method | What it covers | GST |
| --- | --- | --- |
| **Razorpay** | UPI, cards and netbanking | 18% GST is added |
| **Wallet balance** | Funds already in your DeveloperJet wallet | No GST |
| **USDT** (only when it is switched on) | USDT on the TRC20 or BEP20 network | 18% GST is added to an order; none on money added to the wallet |

The **Review** panel at checkout shows the total for the method you pick. If no online method is enabled, checkout tells you so; you can pay from your wallet or place the order and pay later.

## Paying with the wallet

- Choose **Wallet balance** at checkout. It can be selected when your balance covers the whole order.
- The order is paid immediately and no GST is added.
- To top up first, see [Invoices and wallet](/docs/invoices-and-wallet).

An unpaid order can also be paid from the wallet later: open it in **Dashboard → Orders** and pay with your wallet balance.

## Paying with USDT

This is available only when a USDT button is shown.

1. Choose the network: **TRC20** or **BEP20**.
2. Send **exactly** the amount shown, on that network, to the address shown. The amount is unique to your request, so do not round it.
3. The page updates by itself when the network has confirmed the transfer.

> **Warning:** Send only USDT, and only on the network you chose. If you send a different amount, our team checks it before anything is credited. A transaction ID alone never confirms a payment.

## How a payment is confirmed

1. You complete payment in the payment window.
2. Our server verifies the payment directly — using the gateway's signature and, where available, its webhook.
3. Only then does the order change to **Paid** and the invoice get issued.

Returning to the website from the payment page is never enough on its own to mark an order paid. This protects you and us from tampered or incomplete payments.

> **Note:** A background job reconciles captured payments every 15 minutes, so a payment that was captured but not confirmed in your browser is still picked up.

## Security

- DeveloperJet does not store your card number, UPI PIN or bank password. They are entered on the payment provider's page.
- DeveloperJet does not charge saved payment details automatically. Renewals are paid by you. See [Billing and renewals](/docs/billing-and-renewals).

## Troubleshooting

- **Money was debited but the order says Pending payment.** Wait 15–30 minutes for reconciliation. If it still has not changed, open a **Billing** ticket with the order number and the payment reference (UTR / payment ID). Do not pay a second time.
- **The payment window closed.** Open the order in **Dashboard → Orders** and press **Pay** again.
- **The payment failed.** Nothing is charged for a failed payment. Try again or use another method; if your bank shows a debit, it is normally reversed by the bank.
