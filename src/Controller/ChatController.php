<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Controller;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SiGi\Ragflow\ConversationClientInterface;
use SiGi\Ragflow\Exception\RagflowException;
use SiGi\Ragflow\Model\Message;
use SiGi\RagflowBundle\Assistant\AssistantDefinition;
use SiGi\RagflowBundle\Assistant\AssistantRegistry;
use SiGi\RagflowBundle\Conversation\ConversationStoreInterface;
use SiGi\RagflowBundle\Http\AnswerStreamResponse;
use SiGi\RagflowBundle\Security\ChatAccessChecker;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * JSON/SSE endpoints used by the widget. Proxies RAGFlow: the API key never reaches the browser.
 */
final class ChatController
{
    private const DOMAIN = 'si_gi_ragflow';

    public function __construct(
        private readonly ConversationClientInterface $client,
        private readonly AssistantRegistry $assistants,
        private readonly ConversationStoreInterface $conversations,
        private readonly ChatAccessChecker $access,
        private readonly TranslatorInterface $translator,
        private readonly int $maxQuestionLength = 4000,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /** POST {prefix}/{assistant}/messages — body: {"question": "...", "stream": true} */
    public function message(Request $request, string $assistant): Response
    {
        $this->access->checkRequest($request);
        $definition = $this->resolve($assistant);
        [$question, $stream] = $this->readQuestion($request);

        try {
            $sessionId = $this->sessionFor($definition);

            if (!$stream) {
                return new JsonResponse($this->client->ask($definition->assistant, $question, $sessionId)->toArray());
            }
        } catch (RagflowException $e) {
            return new JsonResponse(['error' => $this->failure($e, $definition)], Response::HTTP_BAD_GATEWAY);
        }

        return new AnswerStreamResponse(
            fn (): iterable => $this->client->stream($definition->assistant, $question, $sessionId),
            fn (RagflowException $e): string => $this->failure($e, $definition),
        );
    }

    /** GET {prefix}/{assistant}/history */
    public function history(Request $request, string $assistant): JsonResponse
    {
        $this->access->checkRequest($request);
        $definition = $this->resolve($assistant);
        $sessionId = $this->conversations->get($definition);
        if (null === $sessionId) {
            return new JsonResponse(['messages' => []]);
        }

        try {
            $messages = $this->client->getHistory($definition->assistant, $sessionId);
        } catch (RagflowException $e) {
            $this->logger->warning('RAGFlow history unavailable, starting a new conversation: {message}', ['message' => $e->getMessage()]);
            $this->conversations->clear($definition);
            $messages = [];
        }

        return new JsonResponse(['messages' => array_map(static fn (Message $m): array => $m->toArray(), $messages)]);
    }

    /** DELETE {prefix}/{assistant}/session — starts a new conversation */
    public function reset(Request $request, string $assistant): Response
    {
        $this->access->checkRequest($request);
        $this->conversations->clear($this->resolve($assistant));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array{string, bool}
     */
    private function readQuestion(Request $request): array
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            throw new BadRequestHttpException('Invalid JSON body.');
        }

        $question = trim(\is_string($payload['question'] ?? null) ? $payload['question'] : '');
        if ('' === $question) {
            throw new BadRequestHttpException($this->translator->trans('error.empty_question', [], self::DOMAIN));
        }
        if (mb_strlen($question) > $this->maxQuestionLength) {
            throw new BadRequestHttpException($this->translator->trans('error.question_too_long', ['%max%' => $this->maxQuestionLength], self::DOMAIN));
        }

        return [$question, false !== ($payload['stream'] ?? true)];
    }

    /**
     * Created before streaming: the Symfony session is saved (and unlocked) before the body is sent.
     */
    private function sessionFor(AssistantDefinition $definition): string
    {
        $sessionId = $this->conversations->get($definition);
        if (null === $sessionId) {
            $sessionId = $this->client->createSession($definition->assistant);
            $this->conversations->set($definition, $sessionId);
        }

        return $sessionId;
    }

    private function resolve(string $name): AssistantDefinition
    {
        if (!$this->assistants->has($name)) {
            throw new NotFoundHttpException(\sprintf('Unknown assistant "%s".', $name));
        }

        return $this->assistants->get($name);
    }

    private function failure(RagflowException $e, AssistantDefinition $definition): string
    {
        $this->logger->error('RAGFlow error: {message}', ['message' => $e->getMessage(), 'assistant' => $definition->name, 'exception' => $e]);

        return $this->translator->trans('error.unavailable', [], self::DOMAIN);
    }
}
