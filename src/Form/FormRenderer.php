<?php

declare(strict_types=1);

namespace Berry\Symfony\Form;

use Berry\Html\Elements\Div;
use Override;
use Berry\Html\Elements\Form;
use Berry\Html\Enums\InputType;
use Berry\Element;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormView;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Berry\Html\div;
use function Berry\Html\fieldset;
use function Berry\Html\form;
use function Berry\Html\input;
use function Berry\Html\label;
use function Berry\Html\legend;
use function Berry\Html\li;
use function Berry\Html\ul;
use function Berry\fragment;
use function Berry\text;
use function Berry\unsafeRawText;

/**
 * Renders Symfony Forms with Berry
 */
final class FormRenderer implements FormRendererInterface
{
    use WithFormRenderUtils;

    private const array INPUT_TYPES = [
        'hidden' => InputType::Hidden,
        'password' => InputType::Password,
        'email' => InputType::Email,
        'search' => InputType::Search,
        'tel' => InputType::Tel,
        'url' => InputType::Url,
        'integer' => InputType::Number,
        'range' => InputType::Range,
        'color' => InputType::Color,
    ];

    public function __construct(
        private FormElementRegistry $formElementRegistry,
        ?TranslatorInterface $translator = null,
        private FormTheme $theme = new FormTheme(),
    ) {
        $this->translator = $translator;
    }

    #[Override]
    public function renderForm(FormView $view, array $variables = []): Element
    {
        return $this
            ->formStart($view, $variables)
            ->child($this->formWidget($view, $variables));
    }

    #[Override]
    public function formStart(FormView $view, array $variables = []): Form
    {
        $variables = $this->withClass($view, $variables, 'attr', $this->theme->form($view));
        $vars = $this->vars($view, $variables);

        $method = strtoupper($this->arrayGetString($vars, 'method', 'POST'));
        $browserMethod = $method === 'GET' ? 'GET' : 'POST';

        $name = $this->arrayGetString($vars, 'name');
        $action = $this->arrayGetString($vars, 'action');
        $isMultipart = $this->arrayGetBool($vars, 'multipart');

        $formElem = form()
            ->method($browserMethod)
            ->mapWhen($name !== '', static fn($form) => $form->name($name))
            ->mapWhen($action !== '', static fn($form) => $form->action($action))
            ->map(fn($form) => $this->applyElementAttributes($form, $vars['attr'] ?? []))
            ->mapWhen($isMultipart, static fn($form) => $form->enctype('multipart/form-data'))
            ->child($this->methodOverride($method));

        $view->setMethodRendered();
        return $formElem;
    }

    #[Override]
    public function formRow(FormView $view, array $variables = []): ?Element
    {
        if ($this->hasBlockPrefix($view, ['hidden'])) {
            return $this->formWidget($view, $variables);
        }

        $vars = $this->vars($view, $this->withClass($view, $variables, 'row_attr', $this->theme->row($view)));

        if ($this->hasBlockPrefix($view, ['button', 'submit', 'reset'])) {
            return div()
                ->map(fn($elem) => $this->applyElementAttributes($elem, $vars['row_attr'] ?? []))
                ->child($this->formWidget($view, $variables));
        }

        $row = $this->arrayGetBool($vars, 'compound') ? fieldset() : div();

        return $this
            ->applyElementAttributes($row, $vars['row_attr'] ?? [])
            ->child($this->formLabel($view, null, $variables))
            ->child($this->formErrors($view, $variables))
            ->child($this->formWidget($view, $variables))
            ->child($this->formHelp($view, $variables));
    }

    #[Override]
    public function formWidget(FormView $view, array $variables = []): ?Element
    {
        $variables = $this->withClass($view, $variables, 'attr', $this->widgetClass($view));

        $element = $this->formElementRegistry->resolve($view);
        if ($element !== null) {
            $view->setRendered();
            return $element->render($view, $this, $variables);
        }

        $vars = $this->vars($view, $variables);

        if ($this->arrayGetBool($vars, 'compound')) {
            $vars['attr'] = is_array($vars['attr'] ?? null) ? $vars['attr'] : [];

            /** @var mixed $prototype */
            $prototype = $vars['prototype'] ?? null;

            if ($prototype instanceof FormView && !$prototype->isRendered()) {
                $vars['attr']['data-prototype'] = $this->formRow($prototype)?->toString();
            }

            $view->setRendered();

            return div()
                ->map(fn(Div $div): Div => $this->applyWidgetContainerAttributes($div, $view, $vars))
                ->childWhen($view->parent === null, fn() => $this->formErrors($view, $variables))
                ->child($this->formRest($view, $variables));
        }

        $type = $this->inputType($view, $vars);

        // HTML does not allow the required attribute on these types
        if ($type === InputType::Range || $type === InputType::Color) {
            $vars['required'] = false;
        }

        $input = input()
            ->type($type)
            ->map(fn($input) => $this->applyWidgetAttributes($input, $view, $vars))
            ->mapWhen(!$this->isEmpty($vars['value'] ?? null), fn($input) => $input->value($this->strval(
                $vars['value'],
            )));

        $view->setRendered();

        if ($this->hasBlockPrefix($view, 'money')) {
            $pattern = $this->arrayGetString($vars, 'money_pattern');
            [$before, $after] = explode('{{ widget }}', $pattern, 2) + ['', ''];

            return fragment(text($before), $input, text($after));
        }

        if ($this->hasBlockPrefix($view, 'percent')) {
            $symbol = $this->arrayGetString($vars, 'symbol');

            return $symbol === '' ? $input : fragment($input, text(' ' . $symbol));
        }

        return $input;
    }

    #[Override]
    public function formLabel(FormView $view, ?string $label = null, array $variables = []): ?Element
    {
        $variables = $this->withClass($view, $variables, 'label_attr', $this->theme->label($view));
        $vars = $this->vars($view, $variables);

        /** @var mixed $resolvedLabel */
        $resolvedLabel = $label ?? $vars['label'] ?? null;

        if ($resolvedLabel === false) {
            return null;
        }

        $isCompound = $this->arrayGetBool($vars, 'compound');
        $isHtmlText = $this->arrayGetBool($vars, 'label_html');

        $labelText = $this->labelText($view, $resolvedLabel, $variables);

        if ($isCompound) {
            return legend()
                ->mapWhen($this->arrayGetBool($vars, 'required'), static fn($label) => $label->class('required'))
                ->map(fn($label) => $this->applyElementAttributes($label, $vars['label_attr'] ?? []))
                ->child($isHtmlText ? unsafeRawText($labelText) : text($labelText));
        }

        return label()
            ->mapWhen($this->arrayGetString($vars, 'id') !== '', fn($label) => $label->for($this->viewId($vars)))
            ->mapWhen($this->arrayGetBool($vars, 'required'), static fn($label) => $label->class('required'))
            ->map(fn($label) => $this->applyElementAttributes($label, $vars['label_attr'] ?? []))
            ->child($isHtmlText ? unsafeRawText($labelText) : text($labelText));
    }

    #[Override]
    public function formHelp(FormView $view, array $variables = []): ?Element
    {
        $variables = $this->withClass($view, $variables, 'help_attr', $this->theme->help($view));
        $vars = $this->vars($view, $variables);

        /** @var mixed $help */
        $help = $vars['help'] ?? null;

        if ($help === null || $help === false) {
            return null;
        }

        /** @var mixed $helpAttr */
        $helpAttr = $vars['help_attr'] ?? [];
        if (!is_array($helpAttr)) {
            $helpAttr = [];
        }

        $helpAttr['id'] = $vars['help_id'] ?? $this->helpId($this->viewId($vars));

        $isHtmlText = $this->arrayGetBool($vars, 'help_html');
        $helpText = $this->trans(
            $help,
            $this->transParams($vars, 'help_translation_parameters'),
            $this->transDomain($vars),
        );

        return div()
            ->class('help-text')
            ->map(fn($el) => $this->applyElementAttributes($el, $helpAttr))
            ->child($isHtmlText ? unsafeRawText($helpText) : text($helpText));
    }

    #[Override]
    public function formErrors(FormView $view, array $variables = []): ?Element
    {
        $errors = $this->errors($view);
        if (count($errors) === 0) {
            return null;
        }

        $vars = $this->vars($view, $variables);
        $id = $this->viewId($vars);
        $class = $this->theme->errors($view);

        return ul()
            ->id($this->errorId($id))
            ->mapWhen($class !== '', static fn($ul) => $ul->class($class))
            ->children(array_map(static fn(FormError $err): Element => li()->text($err->getMessage()), $errors));
    }

    #[Override]
    public function formRest(FormView $view, array $variables = []): Element
    {
        $vars = $this->vars($view, $variables);
        $rest = fragment(...$this->unrenderedChildren($view));

        if ($view->parent === null && !$view->isMethodRendered()) {
            $rest->child($this->methodOverride(strtoupper($this->arrayGetString($vars, 'method', 'POST'))));
            $view->setMethodRendered();
        }

        return $rest;
    }

    /**
     * @param array<string, mixed> $variables
     * @return array<string, mixed>
     */
    private function withClass(FormView $view, array $variables, string $attributeKey, string $class): array
    {
        if ($class === '') {
            return $variables;
        }

        /** @var mixed $attributes */
        $attributes = $this->vars($view, $variables)[$attributeKey] ?? null;
        $attributes = is_array($attributes) ? $attributes : [];
        $attributes['class'] = trim($class . ' ' . $this->strval($attributes['class'] ?? ''));

        return [...$variables, $attributeKey => $attributes];
    }

    private function widgetClass(FormView $view): string
    {
        return match (true) {
            $this->arrayGetBool($this->vars($view, []), 'compound'), $this->hasBlockPrefix($view, 'hidden') => '',
            $this->hasBlockPrefix($view, ['button', 'submit', 'reset']) => $this->theme->button($view),
            $this->hasBlockPrefix($view, ['checkbox', 'radio']) => $this->theme->checkbox($view),
            $this->hasBlockPrefix($view, 'choice') => $this->theme->select($view),
            default => $this->theme->input($view),
        };
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function inputType(FormView $view, array $vars): InputType
    {
        $type = $this->arrayGetString($vars, 'type');

        if ($type !== '' && !$this->hasBlockPrefix($view, 'hidden')) {
            return InputType::tryFrom($type) ?? InputType::Text;
        }

        foreach (self::INPUT_TYPES as $prefix => $inputType) {
            if ($this->hasBlockPrefix($view, $prefix)) {
                return $inputType;
            }
        }

        return InputType::Text;
    }

    private function methodOverride(string $method): ?Element
    {
        if ($method === 'GET' || $method === 'POST') {
            return null;
        }

        return input()
            ->type(InputType::Hidden)
            ->name('_method')
            ->value($method);
    }

    /**
     * @return list<Element>
     */
    private function unrenderedChildren(FormView $view): array
    {
        $children = [];

        foreach ($view->children as $child) {
            if ($child->isRendered()) {
                continue;
            }

            $row = $this->formRow($child);
            if ($row === null) {
                continue;
            }

            $children[] = $row;
        }

        return $children;
    }
}
