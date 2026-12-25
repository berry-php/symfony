<?php

declare(strict_types=1);

namespace Berry\Symfony\Locator\Trait;

use Berry\Symfony\Locator\ComponentServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

trait WithRequestLocator
{
    protected ?RequestStack $requestStackLocator = null;

    protected function getRequest(): ?Request
    {
        return ($this->requestStackLocator ?? ComponentServiceLocator::getRequestStack())->getCurrentRequest();
    }

    protected function isCurrentRoute(string ...$names): bool
    {
        return in_array($this->getRequest()?->attributes->get('_route'), $names, true);
    }

    /**
     * Returns all flash messages by type and removes them from the session.
     *
     * @return array<string, list<mixed>>
     */
    protected function getFlashes(): array
    {
        $request = $this->getRequest();

        if ($request === null || !$request->hasSession()) {
            return [];
        }

        $session = $request->getSession();

        // reading flashes would start a session for every visitor and make the page uncacheable
        if (!$session->isStarted() && !$request->hasPreviousSession()) {
            return [];
        }

        if (!$session instanceof FlashBagAwareSessionInterface) {
            return [];
        }

        /** @var array<string, list<mixed>> */
        return $session->getFlashBag()->all();
    }
}
