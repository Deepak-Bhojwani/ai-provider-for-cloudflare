<?php

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\CloudflareAiProvider\Models\CloudflareImageGenerationModel;

/**
 * @covers \WordPress\CloudflareAiProvider\Models\CloudflareImageGenerationModel
 */
final class CloudflareImageGenerationModelTest extends TestCase
{
    private const MODEL_ID = '@cf/black-forest-labs/flux-1-schnell';

    private function makeModel(ModelConfig $config, string $id = self::MODEL_ID): CloudflareImageGenerationModel
    {
        $metadata = new ModelMetadata($id, $id, [CapabilityEnum::imageGeneration()], []);
        $providerMetadata = new ProviderMetadata('cloudflare', 'Cloudflare Workers AI', ProviderTypeEnum::cloud());
        $model = new CloudflareImageGenerationModel($metadata, $providerMetadata);
        $model->setConfig($config);
        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareParams(ModelConfig $config): array
    {
        $model = $this->makeModel($config);
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'prepareGenerateImageParams');
        $method->setAccessible(true);
        $prompt = [new Message(MessageRoleEnum::user(), [new MessagePart('a red apple')])];
        /** @var array<string, mixed> $params */
        $params = $method->invoke($model, $prompt);
        return $params;
    }

    public function testDefaultParamsUsePromptAndDefaultSteps(): void
    {
        $params = $this->prepareParams(new ModelConfig());
        $this->assertSame('a red apple', $params['prompt']);
        $this->assertSame(4, $params['steps']);
        // FLUX schnell on Workers AI takes no width/height/cfg_scale.
        $this->assertArrayNotHasKey('width', $params);
        $this->assertArrayNotHasKey('height', $params);
        $this->assertArrayNotHasKey('cfg_scale', $params);
    }

    public function testStepsAreClampedToMax(): void
    {
        $config = new ModelConfig();
        $config->setCustomOptions(['steps' => 500, 'seed' => 7, 'negative_prompt' => 'blurry']);
        $params = $this->prepareParams($config);
        $this->assertSame(8, $params['steps'], 'FLUX schnell caps steps at 8');
        $this->assertSame(7, $params['seed']);
        $this->assertSame('blurry', $params['negative_prompt']);
    }

    public function testStepsAreClampedToMinimum(): void
    {
        $config = new ModelConfig();
        $config->setCustomOptions(['steps' => 0]);
        $params = $this->prepareParams($config);
        $this->assertSame(1, $params['steps']);
    }

    public function testResponseParsesResultImageIntoCandidate(): void
    {
        $model = $this->makeModel(new ModelConfig());
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'parseResponseToCandidates');
        $method->setAccessible(true);

        // A JPEG base64 string starts with "/9j/". The image lives at result.image.
        $jpegB64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBD';
        $body = (string) json_encode(['result' => ['image' => $jpegB64], 'success' => true, 'errors' => []]);
        /** @var list<Candidate> $candidates */
        $candidates = $method->invoke($model, new Response(200, [], $body));

        $this->assertCount(1, $candidates);
        $parts = $candidates[0]->getMessage()->getParts();
        $file = $parts[0]->getFile();
        $this->assertNotNull($file);
        $this->assertSame('image/jpeg', (string) $file->getMimeType());
    }

    public function testMissingResultImageThrows(): void
    {
        $model = $this->makeModel(new ModelConfig());
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'parseResponseToCandidates');
        $method->setAccessible(true);

        $body = (string) json_encode(['result' => [], 'success' => true]);
        $this->expectException(ResponseException::class);
        $method->invoke($model, new Response(200, [], $body));
    }

    public function testDetectMimeType(): void
    {
        $model = $this->makeModel(new ModelConfig());
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'detectMimeType');
        $method->setAccessible(true);
        $this->assertSame('image/jpeg', $method->invoke($model, '/9j/4AAQSkZJRg'));
        $this->assertSame('image/png', $method->invoke($model, 'iVBORw0KGgoAAAANS'));
    }
}
