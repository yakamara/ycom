# ycom für REDAXO 6

Frontend-Benutzerverwaltung: Login, Registrierung, Profil, Passwort vergessen, Zwei-Faktor-
Authentifizierung, externe Anmeldung (SAML, OAuth2) sowie Artikel- und Medienrechte.

Composer-Paket `yakamara/ycom`, Namespace `Yakamara\YCom`, Branch `5.x`. Die REDAXO-5-Version liegt auf
`main` und wird nicht an Ort und Stelle aktualisiert.

## Voraussetzungen

- REDAXO 6, PHP 8.5 oder neuer
- YForm 6 (klassenbasierte Tabellen und Formulare) und YRewrite, beide als Abhängigkeit

## Installation

```bash
composer require yakamara/ycom
php bin/console migrate
```

Ein Composer-Paket ist in REDAXO 6 installiert und aktiv. `migrate` legt die Tabellen an
(`rex_ycom_user`, `rex_ycom_group`, `rex_ycom_user_group`, `rex_ycom_user_session`,
`rex_ycom_user_token`), ergänzt die Rechtespalten in `rex_article` und `rex_media` und kopiert die
Vorlagen für SAML und OAuth2 nach `var/data/addons/ycom/`.

Danach die Artikel anlegen, jeweils das Modul **„YForm: Formular“** mit dem passenden ycom-Formular
darauf setzen und die Artikel unter **ycom → Einstellungen** eintragen. Die Doku unter
**ycom → Dokumentation** (Markdown in `docs/`) beschreibt das Schritt für Schritt.

## Überblick

| Bereich | Wo |
|---|---|
| Benutzer, Gruppen | Tabellenklassen `Table\UserTable`, `Table\GroupTable`; Models `User`, `Group\Group` |
| Formulare | `Form\*` – `ycom_login`, `ycom_logout`, `ycom_profile`, `ycom_password_change`, `ycom_register`, `ycom_register_confirm`, `ycom_password_forgotten`, `ycom_password_reset`, `ycom_otp`, `ycom_sso` |
| Bausteine für eigene Formulare | `Form\Action\UpdateUser`, `SendTokenMail`, `ConsumeToken`, `RedirectReturnTo`, `Form\Rule\CurrentPassword`, `Form\TokenForm` |
| Anmeldung, Rechte | `Auth\Auth`, Injections unter `Auth\Injection` |
| Mails | `Mail\Mail`, Vorlagen in `mail/` |
| Externe Anmeldung | `ExternalAuth\SamlProvider`, `ExternalAuth\OAuth2Provider` |

```php
use Yakamara\YCom\Auth\Auth;
use Yakamara\YForm\Form\Definition\Forms;

echo Forms::get('ycom_login')->run();      // Formular in einem Template

$user = Auth::getUser();                  // ?Yakamara\YCom\User
if (null !== $user && $user->isInGroup(3)) {
    echo escape($user->get('firstname'));
}
```

## Rechte auf Artikel

| `ycom_auth_type` | Bedeutung |
|---|---|
| `0` | erbt von der übergeordneten Kategorie, sonst offen |
| `1` | nur angemeldete Besucher, optional eingeschränkt auf Gruppen |
| `2` | nur abgemeldete Besucher – für Login und Registrierung |
| `3` | ausdrücklich für alle |

Gesetzt im Seitenpanel *Community Rechte*, gültig für alle Sprachen eines Artikels. `isPermitted()` von
Artikel und Kategorie berücksichtigt die Rechte; für die Core-Navigation:
`$nav->addCallback(Auth::articleIsPermitted(...))`. Eine frische Installation setzt nichts, alle
Artikel sind zunächst offen.

## Was sich gegenüber REDAXO 5 geändert hat

### Tabellen und Formulare sind Klassen (YForm 6)

- **Keine Tablesets, kein Table Manager.** Benutzer und Gruppen sind `#[AsTable]`-Klassen im AddOn;
  `migrate` gleicht das Schema an. Die Gruppenzugehörigkeit ist ein `ManyToMany`-Feld mit Pivot-Tabelle
  statt einer kommagetrennten Spalte.
- **Keine Pipe-Notation und keine ycom-YForm-Felder** (`ycom_auth_password`, `ycom_user_token`,
  `ycom_auth_returnto` …). Die Formulare sind `#[AsForm]`-Klassen, die das Modul „YForm: Formular“
  anbietet. Eigene Formulare baut ein Projekt als eigene Klassen aus den ycom-Bausteinen.
- **Model-Klassen** erben von `Yakamara\YForm\Data\Record`: `get()`/`set()`/`save()`, `$user->id`,
  `$user->groupIds()`. Abfragen über `UserTable::query()`.

### Keine Plugins mehr

REDAXO 6 kennt keine Plugins. `auth` und `group` sind Teil des AddOns (`src/Auth/`, `src/Group/`),
`media_auth` wird über die Config `media_auth` eingeschaltet. Alle Einstellungen liegen im Namespace
`ycom`.

### Mails

Statt YForm-E-Mail-Templates aus der Datenbank sind die Mails PHP-Vorlagen in `mail/`
(Registrierung, Passwort zurücksetzen, OTP-Code). Ein Projekt ersetzt sie mit
`Mail::override(Mail::REGISTER, $datei)`.

### Verhaltensänderungen

- **Passwort vergessen verrät nicht, ob ein Konto existiert.** Die Antwort ist immer dieselbe.
- **Token-Links lösen erst beim Absenden aus.** Registrierungsbestätigung und Passwort-Zurücksetzen
  zeigen einen Button; ein Mail-Scanner, der den Link öffnet, verbraucht das Token nicht.
- **Neue Config-Keys** für die Ziele der Mail-Links: `article_id_register_confirm` und
  `article_id_password_reset`.
- **Artikelrechte gelten sprachübergreifend**, weil der Core Struktur und Übersetzung trennt.
- **„Als dieser Benutzer anmelden“** schreibt in den Frontend-Bereich der Session
  (`Auth::createSessionForUser()`), weil Backend und Frontend getrennte Session-Bags haben.
- **Fehlgeschlagene Logins** loggen nur IP, User-Agent, Request-URI und Referer, nicht mehr den
  gesamten Request samt Passwort.
- **Medienschutz** hängt an `PACKAGES_INCLUDED` (früh), weil `MEDIA_MANAGER_BEFORE_SEND` entfallen ist.

### Externe Anmeldung

SAML (`onelogin/php-saml ^4.3`) und OAuth2 (`league/oauth2-client ^2`) sind eigenständige
Provider-Klassen mit `handle()`, konfiguriert über Konstruktor-Argumente. CAS ist nicht enthalten.
Härtungen gegenüber REDAXO 5: RelayState und `returnTo` laufen durch die Domain-Allowlist
(`Auth::getReturnTo()`), die IdP-Metadaten werden mit TLS-Prüfung geladen, der OAuth2-State wird mit
`hash_equals()` geprüft und nur einmal akzeptiert.

### Kein Migrationspfad aus REDAXO 5

Das AddOn ist auf eine frische REDAXO-6-Installation ausgelegt. Nicht enthalten sind unter anderem die
Übernahme der Plugin-Config, alte Spaltenumbenennungen, `activation_key` und die Umwandlung der
Gruppen-CSV in die Pivot-Tabelle. Wer aus REDAXO 5 migriert, schreibt dafür eine einmalige Migration im
Projekt.

## Offene Punkte

- CAS ist nicht portiert.
- SAML und OAuth2 sind nicht gegen einen echten Identity Provider getestet; geprüft ist der Ablauf bis
  zur Grenze zum Provider.
- Es gibt noch keine Tests.
