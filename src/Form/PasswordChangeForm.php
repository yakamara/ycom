<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Form\Action\UpdateUser;
use Yakamara\YCom\Form\Rule\CurrentPassword;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;
use Yakamara\YForm\Attribute\AsForm;
use Yakamara\YForm\Field\Password;
use Yakamara\YForm\Form\Action\ShowMessage;
use Yakamara\YForm\Validation\Rule\PasswordPolicy;
use Yakamara\YForm\Validation\Rule\SameAs;

/**
 * Changes the password of the signed-in user. The strength rules are those of the user table (config
 * `password_policy`). Also the target of the „new password required“ injection.
 */
#[AsForm('ycom_password_change', label: 'translate:ycom_form_password_change', module: true)]
final class PasswordChangeForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        $user = Auth::getUser();

        // After a password reset link the user is signed in without knowing the old password.
        if (null === $user || !$user->get('new_password_required')) {
            yield Password::new('password_old')->label(I18n::msg('ycom_form_password_old'))->hashed(false)->required()
                ->attributes(['autocomplete' => 'current-password'])
                ->rule(new CurrentPassword());
        }
        yield Password::new('password')->label(I18n::msg('ycom_form_password_new'))->hashed(false)->required()
            ->rule(new PasswordPolicy(UserTable::passwordPolicy()));
        yield Password::new('password_2')->label(I18n::msg('ycom_form_password_repeat'))->hashed(false)->required()
            ->rule(new SameAs('password', I18n::msg('ycom_form_password_mismatch')));
    }

    #[Override]
    public function actions(): iterable
    {
        yield new UpdateUser(static fn (User $user) => $user->set('new_password_required', false));
        yield new ShowMessage('<p>' . I18n::msg('ycom_form_password_changed') . '</p>');
    }

    #[Override]
    public function submitLabel(): string
    {
        return I18n::msg('ycom_form_password_change_submit');
    }

    #[Override]
    public function run(): string
    {
        return null === Auth::getUser() ? $this->notice(I18n::msg('ycom_form_login_required')) : parent::run();
    }
}
