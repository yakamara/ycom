<?php

namespace Yakamara\YCom;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\ExtensionPoint\AddonsBooted;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Backend\MainPage;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\Cache\Cache;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Content\ExtensionPoint\ArticlePermissionCheck;
use Redaxo\Core\Content\ExtensionPoint\CategoryPermissionCheck;
use Redaxo\Core\Content\ExtensionPoint\ContentPageSidebar;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\ForeignKey;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Table as DbTable;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\MediaManager\MediaManager;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaAdded;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaFormAdd;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaFormEdit;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaPermissionCheck;
use Redaxo\Core\MediaPool\ExtensionPoint\MediaUpdated;
use Redaxo\Core\Security\ExtensionPoint\SessionRegenerated;
use Redaxo\Core\Security\Permission;
use Redaxo\Core\View\Asset;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Auth\Injection\Otp;
use Yakamara\YCom\Auth\Injection\PasswordChange;
use Yakamara\YCom\Auth\Injection\TermsOfUse;
use Yakamara\YCom\Auth\UserSession;
use Yakamara\YCom\Group\Group;
use Yakamara\YCom\MediaAuth\MediaAuth;
use Yakamara\YCom\MediaAuth\MediaAuthRules;
use Yakamara\YCom\Table\GroupTable;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YForm\Permission\Access;
use Yakamara\YForm\Schema\SchemaSync;
use Yakamara\YForm\Table\Table as YFormTable;
use Yakamara\YForm\Table\Tables;

use function explode;

/**
 * ycom — frontend user management: login, registration, profiles, and article/media permissions.
 *
 * REDAXO 5 split this into an addon plus three plugins (`auth`, `group`, `media_auth`). REDAXO 6 has
 * no plugin concept, so everything lives here. `auth` and `group` were system plugins and always
 * active anyway; `media_auth` was optional and is now switched by the `media_auth` config flag.
 */
class YComAddon extends Addon
{
    /** @var array<string, mixed> */
    public protected(set) array $defaultConfig = [
        'login_field' => 'email',
        'auth_rule' => 'login_try_5_pause',
        'auth_cookie_ttl' => 7,
        'session_duration' => 3600,
        'session_max_overall_duration' => 21600,
        'otp_auth_enforce' => 'disabled',
        'otp_auth_option' => 'all',
        'otp_auth_email_period' => 300,
        'media_auth' => 0,
        'media_auth_rule' => 'header_perm_denied',
        'log' => 0,
        'password_policy' => UserTable::DEFAULT_PASSWORD_POLICY,
    ];

    #[Override]
    public function boot(): void
    {
        Auth::addInjection(new Otp(), 1);
        Auth::addInjection(new PasswordChange(), 4);
        Auth::addInjection(new TermsOfUse(), 8);

        Permission::register('ycomArticlePermissions[]', null, Permission::OPTIONS);

        Extension::register(SessionRegenerated::class, UserSession::sessionRegenerated(...));

        // The group check on top of the plain logged-in/logged-out decision of Auth.
        Extension::register('YCOM_AUTH_USER_CHECK', $this->checkArticleGroupPerm(...));

        if (Core::isFrontend()) {
            $this->bootFrontend();
        } elseif (Core::isBackend()) {
            $this->bootBackend();
        }
    }

    private function bootFrontend(): void
    {
        // Media delivery has to be decided *before* the media manager sends the file. Core registers
        // MediaManager::init() on PACKAGES_INCLUDED/Early through #[AsExtension], which happens in
        // Extension::registerByAttribute() — i.e. after every addon's boot(). Registering here, at
        // the same level, therefore puts this listener ahead of it.
        Extension::register(AddonsBooted::class, $this->guardMediaManager(...), ExtensionLevel::Early);

        Extension::register(AddonsBooted::class, static function (): void {
            $redirect = Auth::init();

            if ('' !== $redirect) {
                Response::sendCacheControl();
                Response::sendRedirect($redirect);
            }
        });

        // Core dispatches these as typed extension points (redaxo/core#6785); the former string names
        // `ART_IS_PERMITTED`, `CAT_IS_PERMITTED` and `MEDIA_IS_PERMITTED` are no longer triggered.
        Extension::register(ArticlePermissionCheck::class, static function (ArticlePermissionCheck $ep): bool {
            return Auth::articleIsPermitted($ep->article, (bool) $ep->subject);
        });

        Extension::register(CategoryPermissionCheck::class, static function (CategoryPermissionCheck $ep): bool {
            return Auth::articleIsPermitted($ep->category, (bool) $ep->subject);
        });

        Extension::register(MediaPermissionCheck::class, static function (MediaPermissionCheck $ep): bool {
            if (!$ep->subject || 1 !== (int) Addon::require('ycom')->getConfig('media_auth')) {
                return (bool) $ep->subject;
            }

            return MediaAuth::checkFrontendPerm($ep->media);
        });

        // Fans the generic matching point out into one per external auth type.
        Extension::register('YCOM_AUTH_MATCHING', static function (ExtensionPoint $ep) {
            $point = match ($ep->getParam('AuthType')) {
                'oauth2' => 'YCOM_AUTH_OAUTH2_MATCHING',
                'saml' => 'YCOM_AUTH_SAML_MATCHING',
                default => null,
            };

            if (null === $point) {
                return $ep->subject;
            }

            return Extension::dispatch(new ExtensionPoint($point, $ep->subject, [
                'Userdata' => $ep->getParam('Userdata'),
            ]));
        }, ExtensionLevel::Early);
    }

    private function bootBackend(): void
    {
        Asset::addCssFile($this->getAssetsUrl('styles.css'));

        // Read the page from the request rather than through Controller/Url: Core::isBackend() is
        // also true on the command line, where the backend page has not been set and
        // Url::currentBackendPage() throws.
        $page = Request::request('page', 'string', '');

        if ('content/edit' === $page || str_starts_with($page, 'mediapool')) {
            Asset::addJsFile($this->getAssetsUrl('ycom_backend.js'));
        }

        // The per-article permission panel in the sidebar of the content pages.
        Extension::register(ContentPageSidebar::class, function (ContentPageSidebar $ep): string {
            $panel = $this->includeFile($this->getPath('pages/content.perm.php'), [
                'article_id' => $ep->article->id,
                'language' => $ep->article->languageId,
                'ctype' => $ep->contentSectionId,
            ]);

            if ('' === $panel) {
                return $ep->subject;
            }

            return $ep->subject . new Section(
                Html::raw('<i class="rex-icon rex-icon-user" aria-hidden="true"></i> ' . $this->i18n('ycom_page_perm')),
                Html::raw($panel),
                collapsible: true,
            )->render();
        });

        $this->bootMediaPoolFields();
    }

    /** Adds the permission fields to the media pool forms and saves them. */
    private function bootMediaPoolFields(): void
    {
        Extension::register(
            [MediaFormAdd::class, MediaFormEdit::class],
            fn (MediaFormAdd|MediaFormEdit $ep): string => $ep->subject . $this->includeFile($this->getPath('pages/mediapool.perm.php'), [
                'media' => $ep instanceof MediaFormEdit ? $ep->media : null,
                'save' => false,
            ]),
        );

        Extension::register(
            [MediaAdded::class, MediaUpdated::class],
            function (MediaAdded|MediaUpdated $ep): void {
                $this->includeFile($this->getPath('pages/mediapool.perm.php'), ['media' => $ep->media, 'save' => true]);
            },
        );
    }

    /**
     * Blocks a media-manager request for a file the visitor may not see.
     *
     * Runs on `PACKAGES_INCLUDED` before core's own media-manager handler; see the note in
     * {@see self::bootFrontend()} on why that ordering holds.
     */
    private function guardMediaManager(): void
    {
        if (1 !== (int) $this->getConfig('media_auth')) {
            return;
        }

        $file = MediaManager::getMediaFile();
        $type = MediaManager::getMediaType();

        if ('' === $file || '' === $type) {
            return;
        }

        // The permission check needs to know who is logged in, and the media request never goes
        // through the regular Auth::init() listener because this one runs earlier.
        Auth::init();

        if (!MediaAuth::checkPerm($file)) {
            new MediaAuthRules()->check((string) $this->getConfig('media_auth_rule'));
        }
    }

    /** The group part of the article permission check, on top of Auth's logged-in decision. */
    private function checkArticleGroupPerm(ExtensionPoint $ep): bool
    {
        if (!$ep->subject) {
            return false;
        }

        $article = $ep->getParam('article');

        if (!$article instanceof Article && !$article instanceof Category) {
            return (bool) $ep->subject;
        }

        // Groups only narrow the "logged-in users only" case.
        if (1 !== (int) $article->getValue('ycom_auth_type')) {
            return (bool) $ep->subject;
        }

        $me = $ep->getParam('me');
        $articleGroups = (string) $article->getValue('ycom_groups');

        return Group::hasGroupPerm(
            (string) $article->getValue('ycom_group_type'),
            '' === $articleGroups ? [] : explode(',', $articleGroups),
            $me instanceof User ? $me->groupIds() : [],
        );
    }

    /** @return iterable<Page> */
    #[Override]
    public function getPages(): iterable
    {
        $main = new MainPage('ycom', 'ycom', $this->i18n('ycom_title'));
        $main->setIcon('rex-icon fa-group');

        $main->addSubpage(new Page('settings', $this->i18n('ycom_navi_title'))->setRequiredPermissions('admin'));
        $main->addSubpage(new Page('sessions', $this->i18n('ycom_sessions'))->setRequiredPermissions('admin'));
        $main->addSubpage(new Page('tokens', $this->i18n('ycom_tokens'))->setRequiredPermissions('admin'));
        $main->addSubpage(new Page('log', $this->i18n('ycom_log'))->setRequiredPermissions('admin'));
        $main->addSubpage(new Page('media_auth', $this->i18n('ycom_media_auth'))->setRequiredPermissions('admin'));

        $main->addSubpage(
            new Page('docs', $this->i18n('ycom_docs'))
                ->setRequiredPermissions('admin')
                ->addItemClass('pull-right')
                ->setIcon('rex-icon fa-info-circle'),
        );

        yield $main;

        yield from $this->getTablePages();
    }

    /**
     * The user and group tables, listed in ycom's own navigation block. The tables are registered with
     * `navigation: false`, so yform does not list them a second time.
     *
     * @return iterable<Page>
     */
    private function getTablePages(): iterable
    {
        $user = Core::getUser();

        if (null === $user) {
            return;
        }

        $activeTable = 'yform/data' === Request::request('page', 'string') ? Request::request('table', 'string') : null;
        $prio = 10;

        foreach ([UserTable::class, GroupTable::class] as $class) {
            $table = Tables::find($class);

            if (!$table instanceof YFormTable || !Access::canView($table, $user)) {
                continue;
            }

            $page = new MainPage('ycom', 'ycom_table_' . $table->name, $table->label());
            $page->setHref(Url::backendPage('yform/data', ['table' => $table->name]));
            $page->setIcon('rex-icon ' . $table->icon());
            $page->setPrio($prio++);

            if ($table->name === $activeTable) {
                $page->setIsActive();
            }

            yield $page;
        }
    }

    #[Override]
    public function install(): void
    {
        // yform creates all tables on `console migrate` as well, but the session and token tables below reference
        // the user table, so it has to exist first.
        SchemaSync::apply(GroupTable::table());
        SchemaSync::apply(UserTable::table());

        $this->installSessionTable();
        $this->installTokenTable();
        $this->installStructureColumns();
        $this->installMediaColumns();
        $this->copyExternalAuthConfigs();

        // The article and media caches hold the rows whose columns just changed.
        Cache::delete();
    }

    private function installSessionTable(): void
    {
        DbTable::get('rex_ycom_user_session')
            ->ensureColumn(new Column('session_id', 'varchar(255)'))
            ->ensureColumn(new Column('user_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('ip', 'varchar(39)')) // enough for IPv6
            ->ensureColumn(new Column('useragent', 'varchar(255)', true))
            ->ensureColumn(new Column('starttime', 'datetime', true))
            ->ensureColumn(new Column('last_activity', 'datetime', true))
            ->ensureColumn(new Column('otp_verified', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('cookie_key', 'varchar(255)', true))
            ->ensureIndex(new Index('cookie_key', ['cookie_key'], Index::UNIQUE))
            ->setPrimaryKey('session_id')
            ->ensureForeignKey(new ForeignKey(
                'ycom_user_session_id',
                'rex_ycom_user',
                ['user_id' => 'id'],
                ForeignKey::CASCADE,
                ForeignKey::CASCADE,
            ))
            ->ensure();
    }

    private function installTokenTable(): void
    {
        DbTable::get('rex_ycom_user_token')
            ->ensureColumn(new Column('hash', 'varchar(255)'))
            ->ensureColumn(new Column('user_id', 'int(10) unsigned', true))
            ->ensureColumn(new Column('email', 'varchar(255)', true))
            ->ensureColumn(new Column('type', 'varchar(255)'))
            ->ensureColumn(new Column('selector', 'varchar(255)'))
            ->ensureColumn(new Column('createdate', 'datetime', true))
            ->ensureColumn(new Column('expiredate', 'datetime', true))
            ->setPrimaryKey('hash')
            ->ensureIndex(new Index('token', ['selector'], Index::UNIQUE))
            ->ensureForeignKey(new ForeignKey(
                'ycom_user_token_id',
                'rex_ycom_user',
                ['user_id' => 'id'],
                ForeignKey::CASCADE,
                ForeignKey::CASCADE,
            ))
            ->ensure();
    }

    /** The permission columns on articles and categories. */
    private function installStructureColumns(): void
    {
        DbTable::get('rex_article')
            ->ensureColumn(new Column('ycom_auth_type', 'int', false, '0'))
            ->ensureColumn(new Column('ycom_group_type', 'int', false, '0'))
            ->ensureColumn(new Column('ycom_groups', 'text', true))
            ->alter();
    }

    private function installMediaColumns(): void
    {
        DbTable::get('rex_media')
            ->ensureColumn(new Column('ycom_auth_type', 'int(11)', false, '0'))
            ->ensureColumn(new Column('ycom_group_type', 'int(11)', false, '0'))
            ->ensureColumn(new Column('ycom_groups', 'text', true))
            ->alter();
    }

    /**
     * Puts the example configurations for the external auth providers into the addon's data dir,
     * where a project edits them.
     */
    private function copyExternalAuthConfigs(): void
    {
        foreach (['saml', 'oauth2'] as $type) {
            $target = $this->getDataPath($type . '.php');

            if (!is_file($target)) {
                File::copy($this->getPath('install/' . $type . '.php'), $target);
            }
        }
    }

    #[Override]
    public function getOwnedSchema(): OwnedSchema
    {
        $columns = ['ycom_auth_type', 'ycom_group_type', 'ycom_groups'];

        return new OwnedSchema(
            // Order matters: sessions and tokens reference rex_ycom_user.
            tables: ['rex_ycom_user_session', 'rex_ycom_user_token', 'rex_ycom_user_group', 'rex_ycom_group', 'rex_ycom_user'],
            columns: ['rex_article' => $columns, 'rex_media' => $columns],
        );
    }
}
