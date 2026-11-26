<?php

namespace Yakamara\YCom\Form\Action;

use Closure;
use Override;
use RuntimeException;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Log;
use Yakamara\YCom\User;
use Yakamara\YForm\Form\Action\Action;
use Yakamara\YForm\Form\Action\Submission;
use Yakamara\YForm\Validation\ValidationException;

/**
 * Writes the submission into the signed-in user's own record: every editable form field with a same-named user
 * field is copied. The target is always the current user, never an id from the request.
 *
 * `new UpdateUser(fn (User $user, Submission $s) => $user->set('new_password_required', false))`
 */
final class UpdateUser extends Action
{
    /** @param (Closure(User, Submission): void)|null $prepare adjusts the user before saving */
    public function __construct(
        public readonly ?Closure $prepare = null,
    ) {}

    #[Override]
    public function execute(Submission $submission): void
    {
        $user = Auth::getUser() ?? throw new RuntimeException('No frontend user is signed in.');

        foreach ($submission->form->fields as $name => $field) {
            if ($field->storesValue() && $submission->form->isEditable($field) && $user->has($name)) {
                $user->set($name, $submission->value($name));
            }
        }

        if (null !== $this->prepare) {
            ($this->prepare)($user, $submission);
        }

        try {
            $user->save();
        } catch (ValidationException $e) {
            // Rules of the user table (password policy, uniqueness) — show them at the form fields.
            foreach ($e->errors->toArray() as $field => $messages) {
                foreach ($messages as $message) {
                    $submission->form->errors->add($field, $message);
                }
            }
            throw $e;
        }

        $submission->record = $user;
        Log::log($user, Log::TYPE_LOGIN_UPDATED, ['self update']);
    }
}
