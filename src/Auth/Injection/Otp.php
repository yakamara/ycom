<?php

namespace Yakamara\YCom\Auth\Injection;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Widget\ArticleInput;
use Redaxo\Core\Form\Widget\SelectInput;
use Redaxo\Core\Http\Request;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Auth\Otp\Password;
use Yakamara\YCom\Auth\Otp\PasswordConfig;
use Yakamara\YCom\Auth\Otp\TotpMethod;
use Yakamara\YCom\Auth\UserSession;
use Yakamara\YCom\Config;

/**
 * Forces a logged-in user onto the OTP article until this session has passed the second factor.
 *
 * Active only once an OTP article is configured. Whether an individual user has to pass it depends
 * on their own OTP config plus the `otp_auth_enforce` setting.
 */
final class Otp extends AbstractInjection
{
    #[Override]
    public function getRewrite(): bool|string
    {
        $user = Auth::getUser();

        if (null === $user) {
            return false;
        }

        // No OTP article configured -> the whole feature is off.
        $otpArticleId = (int) Config::get('otp_article_id');
        if (0 === $otpArticleId) {
            return false;
        }

        // This session already passed the second factor.
        $session = UserSession::getInstance()->getCurrentSession($user);
        if (null !== $session && 1 === (int) $session['otp_verified']) {
            return false;
        }

        $config = PasswordConfig::forUser($user);
        $enforcedAll = Password::ENFORCED_ALL === Config::get('otp_auth_enforce');

        if (!$enforcedAll && !$config->enabled) {
            return false;
        }

        if ($otpArticleId === Article::getCurrentId()) {
            return true;
        }

        return Url::article($otpArticleId);
    }

    #[Override]
    public function getSettingsContent(): string
    {
        $addon = Addon::require('ycom');

        $selectEnforce = new SelectInput(
            'otp_auth_enforce',
            [
                Password::ENFORCED_ALL => $addon->i18n('otp_auth_enforce_' . Password::ENFORCED_ALL),
                Password::ENFORCED_DISABLED => $addon->i18n('otp_auth_enforce_' . Password::ENFORCED_DISABLED),
            ],
            (string) $addon->getConfig('otp_auth_enforce'),
            id: 'otp_auth_enforce',
        );

        $selectOption = new SelectInput(
            'otp_auth_option',
            [
                Password::OPTION_ALL => $addon->i18n('otp_auth_option_' . Password::OPTION_ALL),
                Password::OPTION_TOTP => $addon->i18n('otp_auth_option_' . Password::OPTION_TOTP),
                Password::OPTION_EMAIL => $addon->i18n('otp_auth_option_' . Password::OPTION_EMAIL),
            ],
            (string) $addon->getConfig('otp_auth_option'),
            id: 'otp_auth_option',
        );

        $emailPeriods = [];
        foreach ([300 => 5, 600 => 10, 900 => 15, 1800 => 30] as $seconds => $minutes) {
            $emailPeriods[$seconds] = $minutes . ' ' . $addon->i18n('minutes');
        }
        $selectEmailPeriod = new SelectInput(
            'otp_auth_email_period',
            $emailPeriods,
            (string) (int) $addon->getConfig('otp_auth_email_period'),
            id: 'otp_auth_email_period',
        );

        // Informational only — both values are fixed by the TOTP standard.
        $selectTotpPeriod = new SelectInput(
            'otp_auth_totp_period_info',
            [30 => $addon->i18n('otp_auth_totp_period_info', TotpMethod::getPeriod())],
            disabled: true,
        );

        $selectLoginTries = new SelectInput(
            'otp_auth_logintries_info',
            [30 => $addon->i18n('otp_auth_logintries_info', TotpMethod::getLoginTries())],
            disabled: true,
        );

        return '
        <fieldset>
            <legend>' . $addon->i18n('otp_auth_config') . '</legend>

            <div class="rex-field">
                <label class="rex-field-label" for="rex-form-otp_article_id">' . $addon->i18n('otp_article_id') . '</label>
                <div class="rex-field-control">
                    ' . new ArticleInput('otp_article_id', 'rex-form-otp_article_id', (int) $addon->getConfig('otp_article_id') ?: null)->render() . '
                    <p class="rex-field-note">[otp_article_id]</p>
                </div>
            </div>

            <div class="rex-field">
                <label class="rex-field-label" for="otp_auth_enforce">' . $addon->i18n('otp_auth_enforce') . '</label>
                <div class="rex-field-control">
                    ' . $selectEnforce->render() . '
                    <p class="rex-field-note">[otp_auth_enforce]</p>
                </div>
            </div>

            <div class="rex-field">
                <label class="rex-field-label" for="otp_auth_option">' . $addon->i18n('otp_auth_options') . '</label>
                <div class="rex-field-control">
                    ' . $selectOption->render() . '
                    <p class="rex-field-note">[otp_auth_option]</p>
                </div>
            </div>

            <div class="rex-field">
                <label class="rex-field-label" for="otp_auth_email_period">' . $addon->i18n('otp_auth_email_period') . '</label>
                <div class="rex-field-control">
                    ' . $selectEmailPeriod->render() . '
                    <p class="rex-field-note">[otp_auth_email_period]</p>
                </div>
            </div>

            <div class="rex-field">
                <label class="rex-field-label">' . $addon->i18n('otp_auth_totp_period') . '</label>
                <div class="rex-field-control">
                    ' . $selectTotpPeriod->render() . '
                </div>
            </div>

            <div class="rex-field">
                <label class="rex-field-label">' . $addon->i18n('otp_auth_logintries') . '</label>
                <div class="rex-field-control">
                    ' . $selectLoginTries->render() . '
                </div>
            </div>
        </fieldset>';
    }

    #[Override]
    public function triggerSaveSettings(): void
    {
        $addon = Addon::require('ycom');
        $addon->setConfig('otp_article_id', Request::request('otp_article_id', 'int', 0));
        $addon->setConfig('otp_auth_enforce', Request::request('otp_auth_enforce', 'string', Password::ENFORCED_DISABLED));
        $addon->setConfig('otp_auth_option', Request::request('otp_auth_option', 'string', Password::OPTION_ALL));
        $addon->setConfig('otp_auth_email_period', Request::request('otp_auth_email_period', 'int', 300));
    }
}
