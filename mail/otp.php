<?php

/**
 * Two-factor authentication by e-mail: the one-time code.
 *
 * Replace with `Mail::override(Mail::OTP, $file)`.
 */

use Redaxo\Core\Translation\I18n;
use Symfony\Component\Mime\Email;
use Yakamara\YCom\YCom;

use function Redaxo\Core\View\escape;

return static function (Email $mail, array $vars): void {
    $mail->subject(I18n::msg('ycom_mail_otp_subject', YCom::siteName()));
    ?>
    <p><?= escape(I18n::msg('ycom_mail_otp_text')) ?></p>
    <p style="font-size: 1.6em; letter-spacing: .2em"><strong><?= escape((string) $vars['code']) ?></strong></p>
    <?php
};
