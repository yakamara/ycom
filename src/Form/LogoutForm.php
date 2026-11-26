<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Config;
use Yakamara\YForm\Attribute\AsForm;

/**
 * Signs the visitor out as soon as the article is shown and redirects to `returnTo` or `article_id_jump_logout`.
 * Has no fields; the module only needs to be placed on the logout article.
 */
#[AsForm('ycom_logout', label: 'translate:ycom_form_logout', module: true)]
final class LogoutForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        return [];
    }

    #[Override]
    public function run(): string
    {
        $me = Auth::getUser();
        if (null !== $me) {
            $jump = (int) Config::get('article_id_jump_logout');
            $returnTo = Auth::getReturnTo([Request::request('returnTo', 'string', ''), 0 < $jump ? Url::article($jump) : ''], []);

            Auth::logout($me);

            if ('' !== $returnTo) {
                Response::sendCacheControl();
                Response::sendRedirect($returnTo);
            }
        }

        return $this->notice(I18n::msg('ycom_form_logout_done'), true);
    }
}
