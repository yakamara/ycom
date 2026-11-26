<?php

namespace Yakamara\YCom\Group;

use Yakamara\YCom\Table\GroupTable;
use Yakamara\YForm\Data\Record;

use function array_map;
use function count;
use function in_array;

/**
 * A user group — the model class of {@see GroupTable}.
 *
 * Articles and media files keep their group requirement in their own `ycom_groups` column (comma separated
 * ids); users belong to groups through the many-to-many field `ycom_groups` of the user table.
 */
class Group extends Record
{
    /** @var array<int, string> */
    public const array PERMS = [
        '0' => 'translate:ycom_group_forallgroups',
        '1' => 'translate:ycom_group_inallgroups',
        '2' => 'translate:ycom_group_inonegroup',
        '3' => 'translate:ycom_group_nogroups',
    ];

    /** @return array<int, string> id => name */
    public static function getGroups(): array
    {
        $groups = [];
        foreach (GroupTable::query()->orderBy('name')->find() as $group) {
            $groups[(int) $group->id] = (string) $group->get('name');
        }

        return $groups;
    }

    /**
     * Whether a user's groups satisfy the group requirement of an article or media file.
     *
     * @param array<string|int> $groups the groups the article/media requires
     * @param array<string|int> $userGroups the groups the user is in
     */
    public static function hasGroupPerm(string|int $groupType, array $groups = [], array $userGroups = []): bool
    {
        $groupType = (int) $groupType;

        if (1 > $groupType) {
            return true;
        }

        return match ($groupType) {
            // user has to be in every listed group
            1 => self::isInAllGroups($groups, $userGroups),
            // user has to be in at least one listed group
            2 => self::isInAnyGroup($groups, $userGroups),
            // user must not be in any group at all
            3 => 1 > count($userGroups),
            default => false,
        };
    }

    /**
     * @param array<string|int> $groups
     * @param array<string|int> $userGroups
     */
    private static function isInAllGroups(array $groups, array $userGroups): bool
    {
        foreach ($groups as $group) {
            if ('' !== (string) $group && !in_array((int) $group, array_map('intval', $userGroups), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string|int> $groups
     * @param array<string|int> $userGroups
     */
    private static function isInAnyGroup(array $groups, array $userGroups): bool
    {
        foreach ($groups as $group) {
            if ('' !== (string) $group && in_array((int) $group, array_map('intval', $userGroups), true)) {
                return true;
            }
        }

        return false;
    }
}
