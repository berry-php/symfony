<?php

declare(strict_types=1);

namespace Berry\Symfony\EventListener;

use Berry\Element;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ViewEvent;

final class ElementResponseListener
{
    public function __invoke(ViewEvent $event): void
    {
        /** @var mixed $result */
        $result = $event->getControllerResult();

        if ($result instanceof Element) {
            $event->setResponse(new Response($result->toString()));
        }
    }
}
