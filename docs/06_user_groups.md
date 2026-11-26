# Benutzer und Gruppen

Benutzer und Gruppen sind YForm-Tabellen, definiert als Klassen im AddOn:

| Tabelle | Klasse | Model |
|---|---|---|
| `rex_ycom_user` | `Yakamara\YCom\Table\UserTable` | `Yakamara\YCom\User` |
| `rex_ycom_group` | `Yakamara\YCom\Table\GroupTable` | `Yakamara\YCom\Group\Group` |

Beide sind mit `navigation: false` registriert und erscheinen im Navigationsblock von ycom statt bei
YForm. Die Gruppenzugehörigkeit ist ein `ManyToMany`-Feld `ycom_groups` über die Pivot-Tabelle
`rex_ycom_user_group`.

## Der angemeldete Benutzer

```php
use Yakamara\YCom\Auth\Auth;

$user = Auth::getUser();          // ?User, gleichbedeutend mit User::getMe()

if (null !== $user) {
    echo escape($user->get('firstname') . ' ' . $user->get('name'));
    $user->id;                    // int
    $user->status();              // int, siehe User::STATUS_*
    $user->groupIds();            // list<int>
    $user->isInGroup(3);          // bool
    $user->related('ycom_groups'); // Collection der Gruppen
}
```

Werte liest und schreibt man über `get()`/`set()` (oder als Array-Zugriff `$user['email']`). Datumsfelder
kommen als `DateTimeImmutable`, Checkboxen als `bool`.

## Abfragen

```php
use Yakamara\YCom\Table\UserTable;
use Yakamara\YCom\User;

$active = UserTable::query()
    ->where('status', '>', User::STATUS_REQUESTED)
    ->orderBy('name')
    ->find();

foreach ($active as $user) {
    echo escape($user->get('email')), "\n";
}

$user = UserTable::find(5);                                     // ?User
$user = UserTable::query()->where('email', 'a@example.org')->first();
```

Mitglieder einer Gruppe – über die Pivot-Tabelle, die das Feld verwaltet:

```php
$ids = Redaxo\Core\Database\Sql::factory()->getArray(
    'SELECT source_id FROM rex_ycom_user_group WHERE target_id = ?',
    [$groupId],
);
$members = UserTable::query()->whereIn('id', array_column($ids, 'source_id'))->find();
```

Alle Gruppen als `id => name`: `Group::getGroups()`.

## Anlegen und ändern

```php
$user = UserTable::create([
    'login' => 'neu@example.org',
    'email' => 'neu@example.org',
    'password' => 'Geheim123',            // Klartext, wird gehasht
    'status' => (string) User::STATUS_CONFIRMED,
    'ycom_groups' => [1, 3],
]);
$user->save();                            // wirft Yakamara\YForm\Validation\ValidationException

$user->set('firstname', 'Anna')->save();
```

`save()` prüft die ganze Tabelle (Pflichtfelder, eindeutiger Login und E-Mail). Für reine
Buchhaltungswerte ohne Prüfung gibt es `updateColumns()`, das direkt in die Zeile schreibt:

```php
$user->updateColumns(['last_action_time' => new DateTimeImmutable()]);
```

Eigene Spalten kommen nicht in die Benutzertabelle (eine Tabelle ist genau einmal registriert), sondern
in eine eigene Tabellenklasse mit `BelongsTo::new('user_id')->target(UserTable::class)`.

## Gruppen und Rechte

Auf Artikeln (Seitenpanel *Community Rechte*) und Medien (Medienpool) lässt sich bei „nur angemeldete“
zusätzlich nach Gruppen einschränken:

| `ycom_group_type` | Bedeutung |
|---|---|
| `0` | alle angemeldeten Benutzer |
| `1` | Benutzer muss in **allen** gewählten Gruppen sein |
| `2` | Benutzer muss in **mindestens einer** gewählten Gruppe sein |
| `3` | Benutzer darf in **keiner** Gruppe sein |

Die gewählten Gruppen stehen kommagetrennt in `ycom_groups` des Artikels bzw. der Datei. Im Code:
`Group::hasGroupPerm($groupType, $requiredGroupIds, $user->groupIds())`.
