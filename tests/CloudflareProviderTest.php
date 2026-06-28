<?php

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\CloudflareAiProvider\Models\CloudflareImageGenerationModel;
use WordPress\CloudflareAiProvider\Models\CloudflareTextGenerationModel;
use WordPress\CloudflareAiProvider\Provider\CloudflareProvider;

/**
 * @covers \WordPress\CloudflareAiProvider\Provider\CloudflareProvider
 */
final class CloudflareProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        // Ensure no account-ID leaks between tests via the environment.
        putenv('CLOUDFLARE_ACCOUNT_ID');
        parent::tearDown();
    }

    private function createModel(ModelMetadata $modelMetadata): object
    {
        $providerMetadata = new ProviderMetadata('cloudflare', 'Cloudflare Workers AI', ProviderTypeEnum::cloud());
        $method = new ReflectionMethod(CloudflareProvider::class, 'createModel');
        $method->setAccessible(true);
        return $method->invoke(null, $modelMetadata, $providerMetadata);
    }

    public function testTextCapabilityCreatesTextModel(): void
    {
        $meta = new ModelMetadata(
            '@cf/meta/llama-3.1-8b-instruct',
            '@cf/meta/llama-3.1-8b-instruct',
            [CapabilityEnum::textGeneration()],
            []
        );
        $this->assertInstanceOf(CloudflareTextGenerationModel::class, $this->createModel($meta));
    }

    public function testImageCapabilityCreatesImageModel(): void
    {
        $meta = new ModelMetadata(
            '@cf/black-forest-labs/flux-1-schnell',
            '@cf/black-forest-labs/flux-1-schnell',
            [CapabilityEnum::imageGeneration()],
            []
        );
        $this->assertInstanceOf(CloudflareImageGenerationModel::class, $this->createModel($meta));
    }

    public function testUnsupportedCapabilityThrows(): void
    {
        // A capability the provider does not implement (e.g. embeddings) must throw.
        $meta = new ModelMetadata(
            '@cf/baai/bge-m3',
            '@cf/baai/bge-m3',
            [CapabilityEnum::embeddingGeneration()],
            []
        );
        $this->expectException(RuntimeException::class);
        $this->createModel($meta);
    }

    public function testAccountIdResolvesFromEnvironment(): void
    {
        $this->assertFalse(CloudflareProvider::hasAccountId());
        $this->assertSame('', CloudflareProvider::accountId());

        putenv('CLOUDFLARE_ACCOUNT_ID=  abc123def456  ');
        $this->assertTrue(CloudflareProvider::hasAccountId());
        $this->assertSame('abc123def456', CloudflareProvider::accountId(), 'Account ID should be trimmed');
    }

    public function testBaseUrlEmbedsAccountId(): void
    {
        putenv('CLOUDFLARE_ACCOUNT_ID=acct123');
        $url = CloudflareProvider::url('v1/chat/completions');
        $this->assertSame(
            'https://api.cloudflare.com/client/v4/accounts/acct123/ai/v1/chat/completions',
            $url
        );
    }
}
