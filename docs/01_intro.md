# Einrichtung

ycom bringt Benutzer- und Gruppentabelle, die Frontend-Formulare und die Rechteprüfung mit. Eine
Seitenstruktur legt es nicht an; die Artikel dafür richtest du selbst ein.

## 1. Installieren

```bash
composer require yakamara/ycom
php bin/console migrate
```

Ein Composer-Paket ist in REDAXO 6 installiert und aktiv, ein `addon:install` gibt es nicht mehr.
`migrate` legt die Tabellen an (`rex_ycom_user`, `rex_ycom_group`, `rex_ycom_user_group`,
`rex_ycom_user_session`, `rex_ycom_user_token`) und ergänzt die Rechtespalten in `rex_article` und
`rex_media`. YForm und YRewrite kommen als Abhängigkeit mit.

## 2. Struktur anlegen

Ein Vorschlag, wie ihn auch die Demo verwendet – eine Kategorie `Community` mit diesen Artikeln:

| Artikel | Formular im Modul „YForm: Formular“ | Recht (`ycom_auth_type`) |
|---|---|---|
| Login | Anmeldung (`ycom_login`) | 2 – nur abgemeldete |
| Logout | Abmeldung (`ycom_logout`) | 1 – nur angemeldete |
| Profil | Profil bearbeiten (`ycom_profile`) | 1 |
| Passwort ändern | Passwort ändern (`ycom_password_change`) | 1 |
| Registrieren | Registrierung (`ycom_register`) | 2 |
| Registrierung bestätigen | Registrierung bestätigen (`ycom_register_confirm`) | 2 |
| Passwort vergessen | Passwort vergessen (`ycom_password_forgotten`) | 2 |
| Passwort zurücksetzen | Passwort zurücksetzen (`ycom_password_reset`) | 2 |
| Zwei-Faktor-Authentifizierung | Zwei-Faktor-Authentifizierung (`ycom_otp`) | 1 |
| Kein Zugriff | – (Text) | 3 – alle |

Jeder dieser Artikel bekommt einen Block mit dem Modul **„YForm: Formular“** (bringt YForm mit), in
dem nur das Formular ausgewählt wird. Die Rechte setzt du im Seitenpanel *Community Rechte* beim
Bearbeiten des Artikels, siehe unten.

## 3. Rechte setzen

| `ycom_auth_type` | Bedeutung |
|---|---|
| `0` | erbt von der übergeordneten Kategorie, ohne Eltern offen |
| `1` | nur angemeldete Besucher (optional zusätzlich Gruppen, siehe *Gruppen*) |
| `2` | nur abgemeldete Besucher – Login und Registrierung verschwinden nach der Anmeldung |
| `3` | ausdrücklich für alle – nötig für die „Kein Zugriff“-Seite, sonst entsteht eine Weiterleitungsschleife |

Die Rechte gelten für den Artikel in allen Sprachen. Eine frische Installation setzt nichts: alle
Artikel stehen auf `0`, sind also offen. Ein Mitgliederbereich ist am einfachsten eine Kategorie mit
`1`, deren Artikel auf `0` bleiben.

## 4. ycom konfigurieren

Unter **ycom → Einstellungen** die Artikel eintragen, siehe *Einstellungen*. Mindestens nötig sind
Login, Logout und die Weiterleitungen nach Login, Logout und bei fehlendem Recht. Für die
Registrierung und das Zurücksetzen des Passworts zusätzlich die Artikel, auf die die Mail-Links zeigen.

## 5. Mails

Registrierung, Passwort vergessen und E-Mail-OTP schicken Mails. Der Versand läuft über den
Core-Mailer (konfiguriert über die Env-Variablen `MAILER_DSN` und `REX_MAILER_FROM`), die Texte über
PHP-Vorlagen, siehe *Tokens und Mails*.
