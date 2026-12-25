<?php

declare(strict_types=1);

use Berry\Element;
use Berry\Symfony\BerryBundle;
use Berry\Symfony\ErrorRenderer\AbstractErrorPage;
use Berry\Symfony\Form\AbstractForm;
use Berry\Symfony\Form\FormTheme;
use Berry\Symfony\Locator\AbstractServiceLocator;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\ErrorHandler\ErrorRenderer\ErrorRendererInterface;
use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Contracts\Service\ServiceSubscriberInterface;

use function Berry\Html\div;
use function Berry\Html\h1;
use function Berry\Html\p;

beforeAll(function () {
    if (!class_exists(Kernel::class)) {
        throw new \RuntimeException('Symfony Kernel not available');
    }
});

test('bundle boots every autoconfigured locator', function () {
    $builder = new ContainerBuilder();
    $builder->setParameter('kernel.bundles', []);
    $builder->setParameter('kernel.environment', 'test');
    $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
    $builder->setParameter('kernel.debug', false);

    $bundle = new BerryBundle();
    $extension = $bundle->getContainerExtension();
    assert($extension !== null);
    $builder->registerExtension($extension);
    $builder->loadFromExtension('berry');
    $bundle->build($builder);

    $builder->registerForAutoconfiguration(ServiceSubscriberInterface::class)->addTag('container.service_subscriber');

    $builder->register(BootTestLocator::class, BootTestLocator::class)->setAutoconfigured(true)->setAutowired(true);
    $builder->register(stdClass::class, stdClass::class)->setPublic(false);

    // registered only under an id, without a class alias
    $builder->register('boot.test', ArrayObject::class)->setPublic(false);
    $builder->compile();

    $bundle->setContainer($builder);
    $bundle->boot();

    expect(BootTestLocator::get(stdClass::class))->toBeInstanceOf(stdClass::class);
    expect(BootTestLocator::get('boot.test'))->toBeInstanceOf(ArrayObject::class);
});

test('error_page replaces the html error renderer outside of debug mode', function (bool $debug) {
    $builder = new ContainerBuilder();
    $builder->setParameter('kernel.bundles', []);
    $builder->setParameter('kernel.environment', 'test');
    $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
    $builder->setParameter('kernel.debug', $debug);
    $builder->setParameter('kernel.charset', 'UTF-8');
    $builder->register('request_stack', RequestStack::class);
    $builder->register('error_renderer.html', HtmlErrorRenderer::class)->addArgument($debug);
    $builder->setAlias('test.error_renderer', 'error_renderer.html')->setPublic(true);

    $bundle = new BerryBundle();
    $extension = $bundle->getContainerExtension();
    assert($extension !== null);
    $builder->registerExtension($extension);
    $builder->loadFromExtension('berry', ['error_page' => KernelTestErrorPage::class]);
    $bundle->build($builder);
    $builder->compile();

    $renderer = $builder->get('test.error_renderer');
    assert($renderer instanceof ErrorRendererInterface);
    $html = $renderer->render(new RuntimeException('broken'))->getAsString();

    expect($html === '<h1>Custom 500</h1>')->toBe(!$debug);
})->with(['production' => [false], 'debug' => [true]]);

test('components returned from controllers render in a real kernel', function () {
    $kernel = new KernelTestKernel('test', false);

    try {
        $response = $kernel->handle(Request::create('/hello'));

        expect($response->getStatusCode())->toBe(200);
        expect($response->headers->get('Content-Type'))->toStartWith('text/html');
        expect($response->getContent())
            ->toContain('<h1>current</h1>')
            ->toContain('class="kernel-theme"')
            ->toContain('<p>1</p><p>1</p>');
    } finally {
        $kernel->shutdown();
        (new Filesystem())->remove($kernel->getCacheDir());
    }
});

class KernelTestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @return list<FrameworkBundle|BerryBundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new BerryBundle()];
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/berry-symfony-test-' . (string) getmypid();
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->getCacheDir();
    }

    public function hello(FormFactoryInterface $forms): Element
    {
        return new KernelTestPage($forms->create(TextType::class)->createView());
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['test' => true, 'form' => true, 'property_access' => true]);
        $container->extension('berry', ['form_theme' => KernelTestTheme::class]);
        $container->services()->set(KernelTestTheme::class, KernelTestTheme::class);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('hello', '/hello')->controller([$this, 'hello']);
    }
}

class KernelTestTheme extends FormTheme
{
    #[Override]
    public function input(FormView $view): string
    {
        return 'kernel-theme';
    }
}

class KernelTestPage extends AbstractForm
{
    private int $renders = 0;

    public function __construct(
        private readonly FormView $form,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        $counter = fn(): Element => p()->text((string) ++$this->renders);

        return div()
            ->child(h1()->text($this->isCurrentRoute('hello') ? 'current' : 'other'))
            ->child($this->formWidget($this->form))
            ->child($this->cache('counter', 60, $counter))
            ->child($this->cache('counter', 60, $counter));
    }
}

class KernelTestErrorPage extends AbstractErrorPage
{
    #[Override]
    public function renderComponent(): Element
    {
        return h1()->text('Custom ' . $this->exception->getStatusCode());
    }
}

class BootTestLocator extends AbstractServiceLocator
{
    #[Override]
    public static function services(): array
    {
        return [stdClass::class, 'boot.test' => ArrayObject::class];
    }

    public static function get(string $id): mixed
    {
        return self::getService($id, 'none');
    }
}
