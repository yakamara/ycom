<?php

namespace Yakamara\YCom\Mail;

use Closure;
use Redaxo\Core\Core;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Email;
use Throwable;
use Yakamara\YForm\Form\Action\SendMail;

use function is_file;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;

/**
 * The mails ycom sends itself: registration confirmation, password reset, OTP code.
 *
 * Each mail is a PHP template in ycom's `mail/` directory returning a closure. The closure sets the subject on the
 * `Symfony\Component\Mime\Email` and echoes the HTML body; the plain text part is derived automatically. The sender is
 * the core's default (`REX_MAILER_FROM`) unless the template sets one.
 *
 * ```php
 * // mail/register.php
 * return static function (Email $mail, array $vars): void {
 *     $mail->subject('Registrierung bestätigen');
 *     ?><p><a href="<?= escape($vars['url']) ?>">Bestätigen</a></p><?php
 * };
 * ```
 *
 * Projects replace a template in their boot: `Mail::override('register', __DIR__ . '/mail/register.php');`
 */
final class Mail
{
    public const string REGISTER = 'register';
    public const string PASSWORD_RESET = 'password_reset';
    public const string OTP = 'otp';

    /** @var array<string, string> */
    private static array $overrides = [];

    private function __construct() {}

    public static function override(string $key, string $file): void
    {
        self::$overrides[$key] = $file;
    }

    public static function template(string $key): string
    {
        return self::$overrides[$key] ?? __DIR__ . '/../../mail/' . $key . '.php';
    }

    /**
     * @param array<string, mixed> $vars passed to the template
     * @throws RuntimeException when the template is missing or the mail could not be sent
     */
    public static function send(string $key, string $to, array $vars = []): void
    {
        $file = self::template($key);
        if (!is_file($file)) {
            throw new RuntimeException(sprintf('ycom mail template "%s" not found (%s).', $key, $file));
        }

        $template = require $file;
        if (!$template instanceof Closure) {
            throw new RuntimeException(sprintf('ycom mail template "%s" must return a closure.', $file));
        }

        $email = new Email()->to($to);

        ob_start();
        try {
            $template($email, $vars);
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        $body = (string) ob_get_clean();

        $email->html($body)->text(SendMail::plainText($body));

        try {
            Core::getMailer()->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new RuntimeException('ycom mail "' . $key . '" could not be sent: ' . $e->getMessage(), 0, $e);
        }
    }
}
