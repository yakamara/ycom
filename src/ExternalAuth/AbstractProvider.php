<?php

namespace Yakamara\YCom\ExternalAuth;

use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Log\Logger;
use Redaxo\Core\Translation\I18n;
use Throwable;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Config;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;
use Yakamara\YForm\Validation\ValidationException;
use Yakamara\YRewrite\YRewrite;

use function array_map;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_file;
use function ltrim;
use function preg_match;
use function Redaxo\Core\View\escape;
use function sprintf;

use const E_WARNING;

/**
 * Shared plumbing of the external identity providers (SAML, OAuth2).
 *
 * A provider is used from a form or module: `echo new SamlProvider(directLink: true)->handle();`. Depending on
 * the request, {@see handle()} returns the "sign in with …" link, runs a step of the flow (which usually ends in
 * a redirect) or returns an error message.
 */
abstract class AbstractProvider
{
    /**
     * Which keys of the identity provider's attribute set map onto which ycom field.
     *
     * The first key that is present wins. Everything beyond these three is a project concern —
     * hook `YCOM_AUTH_MATCHING` (or the per-provider point) to add more.
     */
    private const array ATTRIBUTE_MAP = [
        'email' => ['User.email', 'emailAddress', 'email'],
        'firstname' => ['User.FirstName', 'givenName', 'first_name'],
        'name' => ['User.LastName', 'surName', 'last_name'],
    ];

    /** Markup collected while handling the request: login link, hints. */
    private string $output = '';

    /** @var list<string> */
    private array $errors = [];

    /**
     * @param string|null $errorMessage message shown instead of the provider specific one on any failure
     * @param list<string> $allowedDomains further domains a `returnTo` may point to (the yrewrite domains always may)
     * @param array<string, mixed> $defaultUserData values every identity from this provider gets,
     *                                              e.g. `['ycom_groups' => [3], 'termsofuse_accepted' => true]`
     * @param bool $directLink start the flow right away instead of showing a link (frontend only)
     */
    public function __construct(
        public readonly ?string $errorMessage = null,
        public readonly array $allowedDomains = [],
        public readonly array $defaultUserData = [],
        public readonly bool $directLink = false,
    ) {}

    /** Handles the current request and returns the markup to output. */
    final public function handle(): string
    {
        $this->output = '';
        $this->errors = [];

        $settings = $this->loadSettings();
        if (null !== $settings) {
            $this->run($settings);
        }

        $html = '';
        foreach ($this->errors as $error) {
            $html .= '<div class="alert alert-danger">' . escape($error) . '</div>';
        }

        return $html . $this->output;
    }

    /**
     * Runs the provider with its settings.
     *
     * @param array<string, mixed> $settings
     */
    abstract protected function run(array $settings): void;

    /** `saml` / `oauth2` — names the config file, the session vars and the i18n keys. */
    abstract protected function authKey(): string;

    /**
     * The session variables this provider owns, so a fresh attempt starts from a clean state.
     *
     * @return list<string>
     */
    abstract protected function sessionVars(): array;

    /** Whether the flow starts without the provider's own request parameters. */
    protected function isDirectLink(): bool
    {
        return $this->directLink && Core::isFrontend();
    }

    /** Appends trusted markup to the output. */
    protected function addOutput(string $html): void
    {
        $this->output .= $html;
    }

    /**
     * Reads `var/data/addons/ycom/<authKey>.php`, which defines `$settings`.
     *
     * A missing or empty file is a setup problem, not the visitor's: it is logged and only shown in debug mode.
     *
     * @return array<string, mixed>|null
     */
    private function loadSettings(): ?array
    {
        $path = Addon::require('ycom')->getDataPath($this->authKey() . '.php');

        $settings = [];
        if (is_file($path)) {
            require $path;
        }

        if (is_array($settings) && 0 < count($settings)) {
            return $settings;
        }

        $message = sprintf(
            '%s settings missing: %s does not exist or does not define $settings. Copy it from install/%s.php.',
            $this->authKey(),
            $path,
            $this->authKey(),
        );
        Logger::factory()->log(E_WARNING, 'ycom ' . $message);

        if ($this->isDebug()) {
            $this->errors[] = $message;
        }

        return null;
    }

    /**
     * Where to send the visitor once the provider has authenticated them.
     *
     * Runs through {@see Auth::getReturnTo()}, so a `returnTo` from the request can only point at a
     * domain this installation serves or one explicitly allowed.
     */
    protected function getReturnToUrl(): string
    {
        return Auth::getReturnTo(
            [
                Request::request('returnTo', 'string', ''),
                Url::article((int) Config::get('article_id_jump_ok')),
            ],
            $this->allowedDomains,
        );
    }

    /** Renders the "sign in with …" link. */
    protected function renderLoginLink(string $url): void
    {
        $this->addOutput('<p><a class="btn btn-outline-primary" href="' . escape($url) . '">'
            . escape(I18n::rawMsg('ycom_auth_' . $this->authKey() . '_login')) . '</a></p>');
    }

    /**
     * Reports a failure: as message always, plus a redirect when the provider is a direct link
     * and therefore has no page to show the message on.
     */
    protected function fail(string $messageKey): void
    {
        $this->errors[] = $this->errorMessage ?? I18n::msg($messageKey);

        // The failure path is reachable by an unauthenticated visitor: details go to the log, not the page.
        Logger::factory()->log(E_WARNING, 'ycom ' . $this->authKey() . ' auth failed: ' . $messageKey);

        // Url::article(0) would be the current article and loop straight back into the flow.
        $failArticleId = (int) Config::get('article_id_jump_not_ok');
        if ($this->isDirectLink() && 0 < $failArticleId) {
            Response::sendCacheControl();
            Response::sendRedirect(Url::article($failArticleId));
        }
    }

    /**
     * Logs the identity in: matches an existing ycom user by email, creates one if there is none.
     *
     * @param array<string, mixed> $userdata the provider's attribute set
     */
    protected function createOrUpdateUser(array $userdata, string $returnTo): void
    {
        $data = $this->mapAttributes($userdata);
        $data = Extension::dispatch(new ExtensionPoint('YCOM_AUTH_MATCHING', $data, [
            'Userdata' => $userdata,
            'AuthType' => $this->authKey(),
        ]));
        $data = is_array($data) ? $data : [];

        if ('' === (string) ($data['email'] ?? '')) {
            $this->fail('ycom_auth_error_no_email');

            return;
        }

        $this->clearAuthSession();

        // ----- an active user with that email: log them in and refresh their profile
        $loginStatus = Auth::login([
            'loginName' => (string) $data['email'],
            'loginPassword' => '',
            'ignorePassword' => true,
            'loginStay' => true,
            'filter' => Auth::activeUsers(...),
        ]);

        if (Auth::STATUS_HAS_LOGGED_IN === $loginStatus) {
            $user = Auth::getUser();
            if (null !== $user) {
                try {
                    $this->applyData($user, $data);
                    $user->save();
                } catch (ValidationException $e) {
                    // The login itself succeeded; a profile the provider cannot fill correctly is no reason to refuse it.
                    Logger::factory()->log(E_WARNING, 'ycom ' . $this->authKey() . ': profile update rejected: ' . implode(', ', $e->errors->all()));
                }
            }

            Response::sendCacheControl();
            Response::sendRedirect($returnTo);
        }

        // ----- the email exists but the account is not active: do not silently create a second one
        if (UserTable::query()->where('email', (string) $data['email'])->exists()) {
            $this->fail('ycom_auth_error_login_failed');

            return;
        }

        // ----- new identity
        try {
            $user = User::createFromExternal($data);
        } catch (ValidationException $e) {
            Logger::factory()->log(E_WARNING, 'ycom ' . $this->authKey() . ': user could not be created: ' . implode(', ', $e->errors->all()));
            $this->fail('ycom_auth_error_create_user');

            return;
        } catch (Throwable $e) {
            Logger::logException($e);
            $this->fail('ycom_auth_error_create_user');

            return;
        }

        $loginStatus = Auth::login([
            'loginName' => (string) $user->get('email'),
            'loginPassword' => '',
            'ignorePassword' => true,
            'loginStay' => false,
        ]);

        if (Auth::STATUS_HAS_LOGGED_IN !== $loginStatus) {
            $this->fail('ycom_auth_error_login_created_user');

            return;
        }

        Response::sendCacheControl();
        Response::sendRedirect($returnTo);
    }

    /**
     * Copies the mapped data onto an existing user; fields the table does not have are ignored, and the provider
     * never changes login, password or status.
     *
     * @param array<string, mixed> $data
     */
    private function applyData(User $user, array $data): void
    {
        foreach ($data as $field => $value) {
            $field = (string) $field;
            if (in_array($field, ['login', 'password', 'status'], true) || !$user->has($field)) {
                continue;
            }
            $user->set($field, $value);
        }
    }

    /**
     * Turns the provider's attribute set into ycom fields, then applies the default user data.
     *
     * @param array<string, mixed> $userdata
     * @return array<string, mixed>
     */
    private function mapAttributes(array $userdata): array
    {
        $data = [];

        foreach (self::ATTRIBUTE_MAP as $field => $candidates) {
            $data[$field] = '';

            foreach ($candidates as $candidate) {
                if (!isset($userdata[$candidate])) {
                    continue;
                }

                $value = $userdata[$candidate];
                $data[$field] = is_array($value) ? implode(' ', $value) : (string) $value;
            }
        }

        foreach ($this->defaultUserData as $key => $value) {
            // `ycom_groups` is a many-to-many field: its value is the list of group ids.
            if ('ycom_groups' === $key) {
                $value = array_values(array_map('intval', is_array($value) ? $value : [$value]));
            }
            $data[(string) $key] = $value;
        }

        return $data;
    }

    protected function clearAuthSession(): void
    {
        foreach ($this->sessionVars() as $key) {
            Auth::unsetSessionVar($key);
        }
    }

    /**
     * Whether this request addresses this provider, and with which function.
     *
     * @param list<string> $functions
     */
    protected function getRequestedFunction(array $functions, string $fallback): ?string
    {
        $mode = Request::request('rex_ycom_auth_mode', 'string', '');
        $function = Request::request('rex_ycom_auth_func', 'string', '');

        if ($this->authKey() === $mode && in_array($function, $functions, true)) {
            return $function;
        }

        return $this->isDirectLink() ? $fallback : null;
    }

    /** The URL that starts this provider's flow, for the login link on the page. */
    protected function getFlowUrl(string $function, string $returnTo): string
    {
        return Url::article(null, null, [
            'rex_ycom_auth_mode' => $this->authKey(),
            'rex_ycom_auth_func' => $function,
            'returnTo' => $returnTo,
        ]);
    }

    /**
     * The same URL, but guaranteed absolute — what an identity provider has to be given.
     *
     * @param array<string, mixed> $params
     */
    protected function getAbsoluteFlowUrl(string $function, array $params = []): string
    {
        return $this->toAbsoluteUrl(YRewrite::getFullUrlByArticleId(Article::getCurrentId(), null, [
            'rex_ycom_auth_mode' => $this->authKey(),
            'rex_ycom_auth_func' => $function,
        ] + $params, '&'));
    }

    /**
     * Makes a yrewrite URL absolute.
     *
     * `YRewrite::getFullUrlByArticleId()` returns a *relative* path for the default domain; SAML endpoints, the
     * SAML RelayState and an OAuth2 redirect URI all have to be absolute.
     */
    protected function toAbsoluteUrl(string $url): string
    {
        if (preg_match('@^https?://@i', $url)) {
            return $url;
        }

        // getFullPath() already ends in the subfolder separator.
        return YRewrite::getFullPath(ltrim($url, '/'));
    }

    protected function isDebug(): bool
    {
        return Core::isDevMode();
    }
}
