<?php

/**
 * The active frontend sessions, with the option to revoke one or to open a session for a user
 * ("log in as this user").
 *
 * @var YComAddon $this
 */

use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Util\Formatter;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Component\TableColumnType;
use Redaxo\Core\View\DataList;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Message;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Auth\UserSession;
use Yakamara\YCom\Config;
use Yakamara\YCom\Log;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;
use Yakamara\YCom\YComAddon;

use function Redaxo\Core\View\escape;

UserSession::clearExpiredSessions();

switch (Request::request('func', 'string', '')) {
    case 'delete_sessions':
        echo Message::success($this->i18n('sessions_deleted', UserSession::deleteAllSessions()));
        break;

    case 'remove_session':
        UserSession::getInstance()->removeSession(
            Request::request('session_id', 'string', ''),
            Request::request('user_id', 'string', ''),
        );
        echo Message::success($this->i18n('session_removed'));
        break;

    case 'create_session':
        $userId = Request::get('user_id', 'int', 0);
        $ycomUser = 0 < $userId ? UserTable::find($userId) : null;

        if ($ycomUser instanceof User) {
            if (!$ycomUser->isActive()) {
                echo Message::error(I18n::rawMsg('ycom_session_could_not_been_added'));
            } else {
                // Puts the user into *this* browser's frontend session, so the editor can walk the
                // site as them.
                Auth::createSessionForUser($ycomUser);

                echo Message::success(I18n::rawMsg(
                    'ycom_session_added_ready_to_login',
                    Url::article((int) Config::get('article_id_jump_ok')),
                ));

                $beUser = Core::getUser();
                if (null !== $beUser) {
                    Log::log($ycomUser, Log::TYPE_IMPERSONATE, [
                        'be_user_id' => $beUser->id,
                        'be_user_login' => $beUser->login,
                    ]);
                }
            }
        }
        break;
}

echo Message::warning(I18n::rawMsg(
    'ycom_user_session_delete_all_sessions_link',
    Url::currentBackendPage(['func' => 'delete_sessions']),
));

$list = new DataList(
    'SELECT session_id, cookie_key, ip, user_id, useragent, starttime, last_activity FROM rex_ycom_user_session',
    defaultSort: ['last_activity' => 'desc'],
);

$date = static fn (string $column): Closure => static fn (array $row): string => Formatter::intlDateTime(
    (string) $row[$column],
    IntlDateFormatter::SHORT,
);

$list->column(
    'remove_session',
    '',
    static fn (): Html => Html::raw('<i class="rex-icon rex-icon-delete"></i>'),
    TableColumnType::Icon,
    link: static fn (array $row): string => $list->getUrl([
        'func' => 'remove_session',
        'session_id' => (string) $row['session_id'],
        'user_id' => (string) $row['user_id'],
    ]),
    linkAttributes: ['data-confirm' => I18n::msg('delete') . '?', 'title' => I18n::msg('delete')],
);
$list->column('session_id', I18n::rawMsg('session_id'), static function (array $row): Html {
    // A session id is a credential — showing a prefix is enough to tell the rows apart.
    $sessionId = (string) $row['session_id'];
    $label = escape(substr($sessionId, 0, 8)) . '…';

    if (session_id() === $sessionId) {
        $label .= ' <span class="label label-info">' . I18n::msg('active_session') . '</span>';
    }
    if ($row['cookie_key']) {
        $label .= ' <span class="label label-warning">' . I18n::msg('stay_logged_in') . '</span>';
    }

    return Html::raw($label);
});
$list->column('ip', I18n::rawMsg('ip'), sortable: true);
$list->column('user_id', I18n::rawMsg('ycom_user_id'), type: TableColumnType::Id, sortable: true);
$list->column('useragent', I18n::rawMsg('user_agent'), sortable: true);
$list->column('starttime', I18n::rawMsg('starttime'), $date('starttime'), TableColumnType::Date, sortable: 'desc');
$list->column('last_activity', I18n::rawMsg('last_activity'), $date('last_activity'), TableColumnType::Date, sortable: 'desc');

echo new Section(title: I18n::rawMsg('session_caption'), content: $list->render())->render();
