# Externe Authentifizierung

Anmeldung über einen externen Identity Provider per **SAML 2.0** oder **OAuth2**. CAS wird nicht
unterstützt.

Ablauf: Der Besucher klickt den Login-Link, wird zum Provider geschickt und kommt mit seinen Daten
zurück. ycom sucht ein aktives Konto mit dieser E-Mail-Adresse, meldet es an und aktualisiert Vor- und
Nachname – oder legt ein neues, bestätigtes Konto an (`User::createFromExternal()`, zufälliges
Passwort). Existiert die Adresse, ist das Konto aber inaktiv, schlägt die Anmeldung fehl.

## Konfiguration

Bei der Installation legt ycom Vorlagen unter `var/data/addons/ycom/saml.php` und
`var/data/addons/ycom/oauth2.php` ab (Quelle: `install/`). Dort die Daten des Providers eintragen; die
Dateien definieren ein Array `$settings`. Fehlt eine Datei, zeigt der Provider nichts an und schreibt
einen Eintrag ins Systemlog.

Im Entwicklungsmodus (`REX_MODE=dev`) zeigen die Provider bei unvollständiger Konfiguration an, was
beim Identity Provider hinterlegt werden muss – bei SAML die ACS- und SLO-URL, bei OAuth2 die
Redirect-URI. Diese URLs zeigen auf den Artikel, auf dem das Formular steht; das Formular muss also auf
einem festen Artikel liegen.

## Einbinden

Das mitgelieferte Formular **Single Sign-on** (`ycom_sso`) zeigt die Links beider Provider und
verarbeitet deren Rückmeldungen. Es kommt als eigener Artikel (Recht: nur abgemeldete) oder zusätzlich
auf die Login-Seite.

Mehr Kontrolle gibt ein eigenes Formular, das die Provider direkt aufruft:

```php
namespace Project\Form;

use Yakamara\YCom\ExternalAuth\SamlProvider;
use Yakamara\YCom\Form\YComForm;
use Yakamara\YForm\Attribute\AsForm;

#[AsForm('project_sso', label: 'Anmeldung über das Intranet', module: true)]
final class SsoForm extends YComForm
{
    public function fields(): iterable
    {
        return [];
    }

    public function run(): string
    {
        return new SamlProvider(
            errorMessage: 'Die Anmeldung über das Intranet ist fehlgeschlagen.',
            allowedDomains: ['https://shop.example.org'],
            defaultUserData: ['ycom_groups' => [3], 'termsofuse_accepted' => true],
            directLink: true,
        )->handle();
    }
}
```

| Option | Bedeutung |
|---|---|
| `errorMessage` | ersetzt die Standard-Fehlermeldungen |
| `allowedDomains` | weitere erlaubte Ziele für `returnTo` (die YRewrite-Domains sind immer erlaubt) |
| `defaultUserData` | Werte, die jede Identität dieses Providers bekommt, z. B. Gruppen |
| `directLink` | startet den Ablauf schon beim Aufruf des Artikels, ohne Klick auf den Link; Fehler leiten auf `article_id_jump_not_ok` |

`OAuth2Provider` hat dieselben Optionen.

## Attribute zuordnen

Von sich aus übernimmt ycom `email`, `firstname` und `name` aus den üblichen Attributnamen
(`User.email`/`emailAddress`/`email` usw.). Weitere Felder ordnet ein Listener zu:

```php
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

Extension::register('YCOM_AUTH_SAML_MATCHING', static function (ExtensionPoint $ep): array {
    $data = $ep->subject;                 // bereits zugeordnete Werte
    $attributes = $ep->getParam('Userdata'); // Rohdaten des Providers

    $data['name'] = (string) ($attributes['sn'][0] ?? $data['name']);

    return $data;
});
```

Für OAuth2 heißt der Extension Point `YCOM_AUTH_OAUTH2_MATCHING`, für beide gemeinsam
`YCOM_AUTH_MATCHING` (Parameter `AuthType`: `saml`/`oauth2`).

## Sicherheit

- `returnTo` und der SAML-RelayState laufen durch `Auth::getReturnTo()`: nur Domains dieser
  Installation oder aus `allowedDomains`.
- Die IdP-Metadaten werden mit TLS-Zertifikatsprüfung geladen; abschalten nur bewusst über
  `idp.metadataValidatePeer = false`.
- Der OAuth2-State wird mit `hash_equals()` geprüft und nur einmal akzeptiert.

## Am Provider vorbei anmelden

Für eigene Schnittstellen (etwa ein anderes SSO) meldet `loginWithParams()` einen Benutzer anhand
beliebiger Spalten an:

```php
use Yakamara\YCom\Auth\Auth;

$user = Auth::loginWithParams(['email' => $email], Auth::activeUsers(...));  // User|null|false
```
