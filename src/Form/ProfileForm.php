<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Form\Action\UpdateUser;
use Yakamara\YForm\Attribute\AsForm;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Form\Action\ShowMessage;
use Yakamara\YForm\Form\Form;
use Yakamara\YForm\Form\Layout\Layout;

/** The signed-in user edits their name; the e-mail address is shown, not changed. */
#[AsForm('ycom_profile', label: 'translate:ycom_form_profile', module: true)]
final class ProfileForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        yield Text::new('email')->label(I18n::msg('ycom_form_email'))->readonly();
        yield Text::new('firstname')->label(I18n::msg('ycom_form_firstname'))->required();
        yield Text::new('name')->label(I18n::msg('ycom_form_name'))->required();
    }

    #[Override]
    public function layout(Layout $layout): Layout
    {
        return $layout->row('email')->row('firstname', 'name');
    }

    #[Override]
    public function actions(): iterable
    {
        yield new UpdateUser();
        yield new ShowMessage('<p>' . I18n::msg('ycom_form_profile_saved') . '</p>');
    }

    #[Override]
    public function build(): Form
    {
        $form = parent::build();
        $user = Auth::getUser();
        if (null !== $user) {
            $form->setValues(['email' => $user->get('email'), 'firstname' => $user->get('firstname'), 'name' => $user->get('name')]);
        }

        return $form;
    }

    #[Override]
    public function submitLabel(): string
    {
        return I18n::msg('ycom_form_profile_submit');
    }

    #[Override]
    public function run(): string
    {
        return null === Auth::getUser() ? $this->notice(I18n::msg('ycom_form_login_required')) : parent::run();
    }
}
