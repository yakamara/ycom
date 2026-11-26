# Extension Points und Injections

## Extension Points

| Name | Subject | Parameter | Zweck |
|---|---|---|---|
| `YCOM_CONFIG` | Config-Array | – | Einstellungen zur Laufzeit überschreiben |
| `YCOM_AUTH_INIT` | Array mit `redirect`, `loginStatus` … | – | Weiterleitung eines Frontend-Aufrufs ändern |
| `YCOM_AUTH_LOGIN_SUCCESS` | `User` | – | nach Login mit Passwort, vor dem Anlegen der Sitzung |
| `YCOM_AUTH_LOGIN` | `User` | – | bei jedem Aufruf mit angemeldetem Benutzer |
| `YCOM_AUTH_USER_CHECK` | `bool` | `article`, `me` | Artikelrecht erweitern; ycom prüft hier selbst die Gruppen |
| `YCOM_USER_CREATE` | Werte-Array | – | Werte eines über SAML/OAuth2 angelegten Benutzers |
| `YCOM_USER_STATUS_OPTIONS` | `value => label` | – | eigene Statuswerte |
| `YCOM_AUTH_MATCHING` | Werte-Array | `Userdata`, `AuthType` | Attribute eines externen Providers zuordnen |
| `YCOM_AUTH_SAML_MATCHING`, `YCOM_AUTH_OAUTH2_MATCHING` | Werte-Array | `Userdata` | dasselbe je Provider |

Dazu kommen die Record-Extension-Points von YForm, die auch für Benutzer und Gruppen gelten
(`YFORM_RECORD_VALIDATE`, `YFORM_RECORD_SAVE`, `YFORM_RECORD_SAVED`, `YFORM_RECORD_DELETE`,
`YFORM_RECORD_DELETED`), und `YFORM_FORM_SUBMITTED` nach jedem abgeschickten Formular.

### Beispiel: Zielseite nach dem Login je Sprache

```php
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Language\Language;

Extension::register('YCOM_CONFIG', static function (ExtensionPoint $ep): array {
    $config = $ep->subject;
    if ('en' === Language::getCurrent()->code) {
        $config['article_id_jump_ok'] = 31;
    }
    return $config;
});
```

Die Config wird pro Aufruf einmal gelesen und dann zwischengespeichert.

### Beispiel: Artikel nur für eine bestimmte E-Mail-Domain

```php
Extension::register('YCOM_AUTH_USER_CHECK', static function (ExtensionPoint $ep): bool {
    $me = $ep->getParam('me');
    if (!$ep->subject || 30 !== $ep->getParam('article')->id) {
        return (bool) $ep->subject;
    }
    return null !== $me && str_ends_with((string) $me->get('email'), '@example.org');
});
```

## Injections

Eine Injection zwingt einen angemeldeten Benutzer auf eine bestimmte Seite, bevor er etwas anderes
aufrufen darf. Mitgeliefert:

| Klasse | Level | Wann | Ziel |
|---|---|---|---|
| `Auth\Injection\Otp` | 1 | OTP aktiv oder erzwungen, Sitzung noch ohne Code | `otp_article_id` |
| `Auth\Injection\PasswordChange` | 4 | `new_password_required` gesetzt | `article_id_jump_password` |
| `Auth\Injection\TermsOfUse` | 8 | `termsofuse_accepted` nicht gesetzt | `article_id_jump_termsofuse` |

Die Logout-Seite ist immer erreichbar. Eine eigene Injection erbt von `AbstractInjection` und wird im
Projekt-Boot angemeldet:

```php
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Auth\Injection\AbstractInjection;

final class ProfileComplete extends AbstractInjection
{
    public function getRewrite(): bool|string
    {
        $user = Auth::getUser();
        if (null === $user || '' !== (string) $user->get('name')) {
            return false;                          // nichts zu tun
        }
        return 17 === Redaxo\Core\Content\Article::getCurrentId()
            ? true                                 // wir sind schon auf der Profilseite
            : Redaxo\Core\Filesystem\Url::article(17);
    }

    public function getSettingsContent(): string
    {
        return '';
    }

    public function triggerSaveSettings(): void {}
}

Auth::addInjection(new ProfileComplete(), 10);
```
