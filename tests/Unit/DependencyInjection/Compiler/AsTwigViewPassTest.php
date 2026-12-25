<?php

declare(strict_types=1);

use Berry\Element;
use Berry\Symfony\BerryBundle;
use Berry\Symfony\DependencyInjection\Compiler\AsTwigViewPass;
use Berry\Symfony\Twig\TwigViewExtension;
use Berry\Symfony\View\AbstractComponent;
use Berry\Symfony\View\Attribute\AsTwigView;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireCallable;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

use function Berry\Html\div;

final class AsTwigViewPassTestComponent extends AbstractComponent
{
    #[Override]
    public function renderComponent(): Element
    {
        return div();
    }
}

final class AsTwigViewPassTestDuplicateComponent extends AbstractComponent
{
    #[Override]
    public function renderComponent(): Element
    {
        return div();
    }
}

final class AsTwigViewPassTestDependency
{
    public function value(): string
    {
        return 'dependency';
    }
}

#[AsTwigView(name: 'from_attribute')]
final class AsTwigViewPassTestAttributedComponent extends AbstractComponent
{
    public function __construct(
        private readonly string $name,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text($this->name);
    }
}

#[AsTwigView(name: 'with_dependency')]
final class AsTwigViewPassTestAttributedComponentWithDependency extends AbstractComponent
{
    public function __construct(
        private readonly AsTwigViewPassTestDependency $dependency,
        private readonly string $name,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text($this->dependency->value() . ':' . $this->name);
    }
}

final class AsTwigViewPassTestProduct
{
    public function __construct(
        public readonly string $name,
    ) {
    }
}

final class AsTwigViewPassTestFilter
{
    public string $query = 'container';
}

#[AsTwigView(name: 'autowire_attributes')]
final class AsTwigViewPassTestAutowireAttributes extends AbstractComponent
{
    public function __construct(
        #[Autowire(service: 'custom.filter')]
        private readonly AsTwigViewPassTestFilter $filter,
        #[Autowire('%app.name%')]
        private readonly string $app,
        private readonly string $name,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text($this->filter->query . ':' . $this->app . ':' . $this->name);
    }
}

#[AsTwigView(name: 'optional_object')]
final class AsTwigViewPassTestOptionalObject extends AbstractComponent
{
    public function __construct(
        private readonly ?AsTwigViewPassTestProduct $product = null,
        private readonly string $label = 'default',
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text(($this->product->name ?? 'none') . ':' . $this->label);
    }
}

#[AsTwigView(name: 'callable')]
final class AsTwigViewPassTestCallable extends AbstractComponent
{
    public function __construct(
        #[AutowireCallable(service: 'custom.filter', method: 'run')]
        private readonly Closure $callable,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text(($this->callable)('x') === 'X' ? 'passed' : 'other');
    }
}

#[AsTwigView(name: 'union')]
final class AsTwigViewPassTestUnion extends AbstractComponent
{
    public function __construct(
        #[Autowire(service: 'custom.filter')]
        private readonly AsTwigViewPassTestFilter|AsTwigViewPassTestProduct $value,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text($this->value instanceof AsTwigViewPassTestProduct ? $this->value->name : 'service');
    }
}

#[AsTwigView(name: 'lazy_and_optional')]
final class AsTwigViewPassTestLazyAndOptional extends AbstractComponent
{
    public function __construct(
        #[Autowire(lazy: true)]
        private readonly AsTwigViewPassTestFilter $filter,
        #[Autowire(service: 'not.registered')]
        private readonly ?AsTwigViewPassTestFilter $optional,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text($this->filter->query . ':' . ($this->optional->query ?? 'none'));
    }
}

#[AsTwigView(name: 'product')]
final class AsTwigViewPassTestObjectArguments extends AbstractComponent
{
    public function __construct(
        private readonly AsTwigViewPassTestFilter $filter,
        private readonly AsTwigViewPassTestProduct $product,
    ) {
    }

    #[Override]
    public function renderComponent(): Element
    {
        return div()->text($this->filter->query . ':' . $this->product->name);
    }
}

/**
 * @param array<string, mixed> $context
 */
function renderTwigView(ContainerBuilder $container, string $template, array $context = []): string
{
    (new BerryBundle())->build($container);
    $container->register(TwigViewExtension::class, TwigViewExtension::class)->setPublic(true);
    $container->compile();

    $extension = $container->get(TwigViewExtension::class);
    assert($extension instanceof TwigViewExtension);

    $twig = new Environment(new ArrayLoader(['template' => $template]));
    $twig->addExtension($extension);

    return $twig->render('template', $context);
}

function autowired(ContainerBuilder $container, string $class): void
{
    $container->register($class, $class)->setAutoconfigured(true)->setAutowired(true);
}

test('AsTwigView honours Autowire attributes', function () {
    $container = new ContainerBuilder();
    $container->setParameter('app.name', 'berry');
    autowired($container, AsTwigViewPassTestFilter::class);
    autowired($container, AsTwigViewPassTestAutowireAttributes::class);
    $container
        ->register('custom.filter', AsTwigViewPassTestFilter::class)
        ->setProperty('query', 'custom');

    expect(renderTwigView($container, '{{ autowire_attributes("Peter") }}'))->toBe('<div>custom:berry:Peter</div>');
});

test('AsTwigView resolves lazy and optional Autowire attributes', function () {
    $container = new ContainerBuilder();
    autowired($container, AsTwigViewPassTestFilter::class);
    autowired($container, AsTwigViewPassTestLazyAndOptional::class);

    expect(renderTwigView($container, '{{ lazy_and_optional() }}'))->toBe('<div>container:none</div>');
});

test('objects passed from Twig win over services of the same class', function (string $template) {
    $container = new ContainerBuilder();
    autowired($container, AsTwigViewPassTestFilter::class);
    // cannot be autowired itself, as it needs a string
    autowired($container, AsTwigViewPassTestProduct::class);
    autowired($container, AsTwigViewPassTestObjectArguments::class);

    $filter = new AsTwigViewPassTestFilter();
    $filter->query = 'passed';

    expect(renderTwigView($container, $template, [
        'filter' => $filter,
        'product' => new AsTwigViewPassTestProduct('Berry'),
    ]))->toBe('<div>passed:Berry</div>');
})->with([
    'positional' => ['{{ product(filter, product) }}'],
    'named' => ['{{ product(product: product, filter: filter) }}'],
]);

test('classes excluded from the container are treated as plain arguments', function (
    string $template,
    string $expected,
) {
    $container = new ContainerBuilder();
    $container
        ->register(AsTwigViewPassTestProduct::class, AsTwigViewPassTestProduct::class)
        ->setAbstract(true)
        ->addTag('container.excluded');
    autowired($container, AsTwigViewPassTestOptionalObject::class);

    expect(renderTwigView($container, $template, ['product' => new AsTwigViewPassTestProduct('Berry')]))
        ->toBe($expected);
})->with([
    'default' => ['{{ optional_object() }}', '<div>none:default</div>'],
    'positional null' => ['{{ optional_object(null, "x") }}', '<div>none:x</div>'],
    'named null' => ['{{ optional_object(product: null, label: "x") }}', '<div>none:x</div>'],
    'passed object' => ['{{ optional_object(product) }}', '<div>Berry:default</div>'],
]);

test('callables passed from Twig are used for AutowireCallable parameters', function () {
    $container = new ContainerBuilder();
    autowired($container, AsTwigViewPassTestCallable::class);

    expect(renderTwigView($container, '{{ callable(callback) }}', ['callback' => strtoupper(...)]))
        ->toBe('<div>passed</div>');
});

test('passed objects win for union types', function (string $template, string $expected) {
    $container = new ContainerBuilder();
    $container->register('custom.filter', AsTwigViewPassTestFilter::class);
    autowired($container, AsTwigViewPassTestUnion::class);

    expect(renderTwigView($container, $template, ['product' => new AsTwigViewPassTestProduct('Berry')]))
        ->toBe($expected);
})->with([
    'passed' => ['{{ union(product) }}', '<div>Berry</div>'],
    'service' => ['{{ union() }}', '<div>service</div>'],
]);

test('services are still injected next to passed objects', function () {
    $container = new ContainerBuilder();
    autowired($container, AsTwigViewPassTestFilter::class);
    autowired($container, AsTwigViewPassTestObjectArguments::class);

    expect(renderTwigView($container, '{{ product(product) }}', [
        'product' => new AsTwigViewPassTestProduct('Berry'),
    ]))->toBe('<div>container:Berry</div>');
});

test('AsTwigViewPass registers tagged components on Twig extension', function () {
    $container = new ContainerBuilder();

    $container->register(TwigViewExtension::class, TwigViewExtension::class);
    $container
        ->register(AsTwigViewPassTestComponent::class, AsTwigViewPassTestComponent::class)
        ->addTag(AsTwigViewPass::TAG, ['name' => 'hello_world']);

    (new AsTwigViewPass())->process($container);

    expect($container->getDefinition(TwigViewExtension::class)->getArgument(0))->toBe([
        'hello_world' => AsTwigViewPassTestComponent::class,
    ]);
});

test('AsTwigView attribute autoconfigures component as Twig function', function () {
    $container = new ContainerBuilder();

    (new BerryBundle())->build($container);

    $container->register(TwigViewExtension::class, TwigViewExtension::class)->setPublic(true);
    $container
        ->register(AsTwigViewPassTestAttributedComponent::class, AsTwigViewPassTestAttributedComponent::class)
        ->setAutoconfigured(true)
        ->setAutowired(true);

    $container->compile();

    $extension = $container->get(TwigViewExtension::class);

    if (!$extension instanceof TwigViewExtension) {
        throw new LogicException('Twig view extension was not registered.');
    }

    $function = $extension->getFunctions()[0];
    $callable = $function->getCallable();

    if (!is_callable($callable)) {
        throw new LogicException('Twig function is not callable.');
    }

    expect($function->getName())->toBe('from_attribute');
    expect($callable('Peter'))->toBe('<div>Peter</div>');
});

test('AsTwigView attribute supports constructor services and Twig arguments', function () {
    $container = new ContainerBuilder();

    (new BerryBundle())->build($container);

    $container->register(TwigViewExtension::class, TwigViewExtension::class)->setPublic(true);
    $container->register(AsTwigViewPassTestDependency::class, AsTwigViewPassTestDependency::class);
    $container
        ->register(
            AsTwigViewPassTestAttributedComponentWithDependency::class,
            AsTwigViewPassTestAttributedComponentWithDependency::class,
        )
        ->setAutoconfigured(true)
        ->setAutowired(true);

    $container->compile();

    $extension = $container->get(TwigViewExtension::class);

    if (!$extension instanceof TwigViewExtension) {
        throw new LogicException('Twig view extension was not registered.');
    }

    $function = $extension->getFunctions()[0];
    $callable = $function->getCallable();

    if (!is_callable($callable)) {
        throw new LogicException('Twig function is not callable.');
    }

    expect($function->getName())->toBe('with_dependency');
    expect($callable('Peter'))->toBe('<div>dependency:Peter</div>');

    $twig = new Environment(new ArrayLoader(['template' => '{{ with_dependency(name: "Peter") }}']));
    $twig->addExtension($extension);

    expect($twig->render('template'))->toBe('<div>dependency:Peter</div>');
});

test('AsTwigViewPass rejects duplicate Twig view names', function () {
    $container = new ContainerBuilder();

    $container->register(TwigViewExtension::class, TwigViewExtension::class);
    $container
        ->register(AsTwigViewPassTestComponent::class, AsTwigViewPassTestComponent::class)
        ->addTag(AsTwigViewPass::TAG, ['name' => 'hello_world']);
    $container
        ->register(AsTwigViewPassTestDuplicateComponent::class, AsTwigViewPassTestDuplicateComponent::class)
        ->addTag(AsTwigViewPass::TAG, ['name' => 'hello_world']);

    expect(fn() => (new AsTwigViewPass())->process($container))
        ->toThrow(LogicException::class, sprintf(
            'Twig view "hello_world" is already registered for class "%s" and cannot also be registered for class "%s".',
            AsTwigViewPassTestComponent::class,
            AsTwigViewPassTestDuplicateComponent::class,
        ));
});
