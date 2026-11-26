<?php

namespace Yakamara\YCom\Form;

use Override;
use Yakamara\YCom\ExternalAuth\AbstractProvider;
use Yakamara\YCom\ExternalAuth\OAuth2Provider;
use Yakamara\YCom\ExternalAuth\SamlProvider;
use Yakamara\YForm\Attribute\AsForm;

/**
 * Single sign-on: the login links of the configured providers (SAML, OAuth2) and the endpoints they call back.
 * A provider without configuration file (`var/data/addons/ycom/<saml|oauth2>.php`) shows nothing.
 *
 * Projects needing other options (direct link, default user data, allowed domains) write their own form and call
 * `new SamlProvider(…)->handle()` there.
 */
#[AsForm('ycom_sso', label: 'translate:ycom_form_sso', module: true)]
final class SsoForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        return [];
    }

    /** @return iterable<AbstractProvider> */
    protected function providers(): iterable
    {
        yield new SamlProvider();
        yield new OAuth2Provider();
    }

    #[Override]
    public function run(): string
    {
        $html = '';
        foreach ($this->providers() as $provider) {
            $html .= $provider->handle();
        }

        return $html;
    }
}
