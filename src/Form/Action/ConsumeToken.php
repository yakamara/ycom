<?php

namespace Yakamara\YCom\Form\Action;

use Closure;
use Override;
use RuntimeException;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Auth\UserToken;
use Yakamara\YCom\Form\TokenForm;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;
use Yakamara\YForm\Form\Action\Action;
use Yakamara\YForm\Form\Action\Submission;

/**
 * Redeems the token of the form field `token`: adjusts the user, signs them in and burns the token.
 * The form checks the token beforehand, see {@see TokenForm}.
 *
 * `new ConsumeToken('register', fn (User $u) => $u->set('status', User::STATUS_CONFIRMED))`
 */
final class ConsumeToken extends Action
{
    /** @param (Closure(User, Submission): void)|null $apply changes to save on the user before signing in */
    public function __construct(
        public readonly string $type,
        public readonly ?Closure $apply = null,
    ) {}

    #[Override]
    public function execute(Submission $submission): void
    {
        $token = UserToken::getInstance()->validateToken((string) $submission->value('token'), $this->type);

        $user = null !== $token->getId() ? UserTable::find($token->getId()) : null;
        if (null === $user && '' !== $token->getEmail()) {
            $user = UserTable::query()->where('email', $token->getEmail())->first();
        }
        if (!$user instanceof User) {
            throw new RuntimeException('The user of the token does not exist any more.');
        }

        if (null !== $this->apply) {
            ($this->apply)($user, $submission);
            $user->save();
        }

        $token->delete();
        Auth::loginWithParams(['id' => (string) $user->id], Auth::activeUsers(...));
        $submission->record = $user;
    }
}
