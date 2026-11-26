<?php

/**
 * The ycom settings: which article does what, the login field, session and brute-force rules.
 *
 * @var YComAddon $this
 */

use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Widget\ArticleInput;
use Redaxo\Core\Form\Widget\SelectInput;
use Redaxo\Core\Http\Request;
use Redaxo\Core\View\Fragment;
use Redaxo\Core\View\Message;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Auth\AuthRules;
use Yakamara\YCom\Config;
use Yakamara\YCom\YComAddon;

use function Redaxo\Core\View\escape;

/** The article pickers of the settings form; the widget id has to be unique per page. */
$articleFields = [
    // fieldset => [config key => [widget id, label key, notice key]]
    'ycom_auth_config_forwarder' => [
        'article_id_jump_ok' => [5, 'ycom_auth_config_id_jump_ok', null],
        'article_id_jump_logout' => [7, 'ycom_auth_config_id_jump_logout', null],
        'article_id_jump_denied' => [8, 'ycom_auth_config_id_jump_denied', 'ycom_auth_config_id_jump_denied_notice'],
    ],
    'ycom_auth_config_pages' => [
        'article_id_login' => [11, 'ycom_auth_config_id_login', null],
        'article_id_logout' => [12, 'ycom_auth_config_id_logout', null],
        'article_id_register' => [13, 'ycom_auth_config_id_register', null],
        'article_id_password' => [14, 'ycom_auth_config_id_password', null],
        'article_id_register_confirm' => [16, 'ycom_auth_config_id_register_confirm', 'ycom_auth_config_id_register_confirm_notice'],
        'article_id_password_reset' => [17, 'ycom_auth_config_id_password_reset', 'ycom_auth_config_id_password_reset_notice'],
    ],
    'ycom_auth_config_extern' => [
        'article_id_jump_not_ok' => [15, 'ycom_auth_config_id_jump_not_ok', null],
    ],
];

if ('update' === Request::request('func', 'string', '')) {
    foreach ($articleFields as $fields) {
        foreach ($fields as $key => $_) {
            $this->setConfig($key, Request::request($key, 'int', 0));
        }
    }

    $this->setConfig('auth_rule', Request::request('auth_rule', 'string', AuthRules::DEFAULT_RULE));
    $this->setConfig('auth_cookie_ttl', Request::request('auth_cookie_ttl', 'int', 7));
    $this->setConfig('login_field', Request::request('login_field', 'string', 'email'));
    $this->setConfig('session_duration', Request::request('session_duration', 'int', 3600));
    $this->setConfig('session_max_overall_duration', Request::request('session_max_overall_duration', 'int', 21600));

    foreach (Auth::getInjections() as $injection) {
        $injection->triggerSaveSettings();
    }

    // The cached configuration still holds the values from before this save.
    Config::reset();

    echo Message::success($this->i18n('ycom_auth_settings_updated'));
}

$selectLoginField = new SelectInput(
    'login_field',
    ['id' => 'id', 'email' => 'email', 'login' => 'login'],
    (string) $this->getConfig('login_field'),
    id: 'ycom-login-field',
);

$selectAuthRules = new SelectInput(
    'auth_rule',
    new AuthRules()->getOptions(),
    (string) $this->getConfig('auth_rule'),
    id: 'ycom-auth-rule',
);

$cookieTtls = [0 => $this->i18n('ycom_days', 0) . ' (' . $this->i18n('inactive') . ')'];
foreach ([7, 14, 30, 90, 180, 360] as $days) {
    $cookieTtls[$days] = $this->i18n('ycom_days', $days);
}
$selectCookieTtl = new SelectInput(
    'auth_cookie_ttl',
    $cookieTtls,
    (string) (int) $this->getConfig('auth_cookie_ttl'),
    id: 'ycom-auth-cookie-ttl',
);

/** Renders one label/field row. */
$row = static function (string $for, string $label, string $field, ?string $notice = null): string {
    return '
    <div class="rex-field">
        <label class="rex-field-label" for="' . $for . '">' . $label . '</label>
        <div class="rex-field-control">' . $field . (null === $notice ? '' : '<p class="rex-field-note">' . $notice . '</p>') . '</div>
    </div>';
};

$content = '
<form action="' . Url::currentBackendPage() . '" method="post" id="ycom-settings">
    <input type="hidden" name="func" value="update" />';

foreach ($articleFields as $legend => $fields) {
    $content .= '<fieldset><legend>' . $this->i18n($legend) . '</legend>';

    if ('ycom_auth_config_forwarder' === $legend) {
        $content .= '<p class="rex-field-note">' . $this->i18n('ycom_auth_howtoread_configvalues') . '</p>';
    }

    foreach ($fields as $key => [$widgetId, $labelKey, $noticeKey]) {
        $notice = (null === $noticeKey ? '' : $this->i18n($noticeKey) . '<br />') . '[' . $key . ']';

        $content .= $row(
            'ycom-article-' . $widgetId,
            $this->i18n($labelKey),
            (string) new ArticleInput($key, 'ycom-article-' . $widgetId, (int) $this->getConfig($key) ?: null)->render(),
            $notice,
        );
    }

    $content .= '</fieldset>';
}

$content .= '
    <fieldset>
        <legend>' . $this->i18n('ycom_auth_config_login_field') . '</legend>'
    . $row(
        'ycom-login-field',
        $this->i18n('ycom_auth_config_login_field'),
        $selectLoginField->render(),
        '[login_field]',
    ) . '
    </fieldset>

    <fieldset>
        <legend>' . $this->i18n('ycom_auth_config_security') . '</legend>'
    . $row(
        'ycom-auth-rule',
        $this->i18n('ycom_auth_config_auth_rules'),
        $selectAuthRules->render(),
        '[auth_rule]',
    )
    . $row(
        'ycom-auth-cookie-ttl',
        $this->i18n('ycom_auth_config_auth_cookie_ttl'),
        $selectCookieTtl->render(),
        $this->i18n('ycom_auth_config_auth_cookie_ttl_notice') . '<br />[auth_cookie_ttl]',
    )
    . $row(
        'ycom-session-max',
        $this->i18n('ycom_auth_config_session_max_overall_duration'),
        '<input class="rex-input" type="number" min="0" id="ycom-session-max" name="session_max_overall_duration" value="'
            . escape((string) $this->getConfig('session_max_overall_duration', 21600)) . '" />',
        '[session_max_overall_duration]',
    )
    . $row(
        'ycom-session-duration',
        $this->i18n('ycom_auth_config_session_duration'),
        '<input class="rex-input" type="number" min="0" id="ycom-session-duration" name="session_duration" value="'
            . escape((string) $this->getConfig('session_duration', 3600)) . '" />',
        '[session_duration]',
    ) . '
    </fieldset>';

// Every injection contributes its own fieldset — OTP, forced password change, terms of use.
foreach (Auth::getInjections() as $injection) {
    $content .= $injection->getSettingsContent();
}

$content .= '
    <div class="rex-form-panel-footer">
        <button class="rex-button rex-form-aligned" data-variant="success" type="submit" name="config-submit" value="1">'
            . $this->i18n('ycom_auth_config_save') . '</button>
    </div>
</form>';

$fragment = new Fragment();
$fragment->setVar('class', 'edit');
$fragment->setVar('title', $this->i18n('ycom_auth_settings'));
$fragment->setVar('body', $content, false);
echo $fragment->parse('core/page/section.php');
