<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Form\Action\SendTokenMail;
use Yakamara\YCom\Mail\Mail;
use Yakamara\YForm\Attribute\AsForm;
use Yakamara\YForm\Field\Email;
use Yakamara\YForm\Form\Action\ShowMessage;

/**
 * Requests a password reset link (article `article_id_password_reset`, form {@see PasswordResetForm}). The answer is
 * the same whether the address has an account or not.
 */
#[AsForm('ycom_password_forgotten', label: 'translate:ycom_form_password_forgotten', module: true)]
final class PasswordForgottenForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        yield Email::new('email')->label(I18n::msg('ycom_form_email'))->required()->attributes(['autocomplete' => 'email']);
    }

    #[Override]
    public function actions(): iterable
    {
        yield new SendTokenMail('password_reset', Mail::PASSWORD_RESET, 'article_id_password_reset', 3600);
        yield new ShowMessage('<p>' . I18n::msg('ycom_form_password_forgotten_sent') . '</p>');
    }

    #[Override]
    public function submitLabel(): string
    {
        return I18n::msg('ycom_form_password_forgotten_submit');
    }
}
