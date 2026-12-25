<?php

declare(strict_types=1);

namespace Tests\Unit\Locator;

use Berry\Element;
use Berry\Symfony\Locator\Trait\WithCacheLocator;
use Closure;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

use function Berry\Html\div;

class WithCacheLocatorImplementation
{
    use WithCacheLocator;

    public function __construct()
    {
        $this->cacheLocator = new ArrayAdapter();
    }

    /**
     * @param Closure(): Element $render
     */
    public function testCache(string $key, int $ttl, Closure $render): string
    {
        return $this->cache($key, $ttl, $render)->toString();
    }
}

test('cache renders each key once until it expires', function () {
    $impl = new WithCacheLocatorImplementation();
    $renders = 0;
    $render = function () use (&$renders): Element {
        $renders++;

        return div()->text('<' . $renders . '>');
    };

    expect($impl->testCache('a', 60, $render))->toBe('<div>&lt;1&gt;</div>');
    expect($impl->testCache('a', 60, $render))->toBe('<div>&lt;1&gt;</div>');
    expect($impl->testCache('b', 60, $render))->toBe('<div>&lt;2&gt;</div>');

    expect($impl->testCache('expired', 0, $render))->toBe('<div>&lt;3&gt;</div>');
    expect($impl->testCache('expired', 0, $render))->toBe('<div>&lt;4&gt;</div>');
});

test('cache accepts keys with characters reserved by PSR-6', function () {
    $impl = new WithCacheLocatorImplementation();

    expect($impl->testCache('a@b.de', 60, static fn(): Element => div()->text('1')))->toBe('<div>1</div>');
    expect($impl->testCache('a:b.de', 60, static fn(): Element => div()->text('2')))->toBe('<div>2</div>');
});
