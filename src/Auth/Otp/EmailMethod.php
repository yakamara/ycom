<?php

namespace Yakamara\YCom\Auth\Otp;

use OTPHP\Factory;
use OTPHP\TOTP;
use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Http\Request;
use Throwable;
use Yakamara\YCom\Mail\Mail;
use Yakamara\YCom\User;
use Yakamara\YCom\YCom;

use function str_replace;
use function time;

/**
 * One-time passwords sent by email. The mail is the template {@see Mail::OTP}.
 */
final class EmailMethod implements MethodInterface
{
    #[Override]
    public function challenge(string $provisioningUrl, User $user): void
    {
        $otpCode = Factory::loadFromProvisioningUri($provisioningUrl)->at(time());

        try {
            Mail::send(Mail::OTP, (string) $user->get('email'), ['user' => $user, 'code' => $otpCode]);
        } catch (Throwable $e) {
            throw new OtpException('Unable to send the OTP email. Check the mailer configuration.', $e);
        }
    }

    #[Override]
    public static function getPeriod(): int
    {
        // REDAXO 5 read this from the unrelated `2factor_auth` addon, which ycom never required —
        // so the configured period was silently ignored and the default always applied. The value
        // belongs to ycom's own OTP settings.
        return (int) (Addon::require('ycom')->getConfig('otp_auth_email_period') ?: 300);
    }

    #[Override]
    public static function getLoginTries(): int
    {
        return 10;
    }

    #[Override]
    public function verify(string $provisioningUrl, string $otp): bool
    {
        $totp = Factory::loadFromProvisioningUri($provisioningUrl);

        if ($totp->verify($otp)) {
            return true;
        }

        // An email is slower than the clock: the code from the previous period still counts.
        return $totp->at(time() - self::getPeriod()) === $otp;
    }

    #[Override]
    public function getProvisioningUri(User $user): string
    {
        $otp = TOTP::create(null, self::getPeriod());

        $host = Request::server('HTTP_HOST', 'string', '');
        $label = str_replace(':', '_', (string) $user->get('login') . '@' . YCom::siteName() . ' (' . $host . ')');

        $otp->setLabel($label);
        $otp->setParameter('period', self::getPeriod());
        $otp->setIssuer(str_replace(':', '_', (string) $user->get('login')));

        return $otp->getProvisioningUri();
    }
}
