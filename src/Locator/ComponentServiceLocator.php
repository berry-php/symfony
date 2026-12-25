<?php

declare(strict_types=1);

namespace Berry\Symfony\Locator;

use Berry\Symfony\Form\FormRendererInterface;
use Override;
use Berry\Symfony\UX\IconFactoryInterface;
use Symfony\Component\Asset\Packages;
use Symfony\Component\AssetMapper\ImportMap\ImportMapRenderer;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment as TwigEnvironment;

class ComponentServiceLocator extends AbstractServiceLocator
{
    #[Override]
    public static function services(): array
    {
        return [
            AuthorizationCheckerInterface::class,
            CsrfTokenManagerInterface::class,
            IconFactoryInterface::class,
            Packages::class,
            RequestStack::class,
            CacheInterface::class,
            RouterInterface::class,
            TokenStorageInterface::class,
            TranslatorInterface::class,
            TwigEnvironment::class,
            FormRendererInterface::class,
            'parameter_bag' => ContainerBagInterface::class,
            'asset_mapper.importmap.renderer' => ImportMapRenderer::class,
        ];
    }

    public static function getAuthorizationChecker(): AuthorizationCheckerInterface
    {
        /** @var AuthorizationCheckerInterface */
        return self::getService(AuthorizationCheckerInterface::class, 'symfony/security-bundle');
    }

    public static function getCsrfTokenManager(): CsrfTokenManagerInterface
    {
        /** @var CsrfTokenManagerInterface */
        return self::getService(CsrfTokenManagerInterface::class, 'symfony/security-bundle');
    }

    public static function getIconFactory(): IconFactoryInterface
    {
        /** @var IconFactoryInterface */
        return self::getService(IconFactoryInterface::class, 'symfony/ux-icons');
    }

    public static function getAssetPackages(): Packages
    {
        /** @var Packages */
        return self::getService(Packages::class, 'symfony/asset');
    }

    public static function getRequestStack(): RequestStack
    {
        /** @var RequestStack */
        return self::getService(RequestStack::class, 'symfony/framework-bundle');
    }

    public static function getCache(): CacheInterface
    {
        /** @var CacheInterface */
        return self::getService(CacheInterface::class, 'symfony/cache');
    }

    public static function getRouter(): RouterInterface
    {
        /** @var RouterInterface */
        return self::getService(RouterInterface::class, 'symfony/routing');
    }

    public static function getTokenStorage(): TokenStorageInterface
    {
        /** @var TokenStorageInterface */
        return self::getService(TokenStorageInterface::class, 'symfony/security-bundle');
    }

    public static function getTranslator(): TranslatorInterface
    {
        /** @var TranslatorInterface */
        return self::getService(TranslatorInterface::class, 'symfony/translation');
    }

    public static function getTwigEnvironment(): TwigEnvironment
    {
        /** @var TwigEnvironment */
        return self::getService(TwigEnvironment::class, 'twig/twig');
    }

    public static function getFormRenderer(): FormRendererInterface
    {
        /** @var FormRendererInterface */
        return self::getService(FormRendererInterface::class, 'symfony/form');
    }

    public static function getParameterBag(): ContainerBagInterface
    {
        /** @var ContainerBagInterface */
        return self::getService('parameter_bag', 'symfony/dependency-injection');
    }

    public static function getImportMapRenderer(): ImportMapRenderer
    {
        /** @var ImportMapRenderer */
        return self::getService('asset_mapper.importmap.renderer', 'symfony/asset-mapper');
    }
}
