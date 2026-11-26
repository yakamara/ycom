<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Throwable;
use Yakamara\YCom\Auth\UserToken;
use Yakamara\YForm\Field\Hidden;
use Yakamara\YForm\Form\Form;
use Yakamara\YForm\Validation\Errors;

/**
 * Base of the forms behind a mailed link (`…?token=…`). The link only opens the form; the token is redeemed when
 * the visitor submits it, so mail scanners following the link change nothing.
 */
abstract class TokenForm extends YComForm
{
    /** Token type, see {@see UserToken}. */
    abstract protected function tokenType(): string;

    #[Override]
    public function fields(): iterable
    {
        yield Hidden::new('token');
    }

    #[Override]
    public function build(): Form
    {
        $form = parent::build();
        $token = Request::get('token', 'string', '');
        if ('' !== $token) {
            $form->setValues(['token' => $token]);
        }

        return $form;
    }

    #[Override]
    public function validate(array $values, Errors $errors): void
    {
        try {
            UserToken::getInstance()->validateToken((string) $values['token'], $this->tokenType());
        } catch (Throwable) {
            $errors->addGlobal(I18n::msg('ycom_form_token_invalid'));
        }
    }

    #[Override]
    public function run(): string
    {
        // Without a token in the link there is nothing to redeem.
        if ('' === Request::request('token', 'string', '') && [] === Request::post('yform-' . $this->definition->name, 'array', [])) {
            return $this->notice(I18n::msg('ycom_form_token_invalid'));
        }

        return parent::run();
    }
}
