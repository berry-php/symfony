<?php

declare(strict_types=1);

namespace Berry\Symfony\View;

use Berry\Symfony\Locator\Trait\WithAssetLocator;
use Berry\Symfony\Locator\Trait\WithCacheLocator;
use Berry\Symfony\Locator\Trait\WithCreateCsrfTokenLocator;
use Berry\Symfony\Locator\Trait\WithGenerateUrlLocator;
use Berry\Symfony\Locator\Trait\WithGetUserLocator;
use Berry\Symfony\Locator\Trait\WithImportMapLocator;
use Berry\Symfony\Locator\Trait\WithIsGrantedLocator;
use Berry\Symfony\Locator\Trait\WithParameterLocator;
use Berry\Symfony\Locator\Trait\WithRenderIconLocator;
use Berry\Symfony\Locator\Trait\WithRequestLocator;
use Berry\Symfony\Locator\Trait\WithTranslatorLocator;
use Berry\Symfony\Locator\Trait\WithTwigRendering;
use Berry\Symfony\View\Trait\WithToResponse;
use Berry\Component;

abstract class AbstractComponent extends Component
{
    use WithAssetLocator;
    use WithCacheLocator;
    use WithCreateCsrfTokenLocator;
    use WithGenerateUrlLocator;
    use WithGetUserLocator;
    use WithImportMapLocator;
    use WithIsGrantedLocator;
    use WithParameterLocator;
    use WithRenderIconLocator;
    use WithRequestLocator;
    use WithTranslatorLocator;
    use WithTwigRendering;
    use WithToResponse;
}
