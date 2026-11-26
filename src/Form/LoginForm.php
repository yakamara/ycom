<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Config;
use Yakamara\YCom\Form\Action\RedirectReturnTo;
use Yakamara\YForm\Attribute\AsForm;
use Yakamara\YForm\Field\Checkbox;
use Yakamara\YForm\Field\Hidden;
use Yakamara\YForm\Field\Password;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Form\Form;
use Yakamara\YForm\Validation\Errors;

/**
 * Sign in with login (see config `login_field`) and password, optionally „stay signed in“. Afterwards the visitor
 * is sent to where they came from (`returnTo`) or to the article `article_id_jump_ok`.
 */
#[AsForm('ycom_login', label: 'translate:ycom_form_login', module: true)]
final class LoginForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        yield Text::new('login')
            ->label('email' === Config::get('login_field', 'email') ? I18n::msg('ycom_form_email') : I18n::msg('ycom_form_login_name'))
            ->required()
            ->attributes(['autocomplete' => 'username']);
        yield Password::new('password')->label(I18n::msg('ycom_form_password'))->hashed(false)->required()
            ->attributes(['autocomplete' => 'current-password']);
        yield Checkbox::new('stay')->label(I18n::msg('ycom_form_stay'));
        yield Hidden::new('returnTo');
    }

    #[Override]
    public function actions(): iterable
    {
        yield new RedirectReturnTo();
    }

    #[Override]
    public function build(): Form
    {
        return parent::build()->setValues(['returnTo' => Request::request('returnTo', 'string', '')]);
    }

    /** The actual sign-in: runs only when the fields themselves are valid. */
    #[Override]
    public function validate(array $values, Errors $errors): void
    {
        if (!$errors->isEmpty()) {
            return;
        }

        $status = Auth::login([
            'loginName' => (string) $values['login'],
            'loginPassword' => (string) $values['password'],
            'loginStay' => (bool) $values['stay'],
            'ignorePassword' => false,
            'filter' => Auth::activeUsers(...),
        ]);

        if (Auth::STATUS_HAS_LOGGED_IN !== $status) {
            $errors->addGlobal(I18n::msg('ycom_form_login_failed'));
        }
    }

    #[Override]
    public function submitLabel(): string
    {
        return I18n::msg('ycom_form_login_submit');
    }

    #[Override]
    public function run(): string
    {
        if (null !== Auth::getUser()) {
            return $this->notice(I18n::msg('ycom_form_login_already'));
        }

        return parent::run();
    }
}
