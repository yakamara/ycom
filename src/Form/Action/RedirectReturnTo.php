<?php

namespace Yakamara\YCom\Form\Action;

use Override;
use Redaxo\Core\Filesystem\Url;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Config;
use Yakamara\YForm\Form\Action\Action;
use Yakamara\YForm\Form\Action\Submission;

/**
 * Redirects to where the visitor wanted to go: the form field `returnTo`, then the `returnTo` request parameter,
 * then the article of the config key. Only targets on a domain of this installation (or `$allowedDomains`) are
 * accepted, see {@see Auth::getReturnTo()}.
 */
final class RedirectReturnTo extends Action
{
    /** @param list<string> $allowedDomains further allowed domains, e.g. `https://shop.example.org` */
    public function __construct(
        public readonly string $fallbackConfigKey = 'article_id_jump_ok',
        public readonly array $allowedDomains = [],
    ) {}

    #[Override]
    public function execute(Submission $submission): void
    {
        $fallback = (int) Config::get($this->fallbackConfigKey);
        $target = Auth::getReturnTo([
            isset($submission->form->fields['returnTo']) ? (string) $submission->value('returnTo') : '',
            0 < $fallback ? Url::article($fallback) : '',
        ], $this->allowedDomains);

        if ('' !== $target) {
            $submission->redirectUrl = $target;
        }
    }
}
