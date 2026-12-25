<?php

declare(strict_types=1);

namespace Berry\Symfony\Form;

use Symfony\Component\Form\FormView;

/**
 * Extend and override methods to add CSS classes to every rendered form.
 */
class FormTheme
{
    public function form(FormView $view): string
    {
        return '';
    }

    /**
     * Also called for buttons, whose view has no "valid" variable
     */
    public function row(FormView $view): string
    {
        return '';
    }

    public function label(FormView $view): string
    {
        return '';
    }

    /**
     * Text-like inputs and textareas
     */
    public function input(FormView $view): string
    {
        return '';
    }

    public function select(FormView $view): string
    {
        return '';
    }

    /**
     * Checkboxes and radio buttons
     */
    public function checkbox(FormView $view): string
    {
        return '';
    }

    public function button(FormView $view): string
    {
        return '';
    }

    public function help(FormView $view): string
    {
        return '';
    }

    public function errors(FormView $view): string
    {
        return '';
    }
}
