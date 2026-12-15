<?php

use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class rex_ycom_otp_password_config_test extends TestCase
{
    private ?rex_ycom_user $user = null;

    protected function setUp(): void
    {
        $user = rex_ycom_user::createUserByEmail(['email' => 'otp-config-' . bin2hex(random_bytes(4)) . '@example.org']);
        self::assertInstanceOf(rex_ycom_user::class, $user);
        $this->user = $user;
    }

    protected function tearDown(): void
    {
        if (null !== $this->user) {
            $this->user->delete();
        }
    }

    public function testSaveStoresConfigWithoutOutput(): void
    {
        self::assertNotNull($this->user);

        // save() is called while the frontend page is rendered, any output ends up in the page
        $this->expectOutputString('');

        $config = new rex_ycom_otp_password_config($this->user);
        $config->method = 'email';
        $config->enable();
        $config->save();

        $stored = rex_sql::factory()->getArray(
            'SELECT otp_config FROM ' . rex::getTable('ycom_user') . ' WHERE id = ?',
            [$this->user->getId()],
        );
        self::assertCount(1, $stored);

        $data = json_decode((string) $stored[0]['otp_config'], true);
        self::assertIsArray($data);
        self::assertSame('email', $data['method']);
        self::assertTrue($data['enabled']);
    }
}
