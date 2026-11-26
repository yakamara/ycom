<?php

namespace Yakamara\YCom;

use DateTimeImmutable;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Security\Login;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YForm\Data\Record;

use function array_map;
use function bin2hex;
use function count;
use function in_array;
use function is_array;
use function random_bytes;
use function time;

/**
 * A frontend user — the model class of {@see UserTable}.
 *
 * ```php
 * $me = User::getMe();
 * $me?->isInGroup(3);
 * UserTable::query()->where('status', '>', 0)->orderBy('name')->find();
 * ```
 */
class User extends Record
{
    public const int STATUS_INACTIVE_TERMINATION = -3;
    public const int STATUS_INACTIVE_LOGINS = -2;
    public const int STATUS_INACTIVE = -1;
    public const int STATUS_REQUESTED = 0;
    public const int STATUS_CONFIRMED = 1;
    public const int STATUS_ACTIVE = 2;

    /** @var array<int, string> */
    public const array DEFAULT_STATUS_OPTIONS = [
        self::STATUS_INACTIVE_TERMINATION => 'translate:ycom_account_inactive_termination',
        self::STATUS_INACTIVE_LOGINS => 'translate:ycom_account_inactive_logins',
        self::STATUS_INACTIVE => 'translate:ycom_account_inactive',
        self::STATUS_REQUESTED => 'translate:ycom_account_requested',
        self::STATUS_CONFIRMED => 'translate:ycom_account_confirm',
        self::STATUS_ACTIVE => 'translate:ycom_account_active',
    ];

    public static function getMe(): ?self
    {
        return Auth::getUser();
    }

    public function status(): int
    {
        return (int) $this->get('status');
    }

    public function isActive(): bool
    {
        return $this->status() > self::STATUS_REQUESTED;
    }

    /** @return list<int> ids of the groups the user is in */
    public function groupIds(): array
    {
        return array_map('intval', (array) $this->get('ycom_groups'));
    }

    public function isInGroup(int $groupId): bool
    {
        return 1 > $groupId || in_array($groupId, $this->groupIds(), true);
    }

    public function passwordHash(): string
    {
        return (string) $this->get('password');
    }

    public function verifyPassword(string $password): bool
    {
        return '' !== $password && '' !== $this->passwordHash() && Login::passwordVerify($password, $this->passwordHash());
    }

    /**
     * Writes bookkeeping columns (timestamps, counters, status) straight to the row.
     *
     * Login and session handling touch the user on every request. Going through {@see Record::save()} would
     * validate the whole record each time (uniqueness queries, password policy) and fail for a user whose profile
     * is incomplete — neither of which has anything to do with counting a login attempt.
     *
     * @param array<string, mixed> $values field name => PHP value
     */
    public function updateColumns(array $values): static
    {
        if (null === $this->id) {
            foreach ($values as $field => $value) {
                $this->set($field, $value);
            }
            return $this;
        }

        $sql = Sql::factory()->setTable($this->table->name)->setWhere(['id' => $this->id]);
        foreach ($values as $field => $value) {
            $this->set($field, $value);
            foreach ($this->table->getField($field)->toDb($value) as $column => $dbValue) {
                $sql->setValue($column, $dbValue);
            }
        }
        $sql->update();

        return $this;
    }

    public function increaseLoginTries(): static
    {
        return $this->updateColumns(['login_tries' => (int) $this->get('login_tries') + 1]);
    }

    public function increaseOtpTries(): static
    {
        return $this->updateColumns(['otp_tries' => (int) $this->get('otp_tries') + 1, 'otp_last_try_time' => time()]);
    }

    public function resetOtpTries(): static
    {
        return $this->updateColumns(['otp_tries' => 0, 'otp_last_try_time' => time()]);
    }

    /**
     * Creates an active user for an identity confirmed elsewhere (SAML, OAuth2). The password is random and
     * unknown to anybody; the user signs in through the provider.
     *
     * @param array<string, mixed> $data field name => value
     */
    public static function createFromExternal(array $data): self
    {
        $data = [
            'status' => self::STATUS_CONFIRMED,
            // Stored as a hash right away: nobody knows it, and a hash is not checked against the policy.
            'password' => Login::passwordHash(bin2hex(random_bytes(32))),
            'login' => $data['email'] ?? null,
            ...$data,
        ];
        $data = Extension::dispatch(new ExtensionPoint('YCOM_USER_CREATE', $data));

        $user = UserTable::create();
        foreach ((array) $data as $field => $value) {
            if ($user->has((string) $field)) {
                $user->set((string) $field, $value);
            }
        }
        $user->save();

        return $user;
    }

    /** Stamps a successful login. */
    public function markLoggedIn(): void
    {
        $this->updateColumns(['last_login_time' => new DateTimeImmutable(), 'login_tries' => 0]);
    }

    /**
     * The choices of the `status` field; projects add their own through `YCOM_USER_STATUS_OPTIONS`.
     *
     * @return array<int, string>
     */
    public static function getStatusOptions(): array
    {
        $options = Extension::dispatch(new ExtensionPoint('YCOM_USER_STATUS_OPTIONS', self::DEFAULT_STATUS_OPTIONS));

        return is_array($options) && 0 < count($options) ? $options : self::DEFAULT_STATUS_OPTIONS;
    }
}
