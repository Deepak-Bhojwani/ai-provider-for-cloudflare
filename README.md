# AI Provider for Cloudflare

A Cloudflare Workers AI provider for the [PHP AI Client](https://github.com/WordPress/php-ai-client) SDK. Works as both a Composer package and a WordPress plugin.

Cloudflare Workers AI runs AI inference on Cloudflare's global edge network, with a free daily allocation and a single token that works across many hosted models (Llama, Mistral, Gemma, Qwen, DeepSeek, FLUX, and more).

## Requirements

- PHP 7.4 or higher
- When using with WordPress, requires WordPress 7.0 or higher
    - If using an older WordPress release, the [wordpress/php-ai-client](https://github.com/WordPress/php-ai-client) package must be installed
- A free Cloudflare account with Workers AI — an API token **and** your account ID (get them at [dash.cloudflare.com](https://dash.cloudflare.com) → Workers AI → "Use REST API")

## Installation

### As a Composer Package

```bash
composer require dbplugins/ai-provider-for-cloudflare
```

### As a WordPress Plugin

1. Download the plugin files
2. Upload to `/wp-content/plugins/ai-provider-for-cloudflare/`
3. Ensure the PHP AI Client plugin is installed and activated
4. Activate the plugin through the WordPress admin

## Configuration

Cloudflare needs **two** values because its API URL embeds the account ID, and a Workers AI token cannot reveal the account ID on its own. Provide them in either of two ways:

**Combined in the API key (recommended — works with the single API-key field on the AI connector screen):**

```
account-id:api-token
```

For example `0123abcd...:cfut_...`. The plugin splits on the first colon (account IDs are 32-character hex strings) and authenticates with the token.

**Or as constants / environment variables:**

```php
define( 'CLOUDFLARE_API_KEY', 'your-workers-ai-api-token' );
define( 'CLOUDFLARE_ACCOUNT_ID', 'your-account-id' );
```

The API token needs both the **Workers AI - Read** and **Workers AI - Edit** permissions. The account ID is not secret, but it is required.

## Usage

### With WordPress

The provider automatically registers itself with the PHP AI Client on the `init` hook. Ensure both plugins are active and your credentials are configured:

```php
$result = AiClient::prompt('Hello, world!')
    ->usingProvider('cloudflare')
    ->generateTextResult();
```

### As a Standalone Package

```php
use WordPress\AiClient\AiClient;
use WordPress\CloudflareAiProvider\Provider\CloudflareProvider;

// Register the provider
$registry = AiClient::defaultRegistry();
$registry->registerProvider(CloudflareProvider::class);

// Set your credentials
putenv('CLOUDFLARE_API_KEY=your-workers-ai-api-token');
putenv('CLOUDFLARE_ACCOUNT_ID=your-account-id');

// Generate text
$result = AiClient::prompt('Explain edge computing')
    ->usingProvider('cloudflare')
    ->generateTextResult();

echo $result->toText();
```

## Supported Models

- **Text generation** — chat models from Cloudflare's live catalog (Llama, Mistral, Gemma, Qwen, DeepSeek, and more), with image input on vision-capable models. The catalog is account-accurate, so only models your account can call are surfaced.
- **Image generation** — the Cloudflare-hosted FLUX.1 [schnell] and FLUX.2 ([dev], [klein-4b], [klein-9b]) models, served via the Workers AI run endpoint.

> **Text API:** text generation uses Cloudflare's OpenAI-compatible Chat Completions endpoint (`…/ai/v1/chat/completions`). JSON mode and function calling are available on the subset of Workers AI models that support them.
>
> **Image API:** image generation uses the native Workers AI run endpoint (`…/ai/run/{model}`), which returns the image as base64 JSON. FLUX.1 [schnell] uses a JSON request body; FLUX.2 models use a multipart/form-data body with configurable dimensions. Stable Diffusion variants that stream raw image bytes are not (yet) included.

See the [Cloudflare Workers AI model catalog](https://developers.cloudflare.com/workers-ai/models/) for the full published list.

## Trademark

Cloudflare and Workers AI are trademarks of Cloudflare, Inc. This plugin is an independent integration and is not affiliated with, endorsed by, or sponsored by Cloudflare, Inc.

Learn more at [aiacfpro.online](https://aiacfpro.online).

## License

GPL-2.0-or-later
