<?php

namespace Yakamara\YCom\Table;

use Override;
use Yakamara\YCom\Group\Group;
use Yakamara\YCom\YComAddon;
use Yakamara\YForm\Attribute\AsTable;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Table\ListConfig;
use Yakamara\YForm\Table\Table;

/**
 * Frontend user groups. Listed in ycom's own navigation block, see {@see YComAddon::getPages()}.
 */
#[AsTable('rex_ycom_group', label: 'translate:ycom_group_name', icon: 'fa-users', model: Group::class, navigation: false)]
final class GroupTable extends Table
{
    #[Override]
    public function fields(): iterable
    {
        yield Text::new('name')->label('translate:name')->required();
    }

    #[Override]
    public function list(ListConfig $list): ListConfig
    {
        return $list->sortBy('name');
    }
}
