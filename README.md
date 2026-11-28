# Hostín – prodej vstupenek

A lightweight WordPress plugin for selling tickets to municipal events on [hostin.cz](https://hostin.cz),
built first for the **Obecní ples 2027** (13 Feb 2027, 19:00, ~130 guests).

The whole interface (public pages, e-mails, admin) is in Czech.

## Features

| Area | What it does |
|---|---|
| **Ordering** | Public order form via shortcode. One buyer orders 1–N tickets (limit per order configurable, default 12). Optional guest names, free-text seating preference, GDPR consent, honeypot + rate limiting. Overselling is prevented by a database lock. |
| **Payments** | **QR Platba** (Czech SPD QR code) + bank transfer with a variable symbol, and/or **card via Stripe Checkout**. Unpaid orders are held for 5 days (configurable), a reminder is sent 24 h before expiry, then the reservation expires automatically and seats are released. |
| **Tickets** | Each guest gets an individual ticket: sequential number (usable for the raffle/tombola), unique code and a signed QR code. Sent by e-mail after payment and available online/printable. |
| **E-mails** | Order received (payment details + QR Platba), payment reminder, tickets, expiry, cancellation; copy to the organizer. Sent from `akce@hostin.cz`. |
| **Admin** | Dashboard (sold / pending / free / revenue / checked in), open/close sales with one click, order list with search & filters, order detail (mark as paid, resend e-mail, extend deadline, cancel, edit guest names), manual orders (e.g. cash at the office), CSV export, GDPR anonymisation after the event. |
| **Seating** | Drag & drop planner: guests (or whole orders) onto tables, seating wishes shown next to each order, table capacity warnings, printable plan by table and printable alphabetical guest list. |
| **Check-in** | Mobile web page at `/vstup/` – scans the QR code with the phone camera, shows **VSTUP POVOLEN / JIŽ ODBAVENO / NEZAPLACENO / NEPLATNÁ** with the guest name and a large **table number**, progress of the group ("odbaveno 2 z 4"). Search by name/number as a fallback. Several phones can scan at once. |
| **Offline backup** | The check-in page keeps the guest list on the phone; if the connection drops, it keeps validating locally and syncs the check-ins once online again. Plus a printed guest list as the last resort. |

## Installation

1. Download `hostin-shop.zip`:
   - from the latest [GitHub Actions run](../../actions) (artifact **hostin-shop**), or
   - from a GitHub Release (push a tag `v0.1.0` to create one), or
   - build locally: `bin/build.sh` (needs PHP ≥ 7.4, Composer, zip) → `build/hostin-shop.zip`.
2. WordPress → **Pluginy → Instalace pluginů → Nahrát plugin** → upload the ZIP → **Aktivovat**.
3. Requirements: WordPress ≥ 6.0, PHP ≥ 7.4 with GD, MySQL/MariaDB, HTTPS (needed for the camera on the check-in page).

> Do not use GitHub's "Download ZIP" button – that archive lacks the `vendor/` folder.

## Setup checklist (before opening sales)

1. **E-mail delivery** – install an SMTP plugin (e.g. *WP Mail SMTP* or *FluentSMTP*) and send through the
   `akce@hostin.cz` mailbox on Blueboard. Check that the domain has SPF/DKIM so e-mails don't end up in spam.
   Send yourself a test order.
2. **Vstupenky → Nastavení**
   - bank account (Czech format `123456789/0800` or IBAN – the page shows the computed IBAN as a check),
   - sender and organizer e-mail, contact text, link to the privacy policy page,
   - Stripe (optional, see below).
3. **Vstupenky → Akce a prodej** – the "Obecní ples 2027" event is pre-created on activation (130 seats, max 12 per
   order, 5-day hold). Fill in the **price** and **venue**, then save.
4. Create a WordPress page (e.g. *Ples 2027 – vstupenky*) containing the shortcode

   ```
   [hostin_vstupenky akce="1"]
   ```

   Links in e-mails (order page, tickets) point to this page. It is detected automatically; you can also
   pick it as **Stránka s prodejem** in the event settings.
   If you use a caching plugin, exclude this page from caching.
5. **Vstupenky → Zasedací pořádek** – create the tables (e.g. 13 tables × 10 seats).
6. Create accounts for the people at the entrance: **Uživatelé → Přidat nového**, role
   **Pořadatel – odbavení vstupenek**. They can only use the check-in page and are sent there after login.
7. Place a test order end-to-end (both payment methods), then cancel it.
8. Open sales: **Vstupenky → Objednávky → Otevřít prodej**.

### Stripe (card payments)

1. Stripe Dashboard → Developers → API keys → create a **restricted key** with *Checkout Sessions: Write*
   (or use the secret key). Paste it into Settings.
2. Developers → Webhooks → add endpoint `https://hostin.cz/wp-json/hostin-shop/v1/stripe-webhook`
   with events `checkout.session.completed` and `checkout.session.async_payment_succeeded`.
   Paste the signing secret (`whsec_…`) into Settings.
3. Test with `sk_test_…` keys first (card `4242 4242 4242 4242`), then switch to live keys.

Card payments are confirmed instantly (webhook, plus a check when the customer returns from Stripe).
Refunds are done in the Stripe Dashboard.

## Day-to-day

- **Bank transfers** are matched manually: find the order by its variable symbol (search box) and click
  **Označit jako zaplacené** – the customer receives the tickets automatically.
- Unpaid orders expire automatically after 5 days. If a payment arrives late, open the expired order and mark it
  as paid; its tickets are reactivated (watch the remaining capacity).
- Tickets sold in person: **Nová objednávka** (payment "hotově", marked as paid, e-mail optional).
- WordPress cron runs on page visits. For reliable hourly expiry, ask Blueboard to call `wp-cron.php` from a
  real cron job (optional).

## Event night

1. During the afternoon: finish the seating plan, print **Tisk seznamu hostů** (backup) and **Tisk podle stolů**.
2. Each organizer logs in on their phone and opens `https://hostin.cz/vstup/` **while online** – the guest list is
   downloaded to the phone (footer shows "Seznam: hh:mm (N vstupenek)").
3. Tap **Spustit kameru**, scan tickets. Green = let in and tell the table number; orange = already used / unpaid
   (option **Přesto vpustit** for unpaid, e.g. paying cash at the door – mark the order as paid later);
   red = invalid / cancelled / other event.
4. No camera or damaged ticket → tab **Hledat hosta** (name, ticket no., order no.) or type the code.
5. If the connection drops, the header shows **OFFLINE** – keep scanning; check-ins are synced automatically when
   the connection returns (don't close the page while "čeká na synchronizaci" is shown).

## After the event

**Akce a prodej → (event) → Anonymizovat** erases names, e-mails and phone numbers of all orders of the event
(keeps order numbers and totals). Do this once accounting no longer needs the data.

## Development

```
composer install
vendor/bin/phpunit
bin/build.sh
```

```
hostin-shop.php        bootstrap
includes/              PHP classes (namespace HostinShop, PSR-4)
  Install.php          DB schema (wp_hs_events, wp_hs_tables, wp_hs_orders, wp_hs_tickets), roles, seed
  Orders.php           create (with GET_LOCK capacity guard), pay, cancel, expire
  Tickets.php          per-guest tickets, table assignment, atomic check-in
  PaymentQr.php        Czech account → IBAN, SPD "QR Platba" payload        (unit tested)
  TicketCode.php       ticket codes + HMAC-signed QR payload                (unit tested)
  Stripe.php           Checkout Session + webhook signature verification    (unit tested)
  Rest.php             /wp-json/hostin-shop/v1/… (check-in, seating, Stripe webhook)
  Frontend.php         [hostin_vstupenky] shortcode, order page
  CheckinPage.php      /vstup/ stand-alone check-in screen
  Admin/Admin.php      wp-admin pages and form handlers
templates/             public pages, e-mails, admin screens, check-in
assets/                CSS/JS; vendor/jsQR.js (Apache-2.0) as QR decoder fallback for iOS Safari
```

Plugin data is kept when the plugin is deactivated or deleted.
