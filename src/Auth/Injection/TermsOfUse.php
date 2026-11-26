<?php

namespace Yakamara\YCom\Auth\Injection;

use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Widget\ArticleInput;
use Redaxo\Core\Http\Request;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Config;

/**
 * Forces a user who has not accepted the terms of use onto the terms-of-use article.
 */
final class TermsOfUse extends AbstractInjection
{
    #[Override]
    public function getRewrite(): bool|string
    {
        $user = Auth::getUser();

        if (null === $user) {
            return false;
        }

        $articleId = (int) Config::get('article_id_jump_termsofuse');

        if (0 === $articleId || $user->get('termsofuse_accepted')) {
            return false;
        }

        if ($articleId === Article::getCurrentId()) {
            return true;
        }

        return Url::article($articleId);
    }

    #[Override]
    public function getSettingsContent(): string
    {
        $addon = Addon::require('ycom');

        return '
        <fieldset>
            <legend>' . $addon->i18n('ycom_auth_config_termsofuse') . '</legend>
            <div class="rex-field">
                <label class="rex-field-label" for="rex-form-article_id_jump_termsofuse">' . $addon->i18n('ycom_auth_config_id_jump_termsofuse') . '</label>
                <div class="rex-field-control">
                    ' . new ArticleInput('article_id_jump_termsofuse', 'rex-form-article_id_jump_termsofuse', (int) $addon->getConfig('article_id_jump_termsofuse') ?: null)->render() . '
                    <p class="rex-field-note">[article_id_jump_termsofuse]</p>
                </div>
            </div>
        </fieldset>';
    }

    #[Override]
    public function triggerSaveSettings(): void
    {
        Addon::require('ycom')->setConfig('article_id_jump_termsofuse', Request::request('article_id_jump_termsofuse', 'int', 0));
    }
}
