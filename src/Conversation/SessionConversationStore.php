<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Conversation;

use SiGi\RagflowBundle\Assistant\AssistantDefinition;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Stores the conversation in the Symfony session: a browser can never read
 * or hijack another visitor's conversation.
 */
final class SessionConversationStore implements ConversationStoreInterface
{
    private const PREFIX = '_si_gi_ragflow.session.';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function get(AssistantDefinition $assistant): ?string
    {
        $value = $this->requestStack->getSession()->get(self::PREFIX.$assistant->name);

        return \is_string($value) && '' !== $value ? $value : null;
    }

    public function set(AssistantDefinition $assistant, string $sessionId): void
    {
        $this->requestStack->getSession()->set(self::PREFIX.$assistant->name, $sessionId);
    }

    public function clear(AssistantDefinition $assistant): void
    {
        $this->requestStack->getSession()->remove(self::PREFIX.$assistant->name);
    }
}
