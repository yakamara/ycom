# Passwörter

## Speicherung und Regeln

Das Feld `password` der Benutzertabelle ist ein YForm-`Password`-Feld: gespeichert wird der Hash
(`password_hash()`), ein leer abgeschicktes Feld behält das alte Passwort. Die Regeln stehen in der
Config `password_policy` und gelten überall, wo ein Passwort gespeichert wird – Backend, Registrierung,
Passwort ändern:

```php
// Standard, wenn `password_policy` leer ist
Yakamara\YCom\Table\UserTable::DEFAULT_PASSWORD_POLICY === [
    'length' => ['min' => 8, 'max' => 4096],
    'letter' => ['min' => 1],
    'lowercase' => ['min' => 1],
    'uppercase' => ['min' => 1],
];
```

Mögliche Schlüssel sind die der Core-`PasswordPolicy`: `length`, `letter`, `lowercase`, `uppercase`,
`digit`, `symbol`, jeweils mit `min`/`max`. Setzen:

```php
Redaxo\Core\Addon\Addon::require('ycom')->setConfig('password_policy', ['length' => ['min' => 12], 'digit' => ['min' => 1]]);
```

Verstöße meldet die Tabelle; die Formulare zeigen sie am Feld `password`.

## Passwort ändern

- **Backend:** ycom → Benutzer → Datensatz bearbeiten, neues Passwort eintragen.
- **Frontend:** Formular `ycom_password_change` (aktuelles Passwort, neues Passwort, Bestätigung).
  Das alte Passwort prüft die Regel `Form\Rule\CurrentPassword`.

Im Code:

```php
$user = Yakamara\YCom\Auth\Auth::getUser();
$user->set('password', 'NeuesPasswort1');   // Klartext, wird beim Speichern gehasht
$user->save();                               // wirft ValidationException bei Regelverstoß

$user->verifyPassword('NeuesPasswort1');     // true
```

## Passwortwechsel erzwingen

Hat ein Benutzer `new_password_required = 1`, schickt ihn die Injection *Passwortwechsel* bei jedem
Aufruf auf `article_id_jump_password`, bis er ein neues Passwort gesetzt hat. Auf diesem Artikel steht
das Formular `ycom_password_change`; es verzichtet dann auf das alte Passwort und setzt die Markierung
nach dem Speichern zurück. Setzen lässt sich die Markierung im Backend oder per Code:

```php
$user->set('new_password_required', true)->save();
```

## Passwort vergessen

Formulare `ycom_password_forgotten` und `ycom_password_reset`, siehe *Formulare*. Der Ablauf: Link per
Mail (eine Stunde gültig) → Absenden meldet an und setzt `new_password_required` → Passwortwechsel.

## Status eines Kontos

| Konstante | Wert | Bedeutung |
|---|---|---|
| `User::STATUS_INACTIVE_TERMINATION` | -3 | gekündigt |
| `User::STATUS_INACTIVE_LOGINS` | -2 | wegen Fehlversuchen gesperrt |
| `User::STATUS_INACTIVE` | -1 | inaktiv (Standard neuer Datensätze im Backend) |
| `User::STATUS_REQUESTED` | 0 | Registrierung angefragt, noch nicht bestätigt |
| `User::STATUS_CONFIRMED` | 1 | bestätigt |
| `User::STATUS_ACTIVE` | 2 | aktiv |

Anmelden dürfen sich nur Konten mit Status größer 0 (`$user->isActive()`). Eigene Werte ergänzt der
Extension Point `YCOM_USER_STATUS_OPTIONS`:

```php
Extension::register('YCOM_USER_STATUS_OPTIONS', static fn (ExtensionPoint $ep) => $ep->subject + [3 => 'Premium']);
```
