# Formulare

ycom liefert seine Frontend-Formulare als YForm-Formularklassen (`FormDefinition`) mit. Alle sind mit
`#[AsForm(..., module: true)]` angemeldet und erscheinen damit im Modul **„YForm: Formular“**. Im
Backend zeigt der Block nur einen Platzhalter, ausgeführt wird das Formular im Frontend.

In Templates oder eigenen Modulen genügt:

```php
use Yakamara\YForm\Form\Definition\Forms;

echo Forms::get('ycom_login')->run();
```

| Name | Klasse | Was passiert |
|---|---|---|
| `ycom_login` | `Form\LoginForm` | Anmeldung mit Login und Passwort, „Angemeldet bleiben“, danach `returnTo` oder `article_id_jump_ok` |
| `ycom_logout` | `Form\LogoutForm` | meldet beim Aufruf ab, leitet auf `returnTo` oder `article_id_jump_logout` |
| `ycom_profile` | `Form\ProfileForm` | Vor- und Nachname ändern, E-Mail wird nur angezeigt |
| `ycom_password_change` | `Form\PasswordChangeForm` | Passwort ändern (altes Passwort, neues zweimal) |
| `ycom_register` | `Form\RegisterForm` | legt einen Benutzer mit Status „angefragt“ an und mailt den Bestätigungslink |
| `ycom_register_confirm` | `Form\RegisterConfirmForm` | Ziel des Mail-Links: bestätigt, meldet an, leitet weiter |
| `ycom_password_forgotten` | `Form\PasswordForgottenForm` | mailt einen Link zum Zurücksetzen |
| `ycom_password_reset` | `Form\PasswordResetForm` | Ziel des Mail-Links: meldet an und verlangt ein neues Passwort |
| `ycom_otp` | `Form\OtpForm` | Zwei-Faktor-Authentifizierung einrichten und prüfen, siehe *2FA* |
| `ycom_sso` | `Form\SsoForm` | Login-Links und Endpunkte für SAML und OAuth2, siehe *Externe Authentifizierung* |

Die Klassen liegen im Namespace `Yakamara\YCom\Form`. Texte kommen aus den Sprachdateien
(`ycom_form_*`), das Markup aus dem Theme der YForm (Standard: Bootstrap 5, im Projekt-Boot über
`Forms::$defaultTheme` änderbar).

## Login

- Die Login-Spalte richtet sich nach `login_field`. Gezählt werden nur Benutzer mit Status größer als
  „angefragt“ (`Auth::activeUsers()`).
- Fehlversuche zählen in `login_tries` und greifen die Regel `auth_rule`.
- Wer von einer geschützten Seite kommt, bringt `returnTo` mit. Angenommen werden nur Ziele auf einer
  Domain dieser Installation (`Auth::getReturnTo()`), alles andere fällt auf `article_id_jump_ok` zurück.
- Ist schon jemand angemeldet, zeigt das Formular nur einen Hinweis.

## Logout

Ohne Felder. Der Artikel braucht nur den Block; wer ihn aufruft, wird abgemeldet. Den Link darauf
bekommt die Navigation, siehe *Navigationen*.

## Profil und Passwort

Beide Formulare verlangen einen angemeldeten Benutzer und zeigen sonst „Bitte melden Sie sich zuerst an“.
Gespeichert wird immer der angemeldete Benutzer, nie eine ID aus dem Request
(`Form\Action\UpdateUser`). Die Passwortregeln kommen aus der Benutzertabelle, siehe *Passwörter*.

## Registrierung

1. `ycom_register` speichert den Benutzer mit `login = email` und Status `0` (angefragt).
2. Die Aktion `SendTokenMail` erzeugt ein Token vom Typ `register` und mailt den Link auf
   `article_id_register_confirm`.
3. `ycom_register_confirm` zeigt einen Button. Erst das Absenden löst das Token ein: Status wird `1`
   (bestätigt), der Benutzer ist angemeldet und landet auf `returnTo` bzw. `article_id_jump_ok`.

Dass der Link nicht schon beim Öffnen wirkt, ist Absicht – Mail-Scanner rufen Links auf, bevor der
Empfänger sie sieht.

Die Nutzungsbedingungen sind ein Pflichtfeld (`termsofuse_accepted`).

## Passwort vergessen

`ycom_password_forgotten` meldet immer dasselbe, ob es zur Adresse ein Konto gibt oder nicht. Der
Link (Token `password_reset`, eine Stunde gültig) führt auf `article_id_password_reset`. Nach dem
Absenden ist der Benutzer angemeldet und hat `new_password_required`; die Injection
*Passwortwechsel* schickt ihn auf `article_id_jump_password`, wo `ycom_password_change` ohne das alte
Passwort auskommt.

## Andere Felder oder Texte

Die mitgelieferten Formulare sind bewusst schlicht. Wer mehr braucht, schreibt ein eigenes Formular
mit denselben Bausteinen, siehe *Eigene Formulare*.
