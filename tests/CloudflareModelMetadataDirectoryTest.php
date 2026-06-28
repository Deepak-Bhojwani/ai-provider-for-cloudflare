<?php

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\CloudflareAiProvider\Metadata\CloudflareModelMetadataDirectory;

/**
 * @covers \WordPress\CloudflareAiProvider\Metadata\CloudflareModelMetadataDirectory
 */
final class CloudflareModelMetadataDirectoryTest extends TestCase
{
    /**
     * Parses a list of [name, task] catalog entries through the directory.
     *
     * @param list<array{0: string, 1: string}> $entries Tuples of [model name, task name].
     * @return list<ModelMetadata>
     */
    private function parse(array $entries): array
    {
        $directory = new CloudflareModelMetadataDirectory();
        $result = array_map(
            static fn (array $entry): array => ['name' => $entry[0], 'task' => ['name' => $entry[1]]],
            $entries
        );
        $body = (string) json_encode(['result' => $result, 'success' => true]);

        $method = new ReflectionMethod(CloudflareModelMetadataDirectory::class, 'parseResponseToModelMetadataList');
        $method->setAccessible(true);
        /** @var list<ModelMetadata> $models */
        $models = $method->invoke($directory, new Response(200, [], $body));
        return $models;
    }

    /**
     * Classifies a single catalog entry into 'image', 'vision', 'text', or 'excluded'.
     */
    private function classify(string $name, string $task): string
    {
        $model = null;
        foreach ($this->parse([[$name, $task]]) as $candidate) {
            if ($candidate->getId() === $name) {
                $model = $candidate;
                break;
            }
        }
        if ($model === null) {
            return 'excluded';
        }
        foreach ($model->getSupportedCapabilities() as $cap) {
            if ($cap->isImageGeneration()) {
                return 'image';
            }
        }
        // Distinguish vision from text by whether image input is an accepted modality.
        foreach ($model->getSupportedOptions() as $option) {
            $encoded = json_encode($option);
            if (is_string($encoded) && strpos($encoded, 'image') !== false) {
                return 'vision';
            }
        }
        return 'text';
    }

    public function testTextGenerationModelIsExposedAsText(): void
    {
        $this->assertSame('text', $this->classify('@cf/meta/llama-3.1-8b-instruct', 'Text Generation'));
    }

    public function testVisionModelIsExposedAsVision(): void
    {
        $this->assertSame('vision', $this->classify('@cf/meta/llama-3.2-11b-vision-instruct', 'Text Generation'));
    }

    public function testAllowlistedImageModelIsExposedAsImage(): void
    {
        $this->assertSame('image', $this->classify('@cf/black-forest-labs/flux-1-schnell', 'Text-to-Image'));
    }

    /**
     * @dataProvider flux2ModelProvider
     */
    public function testFlux2ModelsAreExposedAsImage(string $id): void
    {
        $this->assertSame('image', $this->classify($id, 'Text-to-Image'), "{$id} should be an image model");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function flux2ModelProvider(): array
    {
        return [
            'flux-2-dev' => ['@cf/black-forest-labs/flux-2-dev'],
            'flux-2-klein-4b' => ['@cf/black-forest-labs/flux-2-klein-4b'],
            'flux-2-klein-9b' => ['@cf/black-forest-labs/flux-2-klein-9b'],
        ];
    }

    public function testNonAllowlistedImageModelIsExcluded(): void
    {
        // Stable Diffusion variants stream raw bytes, so they are not surfaced.
        $this->assertSame('excluded', $this->classify('@cf/stabilityai/stable-diffusion-xl-base-1.0', 'Text-to-Image'));
    }

    public function testMultimodalChatModelIsExposedAsVision(): void
    {
        // Mistral Small 3.1 is a Text Generation model allowlisted as a multimodal (image_url) chat
        // model, so it is surfaced as vision-capable and becomes the default for alt-text generation.
        $this->assertSame('vision', $this->classify('@cf/mistralai/mistral-small-3.1-24b-instruct', 'Text Generation'));
    }

    public function testImageToTextOnlyModelIsExcluded(): void
    {
        // LLaVA (Image-to-Text task) is no longer surfaced: the multimodal chat model handles vision.
        $this->assertSame('excluded', $this->classify('@cf/llava-hf/llava-1.5-7b-hf', 'Image-to-Text'));
    }

    public function testEmbeddingTaskIsExcluded(): void
    {
        $this->assertSame('excluded', $this->classify('@cf/baai/bge-m3', 'Text Embeddings'));
    }

    public function testSpeechTaskIsExcluded(): void
    {
        $this->assertSame('excluded', $this->classify('@cf/openai/whisper', 'Automatic Speech Recognition'));
    }

    public function testTaskAsBareStringIsHandled(): void
    {
        // Some catalog responses report task as a string rather than an object.
        $directory = new CloudflareModelMetadataDirectory();
        $body = (string) json_encode([
            'result' => [['name' => '@cf/meta/llama-3.1-8b-instruct', 'task' => 'Text Generation']],
            'success' => true,
        ]);
        $method = new ReflectionMethod(CloudflareModelMetadataDirectory::class, 'parseResponseToModelMetadataList');
        $method->setAccessible(true);
        /** @var list<ModelMetadata> $models */
        $models = $method->invoke($directory, new Response(200, [], $body));
        $this->assertCount(1, $models);
        $this->assertSame('@cf/meta/llama-3.1-8b-instruct', $models[0]->getId());
    }

    public function testPreferredModelsAreOrderedFirst(): void
    {
        $ids = array_map(
            static fn (ModelMetadata $m): string => $m->getId(),
            $this->parse([
                ['@cf/qwen/qwen2.5-coder-32b-instruct', 'Text Generation'],
                ['@cf/meta/llama-3.1-8b-instruct-fp8', 'Text Generation'],
                ['@cf/meta/llama-3.3-70b-instruct-fp8-fast', 'Text Generation'],
                ['@cf/some/unknown-model', 'Text Generation'],
            ])
        );

        // The priority list places llama-3.3-70b first, then llama-3.1-8b-fp8, then the coder.
        $this->assertSame('@cf/meta/llama-3.3-70b-instruct-fp8-fast', $ids[0]);
        $this->assertSame('@cf/meta/llama-3.1-8b-instruct-fp8', $ids[1]);
        $this->assertSame('@cf/qwen/qwen2.5-coder-32b-instruct', $ids[2]);
        // The unknown model is sorted after the preferred ones.
        $this->assertSame('@cf/some/unknown-model', $ids[3]);
    }

    public function testImageModelsAreOrderedAfterTextModels(): void
    {
        $ids = array_map(
            static fn (ModelMetadata $m): string => $m->getId(),
            $this->parse([
                ['@cf/black-forest-labs/flux-1-schnell', 'Text-to-Image'],
                ['@cf/meta/llama-3.1-8b-instruct', 'Text Generation'],
            ])
        );

        $this->assertSame('@cf/meta/llama-3.1-8b-instruct', $ids[0]);
        $this->assertSame('@cf/black-forest-labs/flux-1-schnell', $ids[1]);
    }

    public function testMissingResultThrows(): void
    {
        $directory = new CloudflareModelMetadataDirectory();
        $method = new ReflectionMethod(CloudflareModelMetadataDirectory::class, 'parseResponseToModelMetadataList');
        $method->setAccessible(true);

        $this->expectException(ResponseException::class);
        $method->invoke($directory, new Response(200, [], (string) json_encode(['success' => true])));
    }
}
