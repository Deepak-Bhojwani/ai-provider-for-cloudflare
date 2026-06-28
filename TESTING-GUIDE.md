# Testing Guide — AI Provider for Cloudflare

This guide explains, step by step, how to get the two Cloudflare credentials the
plugin needs (an **API token** and an **account ID**), where to put them, and how
to run a live smoke test in WordPress.

> Cloudflare needs **two** values because its API URL embeds your account ID:
> `https://api.cloudflare.com/client/v4/accounts/{ACCOUNT_ID}/ai/...`

---

## Part A — Create a free Cloudflare account (skip if you have one)

1. Go to <https://dash.cloudflare.com/sign-up>.
2. Sign up with an email + password and verify your email.
3. You do **not** need to add a domain or a payment method to use Workers AI's
   free daily allocation.

---

## Part B — Open Workers AI and the "Use REST API" panel

1. Sign in at <https://dash.cloudflare.com>.
2. In the left sidebar, click **AI** → **Workers AI**.
   (Direct link: <https://dash.cloudflare.com/?to=/:account/ai/workers-ai>)
3. On the Workers AI page, click the **Use REST API** button (top right).
   This panel is where both values live.

---

## Part C — Get your Account ID

Your **account ID** is a 32-character hex string (for example
`a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6`). You can find it in any of these places:

- On the **Use REST API** panel, it is shown next to the example URL/curl command.
- On the Workers AI overview page, in the right-hand **Account details** box.
- In the browser address bar — the dashboard URL looks like
  `https://dash.cloudflare.com/<this-is-your-account-id>/...`.

Copy it. The account ID is **not a secret** (it appears in every request URL), but
it is required.

---

## Part D — Create a Workers AI API token

1. Still on the **Use REST API** panel, click **Create a Workers AI API Token**.
   (This pre-selects the correct permissions for you.)
   - If you create it manually instead, go to **My Profile → API Tokens →
     Create Token → Create Custom Token**, and add **both** of these permissions:
     - `Account` → **Workers AI** → **Read**
     - `Account` → **Workers AI** → **Edit**
2. Leave the account resource set to your account.
3. Click **Continue to summary**, then **Create Token**.
4. **Copy the token now** — Cloudflare shows it only once. It is a long random
   string (it does **not** have a fixed prefix like some other providers).

If you ever lose it, just create a new one and delete the old one.

---

## Part E — Give WordPress both values

The account ID and token can be provided two ways. Pick one.

### Option 1 — Combined in the API key field (recommended, no file editing)

On the AI provider/connector screen, in the **Cloudflare** API key field, paste the
account ID and token joined by a colon:

```
account-id:api-token
```

For example: `0123456789abcdef0123456789abcdef:cfut_xxxx...xxxx`.

The plugin splits on the first colon (account IDs are 32-character hex strings),
uses the left part for the request URL and the right part as the Bearer token.

### Option 2 — Constants in `wp-config.php`

Put the token in the key and the account ID in a constant (above
`/* That's all, stop editing! */`):

```php
define( 'CLOUDFLARE_API_KEY', 'paste-your-workers-ai-api-token-here' );
define( 'CLOUDFLARE_ACCOUNT_ID', 'paste-your-account-id-here' );
```

You can also use server environment variables of the same names.

Notes:
- Keep the **token** out of version control (and out of the wp.org SVN). The
  account ID is not secret.
- If the account ID is wrong or missing, the Cloudflare provider simply shows as
  unavailable on the connector screen (no models load) — that is your signal to
  fix it.

---

## Part F — Run a live smoke test

**Prerequisites:** WordPress 7.0 (or 6.9 with the WordPress AI plugin / the
`wordpress/php-ai-client` package), this plugin active, and the two constants set.

### Quickest: a tiny mu-plugin or snippet

Drop this into a snippet plugin (or `wp-content/mu-plugins/cf-smoke.php`) and load
any admin page once, then remove it:

```php
<?php
use WordPress\AiClient\AiClient;

add_action('admin_init', function () {
    if (!isset($_GET['cf_smoke'])) {
        return;
    }

    // 1) Provider should be available once both credentials are set.
    $available = AiClient::isProviderConfigured('cloudflare');
    error_log('[CF] provider configured: ' . var_export($available, true));

    // 2) Text generation.
    $text = AiClient::prompt('Write a one-sentence hello for a blog.')
        ->usingProvider('cloudflare')
        ->generateTextResult()
        ->toText();
    error_log('[CF] text: ' . $text);

    // 3) Image generation (FLUX schnell). Returns an inline image file.
    $image = AiClient::prompt('A watercolor fox sitting in autumn leaves')
        ->usingProvider('cloudflare')
        ->usingModel('@cf/black-forest-labs/flux-1-schnell')
        ->generateImageResult();
    error_log('[CF] image candidates: ' . count($image->getCandidates()));

    wp_die('Cloudflare smoke test done — check your debug.log.');
});
```

Then visit `wp-admin/?cf_smoke=1` and check `wp-content/debug.log`
(enable `WP_DEBUG` and `WP_DEBUG_LOG` in `wp-config.php` first). You should see the
provider report `true`, a one-sentence text result, and `image candidates: 1`.

> Method names on `AiClient` may vary slightly by SDK version; if
> `isProviderConfigured()` is not available in your version, skip step 1 — a
> successful step 2 already proves the credentials and provider work.

### Or test through whatever consumes the AI Client

If you use the AI Client through another plugin (e.g. a field/content generator),
just pick the **Cloudflare** provider in its model picker and generate. The model
list is fetched live from your account, so only models you can actually call appear.

---

## Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| Admin notice: "needs your Cloudflare account ID" | `CLOUDFLARE_ACCOUNT_ID` not defined | Add the constant (Part E). |
| Provider missing / "unavailable" | Token invalid or under-scoped, or wrong account ID | Recreate the token with **Read + Edit**; re-check the account ID. |
| `401` / `403` errors | Token lacks Workers AI permission | Recreate the token from the **Use REST API** panel. |
| `404` errors | Wrong account ID, or a model not on your account | Verify the account ID; pick another model. |
| `429` errors | Free daily Neuron allocation used up | Wait for the daily reset, or upgrade to Workers Paid. |
| Image request times out | Cold start / slow generation | The plugin already raises the timeout to 60s; retry once. |

---

## Free tier

Cloudflare Workers AI includes a free **10,000 Neurons/day** allocation on the free
plan (Neurons measure GPU compute per request). That is enough for plenty of text
and a number of images per day. Beyond it, you need the Workers Paid plan
(billed at $0.011 per 1,000 Neurons). See
<https://developers.cloudflare.com/workers-ai/platform/pricing/>.
