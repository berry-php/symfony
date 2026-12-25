<?php

declare(strict_types=1);

namespace Berry\Symfony\DependencyInjection\Compiler;

use Berry\Symfony\Twig\TwigViewExtension;
use Override;
use Berry\Symfony\View\AbstractComponent;
use Berry\Symfony\View\Attribute\AsTwigView;
use LogicException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireInline;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\TypedReference;

final class AsTwigViewPass implements CompilerPassInterface
{
    public const TAG = 'berry.twig_view';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(TwigViewExtension::class)) {
            return;
        }

        /** @var array<string, class-string<AbstractComponent>> $views */
        $views = [];
        $services = [];

        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $definition = $container->getDefinition($id);
            $class = $definition->getClass() ?? $id;

            if (!is_a($class, AbstractComponent::class, true)) {
                throw new LogicException(sprintf(
                    'Class "%s" used with #[%s] must extend %s.',
                    $class,
                    AsTwigView::class,
                    AbstractComponent::class,
                ));
            }

            /** @var mixed $tag */
            foreach ($tags as $tag) {
                $name = $this->tagName($tag, $class);

                if (isset($views[$name]) && $views[$name] !== $class) {
                    throw new LogicException(sprintf(
                        'Twig view "%s" is already registered for class "%s" and cannot also be registered for class "%s".',
                        $name,
                        $views[$name],
                        $class,
                    ));
                }

                $views[$name] = $class;
                $services += $this->constructorServices($container, $class);
            }
        }

        $container->getDefinition(TwigViewExtension::class)->setArgument(0, $views);
        $container->getDefinition(TwigViewExtension::class)->setArgument(1, new ServiceLocatorArgument($services));
    }

    private function tagName(mixed $tag, string $class): string
    {
        if (!is_array($tag) || !isset($tag['name']) || !is_string($tag['name']) || $tag['name'] === '') {
            throw new LogicException(sprintf(
                'Class "%s" used with #[%s] must define a non-empty name.',
                $class,
                AsTwigView::class,
            ));
        }

        return $tag['name'];
    }

    /**
     * @param class-string<AbstractComponent> $class
     * @return array<string, TypedReference>
     */
    private function constructorServices(ContainerBuilder $container, string $class): array
    {
        $constructor = (new ReflectionClass($class))->getConstructor();

        if ($constructor === null) {
            return [];
        }

        $services = [];

        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            $typeName = $type instanceof ReflectionNamedType ? $type->getName() : 'mixed';

            $attributes = $this->autowiringAttributes($parameter);

            if ($attributes === [] && (!$type instanceof ReflectionNamedType || $type->isBuiltin())) {
                continue;
            }

            // value objects are often registered as services that cannot be built, which must not
            // break the container as long as templates pass the object themselves
            $optional = $attributes === [] ? !$this->isService($container, $typeName) : $parameter->allowsNull();

            $services[TwigViewExtension::serviceKey($class, $parameter)] = new TypedReference(
                $typeName,
                $typeName,
                $optional
                    ? ContainerInterface::IGNORE_ON_INVALID_REFERENCE
                    : ContainerInterface::RUNTIME_EXCEPTION_ON_INVALID_REFERENCE,
                $parameter->getName(),
                $attributes,
            );
        }

        return $services;
    }

    private function isService(ContainerBuilder $container, string $id): bool
    {
        if ($container->hasDefinition($id) && $container->getDefinition($id)->hasTag('container.excluded')) {
            return false;
        }

        return $container->has($id);
    }

    /**
     * @return list<Autowire|Target>
     */
    private function autowiringAttributes(ReflectionParameter $parameter): array
    {
        $attributes = [];

        foreach ($parameter->getAttributes(Autowire::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $autowire = $attribute->newInstance();

            // references cannot carry inline definitions
            if ($autowire instanceof AutowireInline) {
                continue;
            }

            // without a value (lazy: true) the service is still resolved by its type
            if ($autowire->value !== null) {
                $attributes[] = $autowire;
            }
        }

        foreach ($parameter->getAttributes(Target::class) as $attribute) {
            $attributes[] = $attribute->newInstance();
        }

        return $attributes;
    }
}
