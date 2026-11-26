<?php

namespace Yakamara\YCom\Field;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Auth\Otp\PasswordConfig;
use Yakamara\YForm\Field\Field;
use Yakamara\YForm\Search\Filter;

use function is_array;
use function json_decode;

/**
 * The per-user OTP state (JSON with the provisioning URI, i.e. the shared secret).
 *
 * Never editable and never shown as it is: forms and lists only see whether OTP is set up. The value is written
 * by {@see PasswordConfig}.
 */
final class OtpConfig extends Field
{
    #[Override]
    protected function init(): void
    {
        $this->listed = false;
        $this->sortable = false;
    }

    #[Override]
    public function isEditable(): bool
    {
        return false;
    }

    #[Override]
    public function textValue(mixed $value): string
    {
        $config = null === $value ? null : json_decode((string) $value, true);
        if (!is_array($config)) {
            return '';
        }

        return ($config['enabled'] ?? false)
            ? I18n::msg('ycom_otp_state_enabled', (string) ($config['method'] ?? ''))
            : I18n::msg('ycom_otp_state_disabled');
    }

    #[Override]
    public function searchFilter(): ?Filter
    {
        return null;
    }
}
