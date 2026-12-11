<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Who may use the chat endpoints.
 */
final class ChatAccessChecker
{
    /** Custom header: cross-site requests need a CORS preflight, which acts as CSRF protection. */
    public const HEADER = 'X-Ragflow-Chat';

    public function __construct(
        private readonly ?string $role = null,
        private readonly ?AuthorizationCheckerInterface $authorizationChecker = null,
    ) {
    }

    /**
     * For the XHR endpoints.
     */
    public function checkRequest(Request $request): void
    {
        $this->checkRole();

        if (!$request->headers->has(self::HEADER)) {
            throw new BadRequestHttpException(\sprintf('Missing %s header.', self::HEADER));
        }
    }

    public function checkRole(): void
    {
        if (null === $this->role) {
            return;
        }
        if (!$this->authorizationChecker instanceof AuthorizationCheckerInterface) {
            throw new \LogicException('si_gi_ragflow.security.role requires symfony/security-bundle.');
        }
        if (!$this->authorizationChecker->isGranted($this->role)) {
            throw new AccessDeniedHttpException();
        }
    }
}
