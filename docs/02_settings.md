# Einstellungen

Alle Werte liegen im Config-Namespace `ycom` und lassen sich im Code über
`Yakamara\YCom\Config::get('key')` lesen (gefiltert durch den Extension Point `YCOM_CONFIG`).

## Weiterleitungen

| Key | Wohin |
|---|---|
| `article_id_jump_ok` | nach erfolgreichem Login, wenn kein `returnTo` mitkommt |
| `article_id_jump_logout` | nach dem Logout |
| `article_id_jump_denied` | angemeldet, aber ohne Recht auf den Artikel |
| `article_id_jump_not_ok` | Fehler bei externer Anmeldung (SAML/OAuth2 mit Direktlink) |
| `article_id_jump_password` | Pflicht-Passwortwechsel (Injection, siehe *Passwörter*) |
| `article_id_jump_termsofuse` | Nutzungsbedingungen neu bestätigen (Injection) |

## Seiten

| Key | Artikel mit dem Formular |
|---|---|
| `article_id_login` | Anmeldung – nicht angemeldete Besucher landen hier, wenn sie eine geschützte Seite öffnen |
| `article_id_logout` | Abmeldung – ist immer erreichbar, auch während einer Injection |
| `article_id_register` | Registrierung |
| `article_id_password` | Passwort vergessen |
| `article_id_register_confirm` | Ziel des Links in der Registrierungs-Mail (`ycom_register_confirm`) |
| `article_id_password_reset` | Ziel des Links in der Passwort-vergessen-Mail (`ycom_password_reset`) |
| `otp_article_id` | Zwei-Faktor-Authentifizierung; ohne diesen Artikel ist OTP aus |

## Anmeldung und Sitzung

| Key | Standard | Bedeutung |
|---|---|---|
| `login_field` | `email` | Spalte, gegen die der Login geprüft wird (`email` oder `login`) |
| `auth_rule` | `login_try_5_pause` | Verhalten bei Fehlversuchen: pausieren oder Konto deaktivieren |
| `session_duration` | `3600` | Sekunden Inaktivität bis zum Ablauf der Sitzung |
| `session_max_overall_duration` | `21600` | maximale Sitzungsdauer in Sekunden |
| `auth_cookie_ttl` | `7` | Tage, die eine Sitzung mit „Angemeldet bleiben“ gültig bleibt |
| `password_policy` | siehe *Passwörter* | Passwortregeln der Benutzertabelle |
| `log` | `0` | Login-Log unter ycom → Log |

`password_policy` hat keine Eingabe auf der Einstellungsseite; gesetzt wird es im Code:

```php
Redaxo\Core\Addon\Addon::require('ycom')->setConfig('password_policy', [
    'length' => ['min' => 10],
    'letter' => ['min' => 1],
    'digit' => ['min' => 1],
]);
```

## OTP und Medienschutz

`otp_auth_enforce`, `otp_auth_option` und `otp_auth_email_period` stehen im Kapitel
*2FA*, `media_auth` und `media_auth_rule` im Kapitel *Medienschutz*.
