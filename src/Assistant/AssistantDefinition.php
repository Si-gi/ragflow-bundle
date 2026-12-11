<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Assistant;

use SiGi\Ragflow\Model\Assistant;

/**
 * An assistant as exposed to the front: a public name plus display texts.
 */
final class AssistantDefinition
{
    public function __construct(
        public readonly string $name,
        public readonly Assistant $assistant,
        public readonly ?string $title = null,
        public readonly ?string $welcomeMessage = null,
        public readonly ?string $placeholder = null,
    ) {
    }
}
