<?php

namespace Yakamara\YCom\Table;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Field\OtpConfig;
use Yakamara\YCom\User;
use Yakamara\YCom\YComAddon;
use Yakamara\YForm\Attribute\AsTable;
use Yakamara\YForm\Data\Record;
use Yakamara\YForm\Field\Checkbox;
use Yakamara\YForm\Field\Choice;
use Yakamara\YForm\Field\DateTime;
use Yakamara\YForm\Field\Email;
use Yakamara\YForm\Field\Integer;
use Yakamara\YForm\Field\Password;
use Yakamara\YForm\Field\Relation\ManyToMany;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Form\Layout\Layout;
use Yakamara\YForm\Form\Layout\Section;
use Yakamara\YForm\Form\Layout\Tab;
use Yakamara\YForm\Table\ListConfig;
use Yakamara\YForm\Table\Table;
use Yakamara\YForm\Validation\Rule\PasswordPolicy;

use function is_array;
use function Redaxo\Core\View\escape;

/**
 * The frontend users. Listed in ycom's own navigation block, see {@see YComAddon::getPages()}.
 *
 * Projects add their own columns by subclassing is not possible (a table is registered once); use a separate
 * table with a `BelongsTo` to this one, or hook the extension points of the record life cycle.
 */
#[AsTable('rex_ycom_user', label: 'translate:ycom_user', icon: 'fa-user', model: User::class, navigation: false)]
final class UserTable extends Table
{
    /** Used when the `password_policy` config is empty. */
    public const array DEFAULT_PASSWORD_POLICY = [
        'length' => ['min' => 8, 'max' => 4096],
        'letter' => ['min' => 1],
        'lowercase' => ['min' => 1],
        'uppercase' => ['min' => 1],
    ];

    #[Override]
    public function fields(): iterable
    {
        yield Text::new('login')->label('translate:login')->required()->unique();
        yield Email::new('email')->label('translate:email')->required()->unique();
        yield Password::new('password')->label('translate:password')->rule(new PasswordPolicy(self::passwordPolicy()));
        yield Text::new('firstname')->label('translate:firstname');
        yield Text::new('name')->label('translate:name');
        yield Choice::new('status')->label('translate:status')
            ->options(static fn (): array => User::getStatusOptions())
            ->default(User::STATUS_INACTIVE)
            ->required();
        yield ManyToMany::new('ycom_groups')->label('translate:ycom_groups')
            ->target(GroupTable::class)
            ->pivot('rex_ycom_user_group')
            ->listed(false);
        yield Checkbox::new('termsofuse_accepted')->label('translate:termsofuse_accepted')->listed(false);
        yield Checkbox::new('new_password_required')->label('translate:new_password_required')->listed(false);
        yield DateTime::new('last_action_time')->label('translate:last_action_time')->readonly()->listed(false);
        yield DateTime::new('last_login_time')->label('translate:last_login_time')->readonly();
        yield DateTime::new('last_login_try_time')->label('translate:last_login_try_time')->readonly()->listed(false);
        yield DateTime::new('termination_time')->label('translate:termination_time')->listed(false);
        yield Integer::new('login_tries')->label('translate:login_tries')->notice(I18n::msg('ycom_login_tries_info'))->default(0)->min(0);
        yield Integer::new('otp_tries')->label('translate:otp_tries')->notice(I18n::msg('otp_tries_info'))->default(0)->min(0)->listed(false);
        yield Integer::new('otp_last_try_time')->label('translate:otp_last_try_time')->big()->readonly()->listed(false);
        yield OtpConfig::new('otp_config')->label('translate:otp_config');
    }

    #[Override]
    public function layout(Layout $layout): Layout
    {
        return $layout
            ->tab(I18n::msg('ycom_user_tab_account'), static fn (Tab $t) => $t
                ->row('login', 'email')
                ->row('firstname', 'name')
                ->row('password', 'status')
                ->row('ycom_groups')
                ->row('termsofuse_accepted', 'new_password_required'))
            ->tab(I18n::msg('ycom_user_tab_state'), static fn (Tab $t) => $t
                ->section(null, static fn (Section $s) => $s
                    ->row('last_login_time', 'last_login_try_time', 'last_action_time')
                    ->row('login_tries', 'otp_tries', 'termination_time')
                    ->row('otp_config', 'otp_last_try_time')));
    }

    #[Override]
    public function list(ListConfig $list): ListConfig
    {
        $list = $list->columns('id', 'login', 'email', 'firstname', 'name', 'status', 'last_login_time', 'login_tries')
            ->sortBy('login');

        if (Core::getUser()?->admin) {
            $list->column('impersonate', '', static fn (Record $user): string => self::impersonateLink($user));
        }

        return $list;
    }

    #[Override]
    public function recordLabel(Record $record): string
    {
        $name = trim($record->get('firstname') . ' ' . $record->get('name'));

        return '' === $name ? (string) $record->get('login') : $name . ' (' . $record->get('login') . ')';
    }

    /**
     * The password rules of the user table — the `password_policy` config, or {@see self::DEFAULT_PASSWORD_POLICY}.
     *
     * @return array<string, array{min?: int, max?: int}>
     */
    public static function passwordPolicy(): array
    {
        $policy = Addon::require('ycom')->getConfig('password_policy');

        return is_array($policy) && [] !== $policy ? $policy : self::DEFAULT_PASSWORD_POLICY;
    }

    /** "Log in as this user" — opens a frontend session for the user in the editor's own browser. */
    private static function impersonateLink(Record $user): string
    {
        $url = Url::backendController([
            'page' => 'ycom/sessions',
            'func' => 'create_session',
            'user_id' => $user->id,
        ]);

        return '<a href="' . escape($url) . '" data-confirm="' . escape(I18n::msg('ycom_impersonate_alert')) . '">'
            . '<i class="rex-icon rex-icon-sign-in"></i> ' . escape(I18n::msg('ycom_impersonate')) . '</a>';
    }
}
