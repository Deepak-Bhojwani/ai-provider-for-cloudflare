<?php

declare(strict_types=1);

namespace WordPress\CloudflareAiProvider\Models;

use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\ImageGeneration\Contracts\ImageGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\CloudflareAiProvider\Provider\CloudflareProvider;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal exception text, not browser output.

/**
 * Class for a Cloudflare Workers AI image generation model (the FLUX family).
 *
 * Image generation is not available through Cloudflare's OpenAI-compatible endpoint; it uses the
 * native run endpoint (`…/ai/run/{model}`). For FLUX schnell the request body is a JSON object of
 * `prompt`, `steps` (default 4, maximum 8) and an optional `seed`, and the response is
 * `{"result": {"image": "<base64 jpeg>"}, "success": true, "errors": []}` with the image bytes inline.
 *
 * FLUX schnell produces a single fixed-size (square) image per request, so multiple candidates are
 * obtained by issuing additional requests with a varied seed.
 *
 * @since 1.0.0
 *
 * @phpstan-type ImageResultData array{image?: string}
 * @phpstan-type ImageResponseData array{result?: ImageResultData}
 */
class CloudflareImageGenerationModel extends AbstractApiBasedModel implements ImageGenerationModelInterface
{
    /**
     * Minimum HTTP request timeout, in seconds, for image generation.
     *
     * Image generation is significantly slower than text generation (including model cold starts), so
     * a longer timeout than the typical default is required to avoid premature timeouts.
     *
     * @since 1.0.0
     *
     * @var float
     */
    private const MIN_REQUEST_TIMEOUT = 60.0;

    /**
     * Default number of diffusion steps for FLUX schnell.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const DEFAULT_STEPS = 4;

    /**
     * Maximum number of diffusion steps accepted by FLUX schnell on Workers AI.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_STEPS = 8;

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    public function generateImageResult(array $prompt): GenerativeAiResult
    {
        $httpTransporter = $this->getHttpTransporter();
        $params = $this->prepareGenerateImageParams($prompt);

        $config = $this->getConfig();
        $candidateCount = $config->getCandidateCount();
        $iterations = (is_int($candidateCount) && $candidateCount > 0) ? $candidateCount : 1;

        $url = CloudflareProvider::url('run/' . $this->metadata()->getId());
        $requestOptions = $this->resolveRequestOptions();

        $candidates = [];
        for ($i = 0; $i < $iterations; $i++) {
            // Vary the seed across iterations so multiple candidates are not identical.
            $iterationParams = $params;
            if (isset($iterationParams['seed']) && is_int($iterationParams['seed'])) {
                $iterationParams['seed'] += $i;
            }

            $request = new Request(
                HttpMethodEnum::POST(),
                $url,
                ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
                $iterationParams,
                $requestOptions
            );

            // Add authentication credentials to the request.
            $request = $this->getRequestAuthentication()->authenticateRequest($request);

            $response = $httpTransporter->send($request);
            ResponseUtil::throwIfNotSuccessful($response);

            foreach ($this->parseResponseToCandidates($response) as $candidate) {
                $candidates[] = $candidate;
            }
        }

        return new GenerativeAiResult(
            'img-' . substr(md5(uniqid('', true)), 0, 12),
            $candidates,
            new TokenUsage(0, 0, 0),
            $this->providerMetadata(),
            $this->metadata()
        );
    }

    /**
     * Resolves the request options, ensuring a timeout long enough for image generation.
     *
     * @since 1.0.0
     *
     * @return RequestOptions The request options to use for the image generation request.
     */
    protected function resolveRequestOptions(): RequestOptions
    {
        $existing = $this->getRequestOptions();
        // Clone so the configured options object is not mutated.
        $options = $existing !== null ? RequestOptions::fromArray($existing->toArray()) : new RequestOptions();

        $timeout = $options->getTimeout();
        if ($timeout === null || $timeout < self::MIN_REQUEST_TIMEOUT) {
            $options->setTimeout(self::MIN_REQUEST_TIMEOUT);
        }

        return $options;
    }

    /**
     * Prepares the given prompt and the model configuration into parameters for the API request.
     *
     * @since 1.0.0
     *
     * @param list<Message> $prompt The prompt to generate an image for.
     * @return array<string, mixed> The parameters for the API request.
     */
    protected function prepareGenerateImageParams(array $prompt): array
    {
        $config = $this->getConfig();

        $params = [
            'prompt' => $this->preparePromptParam($prompt),
            'steps' => self::DEFAULT_STEPS,
        ];

        /*
         * Any custom options are added to the parameters as well. This lets developers tune
         * provider-specific options (e.g. seed, negative_prompt) or override the defaults. The
         * steps value is clamped to what FLUX schnell accepts.
         */
        $customOptions = $config->getCustomOptions();
        foreach ($customOptions as $key => $value) {
            $params[$key] = $value;
        }

        if (isset($params['steps']) && is_numeric($params['steps'])) {
            $params['steps'] = max(1, min((int) $params['steps'], self::MAX_STEPS));
        }

        return $params;
    }

    /**
     * Extracts the prompt text from the messages.
     *
     * @since 1.0.0
     *
     * @param list<Message> $messages The messages to prepare. The Cloudflare image API accepts a
     *                                single text prompt.
     * @return string The prepared prompt parameter.
     * @throws InvalidArgumentException If the messages do not contain a single user text prompt.
     */
    protected function preparePromptParam(array $messages): string
    {
        if (count($messages) !== 1) {
            throw new InvalidArgumentException(
                'The Cloudflare image generation API requires a single user message as prompt.'
            );
        }
        $message = $messages[0];
        if (!$message->getRole()->isUser()) {
            throw new InvalidArgumentException(
                'The Cloudflare image generation API requires a user message as prompt.'
            );
        }

        $text = null;
        foreach ($message->getParts() as $part) {
            $partText = $part->getText();
            if ($partText !== null) {
                $text = $partText;
                break;
            }
        }

        if ($text === null) {
            throw new InvalidArgumentException(
                'The Cloudflare image generation API requires a single text message part as prompt.'
            );
        }

        return $text;
    }

    /**
     * Parses the API response into a list of candidates.
     *
     * @since 1.0.0
     *
     * @param Response $response The response from the API endpoint.
     * @return list<Candidate> The parsed candidates.
     */
    protected function parseResponseToCandidates(Response $response): array
    {
        /** @var ImageResponseData $responseData */
        $responseData = $response->getData();

        if (!isset($responseData['result']) || !is_array($responseData['result'])) {
            throw ResponseException::fromMissingData($this->providerMetadata()->getName(), 'result');
        }

        $result = $responseData['result'];
        if (!isset($result['image']) || !is_string($result['image']) || $result['image'] === '') {
            throw ResponseException::fromMissingData($this->providerMetadata()->getName(), 'result.image');
        }

        $base64 = $result['image'];
        $imageFile = new File($base64, $this->detectMimeType($base64));

        return [
            new Candidate(
                new Message(MessageRoleEnum::model(), [new MessagePart($imageFile)]),
                FinishReasonEnum::stop()
            ),
        ];
    }

    /**
     * Detects the image MIME type from the leading characters of its base64 representation.
     *
     * @since 1.0.0
     *
     * @param string $base64 The base64-encoded image data.
     * @return string The detected MIME type, defaulting to image/jpeg.
     */
    protected function detectMimeType(string $base64): string
    {
        if (strncmp($base64, 'iVBORw0KGg', 10) === 0) {
            return 'image/png';
        }
        if (strncmp($base64, 'R0lGOD', 6) === 0) {
            return 'image/gif';
        }
        if (strncmp($base64, 'UklGR', 5) === 0) {
            return 'image/webp';
        }
        return 'image/jpeg';
    }
}
