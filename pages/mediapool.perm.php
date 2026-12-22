<?php

/**
 * The permission fields on the media pool forms, plus saving them.
 *
 * Included from the `MediaFormAdd` / `MediaFormEdit` listeners, where it returns the markup of the fields, and from
 * the `MediaAdded` / `MediaUpdated` listeners (`$save`), where it stores the submitted values.
 *
 * Addon::includeFile() `extract()`s its context array, so the values arrive as plain variables.
 *
 * @var YComAddon $this
 * @var Media|null $media the edited or saved medium, `null` on the add form
 * @var bool $save
 */

use Redaxo\Core\Database\Sql;
use Redaxo\Core\Form\FieldRow;
use Redaxo\Core\Form\Widget\SelectInput;
use Redaxo\Core\Http\Request;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Group\Group;
use Yakamara\YCom\MediaAuth\MediaAuth;
use Yakamara\YCom\YComAddon;

// Media are also added and updated without the form (API, console, sync): only a submitted form changes the permissions.
$submitted = '' !== Request::post('ycom_auth_type', 'string', '');

$authType = Request::post('ycom_auth_type', 'string', '');
if (!array_key_exists($authType, MediaAuth::PERMS)) {
    $authType = (string) array_key_first(MediaAuth::PERMS);
}

$groupType = Request::post('ycom_group_type', 'string', '');
if (!array_key_exists($groupType, Group::PERMS)) {
    $groupType = (string) array_key_first(Group::PERMS);
}

$groups = array_values(array_filter(
    array_map(strval(...), Request::post('ycom_groups', 'array', [])),
    static fn (string $id): bool => array_key_exists($id, Group::getGroups()),
));

// ----- save
if ($save) {
    if ($submitted && $media instanceof Media) {
        Sql::factory()
            ->setTable('rex_media')
            ->setWhere(['id' => $media->id])
            ->setValue('ycom_auth_type', (int) $authType)
            ->setValue('ycom_group_type', (int) $groupType)
            ->setValue('ycom_groups', implode(',', $groups))
            ->update();
    }

    return '';
}

// The edit form shows the stored values, unless it is redisplayed with the submitted ones.
if ($media instanceof Media && !$submitted) {
    $row = Sql::factory()->getArray('SELECT ycom_auth_type, ycom_group_type, ycom_groups FROM rex_media WHERE id = ?', [$media->id])[0] ?? [];
    $authType = (string) ($row['ycom_auth_type'] ?? $authType);
    $groupType = (string) ($row['ycom_group_type'] ?? $groupType);
    $groups = '' === (string) ($row['ycom_groups'] ?? '') ? [] : explode(',', (string) $row['ycom_groups']);
}

// ----- fields
$field = static fn (SelectInput $select, string $label): string => (string) new FieldRow($select, $label)->render();

return $field(new SelectInput('ycom_auth_type', array_map(I18n::translate(...), MediaAuth::PERMS), $authType, id: 'ycom-media-auth-type'), I18n::msg('ycom_auth_perm'))
    . $field(new SelectInput('ycom_group_type', array_map(I18n::translate(...), Group::PERMS), $groupType, id: 'ycom-media-group-type'), I18n::msg('ycom_group_type'))
    . $field(new SelectInput('ycom_groups', Group::getGroups(), $groups, id: 'ycom-media-groups', multiple: true), I18n::msg('ycom_groups'));
