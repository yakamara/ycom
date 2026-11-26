<?php

/**
 * The permission fields on the media pool form, plus saving them.
 *
 * Included from the `MEDIA_FORM_ADD` / `MEDIA_FORM_EDIT` / `MEDIA_ADDED` / `MEDIA_UPDATED`
 * listeners; returns the markup to append to the form.
 *
 * Addon::includeFile() `extract()`s its context array, so `$ep` arrives as a plain variable.
 *
 * @var YComAddon $this
 * @var ExtensionPoint $ep
 */

use Redaxo\Core\Database\Sql;
use Redaxo\Core\Exception\RuntimeException;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Form\Widget\SelectInput;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Fragment;
use Yakamara\YCom\Group\Group;
use Yakamara\YCom\MediaAuth\MediaAuth;
use Yakamara\YCom\YComAddon;

$epParams = $ep->getParams();

$mediaId = null;
$activeItem = null;

switch ($ep->name) {
    case 'MEDIA_FORM_EDIT':
        $activeItem = $epParams['media'] ?? null;
        $mediaId = $epParams['id'] ?? null;
        break;

    case 'MEDIA_UPDATED':
        $mediaId = $epParams['id'] ?? null;
        break;

    case 'MEDIA_ADDED':
        // The row exists but the extension point only knows the file name.
        $sql = Sql::factory();
        $sql->setQuery('SELECT id FROM rex_media WHERE filename = ?', [$epParams['filename'] ?? '']);

        if (1 !== $sql->getRows()) {
            throw new RuntimeException('Error occurred during file upload!');
        }

        $mediaId = (int) $sql->getValue('id');
        break;
}

$authDefault = Request::request('ycom_auth_type', 'string', '');
if (!array_key_exists($authDefault, MediaAuth::PERMS)) {
    $authDefault = (string) array_key_first(MediaAuth::PERMS);
}

$groupTypeDefault = Request::request('ycom_group_type', 'string', '');
if (!array_key_exists($groupTypeDefault, Group::PERMS)) {
    $groupTypeDefault = (string) array_key_first(Group::PERMS);
}

$groupsDefault = Request::request('ycom_groups', 'array', []);

// ----- save (only when the media pool saves the medium, not on every post that renders the form)
if (in_array($ep->name, ['MEDIA_ADDED', 'MEDIA_UPDATED'], true) && null !== $mediaId) {
    Sql::factory()
        ->setTable('rex_media')
        ->setWhere('id = :mediaid', ['mediaid' => $mediaId])
        ->setValue('ycom_auth_type', $authDefault)
        ->setValue('ycom_group_type', $groupTypeDefault)
        ->setValue('ycom_groups', implode(',', $groupsDefault))
        ->update();
}

// On edit the media pool reloads the row after saving, so the stored values are current.
if (null !== $activeItem) {
    $authDefault = (string) $activeItem->getValue('ycom_auth_type');
    $groupTypeDefault = (string) $activeItem->getValue('ycom_group_type');
    $groupsDefault = '' === (string) $activeItem->getValue('ycom_groups') ? [] : explode(',', (string) $activeItem->getValue('ycom_groups'));
}

// ----- fields
/** Renders one select as a form row. */
$field = static function (SelectInput $select, string $label): string {
    $fragment = new Fragment();
    $fragment->setVar('elements', [['label' => '<label>' . $label . '</label>', 'field' => (string) $select->render()]], false);

    return $fragment->parse('core/form/form.php');
};

$authTypeSelect = new SelectInput(
    'ycom_auth_type',
    array_map(I18n::translate(...), MediaAuth::PERMS),
    (string) $authDefault,
);

$groupTypeSelect = new SelectInput(
    'ycom_group_type',
    array_map(I18n::translate(...), Group::PERMS),
    (string) $groupTypeDefault,
);

$groupsSelect = new SelectInput(
    'ycom_groups',
    Group::getGroups(),
    array_map(strval(...), array_values($groupsDefault)),
    multiple: true,
);

return $ep->subject
    . $field($authTypeSelect, I18n::msg('ycom_auth_perm'))
    . $field($groupTypeSelect, I18n::msg('ycom_group_type'))
    . $field($groupsSelect, I18n::msg('ycom_groups'));
