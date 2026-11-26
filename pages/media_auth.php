<?php

/**
 * Media pool protection: on/off plus what happens when access is denied.
 *
 * @var YComAddon $this
 */

use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Widget\SelectInput;
use Redaxo\Core\Http\Request;
use Redaxo\Core\View\Fragment;
use Redaxo\Core\View\Message;
use Yakamara\YCom\Config;
use Yakamara\YCom\MediaAuth\MediaAuthRules;
use Yakamara\YCom\YComAddon;

if ('update' === Request::request('func', 'string', '')) {
    $this->setConfig('media_auth', Request::request('media_auth', 'int', 0));
    $this->setConfig('media_auth_rule', Request::request('media_auth_rule', 'string', MediaAuthRules::DEFAULT_RULE));

    Config::reset();

    echo Message::success($this->i18n('ycom_media_auth_settings_updated'));
}

$selectActive = new SelectInput(
    'media_auth',
    [0 => $this->i18n('inactive'), 1 => $this->i18n('ycom_media_auth_active')],
    (string) (int) $this->getConfig('media_auth'),
    id: 'ycom-media-auth',
);

$selectRules = new SelectInput(
    'media_auth_rule',
    new MediaAuthRules()->getOptions(),
    (string) $this->getConfig('media_auth_rule'),
    id: 'ycom-media-auth-rule',
);

$content = '
<form action="' . Url::currentBackendPage() . '" method="post" id="ycom-media-auth-settings">
    <input type="hidden" name="func" value="update" />

    <div class="rex-field">
        <label class="rex-field-label" for="ycom-media-auth">' . $this->i18n('ycom_media_auth_activate') . '</label>
        <div class="rex-field-control">
            ' . $selectActive->render() . '
            <p class="rex-field-note">' . $this->i18n('ycom_media_auth_activate_notice') . '<br />[media_auth]</p>
        </div>
    </div>

    <div class="rex-field">
        <label class="rex-field-label" for="ycom-media-auth-rule">' . $this->i18n('ycom_auth_config_media_auth_rules') . '</label>
        <div class="rex-field-control">
            ' . $selectRules->render() . '
            <p class="rex-field-note">[media_auth_rule]</p>
        </div>
    </div>

    <div class="rex-form-panel-footer">
        <button class="rex-button rex-form-aligned" data-variant="success" type="submit" name="config-submit" value="1">'
            . $this->i18n('ycom_auth_config_save') . '</button>
    </div>
</form>';

$fragment = new Fragment();
$fragment->setVar('class', 'edit');
$fragment->setVar('title', $this->i18n('ycom_media_auth'));
$fragment->setVar('body', $content, false);
echo $fragment->parse('core/page/section.php');
