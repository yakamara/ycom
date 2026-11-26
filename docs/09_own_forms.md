# Eigene Formulare

Ein Projekt, das andere Felder, Texte oder Abläufe braucht, schreibt eine eigene Formularklasse –
unter eigenem Namen, die ycom-Formulare bleiben daneben bestehen. Grundlage ist die YForm-API
(`FormDefinition`, Felder, Regeln, Aktionen, siehe YForm-README). ycom steuert diese Bausteine bei:

| Baustein | Zweck |
|---|---|
| `Form\YComForm` | Basisklasse mit `notice()` für Hinweise im Theme |
| `Form\TokenForm` | Basis für Formulare hinter einem Mail-Link: liest `?token=…`, prüft es beim Absenden |
| `Form\Action\UpdateUser` | schreibt alle bearbeitbaren Felder in den angemeldeten Benutzer |
| `Form\Action\SendTokenMail` | erzeugt ein Token und mailt einen Link auf einen konfigurierten Artikel |
| `Form\Action\ConsumeToken` | löst das Token aus dem Feld `token` ein, ändert den Benutzer, meldet an |
| `Form\Action\RedirectReturnTo` | leitet auf das Feld `returnTo`, den Request-Parameter oder einen Config-Artikel |
| `Form\Rule\CurrentPassword` | Regel: Wert muss das aktuelle Passwort des angemeldeten Benutzers sein |

Fehler aus der Benutzertabelle (Eindeutigkeit, Passwortregel) erscheinen am gleichnamigen Formularfeld.

## Beispiel: Registrierung mit Firma und Newsletter

```php
namespace Project\Form;

use Override;
use Yakamara\YCom\Form\Action\SendTokenMail;
use Yakamara\YCom\Form\YComForm;
use Yakamara\YCom\Mail\Mail;
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;
use Yakamara\YForm\Attribute\AsForm;
use Yakamara\YForm\Data\Record;
use Yakamara\YForm\Field\Checkbox;
use Yakamara\YForm\Field\Email;
use Yakamara\YForm\Field\Password;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Form\Action\Callback;
use Yakamara\YForm\Form\Action\SaveRecord;
use Yakamara\YForm\Form\Action\ShowMessage;
use Yakamara\YForm\Form\Action\Submission;
use Yakamara\YForm\Validation\Rule\SameAs;

#[AsForm('project_register', label: 'Registrierung (Projekt)', module: true)]
final class RegisterForm extends YComForm
{
    #[Override]
    public function fields(): iterable
    {
        yield Email::new('email')->label('E-Mail')->required();
        yield Text::new('firstname')->label('Vorname')->required();
        yield Text::new('name')->label('Nachname')->required();
        yield Text::new('company')->label('Firma');
        yield Password::new('password')->label('Passwort')->hashed(false)->required();
        yield Password::new('password_2')->label('Passwort bestätigen')->hashed(false)->required()
            ->rule(new SameAs('password', 'Die Passwörter stimmen nicht überein.'));
        yield Checkbox::new('newsletter')->label('Newsletter abonnieren');
        yield Checkbox::new('termsofuse_accepted')->label('Ich akzeptiere die Nutzungsbedingungen.')->required();
    }

    #[Override]
    public function actions(): iterable
    {
        // `company` und `newsletter` gibt es in der Benutzertabelle nicht – SaveRecord übernimmt nur,
        // was dort ein gleichnamiges Feld hat.
        yield new SaveRecord(UserTable::class, static function (Record $user): void {
            $user->set('login', $user->get('email'));
            $user->set('status', (string) User::STATUS_REQUESTED);
        });
        yield new Callback(static fn (Submission $s) => Newsletter::subscribe((string) $s->value('email')))
            ->when(static fn (Submission $s) => (bool) $s->value('newsletter'));
        yield new SendTokenMail('register', Mail::REGISTER, 'article_id_register_confirm');
        yield new ShowMessage('<p>Bitte bestätigen Sie Ihre Adresse über den Link in der E-Mail.</p>');
    }
}
```

`Newsletter::subscribe()` steht für eigenen Projektcode.

## Beispiel: Profil mit Passwortabfrage vor dem Speichern

Imports wie oben, zusätzlich `Yakamara\YCom\Auth\Auth`, `Yakamara\YCom\Form\Action\UpdateUser`,
`Yakamara\YCom\Form\Rule\CurrentPassword` und `Yakamara\YForm\Form\Form`.

```php
#[AsForm('project_profile', label: 'Profil (Projekt)', module: true)]
final class ProfileForm extends YComForm
{
    public function fields(): iterable
    {
        yield Text::new('firstname')->label('Vorname')->required();
        yield Text::new('name')->label('Nachname')->required();
        yield Password::new('password_check')->label('Aktuelles Passwort')->hashed(false)->required()
            ->rule(new CurrentPassword());
    }

    public function build(): Form
    {
        $form = parent::build();
        if ($user = Auth::getUser()) {
            $form->setValues(['firstname' => $user->get('firstname'), 'name' => $user->get('name')]);
        }
        return $form;
    }

    public function actions(): iterable
    {
        yield new UpdateUser();   // password_check hat kein Gegenstück in der Tabelle und wird ignoriert
        yield new ShowMessage('<p>Gespeichert.</p>');
    }

    public function run(): string
    {
        return null === Auth::getUser() ? $this->notice('Bitte melden Sie sich an.') : parent::run();
    }
}
```

## Eigener Token-Link

`TokenForm` plus `ConsumeToken` ergeben einen beliebigen Magic-Link, z. B. für eine Freischaltung
durch einen Admin:

```php
#[AsForm('project_unlock', label: 'Konto freischalten', module: true)]
final class UnlockForm extends TokenForm
{
    protected function tokenType(): string
    {
        return 'unlock';
    }

    public function actions(): iterable
    {
        yield new ConsumeToken('unlock', static fn (User $u) => $u->set('status', (string) User::STATUS_ACTIVE));
        yield new RedirectReturnTo();
    }
}
```

Das Token dazu erzeugt `UserToken::getInstance()->createToken($user->id, $email, 'unlock', 86400)`,
siehe *Tokens und Mails*.
