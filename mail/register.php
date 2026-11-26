<?php

/**
 * Registration: the link that confirms the e-mail address.
 *
 * Replace with `Mail::override(Mail::REGISTER, $file)`.
 */

use Redaxo\Core\Translation\I18n;
use Symfony\Component\Mime\Email;
use Yakamara\YCom\User;
use Yakamara\YCom\YCom;

use function Redaxo\Core\View\escape;

return static function (Email $mail, array $vars): void {
    /** @var User $user */
    $user = $vars['user'];
    $mail->subject(I18n::msg('ycom_mail_register_subject', YCom::siteName()));
    ?>
    <p><?= escape(I18n::msg('ycom_mail_salutation', trim($user->get('firstname') . ' ' . $user->get('name')))) ?></p>
    <p><?= escape(I18n::msg('ycom_mail_register_text')) ?></p>
    <p><a href="<?= escape($vars['url']) ?>"><?= escape(I18n::msg('ycom_mail_register_link')) ?></a></p>
    <p><?= escape(I18n::msg('ycom_mail_ignore')) ?></p>
    <?php
};
