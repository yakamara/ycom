<?php

namespace Yakamara\YCom;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Http\Request;
use Yakamara\YRewrite\YRewrite;

use function ltrim;
use function preg_match;

/**
 * Small helpers shared by the forms, mails and external auth providers.
 */
final class YCom
{
    private function __construct() {}

    /** Name of the site for mail subjects and OTP labels: the configured yrewrite domain, otherwise the http host. */
    public static function siteName(): string
    {
        $name = YRewrite::getCurrentDomain()?->getName();

        // Without a configured domain yrewrite calls its fallback `default`.
        return null === $name || '' === $name || 'default' === $name ? Request::server('HTTP_HOST', 'string', '') : $name;
    }

    /**
     * Absolute URL of an article — what a mail link or an identity provider needs.
     *
     * `YRewrite::getFullUrlByArticleId()` returns a *relative* path for the default domain, so it can not be used
     * on its own.
     *
     * @param array<string, string|int> $params
     */
    public static function absoluteArticleUrl(?int $articleId = null, array $params = []): string
    {
        $url = YRewrite::getFullUrlByArticleId($articleId ?? Article::getCurrentId(), null, $params, '&');

        if (1 === preg_match('@^https?://@i', $url)) {
            return $url;
        }

        // getFullPath() already ends in the subfolder separator.
        return YRewrite::getFullPath(ltrim($url, '/'));
    }
}
