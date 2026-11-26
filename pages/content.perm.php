<?php

/**
 * The article permission panel in the structure sidebar.
 *
 * Included from a `STRUCTURE_CONTENT_SIDEBAR` listener; returns its markup instead of echoing it.
 * Addon::includeFile() `extract()`s its context array, so the values arrive as individual variables.
 *
 * @var YComAddon $this
 * @var int $article_id
 * @var int $language
 * @var int $ctype
 */

use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Widget\SelectInput;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Message;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Group\Group;
use Yakamara\YCom\YComAddon;

use function Redaxo\Core\View\escape;

$articleId = (int) ($article_id ?? 0);
$languageId = (int) ($language ?? 0);
$ctype = (int) ($ctype ?? 0);

$user = Core::getUser();

if (1 > $articleId || null === $user) {
    return '';
}

$canEdit = $user->hasPerm('ycomArticlePermissions[]');
$csrf = CsrfToken::factory('ycom-auth-perm');
$message = '';

$row = Sql::factory()->setQuery(
    'SELECT ycom_auth_type, ycom_group_type, ycom_groups FROM rex_article WHERE id = ?',
    [$articleId],
);
$authType = (string) $row->getValue('ycom_auth_type');
$groupType = (string) $row->getValue('ycom_group_type');
$groups = '' === (string) $row->getValue('ycom_groups') ? [] : explode(',', (string) $row->getValue('ycom_groups'));

// ----- save
if ($canEdit && 'perm' === Request::post('ycom_auth_func', 'string', '')) {
    if (!$csrf->isValid()) {
        $message = Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        $authType = Request::post('ycom_auth_type', 'string', '0');
        $groupType = Request::post('ycom_group_type', 'string', '0');
        $groups = array_values(array_filter(array_map('intval', Request::post('ycom_groups', 'array', []))));

        if (!array_key_exists($authType, Auth::PERMS)) {
            $authType = '0';
        }
        if (!array_key_exists($groupType, Group::PERMS)) {
            $groupType = '0';
        }

        Sql::factory()
            ->setTable('rex_article')
            ->setWhere(['id' => $articleId])
            ->setValue('ycom_auth_type', (int) $authType)
            ->setValue('ycom_group_type', (int) $groupType)
            ->setValue('ycom_groups', implode(',', $groups))
            ->update();
        // The permission applies to all languages.
        ArticleCache::delete($articleId);

        $message = Message::success($this->i18n('ycom_auth_perm_updated'));
    }
}

// ----- fields
$select = static function (string $name, array $options, array|string $selected, bool $multiple = false) use ($canEdit): string {
    $choices = [];
    foreach ($options as $value => $label) {
        $choices[$value] = I18n::translate((string) $label);
    }

    return (string) new SelectInput(
        $name,
        $choices,
        is_array($selected) ? array_map(strval(...), array_values($selected)) : (string) $selected,
        id: 'ycom-auth-perm-' . $name,
        multiple: $multiple,
        disabled: !$canEdit,
    )->render();
};

$group = static fn (string $name, string $label, string $control): string => '<div class="form-group">'
    . '<label for="ycom-auth-perm-' . escape($name) . '">' . escape($label) . '</label>' . $control . '</div>';

$form = '<form action="' . escape(Url::backendController(['page' => 'content/edit', 'article_id' => $articleId, 'language' => $languageId, 'ctype' => $ctype])) . '" method="post">'
    . $csrf->getHiddenField()
    . '<input type="hidden" name="ycom_auth_func" value="perm">'
    . $group('ycom_auth_type', $this->i18n('ycom_auth_perm'), $select('ycom_auth_type', Auth::PERMS, $authType))
    . $group('ycom_group_type', I18n::msg('ycom_group_type'), $select('ycom_group_type', Group::PERMS, $groupType))
    . $group('ycom_groups', I18n::msg('ycom_groups'), $select('ycom_groups', Group::getGroups(), $groups, true))
    . ($canEdit
        ? '<button type="submit" class="btn btn-save">' . escape($this->i18n('ycom_auth_update_perm')) . '</button>'
        : '<p class="alert alert-danger">' . $this->i18n('no_permission_to_edit') . '</p>')
    . '</form>';

return '<section id="rex-page-sidebar-ycom-auth-perm"'
    . ' data-pjax-container="#rex-page-sidebar-ycom-auth-perm" data-pjax-no-history="1">'
    . $message . $form . '</section>';
