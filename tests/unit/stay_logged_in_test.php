<?php

use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class rex_ycom_stay_logged_in_test extends TestCase
{
    private ?rex_ycom_user $user = null;
    private mixed $cookieTtl = null;

    protected function setUp(): void
    {
        $this->cookieTtl = rex_plugin::get('ycom', 'auth')->getConfig('auth_cookie_ttl');

        $user = rex_ycom_user::createUserByEmail(['email' => 'stay-logged-in-' . bin2hex(random_bytes(4)) . '@example.org']);
        self::assertInstanceOf(rex_ycom_user::class, $user);
        $this->user = $user;
    }

    protected function tearDown(): void
    {
        rex_ycom_auth::$me = null;
        unset($_COOKIE[rex_ycom_auth::getStayLoggedInCookieName()]);

        if (null !== $this->user) {
            rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('ycom_user_session') . ' WHERE user_id = ?', [$this->user->getId()]);
            $this->user->delete();
        }

        $plugin = rex_plugin::get('ycom', 'auth');
        null === $this->cookieTtl ? $plugin->removeConfig('auth_cookie_ttl') : $plugin->setConfig('auth_cookie_ttl', $this->cookieTtl);
        $this->resetConfigCache();
    }

    public function testStayLoggedInIsIgnoredWhenCookieTtlIsInactive(): void
    {
        self::assertNull($this->loginWithStayAndGetCookieKey(0));
    }

    public function testStayLoggedInStoresCookieKeyWhenCookieTtlIsActive(): void
    {
        self::assertNotNull($this->loginWithStayAndGetCookieKey(7));
    }

    public function testCookieLoginWorksWhenCookieTtlIsActive(): void
    {
        self::assertSame($this->user->getId(), $this->loginWithCookie(7)?->getId());
    }

    public function testCookieLoginIsRejectedWhenCookieTtlIsInactive(): void
    {
        self::assertNull($this->loginWithCookie(0));
    }

    public function testCookieLoginIsRejectedWhenCookieTtlHasExpired(): void
    {
        self::assertNull($this->loginWithCookie(7, 8));
    }

    /**
     * Logs in with "stay logged in", drops the session and logs in again with the cookie only.
     */
    private function loginWithCookie(int $cookieTtl, int $inactiveDays = 0): ?rex_ycom_user
    {
        $cookieKey = $this->loginWithStayAndGetCookieKey(7);
        self::assertNotNull($cookieKey);

        // the cookie belongs to an earlier browser session, the current one is gone
        rex_sql::factory()->setQuery(
            'UPDATE ' . rex::getTable('ycom_user_session') . ' SET session_id = ? WHERE cookie_key = ?',
            ['earlier-' . bin2hex(random_bytes(8)), $cookieKey],
        );
        rex_ycom_auth::clearUserSession();
        rex_sql::factory()->setQuery(
            'UPDATE ' . rex::getTable('ycom_user_session') . ' SET last_activity = ? WHERE cookie_key = ?',
            [rex_sql::datetime(time() - $inactiveDays * 24 * 60 * 60), $cookieKey],
        );
        $_COOKIE[rex_ycom_auth::getStayLoggedInCookieName()] = $cookieKey;

        rex_plugin::get('ycom', 'auth')->setConfig('auth_cookie_ttl', $cookieTtl);
        $this->resetConfigCache();

        rex_ycom_auth::login([
            'loginName' => '',
            'loginPassword' => '',
            'filter' => [],
            'loginStay' => false,
            'ignorePassword' => false,
        ]);

        return rex_ycom_auth::getUser();
    }

    private function loginWithStayAndGetCookieKey(int $cookieTtl): ?string
    {
        rex_plugin::get('ycom', 'auth')->setConfig('auth_cookie_ttl', $cookieTtl);
        $this->resetConfigCache();

        $status = rex_ycom_auth::login([
            'loginName' => (string) $this->user->getValue((string) rex_ycom_config::get('login_field', 'email')),
            'loginPassword' => '',
            'filter' => [],
            'loginStay' => true,
            'ignorePassword' => true,
        ]);
        self::assertSame(rex_ycom_auth::STATUS_HAS_LOGGED_IN, $status);

        $session = rex_sql::factory()->getArray(
            'SELECT cookie_key FROM ' . rex::getTable('ycom_user_session') . ' WHERE user_id = ?',
            [$this->user->getId()],
        );
        self::assertCount(1, $session);

        return $session[0]['cookie_key'];
    }

    private function resetConfigCache(): void
    {
        $property = new ReflectionProperty(rex_ycom_config::class, 'config');
        $property->setValue(null, null);
    }
}
