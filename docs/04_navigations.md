# Navigationen

## Core-Navigation mit Rechteprüfung

Die Core-Navigation zeigt von sich aus alle Online-Kategorien. Mit einem Callback lässt sie nur die
Kategorien stehen, die der aktuelle Besucher sehen darf:

```php
use Redaxo\Core\View\Navigation;
use Yakamara\YCom\Auth\Auth;

$nav = Navigation::factory();
$nav->addCallback(Auth::articleIsPermitted(...));
echo $nav->get(0, 2, true, true);
```

`Auth::articleIsPermitted()` wertet `ycom_auth_type` samt Vererbung und die Gruppen aus. Dieselbe Prüfung
steckt hinter `$article->isPermitted()` und `$category->isPermitted()` – ycom hängt sich an
`ArticlePermissionCheck` und `CategoryPermissionCheck`. Wer die Navigation selbst baut, filtert also einfach mit
`isPermitted()`. Die Core-Navigation listet nur Kategorien; Artikel innerhalb einer Kategorie (etwa
Login oder Profil) holt man bei Bedarf mit `$category->getArticles(true)` dazu.

## Benutzer-Navigation

Anmelden/Registrieren bzw. Profil/Abmelden, je nach Zustand:

```php
use Redaxo\Core\Filesystem\Url;
use Yakamara\YCom\Auth\Auth;
use Yakamara\YCom\Config;

use function Redaxo\Core\View\escape;

$link = static fn (string $key, string $label): string => (int) Config::get($key) > 0
    ? '<li><a href="' . escape(Url::article((int) Config::get($key))) . '">' . escape($label) . '</a></li>'
    : '';

$user = Auth::getUser();

echo '<ul class="usernavi">';
if (null !== $user) {
    echo '<li>' . escape(trim($user->get('firstname') . ' ' . $user->get('name'))) . '</li>';
    echo $link('article_id_jump_ok', 'Mein Bereich');
    echo $link('article_id_logout', 'Abmelden');
} else {
    echo $link('article_id_login', 'Anmelden');
    echo $link('article_id_register', 'Registrieren');
}
echo '</ul>';
```

Für eine Profil-Seite gibt es keinen eigenen Config-Key; deren Artikel-ID trägst du selbst ein.
