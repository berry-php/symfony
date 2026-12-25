<?php

declare(strict_types=1);

use Berry\Symfony\Test\Unit\Form\Support\FormTestSupport;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\PercentType;
use Symfony\Component\Form\Extension\Core\Type\RangeType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @mago-expect analysis:excess-template-parameter
 *
 * @param class-string<FormTypeInterface<mixed>> $type
 * @param array<string, mixed> $options
 */
function symfonyFieldView(string $type, array $options = [], mixed $data = null): FormView
{
    return Forms::createFormFactory()->createNamed('field', $type, $data, $options)->createView();
}

/**
 * @mago-expect analysis:excess-template-parameter
 *
 * @param class-string<FormTypeInterface<mixed>> $type
 * @param array<string, mixed> $options
 */
function renderSymfonyField(
    string $type,
    array $options = [],
    mixed $data = null,
    ?TranslatorInterface $translator = null,
): string {
    return (
        FormTestSupport::renderer(translator: $translator)
            ->formWidget(symfonyFieldView($type, $options, $data))
            ?->toString() ?? ''
    );
}

function domainTranslator(): TranslatorInterface
{
    return new class implements TranslatorInterface {
        /**
         * @param array<array-key, mixed> $parameters
         */
        #[Override]
        public function trans(
            string $id,
            array $parameters = [],
            ?string $domain = null,
            ?string $locale = null,
        ): string {
            return ($domain ?? 'default') . ':' . $id;
        }

        #[Override]
        public function getLocale(): string
        {
            return 'en';
        }
    };
}

test('simple Symfony types render their native input type', function (string $type, array $options, string $expected) {
    // @mago-expect analysis:excess-template-parameter
    /** @var class-string<FormTypeInterface<mixed>> $type */
    /** @var array<string, mixed> $options */
    expect(renderSymfonyField($type, $options))->toContain('type="' . $expected . '"');
})->with([
    'password' => [PasswordType::class, [], 'password'],
    'email' => [EmailType::class, [], 'email'],
    'search' => [SearchType::class, [], 'search'],
    'tel' => [TelType::class, [], 'tel'],
    'url' => [UrlType::class, ['default_protocol' => null], 'url'],
    'url with default protocol' => [UrlType::class, ['default_protocol' => 'https'], 'text'],
    'integer' => [IntegerType::class, [], 'number'],
    'grouped integer' => [IntegerType::class, ['grouping' => true], 'text'],
    'number' => [NumberType::class, [], 'text'],
    'range' => [RangeType::class, [], 'range'],
    'color' => [ColorType::class, [], 'color'],
    'hidden' => [HiddenType::class, [], 'hidden'],
    'text' => [TextType::class, [], 'text'],
]);

test('required is only rendered on input types that support it', function () {
    expect(renderSymfonyField(PasswordType::class))->toContain(' required');
    expect(renderSymfonyField(RangeType::class))->not->toContain('required');
    expect(renderSymfonyField(ColorType::class))->not->toContain('required');
});

test('money and percent fields render their symbols', function () {
    \Locale::setDefault('en');

    expect(renderSymfonyField(MoneyType::class, ['currency' => 'EUR']))->toMatch('/^€\s*<input [^>]+>$/u');
    expect(renderSymfonyField(MoneyType::class, ['currency' => false]))->toMatch('/^<input [^>]+>$/');
    expect(renderSymfonyField(PercentType::class, ['rounding_mode' => \NumberFormatter::ROUND_HALFUP]))
        ->toMatch('/^<input [^>]+> %$/');
    expect(renderSymfonyField(PercentType::class, [
        'rounding_mode' => \NumberFormatter::ROUND_HALFUP,
        'symbol' => false,
    ]))
        ->toMatch('/^<input [^>]+>$/');
});

test('preferred choices are selected exactly once', function (bool $duplicate, int $occurrences) {
    $html = renderSymfonyField(
        ChoiceType::class,
        [
            'multiple' => true,
            'choices' => ['A' => 'a', 'B' => 'b'],
            'preferred_choices' => ['a'],
            'duplicate_preferred_choices' => $duplicate,
        ],
        ['a'],
    );

    expect(substr_count($html, 'value="a"'))->toBe($occurrences);
    expect(substr_count($html, ' selected'))->toBe(1);
    expect($html)->toContain('<option value="a" selected>A</option>');
})->with([
    'duplicated' => [true, 2],
    'not duplicated' => [false, 1],
]);

test('choice separator supports html and can be disabled', function () {
    $options = ['choices' => ['A' => 'a', 'B' => 'b'], 'preferred_choices' => ['a']];

    expect(renderSymfonyField(ChoiceType::class, ['separator' => '<hr>'] + $options))
        ->toContain('<option disabled>&lt;hr&gt;</option>');
    expect(renderSymfonyField(ChoiceType::class, ['separator' => '<hr>', 'separator_html' => true] + $options))
        ->toContain('</option><hr><option');

    $html = FormTestSupport::renderer()
        ->formWidget(symfonyFieldView(ChoiceType::class, $options), ['separator' => null])
        ?->toString() ?? '';

    expect($html)->not->toContain('disabled');
});

test('choice placeholder uses the translation domain of the field', function () {
    $html = renderSymfonyField(
        ChoiceType::class,
        [
            'choices' => ['A' => 'a'],
            'placeholder' => 'pick',
            'translation_domain' => 'forms',
            'choice_translation_domain' => false,
        ],
        translator: domainTranslator(),
    );

    expect($html)->toContain('>forms:pick</option>')->toContain('>A</option>');
});

test('a choice label of false renders an empty option', function () {
    expect(renderSymfonyField(ChoiceType::class, ['choices' => ['A' => 'a'], 'choice_label' => false]))
        ->toContain('<option value="a"></option>');
});

test('a button label of false renders an empty button', function () {
    $view = Forms::createFormFactory()
        ->createBuilder(FormType::class)
        ->add('save', SubmitType::class, ['label' => false])
        ->getForm()
        ->createView();

    expect(FormTestSupport::renderer()->formWidget($view['save'])?->toString() ?? '')->toEndWith('></button>');
});

test('translatable placeholders and titles are translated by the object itself', function (string $type) {
    // @mago-expect analysis:excess-template-parameter
    /** @var class-string<FormTypeInterface<mixed>> $type */
    $message = new class implements TranslatableInterface {
        #[Override]
        public function trans(TranslatorInterface $translator, ?string $locale = null): string
        {
            return $translator->trans('hint', [], 'custom', $locale);
        }

        public function __toString(): string
        {
            return 'hint';
        }
    };

    $html = renderSymfonyField(
        $type,
        ['attr' => ['placeholder' => $message, 'title' => 'plain']],
        translator: domainTranslator(),
    );

    expect($html)->toContain('placeholder="custom:hint"')->toContain('title="default:plain"');
})->with(['simple' => [TextType::class], 'compound' => [FormType::class]]);

test('the method override is rendered once when no form start is rendered', function () {
    $view = Forms::createFormFactory()->createBuilder(FormType::class, null, [
        'method' => 'PUT',
    ])->getForm()->createView();
    $renderer = FormTestSupport::renderer();

    $html = ($renderer->formWidget($view)?->toString() ?? '') . $renderer->formRest($view)->toString();

    expect(substr_count($html, 'name="_method"'))->toBe(1);
});
