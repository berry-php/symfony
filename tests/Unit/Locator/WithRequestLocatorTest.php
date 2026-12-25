<?php

declare(strict_types=1);

namespace Tests\Unit\Locator;

use Berry\Symfony\Locator\Trait\WithRequestLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class WithRequestLocatorImplementation
{
    use WithRequestLocator;

    public function __construct(?Request $request)
    {
        $this->requestStackLocator = new RequestStack();

        if ($request !== null) {
            $this->requestStackLocator->push($request);
        }
    }

    public function testGetRequest(): ?Request
    {
        return $this->getRequest();
    }

    public function testIsCurrentRoute(string ...$names): bool
    {
        return $this->isCurrentRoute(...$names);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function testGetFlashes(): array
    {
        return $this->getFlashes();
    }
}

test('request helpers work outside of a request', function () {
    $impl = new WithRequestLocatorImplementation(null);

    expect($impl->testGetRequest())->toBeNull();
    expect($impl->testIsCurrentRoute('app_index'))->toBeFalse();
    expect($impl->testGetFlashes())->toBe([]);
});

test('isCurrentRoute matches any of the given routes', function () {
    $request = new Request(attributes: ['_route' => 'app_index']);
    $impl = new WithRequestLocatorImplementation($request);

    expect($impl->testGetRequest())->toBe($request);
    expect($impl->testIsCurrentRoute('app_other', 'app_index'))->toBeTrue();
    expect($impl->testIsCurrentRoute('app_other'))->toBeFalse();
    expect($impl->testIsCurrentRoute())->toBeFalse();
});

test('getFlashes returns each message once', function () {
    $session = new Session(new MockArraySessionStorage());
    $session->getFlashBag()->add('success', 'Saved');
    $request = new Request();
    $request->setSession($session);
    $impl = new WithRequestLocatorImplementation($request);

    expect($impl->testGetFlashes())->toBe(['success' => ['Saved']]);
    expect($impl->testGetFlashes())->toBe([]);
});

test('getFlashes does not start a session for new visitors', function () {
    $session = new Session(new MockArraySessionStorage());
    $request = new Request();
    $request->setSession($session);

    expect((new WithRequestLocatorImplementation($request))->testGetFlashes())->toBe([]);
    expect($session->isStarted())->toBeFalse();
});

test('getFlashes reads messages stored by a previous request', function () {
    $storage = new MockArraySessionStorage();
    $storage->setSessionData(['_symfony_flashes' => ['success' => ['Saved']]]);
    $session = new Session($storage);
    $request = new Request(cookies: [$session->getName() => 'id']);
    $request->setSession($session);

    expect($session->isStarted())->toBeFalse();
    expect((new WithRequestLocatorImplementation($request))->testGetFlashes())->toBe(['success' => ['Saved']]);
});
