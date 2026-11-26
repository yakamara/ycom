<?php

namespace Yakamara\YCom\Form\Action;

use Override;
use Yakamara\YCom\Auth\UserToken;
use Yakamara\YCom\Config;
use Yakamara\YCom\Mail\Mail;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;
use Yakamara\YCom\YCom;
use Yakamara\YForm\Form\Action\Action;
use Yakamara\YForm\Form\Action\SaveRecord;
use Yakamara\YForm\Form\Action\Submission;

/**
 * Creates a single-use token and mails the link to the article that consumes it (see {@see ConsumeToken}).
 *
 * The user is the record a previous {@see SaveRecord} wrote, otherwise the user with
 * the submitted e-mail address. Without a user nothing is sent — and nothing tells the visitor, so the form can
 * not be used to find out which addresses have an account.
 */
final class SendTokenMail extends Action
{
    /**
     * @param string $type token type, e.g. `register` or `password_reset`
     * @param string $mail mail template key, see {@see Mail}
     * @param string $articleConfigKey config key of the article the link points to
     * @param int $duration lifetime of the token in seconds
     */
    public function __construct(
        public readonly string $type,
        public readonly string $mail,
        public readonly string $articleConfigKey,
        public readonly int $duration = 86400,
    ) {}

    #[Override]
    public function execute(Submission $submission): void
    {
        $user = $submission->record instanceof User ? $submission->record : self::findByEmail((string) $submission->value('email'));
        if (null === $user) {
            return;
        }

        $token = UserToken::getInstance()->createToken($user->id, (string) $user->get('email'), $this->type, $this->duration);
        $url = YCom::absoluteArticleUrl((int) Config::get($this->articleConfigKey), ['token' => (string) $token['token']]);

        Mail::send($this->mail, (string) $user->get('email'), ['user' => $user, 'url' => $url, 'submission' => $submission]);
    }

    private static function findByEmail(string $email): ?User
    {
        if ('' === $email) {
            return null;
        }
        $user = UserTable::query()->where('email', $email)->first();

        return $user instanceof User ? $user : null;
    }
}
