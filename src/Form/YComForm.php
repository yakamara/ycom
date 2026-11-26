<?php

namespace Yakamara\YCom\Form;

use Yakamara\YForm\Form\Definition\FormDefinition;

use function Redaxo\Core\View\escape;

/**
 * Common base of ycom's frontend forms.
 *
 * The forms are registered with `module: true`, so editors place them with the module „YForm: Formular“ on the
 * articles configured in YCom → Einstellungen. Projects wanting other fields or texts write their own form class
 * with the same actions — the building blocks are {@see Action\UpdateUser}, {@see Action\SendTokenMail},
 * {@see Action\ConsumeToken}, {@see Action\RedirectReturnTo} and {@see Rule\CurrentPassword}.
 */
abstract class YComForm extends FormDefinition
{
    /** An info box in the form's theme, e.g. for „please sign in first“. */
    protected function notice(string $message, bool $success = false): string
    {
        $theme = $this->theme();

        return '<div class="' . escape($success ? $theme->alertSuccess : 'alert alert-info') . '">' . escape($message) . '</div>';
    }
}
