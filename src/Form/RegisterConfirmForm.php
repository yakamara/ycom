<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Form\Action\ConsumeToken;
use Yakamara\YCom\Form\Action\RedirectReturnTo;
use Yakamara\YCom\User;
use Yakamara\YForm\Attribute\AsForm;

/** Target of the registration mail: confirms the account, signs the user in and redirects to `article_id_jump_ok`. */
#[AsForm('ycom_register_confirm', label: 'translate:ycom_form_register_confirm', module: true)]
final class RegisterConfirmForm extends TokenForm
{
    #[Override]
    protected function tokenType(): string
    {
        return 'register';
    }

    #[Override]
    public function actions(): iterable
    {
        yield new ConsumeToken('register', static function (User $user): void {
            if (User::STATUS_REQUESTED === $user->status()) {
                $user->set('status', (string) User::STATUS_CONFIRMED);
            }
        });
        yield new RedirectReturnTo();
    }

    #[Override]
    public function submitLabel(): string
    {
        return I18n::msg('ycom_form_register_confirm_submit');
    }
}
