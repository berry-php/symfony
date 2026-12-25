<?php

declare(strict_types=1);

namespace Berry\Symfony\Locator\Trait;

use Berry\Element;
use Berry\Symfony\Locator\ComponentServiceLocator;
use Closure;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

use function Berry\unsafeRawText;

trait WithCacheLocator
{
    protected ?CacheInterface $cacheLocator = null;

    /**
     * Caches the rendered HTML. The key must contain everything the output depends on, like the user or locale.
     *
     * @param int $ttl Lifetime in seconds
     * @param Closure(): Element $render
     */
    protected function cache(string $key, int $ttl, Closure $render): Element
    {
        // PSR-6 forbids characters common in keys, like the @ of an email address
        $id = 'berry.' . rawurlencode($key);
        $cache = $this->cacheLocator ?? ComponentServiceLocator::getCache();

        return unsafeRawText($cache->get($id, static function (ItemInterface $item) use ($ttl, $render): string {
            $item->expiresAfter($ttl);

            return $render()->toString();
        }));
    }
}
