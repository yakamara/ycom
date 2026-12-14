# Externe Authentifizierungen

## SAML-Authentifizierung

Mit der SAML-Authentifizierung kann man sich über einen externen Identityprovider in der YCOM registrieren und einloggen.
Dazu muss dieser Provider inkl. Metadaten entsprechend vorbereitet sein.

### Einrichtung

Bei der Installation des Auth-Plugins wurde eine saml.php in den Data-Ordner des YCom-AddOns gelegt. Diesen muss man entsprechend anpassen. Die Identityprovider information müssen dort eingerichtet sein.

Damit die Authentifizierung funktioniert, muss im Loginformular von YCOM ein Feld erweitert werden und es in der saml.php ergänzt werden.

```php
ycom_auth_saml|samllabel|error_msg|[allowed returnTo domains: DomainA,DomainB]|default Userdata as Json{"ycom_groups": 3, "termsofuse_accepted": 1}
```

Mit diesem Feld erweitert man das Login um einen Loginbutton, der zum entsprechenden Authentifizierung führt. Wenn man diesen in der Loginmaske anklickt, wird diese Authentifizierung gestartet und eventuelle fehlende oder falsche Informationen werden angezeigt.

**error_msg** ist die entsprechende Fehlermeldung die auttaucht, wenn die SAML Authentifizierung fehlschlägt
**allowed returnTo domains** Optional: sollte man returnTo verwenden um eine Weiterleitung zu einer bestimmten Seite zu bekommen, kann man diese Weiterleitung filter, so dass nicht unerlaubte Domains genutzt werden können
**default Userdata as Json** Optional: Will man bestimmte Userdaten eines Users bei der Anmeldung über SAML festlegen, so kann man dies hier über JSON festlegen. Einfach die Feldnamen der Usertabelle dazu nutzen

> **Technische Erläuterung:** Sobald vom User der SAML-Auth-Login-Button geklickt wurde, wird man anhand der saml.php-Settings zum Identity Provider geschickt, welche den User eigenständig authentifiziert und dem User einen Token mit entsprechenden Usermetadaten zuweist.

> Diese werden von YCom genutzt und der User wird, wenn nicht vorhanden, angelegt und den eventuell individuell festgelegten Userattributen angelegt, oder die Daten werden aktualisiert.

> Danach ist der User auch in YCom authentifiziert und eine weiteres Login ist nicht nötig. Sofern eine Session weiterhin vorhanden ist, wird dieser User nur bei Ablauf der Session oder nach einem Logout wieder über dem Identityprovider authentifiziert.

### Sicherheitseinstellungen (`security`)

Die `saml.php` wird unverändert an die Bibliothek [onelogin/php-saml](https://github.com/SAML-Toolkits/php-saml) übergeben. Neben `sp` und `idp` kann sie deshalb auch den Schlüssel `security` enthalten. In der mitgelieferten Vorlage fehlt er, es gelten dann die Standardwerte der Bibliothek: Eigene Anfragen werden nicht signiert. Vom IdP muss die Antwort oder die Assertion signiert sein, welche von beiden, ist nicht vorgegeben.

```php
$settings = [
    'strict' => true,
    'sp' => [/* … */],
    'idp' => [/* … */],
    'security' => [
        // Antworten und Assertions des IdP müssen signiert sein
        'wantMessagesSigned' => true,
        'wantAssertionsSigned' => true,
        // Anfragen dieser Website signieren, benötigt x509cert und privateKey unter 'sp'
        'authnRequestsSigned' => true,
        'logoutRequestSigned' => true,
        'logoutResponseSigned' => true,
        'signatureAlgorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
        'digestAlgorithm' => 'http://www.w3.org/2001/04/xmlenc#sha256',
    ],
];
```

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `wantMessagesSigned` | `false` | Antworten des IdP ohne Signatur werden abgelehnt |
| `wantAssertionsSigned` | `false` | Assertions ohne Signatur werden abgelehnt |
| `wantAssertionsEncrypted` | `false` | Assertions müssen verschlüsselt sein |
| `wantNameId` | `true` | Die Antwort muss eine NameID enthalten |
| `wantNameIdEncrypted` | `false` | Die NameID muss verschlüsselt sein |
| `authnRequestsSigned` | `false` | Anmeldeanfragen an den IdP werden signiert |
| `logoutRequestSigned` | `false` | Abmeldeanfragen werden signiert |
| `logoutResponseSigned` | `false` | Abmeldeantworten werden signiert |
| `nameIdEncrypted` | `false` | Die NameID in Abmeldeanfragen wird verschlüsselt |
| `signMetadata` | `false` | Die eigenen Metadaten werden signiert |
| `requestedAuthnContext` | `true` | Verlangter Anmeldekontext, `false` schaltet die Vorgabe ab |
| `wantXMLValidation` | `true` | Antworten werden gegen das XML-Schema geprüft |
| `rejectUnsolicitedResponsesWithInResponseTo` | `false` | Antworten auf nicht gestellte Anfragen werden abgelehnt |
| `signatureAlgorithm` | RSA-SHA256 | Verfahren für Signaturen |
| `digestAlgorithm` | SHA256 | Verfahren für Prüfsummen |

`wantMessagesSigned`, `wantAssertionsSigned` und `wantNameId` greifen nur mit `'strict' => true`. Alle Schlüssel mit Erläuterung stehen in der `advanced_settings_example.php` der Bibliothek.

### Metadaten des Identityproviders

Beim Aufruf der Login-Seite ruft YCom die Metadaten des IdP ab und ergänzt damit die Angaben unter `idp`. Die Adresse steht in `idp.metadataUrl`; fehlt der Schlüssel, wird `idp.entityId` verwendet. Abgerufen wird nur, wenn dort eine http(s)-Adresse steht. Mit `'metadataUrl' => ''` unterbleibt der Abruf, dann müssen alle Angaben unter `idp` vollständig in der `saml.php` stehen.

Sofern die automatische E-Mail Erkennung nicht klappt, oder/und man eigene Felder bei der Usergenerierung festlegen will, folgendes am besten in die `addons/project/boot.php` legen und anpassen.

```php
rex_extension::register('YCOM_AUTH_SAML_MATCHING', function (rex_extension_point $ep) {

    $data = $ep->getSubject();
    $params = $ep->getParams();
    $Userdata = $params['Userdata'];

    echo '<p>Hier auslesen welche Parameter übergeben werden und eventuell übernehmen/auswerten</p>';
    echo '<p>Danach diesen Block löschen</p>';
    echo '<p>Das hier ist bereits erkannt worden</p>';
    dump($data);
    echo '<p>Das hier kam über die SAML Schnittstelle</p>';
    dump($Userdata);

    exit;

    // z.B.
    $emailKey = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress';
    $givennameKey = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname';
    $surnameKey = 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname';

    $data['email'] = @$Userdata[$emailKey][0];

    // Userdatensatz mit gewünschten Einstellungen anreichern.
    $data['termsofuse_accepted'] = 1;
    $data['login_tries'] = 0;

    return $data;

});
```

## CAS

## OAuth2

## Allgemeines

### Programmatisches Einloggen an der Authentifizierung vorbei

Hat man einen eigenen Authentifizierungsmechanismus implementiert, so genügt es, den gewünschten YCom-User über dessen ID einzuloggen:

```php
$user = rex_ycom_auth::loginWithParams(['login' => $user_id])
```

### Loginseite

Sofern man die externe Authentifikation nicht nutzt, wird die Loginseite meistens so eingestellt, dass nur nicht eingeloggte User diese sehen können. Das ist hier nicht zu empfehlen, da man sich nicht einloggen kann, wenn man über den IdentityProvider zur REDAXO Community kommt und bereits eingeloggt ist. Deswegen sollte die Loginseite verfühgbar, aber nicht sichtbar in der Navigation sein, wenn man eingeloggt ist.

