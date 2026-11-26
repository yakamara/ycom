<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Form\Action\SendTokenMail;
use Yakamara\YCom\Mail\Mail;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;
use Yakamara\YForm\Attribute\AsForm;
use Yakamara\YForm\Data\Record;
use Yakamara\YForm\Field\Checkbox;
use Yakamara\YForm\Field\Email;
use Yakamara\YForm\Field\Password;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Form\Action\SaveRecord;
use Yakamara\YForm\Form\Action\ShowMessage;
use Yakamara\YForm\Form\Layout\Layout;
use Yakamara\YForm\Form\Layout\Section;
use Yakamara\YForm\Validation\Rule\PasswordPolicy;
use Yakamara\YForm\Validation\Rule\SameAs;

/**
 * Registration: creates a user with status „requested“ and mails the confirmation link (article
 * `article_id_register_confirm`, form {@see RegisterConfirmForm}).
 */
#[AsForm('ycom_register', label: 'translate:ycom_form_register', module: true)]
final class RegisterForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        yield Email::new('email')->label(I18n::msg('ycom_form_email'))->required()->attributes(['autocomplete' => 'email']);
        yield Email::new('email_2')->label(I18n::msg('ycom_form_email_repeat'))->required()
            ->rule(new SameAs('email', I18n::msg('ycom_form_email_mismatch')));
        yield Text::new('firstname')->label(I18n::msg('ycom_form_firstname'))->required();
        yield Text::new('name')->label(I18n::msg('ycom_form_name'))->required();
        yield Password::new('password')->label(I18n::msg('ycom_form_password'))->hashed(false)->required()
            ->rule(new PasswordPolicy(UserTable::passwordPolicy()));
        yield Password::new('password_2')->label(I18n::msg('ycom_form_password_repeat'))->hashed(false)->required()
            ->rule(new SameAs('password', I18n::msg('ycom_form_password_mismatch')));
        yield Checkbox::new('termsofuse_accepted')->label(I18n::msg('ycom_form_termsofuse'))->required();
    }

    #[Override]
    public function layout(Layout $layout): Layout
    {
        return $layout
            ->section(I18n::msg('ycom_form_register_access'), static fn (Section $s) => $s
                ->row('email', 'email_2')
                ->row('password', 'password_2'))
            ->section(I18n::msg('ycom_form_register_person'), static fn (Section $s) => $s
                ->row('firstname', 'name')
                ->row('termsofuse_accepted'));
    }

    #[Override]
    public function actions(): iterable
    {
        yield new SaveRecord(UserTable::class, static function (Record $user): void {
            $user->set('login', $user->get('email'));
            $user->set('status', (string) User::STATUS_REQUESTED);
        });
        yield new SendTokenMail('register', Mail::REGISTER, 'article_id_register_confirm');
        yield new ShowMessage('<p>' . I18n::msg('ycom_form_register_sent') . '</p>');
    }

    #[Override]
    public function submitLabel(): string
    {
        return I18n::msg('ycom_form_register_submit');
    }
}
