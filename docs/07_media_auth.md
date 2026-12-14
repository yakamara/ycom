# Medienschutz

Der Medienschutz liefert Dateien aus dem Medienpool im Frontend nur noch aus, wenn der Besucher sie
sehen darf – etwa nur angemeldet oder nur für bestimmte Gruppen.

Dazu müssen alle Medienaufrufe über den Media Manager laufen. YRewrite leitet `/media/…` per
`.htaccess` dorthin; ycom prüft dort vor der Auslieferung die Rechte der Datei.

> Wer im Backend angemeldet ist, sieht immer alle Dateien. Zum Testen im Backend abmelden oder einen
> anderen Browser nehmen.

## Einrichtung

1. YRewrite-Setup ausführen, damit die `.htaccess` die Media-Regel enthält.
2. Unter **ycom → Medienschutz** den Schutz aktivieren (Config `media_auth = 1`) und festlegen, was bei
   fehlendem Recht passiert (`media_auth_rule`): Fehlerstatus senden oder auf die Login-Seite leiten.
3. Im Medienpool je Datei das Recht setzen: „für alle“ oder „nur angemeldete“, optional mit Gruppen.

Die Rechte stehen in `rex_media` (`ycom_auth_type` 0/1, `ycom_group_type`, `ycom_groups`).

## Im Code prüfen

```php
use Yakamara\YCom\MediaAuth\MediaAuth;

MediaAuth::checkPerm('vertrag.pdf');                               // mit Backend-Ausnahme
MediaAuth::checkFrontendPerm(Redaxo\Core\MediaPool\Media::get('vertrag.pdf'));   // Media muss existieren
```

Auch `$media->isPermitted()` berücksichtigt den Schutz (Extension Point `MediaPermissionCheck`), wenn er
aktiv ist.

## Neue Dateien automatisch schützen

```php
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

Extension::register('MEDIA_ADDED', static function (ExtensionPoint $ep): void {
    if (5 !== (int) $ep->getParam('category_id')) {
        return;
    }
    Sql::factory()->setTable('rex_media')
        ->setWhere(['filename' => (string) $ep->getParam('filename')])
        ->setValue('ycom_auth_type', 1)
        ->update();
});
```

## Fehlerbehebung

- **Dateien sind trotz Schutz erreichbar:** Prüfen, ob `/media/datei.pdf` wirklich über den Media
  Manager läuft (YRewrite-`.htaccess`) und ob du im Backend angemeldet bist.
- **Eigene Pfade:** Dateien, die nicht über `/media/` ausgeliefert werden, prüft ycom nicht.
