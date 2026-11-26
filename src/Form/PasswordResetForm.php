<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Form\Action\ConsumeToken;
use Yakamara\YCom\Form\Action\RedirectReturnTo;
use Yakamara\YCom\User;
use Yakamara\YForm\Attribute\AsForm;

/**
 * Target of the password reset mail: signs the user in and flags „new password required“, so the password change
 * injection sends them to `article_id_jump_password` before anything else.
 */
#[AsForm('ycom_password_reset', label: 'translate:ycom_form_password_reset', module: true)]
final class PasswordResetForm extends TokenForm
{
    #[Override]
    protected function tokenType(): string
    {
        return 'password_reset';
    }

    #[Override]
    public function actions(): iterable
    {
        yield new ConsumeToken('password_reset', static fn (User $user) => $user->set('new_password_required', true));
        yield new RedirectReturnTo('article_id_jump_password');
    }

    #[Override]
    public function submitLabel(): string
    {
        return I18n::msg('ycom_form_password_reset_submit');
    }
}
