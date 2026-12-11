<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Conversation;

use SiGi\RagflowBundle\Assistant\AssistantDefinition;

/**
 * Remembers the RAGFlow session id of the current visitor, per assistant.
 * Default implementation: the Symfony session. Override the alias to store it
 * elsewhere (database, user entity...).
 */
interface ConversationStoreInterface
{
    public function get(AssistantDefinition $assistant): ?string;

    public function set(AssistantDefinition $assistant, string $sessionId): void;

    public function clear(AssistantDefinition $assistant): void;
}
