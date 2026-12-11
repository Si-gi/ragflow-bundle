<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Controller;

use SiGi\RagflowBundle\Assistant\AssistantRegistry;
use SiGi\RagflowBundle\Security\ChatAccessChecker;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * GET {prefix}/chat/{assistant?} — standalone full-page chat.
 */
final class ChatPageController
{
    public function __construct(
        private readonly AssistantRegistry $assistants,
        private readonly ChatAccessChecker $access,
        private readonly Environment $twig,
    ) {
    }

    public function __invoke(?string $assistant = null): Response
    {
        $this->access->checkRole();
        if (null !== $assistant && !$this->assistants->has($assistant)) {
            throw new NotFoundHttpException(\sprintf('Unknown assistant "%s".', $assistant));
        }

        return new Response($this->twig->render('@SiGiRagflow/page.html.twig', [
            'assistant' => $this->assistants->get($assistant)->name,
        ]));
    }
}
