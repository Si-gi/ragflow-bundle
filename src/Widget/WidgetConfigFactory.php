<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Widget;

use SiGi\RagflowBundle\Assistant\AssistantRegistry;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the configuration handed to the JS widget.
 * Priority: Twig options > assistant config > widget config > translations.
 */
final class WidgetConfigFactory
{
    private const DOMAIN = 'si_gi_ragflow';
    private const LABELS = ['open', 'close', 'reset', 'send', 'sources', 'error', 'no_answer'];

    /**
     * @param array<string, mixed> $defaults si_gi_ragflow.widget
     */
    public function __construct(
        private readonly AssistantRegistry $assistants,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly array $defaults,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function create(?string $assistant = null, array $options = []): array
    {
        $definition = $this->assistants->get($assistant);
        $params = ['assistant' => $definition->name];

        $config = array_replace(
            $this->defaults,
            array_filter([
                'title' => $definition->title,
                'welcome_message' => $definition->welcomeMessage,
                'placeholder' => $definition->placeholder,
            ], static fn (?string $v): bool => null !== $v),
            $options,
        );

        foreach (['title', 'welcome_message', 'placeholder'] as $key) {
            $config[$key] ??= $this->translator->trans('widget.'.$key, [], self::DOMAIN);
        }

        $labels = [];
        foreach (self::LABELS as $label) {
            $labels[$label] = $this->translator->trans('widget.label.'.$label, [], self::DOMAIN);
        }

        return array_replace($config, [
            'assistant' => $definition->name,
            'labels' => array_replace($labels, \is_array($options['labels'] ?? null) ? $options['labels'] : []),
            'endpoints' => [
                'message' => $this->urlGenerator->generate('si_gi_ragflow_message', $params),
                'history' => $this->urlGenerator->generate('si_gi_ragflow_history', $params),
                'reset' => $this->urlGenerator->generate('si_gi_ragflow_reset', $params),
            ],
        ]);
    }
}
