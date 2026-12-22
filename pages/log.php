<?php

/**
 * The frontend user activity log.
 *
 * @var YComAddon $this
 */

use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Log\LogFile;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Translation\Translatable;
use Redaxo\Core\Util\Formatter;
use Redaxo\Core\View\Component\Button;
use Redaxo\Core\View\Component\ButtonToolbar;
use Redaxo\Core\View\Component\ButtonVariant;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Component\Table;
use Redaxo\Core\View\Component\TableColumn;
use Redaxo\Core\View\Component\TableColumnType;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\HtmlAttributes;
use Redaxo\Core\View\Message;
use Yakamara\YCom\Log;
use Yakamara\YCom\YComAddon;

use function Redaxo\Core\View\escape;

$logFile = Log::logFile();

switch (Request::request('func', 'string', '')) {
    case 'activate_log':
        Log::activate();
        echo Message::success($this->i18n('ycom_user_log_activated'));
        break;

    case 'deactivate_log':
        Log::deactivate();
        echo Message::success($this->i18n('ycom_user_log_deactivated'));
        break;

    case 'delete_log':
        if (Log::delete()) {
            echo Message::success(I18n::msg('syslog_deleted'));
        } else {
            echo Message::error(I18n::msg('syslog_delete_error'));
        }
        break;
}

if (Log::isActive()) {
    echo Message::warning(I18n::rawMsg(
        'ycom_user_log_warning_logisactive',
        Url::currentBackendPage(['func' => 'deactivate_log']),
    ));
} else {
    echo Message::warning(I18n::rawMsg(
        'ycom_user_log_warning_logisinactive',
        Url::currentBackendPage(['func' => 'activate_log']),
    ));
}

$rows = [];

foreach (new LimitIterator(LogFile::factory($logFile), 0, 30) as $entry) {
    $data = $entry->getData();

    $rows[] = [
        'time' => Formatter::intlDateTime($entry->getTimestamp(), [IntlDateFormatter::SHORT, IntlDateFormatter::MEDIUM]),
        'ip' => $data[0] ?? '',
        'user_id' => $data[1] ?? '',
        'login' => $data[2] ?? '',
        'type' => $data[3] ?? '',
        'params' => Html::raw('<div class="rex-u-word-break">' . escape($data[4] ?? '') . '</div>'),
    ];
}

$content = (string) new Table([
    TableColumn::forKey(I18n::rawMsg('ycom_user_log_time'), 'time', TableColumnType::Date, new HtmlAttributes(['class' => ['rex-table-tabular-nums']])),
    TableColumn::forKey(I18n::rawMsg('ycom_user_log_ip'), 'ip'),
    TableColumn::forKey(I18n::rawMsg('ycom_user_log_user_id'), 'user_id'),
    TableColumn::forKey(I18n::rawMsg('ycom_auth_config_login_field'), 'login'),
    TableColumn::forKey(I18n::rawMsg('ycom_user_log_type'), 'type'),
    TableColumn::forKey(I18n::rawMsg('ycom_user_log_params'), 'params'),
], $rows, attributes: new HtmlAttributes(['data-hover' => true]))->render();

$section = new Section(
    new Translatable('ycom_user_log_title', $logFile),
    content: Html::raw($content),
    footer: new ButtonToolbar([new Button(
        new Translatable('syslog_delete'),
        variant: ButtonVariant::Danger,
        confirm: I18n::rawMsg('ycom_user_delete_log_msg'),
        type: 'submit',
        attributes: new HtmlAttributes(['name' => 'del_btn']),
    )]),
);

echo '
    <form action="' . Url::currentBackendPage() . '" method="post">
        <input type="hidden" name="func" value="delete_log" />
        ' . $section->render() . '
    </form>';
