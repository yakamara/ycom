# Tokens und Mails

## Tokens

Ein Token ist ein einmal gültiger Link-Schlüssel mit Typ und Ablaufzeit. Gespeichert wird nur ein
Hash (`rex_ycom_user_token`); aus einer gestohlenen Tabellenzeile lässt sich kein Link bauen.
Eingelöste Tokens werden gelöscht, abgelaufene räumt ycom auf. Übersicht und Löschen im Backend unter
ycom → Tokens.

Mitgelieferte Typen: `register` (24 Stunden) und `password_reset` (1 Stunde).

```php
use Yakamara\YCom\Auth\UserToken;

$data = UserToken::getInstance()->createToken($user->id, (string) $user->get('email'), 'login', 3600);
$link = Yakamara\YCom\YCom::absoluteArticleUrl($articleId, ['token' => $data['token']]);

$token = UserToken::getInstance()->validateToken($request, 'login');   // wirft bei ungültigem Token
$token->getId();      // User-ID
$token->delete();
```

Einen Link erst beim **Absenden** eines Formulars einzulösen statt schon beim Öffnen, ist bei allen
ycom-Formularen Absicht: Mail-Programme und Virenscanner rufen Links vorab auf.

## Beispiel: Anmeldung per Mail-Link

1. Einen eigenen Config-Key für den Zielartikel setzen, z. B. im Projekt-Boot oder einmalig:
   `Addon::require('ycom')->setConfig('article_id_direct_login', 42);`
2. Zwei Formulare:

```php
namespace Project\Form;

use Yakamara\YCom\Form\Action\ConsumeToken;
use Yakamara\YCom\Form\Action\RedirectReturnTo;
use Yakamara\YCom\Form\Action\SendTokenMail;
use Yakamara\YCom\Form\TokenForm;
use Yakamara\YCom\Form\YComForm;
use Yakamara\YForm\Attribute\AsForm;
use Yakamara\YForm\Field\Email;
use Yakamara\YForm\Form\Action\ShowMessage;

#[AsForm('project_login_link', label: 'Anmeldelink anfordern', module: true)]
final class LoginLinkForm extends YComForm
{
    public function fields(): iterable
    {
        yield Email::new('email')->label('E-Mail')->required();
    }

    public function actions(): iterable
    {
        // schickt nur, wenn es die Adresse gibt – verrät es aber nicht
        yield new SendTokenMail('login', 'login_link', 'article_id_direct_login', 900);
        yield new ShowMessage('<p>Falls es ein Konto gibt, ist der Link unterwegs.</p>');
    }
}

#[AsForm('project_login_link_confirm', label: 'Anmeldelink einlösen', module: true)]
final class LoginLinkConfirmForm extends TokenForm
{
    protected function tokenType(): string
    {
        return 'login';
    }

    public function actions(): iterable
    {
        yield new ConsumeToken('login');
        yield new RedirectReturnTo();
    }
}
```

3. Die Mailvorlage `login_link` im Projekt anmelden: `Mail::override('login_link', __DIR__ . '/mail/login_link.php');`

`ConsumeToken` meldet nur aktive Konten an (Status > 0).

## Mails

ycom verschickt seine Mails über `Yakamara\YCom\Mail\Mail` und den Core-Mailer. Jede Mail ist eine
PHP-Datei, die eine Closure zurückgibt: Sie bekommt eine `Symfony\Component\Mime\Email`, setzt den
Betreff und gibt den HTML-Text aus, der Textteil entsteht automatisch. Absender ist der Standard des
Core-Mailers (`REX_MAILER_FROM`), sofern die Vorlage keinen eigenen setzt.

| Key | Datei | Variablen |
|---|---|---|
| `Mail::REGISTER` | `mail/register.php` | `user`, `url`, `submission` |
| `Mail::PASSWORD_RESET` | `mail/password_reset.php` | `user`, `url`, `submission` |
| `Mail::OTP` | `mail/otp.php` | `user`, `code` |

Eigene Fassung im Projekt-Boot anmelden:

```php
use Yakamara\YCom\Mail\Mail;

Mail::override(Mail::REGISTER, __DIR__ . '/../mail/register.php');
```

```php
// mail/register.php im Projekt
use Symfony\Component\Mime\Email;

use function Redaxo\Core\View\escape;

return static function (Email $mail, array $vars): void {
    $mail->subject('Willkommen – bitte bestätigen');
    ?>
    <p>Hallo <?= escape((string) $vars['user']->get('firstname')) ?>,</p>
    <p><a href="<?= escape($vars['url']) ?>">Registrierung bestätigen</a></p>
    <?php
};
```

Eine Mail direkt verschicken: `Mail::send('login_link', $email, ['user' => $user, 'url' => $url]);`
