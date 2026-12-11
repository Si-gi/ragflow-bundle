<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Assistant;

use SiGi\Ragflow\Model\Assistant;
use SiGi\Ragflow\Model\AssistantType;

/**
 * Assistants declared in si_gi_ragflow.assistants, indexed by name.
 */
final class AssistantRegistry
{
    /** @var array<string, AssistantDefinition> */
    private array $definitions = [];

    /**
     * @param array<string, array{type: string, id: string, title?: ?string, welcome_message?: ?string, placeholder?: ?string}> $config
     */
    public function __construct(array $config, private readonly string $defaultName)
    {
        foreach ($config as $name => $item) {
            $this->definitions[$name] = new AssistantDefinition(
                $name,
                new Assistant(AssistantType::from($item['type']), $item['id']),
                $item['title'] ?? null,
                $item['welcome_message'] ?? null,
                $item['placeholder'] ?? null,
            );
        }
    }

    public function has(string $name): bool
    {
        return isset($this->definitions[$name]);
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function get(?string $name = null): AssistantDefinition
    {
        $name ??= $this->defaultName;

        return $this->definitions[$name] ?? throw new \InvalidArgumentException(\sprintf('Unknown RAGFlow assistant "%s". Available: %s.', $name, implode(', ', array_keys($this->definitions))));
    }

    /**
     * @return array<string, AssistantDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }
}
