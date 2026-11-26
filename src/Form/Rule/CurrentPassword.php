<?php

namespace Yakamara\YCom\Form\Rule;

use Override;
use Redaxo\Core\Translation\I18n;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YForm\Field\Field;
use Yakamara\YForm\Validation\Rule;
use Yakamara\YForm\Validation\ValidationContext;

/** The value must be the current password of the signed-in user („old password“ of a password change). */
final readonly class CurrentPassword implements Rule
{
    public function __construct(
        public ?string $message = null,
    ) {}

    #[Override]
    public function validate(mixed $value, Field $field, ValidationContext $context): ?string
    {
        $user = Auth::getUser();
        if (null !== $user && $user->verifyPassword((string) $value)) {
            return null;
        }

        return $this->message ?? I18n::msg('ycom_form_password_old_wrong');
    }
}
