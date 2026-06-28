<?php

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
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
    private const ACCOUNT = '0123456789abcdef0123456789abcdef'; // 32-char hex.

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
            '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
            '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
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

    public function testConfiguredAccountIdFromEnvironment(): void
    {
        $this->assertSame('', CloudflareProvider::configuredAccountId());

        putenv('CLOUDFLARE_ACCOUNT_ID=  abc123def456  ');
        $this->assertSame('abc123def456', CloudflareProvider::configuredAccountId(), 'Account ID should be trimmed');
    }

    public function testAiUrlBuildsAccountPath(): void
    {
        $this->assertSame(
            'https://api.cloudflare.com/client/v4/accounts/acct123/ai/v1/chat/completions',
            CloudflareProvider::aiUrl('acct123', 'v1/chat/completions')
        );
        $this->assertSame(
            'https://api.cloudflare.com/client/v4/accounts/acct123/ai',
            CloudflareProvider::aiUrl('acct123')
        );
    }

    public function testParseCombinedCredential(): void
    {
        [$id, $token] = CloudflareProvider::parseCredential(self::ACCOUNT . ':cfut_secret_token');
        $this->assertSame(self::ACCOUNT, $id);
        $this->assertSame('cfut_secret_token', $token);
    }

    public function testParsePlainTokenHasNoAccountId(): void
    {
        // No colon and no constant -> empty account id, whole value is the token.
        [$id, $token] = CloudflareProvider::parseCredential('cfut_only_token');
        $this->assertSame('', $id);
        $this->assertSame('cfut_only_token', $token);
    }

    public function testParseNonHexLeftIsNotTreatedAsAccount(): void
    {
        // A colon whose left side is not a 32-hex account ID -> treat the whole value as the token.
        [$id, $token] = CloudflareProvider::parseCredential('not-an-account:value');
        $this->assertSame('', $id);
        $this->assertSame('not-an-account:value', $token);
    }

    public function testResolveCredentialsSplitsCombined(): void
    {
        $auth = new ApiKeyRequestAuthentication(self::ACCOUNT . ':cfut_secret_token');
        [$id, $resolved] = CloudflareProvider::resolveCredentials($auth);

        $this->assertSame(self::ACCOUNT, $id);
        $this->assertInstanceOf(ApiKeyRequestAuthentication::class, $resolved);
        $this->assertSame('cfut_secret_token', $resolved->getApiKey(), 'Auth should carry only the token');
    }

    public function testResolveCredentialsKeepsPlainToken(): void
    {
        $auth = new ApiKeyRequestAuthentication('cfut_only_token');
        [$id, $resolved] = CloudflareProvider::resolveCredentials($auth);

        $this->assertSame('', $id);
        $this->assertSame('cfut_only_token', $resolved->getApiKey());
    }
}
