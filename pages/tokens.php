<?php

/**
 * The tokens that are still valid — registration confirmations, password resets, login links.
 *
 * @var YComAddon $this
 */

use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Util\Formatter;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Component\TableColumnType;
use Redaxo\Core\View\DataList;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Message;
use Yakamara\YCom\Auth\UserToken;
use Yakamara\YCom\YComAddon;

use function Redaxo\Core\View\escape;

UserToken::clearExpiredTokens();

switch (Request::request('func', 'string', '')) {
    case 'delete_tokens':
        echo Message::success($this->i18n('tokens_deleted', UserToken::deleteAllTokens()));
        break;

    case 'remove_token':
        UserToken::removeTokenByHash(Request::request('hash', 'string', ''));
        echo Message::success($this->i18n('token_removed'));
        break;
}

echo Message::warning(I18n::rawMsg(
    'ycom_user_delete_all_tokens_link',
    Url::currentBackendPage(['func' => 'delete_tokens']),
));

$list = new DataList(
    'SELECT hash, user_id, email, type, createdate, expiredate FROM rex_ycom_user_token',
    defaultSort: ['createdate' => 'desc'],
);

$date = static fn (string $column): Closure => static fn (array $row): string => Formatter::intlDateTime(
    (string) $row[$column],
    IntlDateFormatter::SHORT,
);

$list->column(
    'remove_token',
    '',
    static fn (): Html => Html::raw('<i class="rex-icon rex-icon-delete"></i>'),
    TableColumnType::Icon,
    link: static fn (array $row): string => $list->getUrl(['func' => 'remove_token', 'hash' => (string) $row['hash']]),
    linkAttributes: ['data-confirm' => I18n::msg('delete') . '?', 'title' => I18n::msg('delete')],
);
$list->column('hash', I18n::rawMsg('ycom_hash'), static fn (array $row): Html => Html::raw(
    '<span title="' . escape((string) $row['hash']) . '">'
    . escape(Formatter::truncate((string) $row['hash'], ['length' => 30])) . '</span>',
));
$list->column('user_id', I18n::rawMsg('ycom_user_id'), type: TableColumnType::Id, sortable: true);
$list->column('email', I18n::rawMsg('email'));
$list->column('type', I18n::rawMsg('ycom_token_type'), sortable: true);
$list->column('createdate', I18n::rawMsg('createdate'), $date('createdate'), TableColumnType::Date, sortable: 'desc');
$list->column('expiredate', I18n::rawMsg('ycom_expiredate'), $date('expiredate'), TableColumnType::Date, sortable: true);

echo new Section(title: I18n::rawMsg('ycom_token_caption'), content: $list->render())->render();
