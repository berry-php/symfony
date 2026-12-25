<?php

declare(strict_types=1);

namespace Tests\Unit\Form;

use Berry\Element;
use Berry\Symfony\Form\Elements\AbstractFormElement;
use Berry\Symfony\Form\FormRendererInterface;
use Berry\Symfony\Form\FormTheme;
use Berry\Symfony\Test\Unit\Form\Support\FormTestSupport;
use Override;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\FormView;

use function Berry\Html\textarea;

final class FormThemeTestTheme extends FormTheme
{
    #[Override]
    public function form(FormView $view): string
    {
        return 't-form';
    }

    #[Override]
    public function row(FormView $view): string
    {
        return 't-row';
    }

    #[Override]
    public function label(FormView $view): string
    {
        return 't-label';
    }

    #[Override]
    public function input(FormView $view): string
    {
        return $view->vars['valid'] === false ? 't-input t-invalid' : 't-input';
    }

    #[Override]
    public function select(FormView $view): string
    {
        return 't-select';
    }

    #[Override]
    public function checkbox(FormView $view): string
    {
        return 't-checkbox';
    }

    #[Override]
    public function button(FormView $view): string
    {
        return 't-button';
    }

    #[Override]
    public function help(FormView $view): string
    {
        return 't-help';
    }

    #[Override]
    public function errors(FormView $view): string
    {
        return 't-errors';
    }
}

/**
 * @mago-expect analysis:excess-template-parameter
 *
 * @param class-string<FormTypeInterface<mixed>> $type
 * @param array<string, mixed> $options
 * @param array<string, mixed> $variables
 */
function renderThemedField(string $type, array $options = [], array $variables = [], ?string $error = null): string
{
    $form = Forms::createFormFactory()->createBuilder()->add('field', $type, $options)->getForm();

    if ($error !== null) {
        $form->submit([]);
        $form->get('field')->addError(new FormError($error));
    }

    return (
        FormTestSupport::renderer(theme: new FormThemeTestTheme())
            ->formRow($form->createView()['field'], $variables)
            ?->toString() ?? ''
    );
}

test('theme classes are added to every part of a field', function () {
    $html = renderThemedField(TextType::class, ['help' => 'Hint'], error: 'Broken');

    expect($html)
        ->toContain('<div class="t-row">')
        ->toContain('class="required t-label"')
        ->toContain('class="t-input t-invalid"')
        ->toContain('class="help-text t-help"')
        ->toContain('class="t-errors"');
});

test('each widget kind uses its own theme method', function (string $type, array $options, string $class) {
    // @mago-expect analysis:excess-template-parameter
    /** @var class-string<FormTypeInterface<mixed>> $type */
    /** @var array<string, mixed> $options */
    $html = renderThemedField($type, $options);

    expect(substr_count($html, 'class="' . $class . '"'))->toBe(1);
    expect(preg_match_all('/t-(input|select|checkbox|button)/', $html))->toBe(1);
})->with([
    'text' => [TextType::class, [], 't-input'],
    'textarea' => [TextareaType::class, [], 't-input'],
    'select' => [ChoiceType::class, ['choices' => ['A' => 'a']], 't-select'],
    'checkbox' => [CheckboxType::class, [], 't-checkbox'],
    'radio' => [ChoiceType::class, ['choices' => ['A' => 'a'], 'expanded' => true], 't-checkbox'],
    'button' => [SubmitType::class, [], 't-button'],
]);

test('hidden fields are not themed', function () {
    expect(renderThemedField(HiddenType::class))->not->toContain('class=');
});

test('classes of the field are kept next to theme classes', function () {
    $options = ['attr' => ['class' => 'mine', 'data-x' => '1']];

    expect(renderThemedField(TextType::class, $options))->toContain('class="t-input mine" data-x="1"');
    expect(renderThemedField(TextType::class, $options, ['attr' => ['class' => 'passed']]))
        ->toContain('class="t-input passed" data-x="1"');
});

test('the form class is only added to the form element', function () {
    $view = Forms::createFormFactory()->createBuilder(FormType::class)->add('field', TextType::class)->getForm();
    $html = FormTestSupport::renderer(theme: new FormThemeTestTheme())->renderForm($view->createView())->toString();

    expect($html)->toStartWith('<form')->and(substr_count($html, 't-form'))->toBe(1);
});

test('custom elements receive the theme class', function () {
    $element = new class extends AbstractFormElement {
        #[Override]
        public function supports(FormView $view): bool
        {
            return true;
        }

        #[Override]
        public function render(FormView $view, FormRendererInterface $formRenderer, array $variables = []): Element
        {
            return $this->applyWidgetAttributes(textarea(), $view, $this->vars($view, $variables));
        }
    };
    $view = Forms::createFormFactory()->create(TextType::class)->createView();

    expect(FormTestSupport::renderer([$element], theme: new FormThemeTestTheme())->formWidget($view)?->toString())
        ->toContain('class="t-input"');
});
