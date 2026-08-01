# Master Plan — "AI Provider for Cloudflare"

> A WordPress.org-bound provider plugin for the PHP AI Client SDK, modeled 1:1 on
> the shipped `ai-provider-for-nvidia` plugin in this repo (which itself mirrors
> the official `ai-provider-for-anthropic` / `-google` / `-openai`). Free
> Cloudflare Workers AI keys (from https://dash.cloudflare.com → AI → Workers AI)
> work across 100+ hosted models with a free daily allocation.
>
> Author: Deepak Bhojwani — https://github.com/Deepak-Bhojwani
> Plugin site: https://aiacfpro.online

---

## 0. The one critical finding (read this first)

Like the NVIDIA plugin, this is a **thin "provider" adapter** for the **PHP AI
Client SDK** (`WordPress\AiClient\…`, shipped by WordPress 7.0 core / the
WordPress **AI** plugin). It contains **no business logic and no vendored SDK** —
only Cloudflare-specific glue, registered on the `init` hook.

**The decisive good news:** Cloudflare Workers AI exposes an **OpenAI
*Chat Completions*-compatible** endpoint — exactly the shape the
`NvidiaTextGenerationModel` already targets. So **the hardest file in the NVIDIA
build (the text-generation model) ports almost verbatim.**

**The decisive hard news — the one real architectural difference:** Cloudflare's
base URL **embeds the account ID**, so this provider needs **TWO** pieces of
config, not one:

| Provider          | Base URL                                                          | Config needed                         |
|-------------------|------------------------------------------------------------------|---------------------------------------|
| NVIDIA (shipped)  | `integrate.api.nvidia.com/v1` (fixed)                            | `NVIDIA_API_KEY` only                 |
| **Cloudflare**    | `api.cloudflare.com/client/v4/accounts/{ACCOUNT_ID}/ai/v1`       | `CLOUDFLARE_API_KEY` **+** account ID |

The SDK's provider model assumes a single API-key env var. We solve the second
value with a **`CLOUDFLARE_ACCOUNT_ID` constant/env var** that the Provider reads
to build a **dynamic base URL** (§3.3). This is the single most important design
decision and the main thing that is *not* a copy-paste from NVIDIA.

| Capability        | Cloudflare endpoint                                                          | Schema                              |
|-------------------|------------------------------------------------------------------------------|-------------------------------------|
| Text (chat)       | `POST …/ai/v1/chat/completions` (OpenAI-compatible)                          | OpenAI Chat Completions — **copy NVIDIA** |
| Model directory   | `GET …/ai/models/search`                                                     | `{result:[{name,task,…}], success}` — **new parser** |
| Image (FLUX)      | `POST …/ai/run/@cf/black-forest-labs/flux-1-schnell`                         | `{prompt,steps,seed}` → `{result:{image: base64}}` |
| Embeddings (opt.) | `POST …/ai/v1/embeddings` (OpenAI-compatible)                                | OpenAI embeddings (v1.1, see §22)    |

> **Two distinct text APIs — pick the right one.** Cloudflare exposes the *native*
> `…/ai/run/{model}` endpoint (body `{prompt|messages}` → `{result:{response},
> success, errors, messages}`) **and** the *OpenAI-compatible* `…/ai/v1/chat/completions`
> endpoint (→ `{choices:[{message}], usage}`). The "Get started" docs show the native
> one, but **we use the OpenAI-compatible `/ai/v1/chat/completions`** so the text model
> ports straight from NVIDIA. Image generation, however, has **no** OpenAI-compatible
> route — it must use the native `…/ai/run/{model}` endpoint, so image responses come
> wrapped as `{result:{image: <base64>}}`, not a bare `{image}` (corrected below).

**Recommendation:** copy the entire NVIDIA plugin folder, rename
`Nvidia*`→`Cloudflare*` and `nvidia`→`cloudflare`, then make four targeted
changes: (1) dynamic account-ID base URL, (2) model-directory parser for
`models/search`, (3) FLUX image schema `{image}` instead of `{artifacts[].base64}`,
(4) account-ID-missing handling. Everything else (bootstrap, autoload, admin
notice, i18n, dev tooling, dist packaging) is a mechanical rename.

---

## 1. Plugin identity & metadata

| Field             | Value                                                            |
|-------------------|-----------------------------------------------------------------|
| Plugin Name       | AI Provider for Cloudflare                                       |
| Slug / folder     | `ai-provider-for-cloudflare`                                     |
| Text Domain       | `ai-provider-for-cloudflare`                                     |
| Namespace         | `WordPress\CloudflareAiProvider`                                 |
| Provider ID       | `cloudflare`                                                     |
| API key env/const | `CLOUDFLARE_API_KEY` (a Workers AI API **token**)               |
| Account ID env    | `CLOUDFLARE_ACCOUNT_ID` (required — see §3.3)                   |
| Bootstrap file    | `ai-provider-for-cloudflare.php`                                 |
| Author            | Deepak Bhojwani                                                  |
| Author URI        | `https://github.com/Deepak-Bhojwani`                            |
| Plugin URI        | `https://aiacfpro.online`                                       |
| License           | GPL-2.0-or-later                                                 |
| Requires at least | 6.9                                                             |
| Tested up to      | 7.0                                                            |
| Requires PHP      | 7.4                                                            |
| Get-API-key URL   | `https://dash.cloudflare.com/?to=/:account/ai/workers-ai`      |

**Trademark decision:** keep "AI Provider for Cloudflare" to mirror the official
naming pattern and the accepted precedent `ai-provider-for-groq`. "Cloudflare"
appears only after the connector `for`, which satisfies wp.org Guideline 17. Add
the disclaimer in `readme.txt` and the main file header:

> "Cloudflare and Workers AI are trademarks of Cloudflare, Inc. This plugin is an
> independent integration and is not affiliated with, endorsed by, or sponsored
> by Cloudflare, Inc."

Use a **neutral, original icon/banner** — do NOT ship Cloudflare's orange cloud
logo in the listing assets (trademark risk, §19/§21). A simple in-plugin
`assets/images/cloudflare.svg` provider mark is lower risk but still review-sensitive;
prefer a generic/original glyph over the official logo.

---

## 2. File structure (identical layout to ai-provider-for-nvidia)

```
ai-provider-for-cloudflare/
├── ai-provider-for-cloudflare.php        # Bootstrap: autoload + register on init + admin notice
├── readme.txt                            # wp.org readme (+ external-services + trademark + account-ID setup)
├── README.md                             # GitHub-style readme
├── LICENSE                               # GPL-2.0-or-later (copy verbatim)
├── uninstall.php                         # no-op / clean-by-design (copy)
├── assets/
│   └── images/
│       └── cloudflare.svg                # Provider logo (neutral mark)
├── languages/
│   └── ai-provider-for-cloudflare.pot
└── src/
    ├── autoload.php                      # PSR-4, prefix WordPress\CloudflareAiProvider\
    ├── Provider/
    │   └── CloudflareProvider.php        # dynamic account-ID base URL
    ├── Metadata/
    │   └── CloudflareModelMetadataDirectory.php   # parses /ai/models/search
    └── Models/
        ├── CloudflareTextGenerationModel.php      # Chat Completions (port NVIDIA ~1:1)
        └── CloudflareImageGenerationModel.php     # FLUX {image} base64
```

Dev/CI files mirror NVIDIA's and are excluded from the dist zip via `.distignore`:
`composer.json`, `composer.lock`, `phpcs.xml.dist`, `phpstan.neon.dist`,
`phpunit.xml.dist`, `tests/`, `.github/`, `.wordpress-org/`, `MASTER-PLAN.md`,
`TESTING-GUIDE.md`, `README.md`.

---

## 3. File-by-file specification (deltas vs. the NVIDIA plugin)

### 3.1 `ai-provider-for-cloudflare.php` (bootstrap)
Copy `ai-provider-for-nvidia.php` 1:1, swapping namespace, `use`, function prefix,
text domain, constants (`ai_provider_for_cloudflare_*`), header block per §1, and
the admin-notice copy. **Add a second admin notice** (or extend the existing one):
when the SDK is present but `CLOUDFLARE_ACCOUNT_ID` is undefined, tell the admin to
define it — Cloudflare cannot work without it (§3.3 / §15).

### 3.2 `src/autoload.php`
Copy NVIDIA's; change `$prefix = 'WordPress\\CloudflareAiProvider\\';`.

### 3.3 `src/Provider/CloudflareProvider.php` — **the key change**
Copy `NvidiaProvider.php`, then:

- **Dynamic base URL.** Replace the fixed `integrate.api.nvidia.com/v1` with a
  resolver that reads the account ID:
  ```php
  private static function accountId(): string
  {
      if (defined('CLOUDFLARE_ACCOUNT_ID')) {
          return (string) constant('CLOUDFLARE_ACCOUNT_ID');
      }
      $env = getenv('CLOUDFLARE_ACCOUNT_ID');
      return is_string($env) ? $env : '';
  }

  public static function baseUrl(): string
  {
      return 'https://api.cloudflare.com/client/v4/accounts/'
          . rawurlencode(self::accountId()) . '/ai';
  }
  ```
  Chat/embeddings live under `…/ai/v1/...`; image gen lives under `…/ai/run/{model}`.
  Provide two URL helpers: `url('v1/chat/completions')` and `runUrl($modelId)`.
- **`createProviderAvailability()`** — keep `ListModelsApiBasedProviderAvailability`,
  but it must point at `…/ai/models/search` (or a cheap GET). **If the account ID is
  empty, report unavailable** (don't even attempt the call). This makes a missing
  account ID surface cleanly as "provider unavailable" plus the §15 admin notice.
- **`createModel()`** routes `isTextGeneration()` → `CloudflareTextGenerationModel`,
  `isImageGeneration()` → `CloudflareImageGenerationModel`; throw `RuntimeException`
  otherwise (mirror NVIDIA).
- **`createProviderMetadata()`**: id `cloudflare`, name `Cloudflare Workers AI`,
  `ProviderTypeEnum::cloud()`, get-key URL per §1, `RequestAuthenticationMethod::apiKey()`;
  description `__('Text generation with Cloudflare Workers AI models (Llama, Mistral, Gemma, Qwen) and image generation with FLUX.', 'ai-provider-for-cloudflare')`;
  logo `…/assets/images/cloudflare.svg`.
- Keep the scoped `// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped`
  comment exactly as NVIDIA carries it.

### 3.4 `src/Metadata/CloudflareModelMetadataDirectory.php` — new parser
The directory source is **`GET …/ai/models/search`**, NOT `/v1/models`. Response:
```json
{ "success": true, "result": [
  { "name": "@cf/meta/llama-3.1-8b-instruct", "task": { "name": "Text Generation" }, "description": "..." },
  { "name": "@cf/black-forest-labs/flux-1-schnell", "task": { "name": "Text-to-Image" } }
] }
```
- `createRequest()` → GET `CloudflareProvider::url('models/search')` (note: the
  `models/search` path hangs off `…/ai/`, not `…/ai/v1/`).
- `parseResponseToModelMetadataList()` reads `result[]`, uses `name` as the model ID,
  and **routes by `task.name`**:
  - `Text Generation` → textGeneration + chatHistory capabilities, the standard
    options set (systemInstruction, maxTokens, temperature, topP, stopSequences,
    presence/frequencyPenalty, JSON output, functionDeclarations, customOptions).
  - `Text-to-Image` → image-generation capability + image options (copy NVIDIA's
    `imageCapabilities`/`imageOptions`: candidateCount, outputMimeType, orientations,
    aspect ratios).
  - Other tasks (`Embeddings`, `Speech Recognition`, `Translation`, …) → skip in v1.
- **Curation decision (differs from NVIDIA):** Cloudflare's `models/search` is
  **account-accurate** — it returns what the account can actually call, unlike
  NVIDIA's `/v1/models` which lists the entire public catalog. So we **do not need a
  hard allowlist** to avoid 404s. Recommended approach: drive the directory from
  `models/search` filtered by task, and keep only a **small curated ordering list**
  (`modelSortCallback()`) to float good defaults to the top. Optionally intersect
  with a tiny curated set if review wants a conservative list. (Contrast with the
  [[nvidia-allowlist-decision]] memory, which was forced by NVIDIA's catalog quirk.)
- `modelSortCallback()` preference order: `@cf/meta/llama-3.3-*` →
  `@cf/meta/llama-3.1-*` → `@cf/mistralai/*` → `@cf/google/gemma-*` →
  `@cf/qwen/*` → `@cf/deepseek-ai/*` → others; prefer `-instruct`/larger/newer.
- **Vision** models: flag ids containing `vision`/`-vl`/`llava` for image input
  (e.g. `@cf/meta/llama-3.2-11b-vision-instruct`).

### 3.5 `src/Models/CloudflareTextGenerationModel.php` — port NVIDIA ~1:1
Cloudflare's `/ai/v1/chat/completions` is OpenAI Chat Completions-compatible, so
this is a near-verbatim copy of `NvidiaTextGenerationModel`:
- `generateTextResult()` → `POST CloudflareProvider::url('v1/chat/completions')`.
- `prepareGenerateTextParams()` builds `{model, messages[], max_tokens, temperature,
  top_p, stop, presence_penalty, frequency_penalty, response_format, tools, tool_choice,
  stream:false}` (only non-null fields; merge `customOptions` with the conflict check).
- `parseResponseToGenerativeAiResult()` reads `choices[0].message`
  (`content`, `tool_calls`), maps `finish_reason`, `usage.{prompt,completion,total}_tokens`.
- **Per-model variance (verified, important):**
  - **JSON mode** (`response_format: {type:'json_schema', json_schema:{…}}`) is supported
    on only **~9 models** — the Llama 3 / 3.1 / 3.2 / 3.3 instruct family (8B/70B),
    `@hf/nousresearch/hermes-2-pro-mistral-7b`, DeepSeek Coder, and
    `deepseek-r1-distill-qwen-32b`. Cloudflare also **does not guarantee** the output
    matches the schema and may return a `"JSON Mode couldn't be met"` error — surface
    that message rather than crashing. JSON mode **disables streaming** (we send
    `stream:false` anyway).
  - **Function calling / `tools`** is supported only on models flagged with the
    "function calling" property in the catalog (e.g. `@hf/nousresearch/hermes-2-pro-mistral-7b`,
    newer Llama/Qwen instruct variants). Whether `tools[]`/`tool_choice` round-trips
    through the *OpenAI-compatible* endpoint is **not explicitly documented** — treat as
    best-effort: send `tools` only when present, and document the `customOptions`
    fallback if a model rejects them.
  - Default posture: omit unsupported fields; never hard-fail on a 400 from an
    unsupported feature — map it to a clear message (§4).
- **Model-ID gotcha:** ids contain `@cf/…` (and `@hf/…`) with slashes — pass them
  through **unencoded** in the JSON `model` field (it's a value, not a URL segment here).
  Only the image endpoint puts the id in the URL path (§3.6).

### 3.6 `src/Models/CloudflareImageGenerationModel.php` — FLUX, simpler than NVIDIA
Copy `NvidiaImageGenerationModel` structure, but the schema is **simpler**:
- Endpoint: `POST CloudflareProvider::runUrl($modelId)` →
  `…/ai/run/@cf/black-forest-labs/flux-1-schnell`.
- Request body: `{ "prompt": <string 1–2048>, "steps": <int, default 4, MAX 8>,
  "seed": <int optional> }`. **No `width`/`height`/`cfg_scale`** for flux-schnell on
  Workers AI (fixed output, ~1024×1024). Clamp `steps` to ≤ 8 (NVIDIA used 4/28/etc;
  here the hard cap is 8).
- Response: `{ "result": { "image": "<base64 jpeg>" }, "success": true, "errors": [] }`
  — the base64 string lives at **`result.image`** (native-endpoint wrapper), not at the
  top level, and not in NVIDIA's `{artifacts:[{base64}]}` array. Parse `body.result.image`
  into one `File` candidate; loop `candidateCount` times for multiple images (re-POST
  with a new seed).
- Keep the `MIN_REQUEST_TIMEOUT` (60s) `resolveRequestOptions()` pattern — image gen
  exceeds WP's 5s default.
- `detectMimeType()` from the base64 prefix (Workers AI FLUX returns JPEG).
- **Model profiles:** start with `flux-1-schnell` only (clean base64 JSON). The catalog
  also has `flux-2-dev`, `flux-2-klein-4b/9b`, `lucid-origin`, `leonardo/phoenix-1.0`
  (each with its own params — flux-2 charges per input+output tile per step). Note for
  future: classic SDXL (`stable-diffusion-xl-base-1.0`), SDXL-Lightning, and the
  img2img/inpainting SD variants return **raw PNG bytes** (not base64 JSON) — they need
  binary response handling, so defer them (§22).

### 3.7 `readme.txt`, `README.md`, `LICENSE`, `uninstall.php`, `.pot`
Copy NVIDIA's and swap names/links/env vars. `readme.txt` MUST include:
- **External-services block** disclosing `api.cloudflare.com` (Workers AI) — §12.
- A clear **setup section** documenting BOTH `CLOUDFLARE_API_KEY` (token) AND
  `CLOUDFLARE_ACCOUNT_ID` in `wp-config.php`, e.g.:
  ```php
  define('CLOUDFLARE_API_KEY', 'your-workers-ai-api-token');
  define('CLOUDFLARE_ACCOUNT_ID', 'your-account-id');
  ```
- Trademark disclaimer (§1). Tags: `ai, cloudflare, workers-ai, llama, connector`.
- Stable tag 1.0.0; `Contributors: deepakbhojwani`.

---

## 4. Cloudflare API — verified specifics

- **Text (used):** `POST https://api.cloudflare.com/client/v4/accounts/{ACCOUNT_ID}/ai/v1/chat/completions`
  — OpenAI Chat Completions compatible → `{choices:[{message}], usage}`.
- **Native text (NOT used, for reference):** `POST …/ai/run/{model}` with
  `{prompt|messages}` returns the Cloudflare-native wrapper
  `{result:{response}, success, errors, messages}`. The "Get started" docs show this
  one; we deliberately use the OpenAI-compatible route instead.
- **Models:** `GET …/ai/models/search` → `{success, result:[{name, task:{name}, description, properties}]}`.
  (Optional `?format=openrouter` returns `{data:[…]}` marketplace shape.) Models that
  support function calling are flagged via a property in `properties`.
- **Image:** `POST …/ai/run/@cf/black-forest-labs/flux-1-schnell`,
  body `{prompt (1–2048 chars), steps (default 4, MAX 8), seed}` →
  `{result:{image: <base64 jpeg>}, success, errors}`.
- **Auth:** `Authorization: Bearer <token>` + `Accept: application/json`. The token is a
  **Cloudflare API token**. Per the REST-API docs the token needs **both
  `Workers AI - Read` and `Workers AI - Edit`** permissions (create via
  dash.cloudflare.com → Workers AI → "Use REST API", which also shows the Account ID).
- **Account ID:** a 32-hex string shown on the Workers AI / "Use REST API" page; it is
  **not secret** but is **required** in every URL.
- **Pricing / free tier (verified):** billing is in **Neurons** — "the GPU compute
  needed to perform your request." Free plan includes **10,000 Neurons/day** (resets
  daily); beyond that, Workers Paid at **$0.011 per 1,000 Neurons**. Examples:
  Llama 3.2 1B ≈ $0.027/M input + $0.201/M output tokens; Llama 3.1 70B ≈
  $0.293/M in + $2.253/M out; FLUX.1 schnell ≈ $0.0000528 per 512×512 tile. Mention the
  free daily allocation in the readme so users know they can start free.
- **HTTP status → guidance** (map clearly; don't retry in-plugin):

  | Status | Meaning | Guidance to surface |
  |--------|---------|---------------------|
  | 400 | Bad model/params | Name the model; some models reject `response_format`/tools. |
  | 401/403 | Invalid/under-scoped token | "Check your Cloudflare API token has Workers AI access." |
  | 404 | Wrong account ID or model | "Verify `CLOUDFLARE_ACCOUNT_ID` and the model name." |
  | 429 | Daily Neuron allocation exhausted / rate limited | "Free allocation used up — wait for daily reset or add billing." |
  | 5xx | Temporarily unavailable | "Retry shortly or pick another model." |

- **Error body shape:** Cloudflare wraps errors as
  `{ success:false, errors:[{code, message}], result:null }` — parse `errors[0].message`
  (different from NVIDIA's `detail` / `error.message`; handle Cloudflare's shape).

---

## 5. Build / phase order

1. `cp -r ai-provider-for-nvidia ai-provider-for-cloudflare`; delete `.git`, `vendor`,
   `composer.lock`, build artifacts; bulk-rename `Nvidia→Cloudflare`, `nvidia→cloudflare`,
   `NVIDIA→Cloudflare`, `NvidiaAiProvider→CloudflareAiProvider`, env var
   `NVIDIA_API_KEY→CLOUDFLARE_API_KEY`. (Watch for false hits in prose.)
2. Implement the **dynamic account-ID base URL** + availability guard (§3.3) — the only
   genuinely new logic.
3. Rework the **metadata directory** for `models/search` (§3.4).
4. Adjust **image model** to the `{image}` base64 schema and `steps≤8` (§3.6); the
   **text model** should need only the URL swap.
5. Swap the Cloudflare error-body parsing (§4).
6. readme/README/.pot/logo/assets.
7. Local live smoke test (real token + account ID): provider appears, models list,
   a `@cf/meta/llama-3.1-8b-instruct` text gen, a JSON-schema gen, a tool call, a
   vision image-input, and a `flux-1-schnell` image gen.
8. PHPCS (PSR-12 as the NVIDIA plugin uses, + PHPCompatibilityWP 7.4-), PHPStan L8,
   PHPUnit; run **Plugin Check** on the built zip.
9. Package & submit (SVN); list the identical zip on aiacfpro.online.

> **Coding-standard note:** the shipped NVIDIA plugin lints to **PSR-12**, not WPCS
> (despite §17 of its plan saying WordPress ruleset). **Match whatever
> `ai-provider-for-nvidia/phpcs.xml.dist` actually uses** so both plugins are
> consistent — copy that ruleset verbatim and only swap the prefix/text-domain.

---

## 6. WordPress.org compliance checklist  **[BLOCKER items marked]**

Inherits the NVIDIA plugin's posture; Cloudflare-specific additions:

- [ ] **GPL-2.0-or-later** in header + readme. ✓ by design.
- [ ] **External-service disclosure** for `api.cloudflare.com` — §12. **[BLOCKER]**
- [ ] **Two-value setup documented** (`CLOUDFLARE_API_KEY` + `CLOUDFLARE_ACCOUNT_ID`)
      so a reviewer can actually exercise it. **[REVIEW RISK]** — a reviewer who only
      sets a token will see "provider unavailable"; the §15 notice must explain why.
- [ ] **Account ID is not secret but must not be hard-coded** — read from constant/env
      only; never bundle a real account ID.
- [ ] **Unique prefixes**: namespace `WordPress\CloudflareAiProvider`, functions
      `ai_provider_for_cloudflare_*`. No options/tables/CPTs.
- [ ] **Text Domain matches slug**; all strings `__()/esc_html__()`.
- [ ] **Trademark**: name + disclaimer (§1); neutral listing assets (§19/§21). **[REVIEW RISK]**
- [ ] **"Does something" clarity**: provider no-ops without SDK *and* without account
      ID; both surfaced via admin notice (§15). **[REVIEW RISK]**
- [ ] No PHP notices with `WP_DEBUG=true`; PHP 7.4 compatible (no 8.0+ syntax).
- [ ] readme validates; **Plugin Check** clean (errors resolved).

## 12. MANDATORY external-service disclosure (readme.txt)  **[BLOCKER]**

```
== External services ==

This plugin connects to the Cloudflare Workers AI API to provide AI text and
image generation. It is required for the plugin's core functionality and only
runs when you (or a plugin using the PHP AI Client) trigger an AI request.

- What it does: sends your prompt text, model selection, and generation
  parameters to Cloudflare's Workers AI inference API and receives the generated
  text or image.
- When: only when an AI request is made via the PHP AI Client using the
  `cloudflare` provider. No data is sent on page load or in the background.
- Data sent: the prompt/messages you provide, the chosen model ID, generation
  parameters, and your Cloudflare API token (as an Authorization header). The
  request URL includes your Cloudflare account ID.
- Service: Cloudflare Workers AI — endpoint api.cloudflare.com
  - Terms of Service: https://www.cloudflare.com/website-terms/
  - Privacy Policy: https://www.cloudflare.com/privacypolicy/

Cloudflare and Workers AI are trademarks of Cloudflare, Inc. This plugin is an
independent integration and is not affiliated with, endorsed by, or sponsored by
Cloudflare, Inc.
```

## 13. Security & privacy
- API **token** and **account ID** come from constants/env via the SDK/provider —
  never stored in the DB, never logged (strip the `Authorization` header from any
  surfaced error). The account ID, while not secret, also should not be echoed.
- Base URL is hard-coded apart from the account-ID interpolation (`rawurlencode`d) →
  no SSRF surface; users cannot set arbitrary endpoints.
- Never disable `sslverify`. No user input handled → no nonces beyond the existing
  admin-notice dismissal AJAX (copied from NVIDIA, which is nonce-protected).
- `uninstall.php`: clean by design (no options/transients/tables/cron).

---

## 7. Risk register (Cloudflare-specific)

1. **Account-ID UX** *(new, highest functional risk)* — two-value config is unusual
   for these provider plugins. Mitigate with the §15 admin notice + explicit readme
   setup. Reviewer must be told to set both values.
2. **Trademark (name + logo)** — keep name with disclaimer; neutral assets; precedent
   `ai-provider-for-groq` accepted. Be ready to rename display title (slug/namespace
   can stay `cloudflare`).
3. **Per-model feature variance (400)** — `response_format`/tools unsupported on some
   Workers AI models; omit unsupported fields, document `customOptions`.
4. **Image-response heterogeneity** — FLUX returns base64 JSON; SDXL returns raw PNG
   bytes. Ship FLUX-only in v1 to avoid mixing response handlers (§3.6/§22).
5. **`models/search` field stability** — task names (`Text Generation`/`Text-to-Image`)
   drive routing; if Cloudflare renames tasks, the directory under-lists. Mitigate by
   matching case-insensitively on substrings (`text generation`, `image`).
6. **Free-tier Neuron limits (429)** — map clearly; do not retry in-plugin.

---

## 8. Definition of Done (production-ready + submittable)

- [ ] Folder cloned from `ai-provider-for-nvidia`; full `Nvidia→Cloudflare` rename clean.
- [ ] **Dynamic account-ID base URL** works; missing account ID → provider unavailable
      + admin notice (no fatals).
- [ ] Text model (Chat Completions) returns; JSON-schema + tool-call + vision verified.
- [ ] FLUX `flux-1-schnell` image gen returns and decodes (base64 `{image}`).
- [ ] Metadata directory lists from `models/search`, routes text vs. image by task.
- [ ] `readme.txt` has §12 external-services block, two-value setup, trademark disclaimer;
      passes readme validator.
- [ ] PHPCS (same ruleset as the NVIDIA plugin), PHPStan L8, PHPUnit all green;
      **Plugin Check** reports no errors. No `WP_DEBUG` notices; PHP 7.4 compatible.
- [ ] Clean dist zip (no dev files / `MASTER-PLAN.md`); SVN trunk/tags/assets staged;
      identical zip on aiacfpro.online.

---

## 22. Future / v1.1 candidates (out of scope for first submission)

- **Embeddings** via `…/ai/v1/embeddings` — Workers AI has a strong embeddings line
  (`@cf/baai/bge-m3`, `bge-large/base/small-en-v1.5`, `@cf/qwen/qwen3-embedding-0.6b`,
  `embeddinggemma-300m`, `plamo-embedding-1b`). Add a `CloudflareEmbeddingModel` once
  text+image ship, if the SDK exposes the embeddings capability.
- **More image models** — flux-2 family, `lucid-origin`, `phoenix-1.0` return base64
  JSON (addable); classic SDXL / SDXL-Lightning / SD img2img+inpainting return **raw
  PNG bytes** → need binary response handling alongside FLUX's base64.
- **Speech-to-text** (`@cf/openai/whisper*`, Deepgram `nova-3`), **text-to-speech**
  (`melotts`, Deepgram `aura-*`), **translation** (`@cf/meta/m2m100-1.2b`,
  `indictrans2`), **image-to-text**, **summarization** — only if/when the SDK exposes
  matching capabilities.

---

## 23. Verified Workers AI model catalog (snapshot — drive the live list from `models/search`)

Do **not** hard-code this; it's a reference for `modelSortCallback()` defaults and for
readme copy. The catalog is large and changes often — the metadata directory must read
it live from `…/ai/models/search` and route by `task.name`.

**Text Generation** (route → text model): `@cf/meta/llama-3.3-70b-instruct-fp8-fast`,
`@cf/meta/llama-3.1-8b-instruct` (+`-fp8`), `@cf/meta/llama-3.2-1b-instruct`,
`@cf/meta/llama-3.2-3b-instruct`, `@cf/meta/llama-4-scout-17b-16e-instruct`,
`@cf/mistralai/mistral-small-3.1-24b-instruct`, `@cf/qwen/qwen2.5-coder-32b-instruct`,
`@cf/qwen/qwq-32b`, `@cf/deepseek-ai/deepseek-r1-distill-qwen-32b`,
`@cf/google/gemma-*`, `@cf/openai/gpt-oss-120b`, `@hf/nousresearch/hermes-2-pro-mistral-7b`,
`@cf/meta/llama-guard-3-8b` (moderation), and more.

**JSON-mode-capable subset (~9):** Llama 3 / 3.1 / 3.2 / 3.3 instruct (8B/70B),
`hermes-2-pro-mistral-7b`, DeepSeek Coder, `deepseek-r1-distill-qwen-32b`.

**Function-calling subset:** models flagged with the function-calling property — e.g.
`@hf/nousresearch/hermes-2-pro-mistral-7b` plus newer instruct variants.

**Text-to-Image** (route → image model): `@cf/black-forest-labs/flux-1-schnell` *(v1
default — base64 JSON)*, `flux-2-dev`, `flux-2-klein-4b/9b`, `lucid-origin`,
`leonardo/phoenix-1.0` *(base64 JSON — addable)*; `stable-diffusion-xl-base-1.0`,
`stable-diffusion-xl-lightning`, `dreamshaper-8-lcm`, SD v1.5 img2img/inpainting
*(raw PNG bytes — deferred, §22)*.

**Embeddings** (skip in v1, §22): `bge-m3`, `bge-large/base/small-en-v1.5`,
`qwen3-embedding-0.6b`, `embeddinggemma-300m`, `plamo-embedding-1b`.

**Other tasks present but skipped in v1:** Automatic Speech Recognition (`whisper*`,
`nova-3`), Text-to-Speech (`aura-*`, `melotts`), Translation (`m2m100-1.2b`,
`indictrans2`), Image-to-Text, Text Classification, Object Detection, Summarization,
Voice Activity Detection.

---

## 9. Reference (in this repo)

- `ai-provider-for-nvidia/` — **the direct template**. Copy its structure, dev tooling,
  admin notice, i18n, image-model timeout handling, and dist packaging verbatim; apply
  the four deltas in §3. This Cloudflare build is strictly easier than NVIDIA was,
  because the text endpoint is genuinely OpenAI-compatible (no Responses→Chat
  conversion) — the only net-new work is the account-ID base URL and the
  `models/search` parser.
