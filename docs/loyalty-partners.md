# Loyalty partners: one points balance across systems

The drive-thru (and any other system of the company) shares Sufra's points
balance by the customer's phone. Sufra keeps the balance; the partner calls
it server to server.

## Connect

Admin → Marketing → **Loyalty partners** → *Connect a partner*: a name
(customers read "Points earned at <name>") and the brand whose points rules
apply. Sufra shows the address, the partner key and the secret **once**.
*New secret* rotates it; the toggle switches the partner off.

## Calls

`POST {address}/{action}` with a JSON body, money in minor units, phone in any
local or international form (normalised to E.164).

Headers:

- `X-Sufra-Partner: <partner key>`
- `X-Sufra-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the secret>`
  (refused when more than five minutes off)

`ref` is the partner's own order reference: the same call sent again changes
nothing and answers the same result.

| Action | Body | Answer (`data`) |
|---|---|---|
| `balance` | `phone`, `subtotal?` | `member`, `balance`, `point_value`, `min_redeem_points`, `max_redeem_points` (for that subtotal), `currency` |
| `earn` | `phone`, `ref`, `subtotal`, `name?` | `points`, `balance`; 201 the first time, 200 when repeated. A phone Sufra doesn't know gets an account. |
| `redeem` | `phone`, `ref`, `points`, `subtotal` | `points`, `discount`, `balance`; 422 when the phone is unknown or the points are over what the order allows |
| `reverse` | `ref`, `reason?` | `points` (signed change), `balance`: gives back what `ref` used, takes back what it earned |

Earn follows the brand's points per riyal and the customer's tier; redeem the
brand's point value, minimum and maximum share of the subtotal. A wrong key,
signature or time is a 401.
