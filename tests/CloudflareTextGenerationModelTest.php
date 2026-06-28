<?php

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;
use WordPress\AiClient\Tools\DTO\FunctionResponse;
use WordPress\CloudflareAiProvider\Models\CloudflareTextGenerationModel;

/**
 * @covers \WordPress\CloudflareAiProvider\Models\CloudflareTextGenerationModel
 */
final class CloudflareTextGenerationModelTest extends TestCase
{
    private function makeModel(?ModelConfig $config = null, string $id = '@cf/meta/llama-3.1-8b-instruct'): CloudflareTextGenerationModel
    {
        $modelMetadata = new ModelMetadata($id, $id, [], []);
        $providerMetadata = new ProviderMetadata('cloudflare', 'Cloudflare Workers AI', ProviderTypeEnum::cloud());
        $model = new CloudflareTextGenerationModel($modelMetadata, $providerMetadata);
        $model->setConfig($config ?? new ModelConfig());
        return $model;
    }

    /**
     * @param list<Message> $prompt
     * @return array<string, mixed>
     */
    private function buildParams(CloudflareTextGenerationModel $model, array $prompt): array
    {
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'prepareGenerateTextParams');
        $method->setAccessible(true);
        /** @var array<string, mixed> $params */
        $params = $method->invoke($model, $prompt);
        return $params;
    }

    private function parse(CloudflareTextGenerationModel $model, string $jsonBody): \WordPress\AiClient\Results\DTO\GenerativeAiResult
    {
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'parseResponseToGenerativeAiResult');
        $method->setAccessible(true);
        return $method->invoke($model, new Response(200, [], $jsonBody));
    }

    /**
     * @return list<Message>
     */
    private function userPrompt(string $text = 'Hello'): array
    {
        return [new Message(MessageRoleEnum::user(), [new MessagePart($text)])];
    }

    public function testRequestBuildsChatCompletionsShape(): void
    {
        $config = new ModelConfig();
        $config->setSystemInstruction('You are helpful.');
        $model = $this->makeModel($config);

        $params = $this->buildParams($model, $this->userPrompt('Hi there'));

        $this->assertSame('@cf/meta/llama-3.1-8b-instruct', $params['model']);
        $this->assertFalse($params['stream']);
        $this->assertSame('system', $params['messages'][0]['role']);
        $this->assertSame('You are helpful.', $params['messages'][0]['content']);
        $this->assertSame('user', $params['messages'][1]['role']);
        $this->assertSame('Hi there', $params['messages'][1]['content']);
    }

    public function testNumericParamsPassedThrough(): void
    {
        $config = new ModelConfig();
        $config->setMaxTokens(512);
        $config->setTemperature(0.7);
        $config->setTopP(0.9);
        $config->setStopSequences(['END']);
        $config->setPresencePenalty(0.5);
        $config->setFrequencyPenalty(0.25);
        $model = $this->makeModel($config);

        $params = $this->buildParams($model, $this->userPrompt());

        $this->assertSame(512, $params['max_tokens']);
        $this->assertEqualsWithDelta(0.7, $params['temperature'], 0.0001);
        $this->assertEqualsWithDelta(0.9, $params['top_p'], 0.0001);
        $this->assertSame(['END'], $params['stop']);
        $this->assertEqualsWithDelta(0.5, $params['presence_penalty'], 0.0001);
        $this->assertEqualsWithDelta(0.25, $params['frequency_penalty'], 0.0001);
    }

    public function testJsonObjectModeWhenNoSchema(): void
    {
        $config = new ModelConfig();
        $config->setOutputMimeType('application/json');
        $model = $this->makeModel($config);

        $params = $this->buildParams($model, $this->userPrompt());

        $this->assertSame(['type' => 'json_object'], $params['response_format']);
    }

    public function testJsonSchemaModeWhenSchemaProvided(): void
    {
        $config = new ModelConfig();
        $config->setOutputMimeType('application/json');
        $config->setOutputSchema(['type' => 'object', 'properties' => ['x' => ['type' => 'string']]]);
        $model = $this->makeModel($config);

        $params = $this->buildParams($model, $this->userPrompt());

        $this->assertSame('json_schema', $params['response_format']['type']);
        $this->assertTrue($params['response_format']['json_schema']['strict']);
        $this->assertSame('response_schema', $params['response_format']['json_schema']['name']);
    }

    public function testToolsParamFromFunctionDeclarations(): void
    {
        $config = new ModelConfig();
        $config->setFunctionDeclarations([
            new FunctionDeclaration('get_weather', 'Get weather', ['type' => 'object']),
        ]);
        $model = $this->makeModel($config);

        $params = $this->buildParams($model, $this->userPrompt());

        $this->assertSame('function', $params['tools'][0]['type']);
        $this->assertSame('get_weather', $params['tools'][0]['function']['name']);
        $this->assertSame('Get weather', $params['tools'][0]['function']['description']);
    }

    public function testCustomOptionConflictThrows(): void
    {
        $config = new ModelConfig();
        $config->setCustomOptions(['model' => 'override']);
        $model = $this->makeModel($config);

        $this->expectException(InvalidArgumentException::class);
        $this->buildParams($model, $this->userPrompt());
    }

    public function testCustomOptionMerged(): void
    {
        $config = new ModelConfig();
        $config->setCustomOptions(['seed' => 42]);
        $model = $this->makeModel($config);

        $params = $this->buildParams($model, $this->userPrompt());

        $this->assertSame(42, $params['seed']);
    }

    public function testImagePartProducesArrayContent(): void
    {
        $dataUri = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $parts = [
            new MessagePart('What is in this image?'),
            new MessagePart(new File($dataUri, 'image/png')),
        ];
        $model = $this->makeModel();

        $params = $this->buildParams($model, [new Message(MessageRoleEnum::user(), $parts)]);

        $content = $params['messages'][0]['content'];
        $this->assertIsArray($content);
        $this->assertSame('text', $content[0]['type']);
        $this->assertSame('image_url', $content[1]['type']);
        $this->assertStringStartsWith('data:image/png', $content[1]['image_url']['url']);
    }

    public function testFunctionResponseBecomesToolMessage(): void
    {
        $part = new MessagePart(new FunctionResponse('call_1', 'get_weather', ['temp' => 20]));
        $model = $this->makeModel();

        $params = $this->buildParams($model, [new Message(MessageRoleEnum::user(), [$part])]);

        $msg = $params['messages'][0];
        $this->assertSame('tool', $msg['role']);
        $this->assertSame('call_1', $msg['tool_call_id']);
        $this->assertSame('{"temp":20}', $msg['content']);
    }

    public function testFunctionCallBecomesAssistantToolCalls(): void
    {
        $part = new MessagePart(new FunctionCall('call_1', 'get_weather', ['city' => 'Paris']));
        $model = $this->makeModel();

        $params = $this->buildParams($model, [new Message(MessageRoleEnum::model(), [$part])]);

        $msg = $params['messages'][0];
        $this->assertSame('assistant', $msg['role']);
        $this->assertSame('call_1', $msg['tool_calls'][0]['id']);
        $this->assertSame('function', $msg['tool_calls'][0]['type']);
        $this->assertSame('get_weather', $msg['tool_calls'][0]['function']['name']);
        $this->assertSame('{"city":"Paris"}', $msg['tool_calls'][0]['function']['arguments']);
    }

    public function testParseTextResponse(): void
    {
        $body = (string) json_encode([
            'id' => 'chatcmpl-1',
            'choices' => [
                ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Hello world.'], 'finish_reason' => 'stop'],
            ],
            'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 3, 'total_tokens' => 8],
        ]);
        $result = $this->parse($this->makeModel(), $body);

        $this->assertSame('chatcmpl-1', $result->getId());
        $this->assertSame('Hello world.', $result->toText());
        $this->assertTrue($result->getCandidates()[0]->getFinishReason()->isStop());
        $this->assertSame(5, $result->getTokenUsage()->getPromptTokens());
        $this->assertSame(8, $result->getTokenUsage()->getTotalTokens());
    }

    public function testParseReasoningContentField(): void
    {
        $body = (string) json_encode([
            'id' => 'r1',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'reasoning_content' => 'Let me think.',
                        'content' => 'Final answer.',
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
        ]);
        $result = $this->parse($this->makeModel(), $body);

        $parts = $result->getCandidates()[0]->getMessage()->getParts();
        $thought = array_values(array_filter($parts, static fn ($p) => $p->getChannel()->isThought()));
        $this->assertCount(1, $thought);
        $this->assertSame('Let me think.', $thought[0]->getText());
        $this->assertSame('Final answer.', $result->toText());
    }

    public function testParseInlineThinkTags(): void
    {
        $body = (string) json_encode([
            'id' => 't1',
            'choices' => [
                [
                    'message' => ['role' => 'assistant', 'content' => '<think>reasoning here</think>Visible answer.'],
                    'finish_reason' => 'stop',
                ],
            ],
        ]);
        $result = $this->parse($this->makeModel(), $body);

        $this->assertSame('Visible answer.', $result->toText());
        $parts = $result->getCandidates()[0]->getMessage()->getParts();
        $thought = array_values(array_filter($parts, static fn ($p) => $p->getChannel()->isThought()));
        $this->assertCount(1, $thought);
        $this->assertSame('reasoning here', $thought[0]->getText());
    }

    public function testParseToolCallResponse(): void
    {
        $body = (string) json_encode([
            'id' => 'tc1',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [
                            ['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'f', 'arguments' => '{"a":1}']],
                        ],
                    ],
                    'finish_reason' => 'tool_calls',
                ],
            ],
        ]);
        $result = $this->parse($this->makeModel(), $body);

        $candidate = $result->getCandidates()[0];
        $this->assertTrue($candidate->getFinishReason()->isToolCalls());
        $call = null;
        foreach ($candidate->getMessage()->getParts() as $part) {
            if ($part->getType()->isFunctionCall()) {
                $call = $part->getFunctionCall();
            }
        }
        $this->assertNotNull($call);
        $this->assertSame('f', $call->getName());
        $this->assertSame(['a' => 1], $call->getArgs());
    }

    public function testFinishReasonLengthAndContentFilter(): void
    {
        $make = function (string $reason): \WordPress\AiClient\Results\Enums\FinishReasonEnum {
            $body = (string) json_encode([
                'id' => 'x',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'partial'], 'finish_reason' => $reason]],
            ]);
            return $this->parse($this->makeModel(), $body)->getCandidates()[0]->getFinishReason();
        };

        $this->assertTrue($make('length')->isLength());
        $this->assertTrue($make('content_filter')->isContentFilter());
    }

    public function testMultipleChoicesProduceMultipleCandidates(): void
    {
        $body = (string) json_encode([
            'id' => 'multi',
            'choices' => [
                ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'A'], 'finish_reason' => 'stop'],
                ['index' => 1, 'message' => ['role' => 'assistant', 'content' => 'B'], 'finish_reason' => 'stop'],
            ],
        ]);
        $result = $this->parse($this->makeModel(), $body);

        $this->assertCount(2, $result->getCandidates());
    }

    public function testMissingChoicesThrows(): void
    {
        $this->expectException(ResponseException::class);
        $this->parse($this->makeModel(), (string) json_encode(['id' => 'x']));
    }

    /**
     * @dataProvider nativeVisionModelProvider
     */
    public function testUsesNativeVisionEndpoint(string $modelId, bool $expected): void
    {
        $model = $this->makeModel(null, $modelId);
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'usesNativeVisionEndpoint');
        $method->setAccessible(true);
        $this->assertSame($expected, $method->invoke($model));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function nativeVisionModelProvider(): array
    {
        return [
            'llava native' => ['@cf/llava-hf/llava-1.5-7b-hf', true],
            'llama vision native' => ['@cf/meta/llama-3.2-11b-vision-instruct', true],
            'mistral multimodal chat' => ['@cf/mistralai/mistral-small-3.1-24b-instruct', false],
            'plain text model' => ['@cf/meta/llama-3.3-70b-instruct-fp8-fast', false],
        ];
    }

    public function testExtractImageBytesReturnsByteArray(): void
    {
        $binary = 'ABC'; // bytes 65, 66, 67
        $file = new File('data:image/png;base64,' . base64_encode($binary), 'image/png');
        $prompt = [new Message(MessageRoleEnum::user(), [new MessagePart('Describe'), new MessagePart($file)])];

        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'extractImageBytes');
        $method->setAccessible(true);
        $this->assertSame([65, 66, 67], $method->invoke($this->makeModel(), $prompt));
    }

    public function testExtractImageBytesReturnsNullWithoutImage(): void
    {
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'extractImageBytes');
        $method->setAccessible(true);
        $this->assertNull($method->invoke($this->makeModel(), $this->userPrompt('just text')));
    }

    public function testBuildVisionPromptCombinesSystemAndText(): void
    {
        $config = new ModelConfig();
        $config->setSystemInstruction('You write alt text.');
        $model = $this->makeModel($config);

        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'buildVisionPrompt');
        $method->setAccessible(true);
        $prompt = [new Message(MessageRoleEnum::user(), [new MessagePart('Describe this image.')])];
        $this->assertSame("You write alt text.\n\nDescribe this image.", $method->invoke($model, $prompt));
    }

    public function testPrepareVisionParamsIncludesPromptImageAndDefaultMaxTokens(): void
    {
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'prepareVisionParams');
        $method->setAccessible(true);
        $prompt = [new Message(MessageRoleEnum::user(), [new MessagePart('Describe')])];
        /** @var array<string, mixed> $params */
        $params = $method->invoke($this->makeModel(), $prompt, [1, 2, 3]);

        $this->assertSame('Describe', $params['prompt']);
        $this->assertSame([1, 2, 3], $params['image']);
        $this->assertSame(512, $params['max_tokens']);
    }

    public function testParseNativeVisionResponse(): void
    {
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'parseNativeResponseToGenerativeAiResult');
        $method->setAccessible(true);
        $body = (string) json_encode(['result' => ['response' => 'A yellow circle on blue.'], 'success' => true]);
        /** @var \WordPress\AiClient\Results\DTO\GenerativeAiResult $result */
        $result = $method->invoke($this->makeModel(), new Response(200, [], $body));

        $this->assertSame('A yellow circle on blue.', $result->toText());
        $this->assertTrue($result->getCandidates()[0]->getFinishReason()->isStop());
    }

    public function testParseNativeVisionResponseAcceptsDescriptionKey(): void
    {
        // Image-to-text models (e.g. LLaVA) return the text under result.description, not result.response.
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'parseNativeResponseToGenerativeAiResult');
        $method->setAccessible(true);
        $body = (string) json_encode(['result' => ['description' => 'A cat on a sofa.'], 'success' => true]);
        /** @var \WordPress\AiClient\Results\DTO\GenerativeAiResult $result */
        $result = $method->invoke($this->makeModel(), new Response(200, [], $body));

        $this->assertSame('A cat on a sofa.', $result->toText());
        $this->assertTrue($result->getCandidates()[0]->getFinishReason()->isStop());
    }

    public function testParseNativeVisionResponseMissingThrows(): void
    {
        $method = new ReflectionMethod(CloudflareTextGenerationModel::class, 'parseNativeResponseToGenerativeAiResult');
        $method->setAccessible(true);
        $this->expectException(ResponseException::class);
        $method->invoke($this->makeModel(), new Response(200, [], (string) json_encode(['result' => []])));
    }
}
