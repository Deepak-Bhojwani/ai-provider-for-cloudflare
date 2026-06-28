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
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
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
    /** @var array{format: string, steps: int, steps_max: int, dimensions: bool} */
    private const SCHNELL = ['format' => 'json', 'steps' => 4, 'steps_max' => 8, 'dimensions' => false];

    /** @var array{format: string, steps: int, steps_max: int, dimensions: bool} */
    private const FLUX2_DEV = ['format' => 'multipart', 'steps' => 10, 'steps_max' => 50, 'dimensions' => true];

    private function makeModel(ModelConfig $config, string $id = '@cf/black-forest-labs/flux-1-schnell'): CloudflareImageGenerationModel
    {
        $metadata = new ModelMetadata($id, $id, [CapabilityEnum::imageGeneration()], []);
        $providerMetadata = new ProviderMetadata('cloudflare', 'Cloudflare Workers AI', ProviderTypeEnum::cloud());
        $model = new CloudflareImageGenerationModel($metadata, $providerMetadata);
        $model->setConfig($config);
        return $model;
    }

    /**
     * @param array{format: string, steps: int, steps_max: int, dimensions: bool} $profile
     * @return array<string, mixed>
     */
    private function prepareParams(ModelConfig $config, array $profile): array
    {
        $model = $this->makeModel($config);
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'prepareGenerateImageParams');
        $method->setAccessible(true);
        $prompt = [new Message(MessageRoleEnum::user(), [new MessagePart('a red apple')])];
        /** @var array<string, mixed> $params */
        $params = $method->invoke($model, $prompt, $profile);
        return $params;
    }

    public function testSchnellUsesPromptAndDefaultStepsNoDimensions(): void
    {
        $params = $this->prepareParams(new ModelConfig(), self::SCHNELL);
        $this->assertSame('a red apple', $params['prompt']);
        $this->assertSame(4, $params['steps']);
        $this->assertArrayNotHasKey('width', $params);
        $this->assertArrayNotHasKey('height', $params);
        $this->assertArrayNotHasKey('cfg_scale', $params);
    }

    public function testFlux2SendsDimensionsAndHigherSteps(): void
    {
        $params = $this->prepareParams(new ModelConfig(), self::FLUX2_DEV);
        $this->assertSame(10, $params['steps']);
        $this->assertSame(1024, $params['width']);
        $this->assertSame(1024, $params['height']);
    }

    public function testStepsClampedToSchnellMax(): void
    {
        $config = new ModelConfig();
        $config->setCustomOptions(['steps' => 500, 'seed' => 7]);
        $params = $this->prepareParams($config, self::SCHNELL);
        $this->assertSame(8, $params['steps']);
        $this->assertSame(7, $params['seed']);
    }

    public function testStepsClampedToFlux2Max(): void
    {
        $config = new ModelConfig();
        $config->setCustomOptions(['steps' => 500]);
        $params = $this->prepareParams($config, self::FLUX2_DEV);
        $this->assertSame(50, $params['steps']);
    }

    public function testEncodeMultipartBuildsFormData(): void
    {
        $model = $this->makeModel(new ModelConfig());
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'encodeMultipart');
        $method->setAccessible(true);
        $body = $method->invoke($model, ['prompt' => 'a cat', 'steps' => 10, 'width' => 1024], 'BOUNDARY123');

        $this->assertStringContainsString("--BOUNDARY123\r\n", $body);
        $this->assertStringContainsString('Content-Disposition: form-data; name="prompt"', $body);
        $this->assertStringContainsString("\r\na cat\r\n", $body);
        $this->assertStringContainsString("\r\n10\r\n", $body);
        $this->assertStringEndsWith("--BOUNDARY123--\r\n", $body);
    }

    public function testBuildRequestUsesMultipartForFlux2(): void
    {
        $model = $this->makeModel(new ModelConfig(), '@cf/black-forest-labs/flux-2-dev');
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'buildRequest');
        $method->setAccessible(true);
        /** @var Request $request */
        $request = $method->invoke(
            $model,
            'https://example.test/run/@cf/black-forest-labs/flux-2-dev',
            ['prompt' => 'a cat', 'steps' => 10, 'width' => 1024, 'height' => 1024],
            self::FLUX2_DEV,
            new RequestOptions()
        );

        $contentType = $request->getHeaderAsString('Content-Type');
        $this->assertNotNull($contentType);
        $this->assertStringStartsWith('multipart/form-data; boundary=', $contentType);
        $body = $request->getBody();
        $this->assertIsString($body);
        $this->assertStringContainsString('name="prompt"', $body);
        $this->assertStringContainsString('name="width"', $body);
    }

    public function testBuildRequestUsesJsonForSchnell(): void
    {
        $model = $this->makeModel(new ModelConfig(), '@cf/black-forest-labs/flux-1-schnell');
        $method = new ReflectionMethod(CloudflareImageGenerationModel::class, 'buildRequest');
        $method->setAccessible(true);
        /** @var Request $request */
        $request = $method->invoke(
            $model,
            'https://example.test/run/@cf/black-forest-labs/flux-1-schnell',
            ['prompt' => 'a cat', 'steps' => 4],
            self::SCHNELL,
            new RequestOptions()
        );

        $this->assertSame('application/json', $request->getHeaderAsString('Content-Type'));
        // Array data with a JSON content type is JSON-encoded by the SDK Request.
        $body = $request->getBody();
        $this->assertIsString($body);
        $decoded = json_decode($body, true);
        $this->assertSame('a cat', $decoded['prompt']);
        $this->assertSame(4, $decoded['steps']);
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
