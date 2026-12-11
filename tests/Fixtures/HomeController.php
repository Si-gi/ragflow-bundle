<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Tests\Fixtures;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final class HomeController
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->createTemplate('<body>{{ ragflow_chat() }}{{ ragflow_chat("rh", {mode: "inline"}) }}</body>')->render());
    }
}
