<?php

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider\Provider;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\CloudflareAiProvider\Metadata\CloudflareModelMetadataDirectory;
use WordPress\CloudflareAiProvider\Models\CloudflareImageGenerationModel;
use WordPress\CloudflareAiProvider\Models\CloudflareTextGenerationModel;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal exception text, not browser output.

/**
 * Class for the Cloudflare Workers AI provider.
 *
 * Unlike most providers, Cloudflare's API base URL embeds the account ID, so this provider needs two
 * pieces of configuration: the API token (resolved by the SDK from the `CLOUDFLARE_API_KEY`
 * constant/environment variable) and the account ID (resolved here from the `CLOUDFLARE_ACCOUNT_ID`
 * constant/environment variable). The base URL is therefore built dynamically.
 *
 * @since 1.0.0
 */
class CloudflareProvider extends AbstractApiProvider
{
    /**
     * Name of the constant/environment variable holding the Cloudflare account ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT_ID_VAR = 'CLOUDFLARE_ACCOUNT_ID';

    /**
     * {@inheritDoc}
     *
     * The Cloudflare API base URL embeds the account ID. The `/ai` suffix is the common prefix for
     * all Workers AI routes:
     * - `…/ai/v1/chat/completions` — OpenAI-compatible chat completions (text generation).
     * - `…/ai/models/search`       — model catalog (provider availability + model directory).
     * - `…/ai/run/{model}`         — native run endpoint (image generation).
     *
     * @since 1.0.0
     */
    protected static function baseUrl(): string
    {
        return 'https://api.cloudflare.com/client/v4/accounts/'
            . rawurlencode(self::accountId())
            . '/ai';
    }

    /**
     * Resolves the configured Cloudflare account ID.
     *
     * The account ID is read from the `CLOUDFLARE_ACCOUNT_ID` constant first, then from the
     * environment variable of the same name. It is not a secret (it appears in every request URL),
     * but it is required: without it, no Workers AI endpoint can be reached.
     *
     * @since 1.0.0
     *
     * @return string The account ID, or an empty string when it has not been configured.
     */
    public static function accountId(): string
    {
        if (defined(self::ACCOUNT_ID_VAR)) {
            $value = constant(self::ACCOUNT_ID_VAR);
            return is_string($value) ? trim($value) : '';
        }

        $env = getenv(self::ACCOUNT_ID_VAR);
        return is_string($env) ? trim($env) : '';
    }

    /**
     * Checks whether the Cloudflare account ID has been configured.
     *
     * @since 1.0.0
     *
     * @return bool True if an account ID is available, false otherwise.
     */
    public static function hasAccountId(): bool
    {
        return self::accountId() !== '';
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    protected static function createModel(
        ModelMetadata $modelMetadata,
        ProviderMetadata $providerMetadata
    ): ModelInterface {
        $capabilities = $modelMetadata->getSupportedCapabilities();
        foreach ($capabilities as $capability) {
            if ($capability->isTextGeneration()) {
                return new CloudflareTextGenerationModel($modelMetadata, $providerMetadata);
            }
            if ($capability->isImageGeneration()) {
                return new CloudflareImageGenerationModel($modelMetadata, $providerMetadata);
            }
        }

        throw new RuntimeException(
            'Unsupported model capabilities: ' . implode(', ', $capabilities)
        );
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    protected static function createProviderMetadata(): ProviderMetadata
    {
        $providerMetadataArgs = [
            'cloudflare',
            'Cloudflare Workers AI',
            ProviderTypeEnum::cloud(),
            'https://dash.cloudflare.com/?to=/:account/ai/workers-ai',
            RequestAuthenticationMethod::apiKey()
        ];
        // Provider description support was added in 1.2.0.
        if (version_compare(AiClient::VERSION, '1.2.0', '>=')) {
            // For WordPress, we should translate the description.
            if (function_exists('__')) {
                // phpcs:ignore Generic.Files.LineLength.TooLong
                $providerMetadataArgs[] = __('Text generation with Cloudflare Workers AI models (Llama, Mistral, Gemma, Qwen) and image generation with FLUX.', 'ai-provider-for-cloudflare');
            } else {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- Description literal, kept in sync with the translated string above.
                $providerMetadataArgs[] = 'Text generation with Cloudflare Workers AI models (Llama, Mistral, Gemma, Qwen) and image generation with FLUX.';
            }
        }
        // Provider logoPath support was added in 1.3.0.
        if (version_compare(AiClient::VERSION, '1.3.0', '>=')) {
            $providerMetadataArgs[] = dirname(__DIR__, 2) . '/assets/images/cloudflare.svg';
        }
        return new ProviderMetadata(...$providerMetadataArgs);
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    protected static function createProviderAvailability(): ProviderAvailabilityInterface
    {
        // Check valid API access by attempting to list models.
        return new ListModelsApiBasedProviderAvailability(
            static::modelMetadataDirectory()
        );
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface
    {
        return new CloudflareModelMetadataDirectory();
    }
}
