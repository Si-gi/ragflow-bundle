<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Twig;

use SiGi\RagflowBundle\Widget\WidgetConfigFactory;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * {{ ragflow_chat() }}
 * {{ ragflow_chat('support', {mode: 'inline', title: 'Aide'}) }}
 * {{ ragflow_chat_config('support')|json_encode }}.
 */
final class RagflowExtension extends AbstractExtension
{
    private int $instances = 0;

    public function __construct(private readonly WidgetConfigFactory $configFactory)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ragflow_chat', $this->render(...), ['needs_environment' => true, 'is_safe' => ['html']]),
            new TwigFunction('ragflow_chat_config', $this->configFactory->create(...)),
        ];
    }

    /**
     * @param array<string, mixed> $options
     */
    public function render(Environment $twig, ?string $assistant = null, array $options = []): string
    {
        return $twig->render('@SiGiRagflow/widget.html.twig', [
            'config' => $this->configFactory->create($assistant, $options),
            'widget_id' => 'ragflow-chat-'.(++$this->instances),
        ]);
    }
}
