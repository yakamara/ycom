<?php

namespace Yakamara\YCom\Form;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Auth\Otp\EmailMethod;
use Yakamara\YCom\Auth\Otp\Password;
use Yakamara\YCom\Auth\Otp\PasswordConfig;
use Yakamara\YCom\Auth\Otp\TotpMethod;
use Yakamara\YCom\Auth\UserSession;
use Yakamara\YCom\Config;
use Yakamara\YCom\User;
use Yakamara\YForm\Attribute\AsForm;

use function in_array;
use function ob_get_clean;
use function ob_start;
use function Redaxo\Core\View\escape;
use function time;

/**
 * Two-factor authentication (article `otp_article_id`): set up TOTP or e-mail codes, switch them off, or — for a
 * session that has not passed the second factor yet — enter the current code.
 *
 * The steps depend on each other (a secret is created when a method is picked, a code is verified against it), so
 * this form renders its own markup instead of declaring fields.
 */
#[AsForm('ycom_otp', label: 'translate:ycom_form_otp', module: true)]
final class OtpForm extends YComForm
{
    private const string CSRF_KEY = 'ycom_otp';

    /** @var list<string> */
    private array $messages = [];

    /** Whether the submitted values may be used (a valid CSRF token came with them). */
    private bool $acceptInput = true;

    #[Override]
    public function fields(): iterable
    {
        return [];
    }

    #[Override]
    public function run(): string
    {
        $user = Auth::getUser();
        if (null === $user || 0 === (int) Config::get('otp_article_id')) {
            return '';
        }

        if ('post' === Request::requestMethod() && !CsrfToken::factory(self::CSRF_KEY)->isValid()) {
            $this->messages[] = I18n::msg('csrf_token_invalid');
            $this->acceptInput = false;
        }

        $config = PasswordConfig::forUser($user);
        $session = $config->enabled ? UserSession::getInstance()->getCurrentSession($user) : null;
        $verify = $config->enabled && (null === $session || 1 !== (int) $session['otp_verified']);

        ob_start();
        $verify ? $this->verifyStep($user) : $this->setupStep($user, $config);
        $body = (string) ob_get_clean();

        $theme = $this->theme();
        $messages = '';
        foreach ($this->messages as $message) {
            $messages .= '<div class="' . escape($theme->alertError) . '">' . escape($message) . '</div>';
        }

        return '<form class="ycom-otp" method="post" action="' . escape(Url::article(null, Language::getCurrentId())) . '">'
            . CsrfToken::factory(self::CSRF_KEY)->getHiddenField()
            . $messages . $body
            . '<div class="' . escape($theme->buttons) . '"><button type="submit" class="' . escape($theme->submit) . '">'
            . escape(I18n::msg('ycom_form_otp_submit')) . '</button></div>'
            . '</form>';
    }

    /** A session with OTP enabled that has not entered a code yet. */
    private function verifyStep(User $user): void
    {
        $otp = Password::getInstance();
        $method = $otp->getMethod();
        $blockTime = (int) ($method::getPeriod() / 10);
        $tries = (int) $user->get('otp_tries');
        $lastTry = (int) $user->get('otp_last_try_time');
        $code = $this->input('otp');

        if (null === $code) {
            // The e-mail method has to deliver a code before the user can enter one.
            if ($method instanceof EmailMethod) {
                $otp->challenge();
            }
        } elseif ($tries >= $method::getLoginTries() && $lastTry > time() - $blockTime) {
            $this->messages[] = I18n::msg('ycom_otp_code_error_blocked', $lastTry - time() + $blockTime);
        } elseif ($otp->verify($code)) {
            $user->resetOtpTries();
            UserSession::getInstance()->setOTPverified($user);
            Response::sendRedirect(Url::article((int) Config::get('article_id_jump_ok'), Language::getCurrentId()));
        } else {
            $user->increaseOtpTries();
            $this->messages[] = I18n::msg('ycom_otp_code_error');
        }

        $this->codeInput('otp-verify-code', I18n::msg('ycom_otp_verify_title'), I18n::msg('ycom_otp_verify_code'));
    }

    /** No OTP yet (pick a method, confirm with a code) or OTP active (offer to switch it off). */
    private function setupStep(User $user, PasswordConfig $config): void
    {
        $otp = Password::getInstance();
        $func = (string) $this->input('otp-func');
        $code = $this->input('otp');
        $options = match ($otp->getAuthOption()) {
            Password::OPTION_EMAIL => ['email'],
            Password::OPTION_TOTP => ['totp'],
            default => ['email', 'totp'],
        };
        $selected = $options[0];

        if ($config->enabled) {
            if ('disable' === $func) {
                PasswordConfig::loadFromDb($otp->getMethod(), $user)->disable()->save();
                $this->messages[] = I18n::msg('ycom_otp_disabled');
            } else {
                $this->radio('disable', I18n::msg('ycom_otp_disable_info'), true);
                return;
            }
        }

        if (in_array($func, $options, true)) {
            $method = 'email' === $func ? new EmailMethod() : new TotpMethod();
            $selected = $func;

            if (null === $code) {
                // Picking a method creates a fresh secret, so an abandoned setup can not be resumed with a secret
                // somebody else may have seen.
                PasswordConfig::loadFromDb($method, $user)->updateMethod($method)->save();
            }
            if ('email' === $func && (null === $code || 'resend' === $this->input('otp-func-email'))) {
                $this->messages[] = I18n::msg('ycom_otp_email_check');
                $otp->challenge();
            }
            if (null !== $code && '' !== $code) {
                if ($otp->verify($code)) {
                    PasswordConfig::loadFromDb($method, $user)->enable()->save();
                    $user->resetOtpTries();
                    UserSession::getInstance()->setOTPverified($user);
                    Response::sendRedirect(Url::article((int) Config::get('article_id_jump_ok'), Language::getCurrentId()));
                }
                $this->messages[] = I18n::msg('ycom_otp_code_error');
            }

            if ('totp' === $func) {
                $this->qrCode((string) PasswordConfig::loadFromDb($method, $user)->getProvisioningUri());
            }
            $this->codeInput('otp-setup-code', I18n::msg('ycom_otp_setup_title'), I18n::msg('ycom_otp_setup_code'));
            if ('email' === $func) {
                echo '<div class="form-check"><input class="form-check-input" type="checkbox" name="otp-func-email" id="otp-func-email-resend" value="resend">'
                    . ' <label class="form-check-label" for="otp-func-email-resend">' . escape(I18n::msg('ycom_otp_email_resend_info')) . '</label></div>';
            }
        }

        foreach ($options as $option) {
            $this->radio($option, I18n::msg('ycom_otp_' . $option . '_info'), $selected === $option);
        }
    }

    private function input(string $name): ?string
    {
        return $this->acceptInput ? Request::post($name, 'string', null) : null;
    }

    private function radio(string $value, string $label, bool $checked): void
    {
        $id = 'otp-func-' . $value;
        echo '<div class="form-check"><input class="form-check-input" type="radio" name="otp-func" id="' . escape($id) . '" value="' . escape($value) . '"'
            . ($checked ? ' checked' : '') . '> <label class="form-check-label" for="' . escape($id) . '">' . escape($label) . '</label></div>';
    }

    private function codeInput(string $id, string $title, string $label): void
    {
        $theme = $this->theme();
        echo '<fieldset class="mb-3"><legend class="' . escape($theme->legend) . '">' . escape($title) . '</legend>'
            . '<label class="' . escape($theme->label) . '" for="' . escape($id) . '">' . escape($label) . '</label>'
            . '<input type="text" class="' . escape($theme->control) . '" name="otp" id="' . escape($id) . '" inputmode="numeric" autocomplete="one-time-code">'
            . '</fieldset>';
    }

    private function qrCode(string $uri): void
    {
        $theme = $this->theme();
        $nonce = escape(Response::getNonce());
        echo '<fieldset class="mb-3"><legend class="' . escape($theme->legend) . '">' . escape(I18n::msg('ycom_otp_setup_scan')) . '</legend>'
            . '<canvas id="ycom-auth-otp-qr-code"></canvas>'
            . '<label class="' . escape($theme->label) . '" for="ycom-auth-otp-uri">' . escape(I18n::msg('ycom_otp_setup_uri')) . '</label>'
            . '<input type="text" class="' . escape($theme->control) . '" value="' . escape($uri) . '" id="ycom-auth-otp-uri" readonly>'
            . '</fieldset>'
            . '<script src="' . escape(Addon::require('ycom')->getAssetsUrl('qrious.min.js')) . '" nonce="' . $nonce . '"></script>'
            . '<script nonce="' . $nonce . '">new QRious({element: document.getElementById("ycom-auth-otp-qr-code"), value: document.getElementById("ycom-auth-otp-uri").value, size: 240});</script>';
    }
}
