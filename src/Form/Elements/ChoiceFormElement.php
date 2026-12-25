<?php

declare(strict_types=1);

namespace Berry\Symfony\Form\Elements;

use Berry\Html\Elements\Option;
use Override;
use Berry\Symfony\Form\FormRendererInterface;
use Berry\Element;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\FormView;

use function Berry\Html\optgroup;
use function Berry\Html\option;
use function Berry\Html\select;
use function Berry\unsafeRawText;

final class ChoiceFormElement extends AbstractFormElement
{
    #[Override]
    public function supports(FormView $view): bool
    {
        return (
            $this->hasBlockPrefix($view, 'choice')
                && !$this->arrayGetBool($this->filterArrayStringKeys($view->vars), 'expanded')
        );
    }

    #[Override]
    public function render(FormView $view, FormRendererInterface $formRenderer, array $variables = []): Element
    {
        $vars = $this->vars($view, $variables);
        $multiple = $this->arrayGetBool($vars, 'multiple');
        $preferredChoices = $this->filterChoiceViews($vars['preferred_choices'] ?? []);
        $choices = $this->filterChoiceViews($vars['choices'] ?? []);

        // a choice present in both lists must only be selected once, otherwise the browser submits it twice
        $selectPreferred = !$this->arrayGetBool($vars, 'duplicate_preferred_choices', true);

        /** @var mixed $placeholder */
        $placeholder = $vars['placeholder'] ?? null;

        return select()
            ->map(fn($select) => $this->applyWidgetAttributes($select, $view, $vars))
            ->multiple($multiple)
            ->children([
                !$multiple && $placeholder !== null
                    ? option()
                        ->value('')
                        ->selected($this->isSelected($vars, ''))
                        ->map(fn(Option $option): Option => $this->applyElementAttributes(
                            $option,
                            $vars['placeholder_attr'] ?? [],
                        ))
                        ->text($this->trans($placeholder, [], $this->transDomain($vars)))
                    : null,
                ...$this->renderChoices($preferredChoices, $vars, $selectPreferred),
                count($preferredChoices) > 0 && count($choices) > 0 ? $this->renderSeparator($vars) : null,
                ...$this->renderChoices($choices, $vars),
            ]);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderSeparator(array $vars): ?Element
    {
        if (!isset($vars['separator'])) {
            return null;
        }

        $separator = $this->strval($vars['separator']);

        return $this->arrayGetBool($vars, 'separator_html')
            ? unsafeRawText($separator)
            : option()->disabled()->text($separator);
    }

    /**
     * @param mixed $choices
     * @return array<int|string, ChoiceGroupView|ChoiceView>
     */
    private function filterChoiceViews(mixed $choices): array
    {
        if (!is_array($choices)) {
            return [];
        }

        /** @var array<int|string, ChoiceGroupView|ChoiceView> */
        return array_filter(
            $choices,
            static fn(mixed $choice): bool => $choice instanceof ChoiceView || $choice instanceof ChoiceGroupView,
        );
    }

    /**
     * @param ChoiceGroupView|ChoiceView $choice
     * @param array<string, mixed> $vars
     */
    private function renderChoice(ChoiceGroupView|ChoiceView $choice, array $vars, bool $selectable): Element
    {
        if ($choice instanceof ChoiceGroupView) {
            return optgroup()
                ->label($this->trans($choice->label, [], $this->transDomain($vars, 'choice_translation_domain')))
                ->children($this->renderChoices($this->filterChoiceViews($choice->choices), $vars, $selectable));
        }

        return option()
            ->value($choice->value)
            ->selected($selectable && $this->isSelected($vars, $choice->value))
            ->map(fn(Option $option): Option => $this->applyElementAttributes($option, $choice->attr))
            ->text($this->trans(
                $choice->label,
                $this->filterArrayStringKeys($choice->labelTranslationParameters),
                $this->transDomain($vars, 'choice_translation_domain'),
            ));
    }

    /**
     * @param array<int|string, ChoiceGroupView|ChoiceView> $choices
     * @param array<string, mixed> $vars
     * @return Element[]
     */
    private function renderChoices(array $choices, array $vars, bool $selectable = true): array
    {
        return array_map(fn(ChoiceGroupView|ChoiceView $choice): Element => $this->renderChoice(
            $choice,
            $vars,
            $selectable,
        ), array_values($choices));
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function isSelected(array $vars, string $choiceValue): bool
    {
        /** @var mixed $isSelected */
        $isSelected = $vars['is_selected'] ?? null;

        if (is_callable($isSelected)) {
            /** @var mixed $value */
            $value = $vars['value'] ?? ($this->arrayGetBool($vars, 'multiple') ? [] : '');

            if ($this->arrayGetBool($vars, 'multiple') && !is_array($value)) {
                $value = [];
            }

            return boolval($isSelected($choiceValue, $value));
        }

        /** @var mixed $value */
        $value = $vars['value'] ?? null;

        if (is_array($value)) {
            return in_array($choiceValue, array_map($this->strval(...), $value), true);
        }

        return $choiceValue === $this->strval($value);
    }
}
