# WhatsApp Cloud API setup

The platform talks to WhatsApp only through Meta's official **WhatsApp Cloud API**. Customers start
the conversation (a "Hi", a QR code, a click-to-WhatsApp ad), so ordering replies and the order
updates that follow inside the free service window cost nothing.

## 1. Meta app and number

1. In [Meta for Developers](https://developers.facebook.com/apps), create a **Business** app and add
   the **WhatsApp** product.
2. In **WhatsApp → API Setup**, add and verify the business phone number. Note its
   **Phone number ID** and the **WhatsApp Business Account ID**.
3. In **Business Settings → Users → System users**, create a system user, give it the app and the
   WhatsApp account with *full control*, and generate a **permanent token** with the
   `whatsapp_business_messaging` and `whatsapp_business_management` permissions.
4. In **App settings → Basic**, copy the **App secret** (it signs every webhook).

## 2. Connect it

**In the admin (recommended):** **Settings → Integrations → New provider**, channel *WhatsApp*. Enter
the phone number ID, the business account ID and the permanent token, save, then press **Check**: it
answers with the number and its verified name. Secrets are stored encrypted, reach the queue workers
without a restart, and replace the environment values below while the provider is in use. For sign-in
codes alone these three are enough; the app secret, verify token and webhook are for ordering by chat
and delivery statuses.

**Sign-in codes** has its own button beside Check. It creates the `otp_code` message in Arabic and
English, waits for Meta to approve it, sends a test code to your phone, and moves the codes to
WhatsApp only after you type that code in. Press it again to go back. On a demo site the seeded
accounts keep the fixed code and their numbers are never messaged; everybody else gets a code of
their own. Sign-in codes are paid messages: the WhatsApp account needs a payment method in Meta, or
Meta accepts them and never delivers.

**Or in the environment:**

```dotenv
WHATSAPP_DRIVER=cloud                      # log = write messages to the log (dev/test)
WHATSAPP_API_VERSION=v23.0
WHATSAPP_PHONE_NUMBER_ID=                  # from API Setup
WHATSAPP_BUSINESS_ACCOUNT_ID=              # WABA id, used by the template sync
WHATSAPP_ACCESS_TOKEN=                     # permanent system-user token
WHATSAPP_APP_SECRET=                       # App settings → Basic → App secret
WHATSAPP_VERIFY_TOKEN=                     # any long random string you choose
WHATSAPP_DISPLAY_NUMBER=+9665XXXXXXXX      # the number customers message (wa.me links, QR codes)
WHATSAPP_COMPANY_ID=                       # which company this number orders for (empty: the first)
WHATSAPP_DEFAULT_LOCALE=ar                 # reply language when a message has no letters
WHATSAPP_RATE_CURRENCY=SAR
OTP_DRIVER=whatsapp                        # sign-in codes by WhatsApp (log = written to the log)
# Optional price estimates per template, in minor units: WHATSAPP_RATE_UTILITY (4),
# WHATSAPP_RATE_AUTHENTICATION (4), WHATSAPP_RATE_MARKETING (17).
```

Never put secrets in the repository. Without an app secret every webhook POST is refused.

## 3. Webhook

In **WhatsApp → Configuration → Webhook**:

| Field | Value |
| --- | --- |
| Callback URL | `https://{your-api-host}/webhooks/whatsapp` |
| Verify token | the value of `WHATSAPP_VERIFY_TOKEN` |

Then **subscribe** to the `messages` field (it carries both inbound messages and delivery statuses).

- `GET /webhooks/whatsapp` answers Meta's `hub.challenge` handshake.
- `POST /webhooks/whatsapp` accepts only bodies whose `X-Hub-Signature-256` matches the app secret
  (HMAC-SHA256, constant-time compare), queues the work and answers 200 at once. Run a queue worker
  (Horizon) in production. Retries are safe: messages are deduplicated by id and statuses never move
  backwards.

## 4. What customers get

| Customer sends | Platform answers |
| --- | --- |
| "Hi", "مرحبا", or any first message | The brand menu: reply buttons for up to 3 brands, a list for more (10 at most), in their language |
| Taps a brand, or a QR code naming one | A **Start my order** button: a single-use link to `{APP_URL}/wa/{token}?b={brand}`, valid 30 minutes |
| `STOP`, `UNSUBSCRIBE`, `إيقاف` | Opt-out, confirmed once. Nothing else is sent to that number |
| `START`, `ابدأ` | Opt back in |

With a single active brand the menu is skipped. Other chatter re-sends the menu at most every 10 minutes.

**Ordering link.** The customer web app opens `/wa/{token}` and calls
`POST /api/v1/auth/whatsapp-link` with `{token, device_name, fcm_token?, platform?}`. The answer is
the same as `POST /api/v1/auth/otp/verify` plus `data.redirect` (`/b/{slug}` or `/`). 410 means the
link was used or expired, 422 a malformed request. The customer account is created the first time,
like OTP sign-in, and the phone counts as verified.

**QR codes and flyers.** Per-brand click-to-chat links carry the brand in the prefilled text as
`#b:{slug}`:

```
https://wa.me/9665XXXXXXXX?text=Hi%21%20I%E2%80%99d%20like%20to%20order%20%23b%3Aburger-house
```

`App\Domain\Notifications\WhatsApp\EntryLinks::url($brand, 'ar'|'en')` builds them.

**Service window.** 24 hours after the customer's last message, 72 hours after they arrive from a
click-to-WhatsApp ad. The notification router reads it through `ConversationWindow`.

## 5. Templates

Templates are created and approved in **WhatsApp Manager → Message templates**; the platform only
reads them, except `otp_code`, which the **Sign-in codes** button creates for you. **Notifications → WhatsApp templates** in the admin (HQ admins) lists them with status
and category, shows their components, has a **Sync from Meta** button, and lets HQ switch one off for
the platform. `php artisan whatsapp:sync-templates` runs daily at 03:15 from the scheduler once the
Business Account ID and access token are set; until then the scheduler skips it rather than logging
a nightly failure.

The router looks templates up by name, in the recipient's language (falling back to any approved
translation). Create these, in Arabic (`ar`) and English (`en`), with the body values in this order:

| Name | Category | Body values |
| --- | --- | --- |
| `order_status_update` | Utility | `{{1}}` order code, `{{2}}` status, `{{3}}` tracking link |
| `manager_alert` | Utility | `{{1}}` title, `{{2}}` details |
| `otp_code` | Authentication | `{{1}}` the code, repeated in the copy-code button (Meta writes the text) |
| `daily_summary` | Utility | `{{1}}` branch, `{{2}}` date, `{{3}}` orders, `{{4}}` revenue, `{{5}}` cancelled |

Paid template sends outside the service window stay off until HQ allows them per kind
(`notifications.paid_whatsapp_*` in Automation settings).

## 6. Costs

Every WhatsApp send is a row in `notification_logs`. Delivery statuses update it
(sent → delivered → read, or failed with Meta's reason and error code) and the webhook's `pricing`
object sets `cost_minor`: 0 when Meta does not bill (service window, free entry point), otherwise
`config('whatsapp.rates')` for the category. Ordering-entry replies are logged as free service
messages.

## 7. Testing with Meta's test number

Use the test number from **API Setup**, add your phone as a recipient, set the env above, expose the
API (for example with a tunnel) and register the webhook. Send "Hi" from your phone: you should get
the brand menu, then a working ordering link.
