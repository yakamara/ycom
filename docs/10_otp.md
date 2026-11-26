# 2FA (Zwei-Faktor-Authentifizierung)

Zusätzlich zum Passwort fragt ycom einen Einmalcode ab, entweder aus einer Authenticator-App (TOTP)
oder per E-Mail.

## Einrichtung

1. Einen Artikel anlegen (Recht: nur angemeldete) und darauf das Formular
   **Zwei-Faktor-Authentifizierung** (`ycom_otp`) setzen.
2. Den Artikel unter ycom → Einstellungen als OTP-Artikel (`otp_article_id`) eintragen. Ohne ihn ist
   OTP komplett aus.
3. Festlegen:
   - `otp_auth_enforce`: `disabled` – nur wer OTP selbst eingerichtet hat, muss den Code eingeben;
     `all` – jeder angemeldete Benutzer muss OTP einrichten.
   - `otp_auth_option`: `all`, `totp_only` oder `email_only`.
   - `otp_auth_email_period`: Gültigkeit eines E-Mail-Codes in Sekunden (Standard 300).

## Ablauf

- **Einrichten:** Auf dem OTP-Artikel wählt der Benutzer die Methode. Bei TOTP erscheint ein QR-Code
  für die App, bei E-Mail kommt ein Code. Mit einem gültigen Code ist OTP aktiv.
- **Anmelden:** Nach dem Passwort schickt die Injection *OTP* jede Seite auf den OTP-Artikel, bis diese
  Sitzung den Code eingegeben hat. Nach 10 Fehlversuchen wird die Eingabe kurz gesperrt.
- **Abschalten:** Auf demselben Artikel, solange OTP aktiv ist.

Den Stand je Benutzer zeigt das Backend im Feld *OTP-Konfiguration* („eingerichtet (totp)“). Das Geheimnis
selbst wird nie angezeigt.

## E-Mail mit dem Code

Vorlage `mail/otp.php`, ersetzbar über `Mail::override(Mail::OTP, $datei)`, siehe *Tokens und Mails*.
Die Vorlage bekommt `$vars['user']` und `$vars['code']`.
