---
title: Kanäle
order: 20
routes:
  - civicrm/admin/setting/herald
  - civicrm/admin/herald
---

# Kanäle

Ein Kanal ist ein benannter, konfigurierter Weg, eine Nachricht zuzustellen: ein Telegram-Bot, ein Slack-Webhook, ein ntfy-Server, eine Pushover-App, ein E-Mail-Absender oder CiviCRM-Aktivitäten. Aktionen, Themen und API-Aufrufe nennen den Kanal, zum Beispiel `ops_bot`, nie ein Token. Eine Site kann mehrere Kanäle desselben Typs haben, etwa zwei Telegram-Bots.

| Typ | Ziel | Der Kanal enthält |
|---|---|---|
| `telegram` | Einen Telegram-Chat oder eine Gruppe, über einen Bot | Bot-Token |
| `webhook` | Einen HTTP-Endpunkt wie Slack, Discord, Mattermost oder einen eigenen | Header und Token für seine URL |
| `ntfy` | Ein ntfy-Topic auf ntfy.sh oder einem eigenen Server | Server und Token |
| `pushover` | Pushover-Benutzer:innen oder -Gruppen | App-Token |
| `email` | Eine E-Mail-Adresse, über den ausgehenden Mailversand von CiviCRM | Absenderadresse |
| `activity` | Eine zugewiesene CiviCRM-Aktivität | Nichts |

[![Video (englisch), Teil 6 von 6: Einrichtung und Betrieb](images/video/herald-6-setup-and-operations.png)](https://civico-media.s3.de.io.cloud.ovh.net/herald/herald-6-setup-and-operations.mp4)

## Einen Kanal konfigurieren

Administrieren » Herald » Kanäle listet die Kanäle mit ihrem Typ und mit den Stellen, die sie verwenden. „Kanal hinzufügen“ fragt nach:

- dem Typ, der sich später nicht mehr ändern lässt;
- dem Namen, den Aktionen, Themen und Aufrufe verwenden: Kleinbuchstaben, Ziffern und `_`, beginnend mit einem Buchstaben. Auch er lässt sich später nicht mehr ändern;
- einem Titel für Listen und Formulare;
- ob der Kanal aktiv ist. Sendungen über einen inaktiven Kanal schlagen fehl;
- ob Kontakte ihn als eigenen Kanal wählen dürfen. Nur Kanäle der Typen telegram, webhook, ntfy, pushover und email lassen sich Kontakten anbieten, siehe [Abonnements](delivery.md#abonnements);
- den Kontofeldern des Typs, etwa dem Bot-Token;
- Standardwerten für die Zustellfelder, etwa einer Chat-ID oder einem E-Mail-Betreff. Ein Betreff, den eine Vorlage oder ein Digest erzeugt, ersetzt den Standardbetreff. Lässt eine Zustellung ein Feld leer, gilt der Standardwert des Kanals. Standard-Empfänger wie eine Chat-ID oder eine Cc-Adresse gelten nur für direkte Zustellung; Abonnenten, Gruppenmitglieder und jede Adresse einer Adressliste bekommen eine eigene Nachricht.

Tokens, Schlüssel und Header werden verschlüsselt gespeichert, mit dem Credential-Schlüssel von CiviCRM. Die Seite und `Herald.getChannels` zeigen sie nie an, nur ob einer gesetzt ist. Bleibt ein geheimes Feld beim Speichern leer, behält herald den gespeicherten Wert; das Kästchen „Gespeicherten Wert von … entfernen“ löscht ihn, sofern Sie keinen neuen Wert in das Feld eintragen. `cv api4 System.rotateKey tag=CRED` verschlüsselt sie zusammen mit den Zugangsdaten von CiviCRM selbst unter dem neuesten Credential-Schlüssel neu.

Eine neue Installation hat einen Kanal, `email`. Die Einstellung „E-Mail-Kanal für Kontakte“ auf der Einstellungsseite nennt den E-Mail-Kanal, der an Kontakte ohne eigenen Kanal sendet.

Mit cv:

```bash
cv api4 Herald.saveChannel name=ops_bot isNew=1 \
  'channel={"type":"telegram","label":"Ops bot","config":{"bot_token":"<bot-token>","chat_id":"-100123"}}'
cv api4 Herald.getChannels
cv api4 Herald.deleteChannel name=ops_bot
```

Ein Kanal, den ein Thema, eine Regelaktion, ein geplanter Job, eine wartende oder geparkte Meldung oder die Einstellung „E-Mail-Kanal für Kontakte“ noch nennt, lässt sich nicht löschen. Die Fehlermeldung listet sie auf. Kontakte, die einen gelöschten Kanal als ihren gewählt haben, werden bei Zustellungen an Abonnenten übersprungen und erhalten bei Zustellungen an Gruppen E-Mail, bis sie einen anderen wählen; die Rückfrage nennt ihre Zahl.

![Die Liste der Kanäle](images/de/channels.png)

![Einen E-Mail-Kanal anlegen](images/de/channel-form.png)

### Kontofelder und Zustellfelder

Jeder Typ hat zwei Arten von Schlüsseln. Kontofelder wie `bot_token` oder `ntfy_server` gehören nur zum Kanal. Eine Zustellung, die eines setzt, schlägt fehl: Ein Thema oder eine Regelaktion wird nicht gespeichert („… gehören zum Kanal, nicht zu einer Zustellung; tragen Sie sie unter Kanäle ein.“), ein Aufruf scheitert mit „… belong to the channel configuration, not to a delivery“. Zustellfelder wie `chat_id` oder `ntfy_priority` lassen sich am Kanal als Standard und an jeder Zustellung setzen. Wo eine Zustellung sie setzt, hängt vom Aufrufer ab:

- Eine CiviRules-Aktion zeigt die Zustellfelder des Typs des gewählten Kanals: die Empfänger im Formular, die Darstellungsfelder unter „Erweitert“. Ein leeres Feld oder ein Ja/Nein-Feld auf „- Vorgabe des Kanals -“ behält den Wert des Kanals; eine gewählte 0 oder „Nein“ überschreibt ihn.
- Ein Thema nimmt sie in seinem Eintrag auf.
- `Herald.send` nimmt sie in `config` entgegen.

So listen Sie die Schlüssel jedes Typs auf, mit Bezeichnungen, Typen und der Angabe, ob sie zum Konto gehören:

```bash
cv api4 Herald.getChannelTypes type=ntfy
```

`Herald.send` reicht unbekannte Schlüssel unverändert durch und führt sie im Ergebnis unter `unknown_config_keys` auf. Ein Tippfehler zeigt sich dort und hält die Zustellung nicht auf.

`Herald.send` nimmt außerdem einen Betreff und ein Format entgegen, die für jeden Kanal funktionieren. herald setzt den Betreff als E-Mail-Betreff, ntfy-Titel, Pushover-Titel oder Betreff der Aktivität ein. Das Format, text oder html, setzt herald als Format der E-Mail und der Aktivität ein. Kanäle ohne ein solches Feld ignorieren beides. Aktionen und Themen kennen `subject` und `format` nicht und verwenden die eigenen Schlüssel des Kanals, etwa `email_subject`.

## Nachrichtenformat

Jede Nachricht beginnt als HTML. Vorlagen werden zu HTML gerendert, und eine als Klartext gesendete Nachricht wird zuerst in HTML umgewandelt und dabei maskiert. Ein Kanal, der kein HTML anzeigen kann, erhält den Klartext der Nachricht, nie das rohe Markup.

Klartext erhalten:

- Telegram ohne den Parse-Modus HTML
- die Webhook-Formate text, slack und discord
- ntfy
- Pushover, sofern `pushover_html` nicht gesetzt ist
- E-Mail und Aktivitäten im Format text

Das Webhook-Format json übergibt das HTML an den Endpunkt.

## Telegram

Legen Sie mit @BotFather einen Bot an und speichern Sie sein Token im Feld `bot_token` des Kanals. Gruppenchats haben negative IDs. Jede Person kann ihre eigene Chat-ID über @userinfobot herausfinden.

| Schlüssel | Bedeutung |
|---|---|
| `bot_token` | Konto: das Token des Bots. Pflicht. |
| `chat_id` | Empfangender Chat oder empfangende Gruppe. Ohne Angabe gilt der Standardwert des Kanals. |
| `parse_mode` | `HTML` ist der Standard. `MarkdownV2` und `text` (Klartext) sind die Alternativen. |
| `disable_notification` | Ohne Ton zustellen. |
| `disable_web_page_preview` | Keine Link-Vorschauen anzeigen. |

Mit HTML zeigt Telegram die Formatierung der Vorlage. Mit `text` erhält es den Klartext. Mit MarkdownV2 erhält es den Klartext, in dem jedes reservierte Zeichen maskiert ist, sodass keine Formatierung übrig bleibt.

Telegram lehnt Nachrichten mit mehr als 4096 Zeichen ab. herald kürzt eine längere Nachricht an einem Absatzumbruch, schließt offene HTML-Tags und fügt eine Zeile an, die angibt, wie lang die vollständige Nachricht war. Eine MarkdownV2-Nachricht kann trotzdem mitten in ihrer eigenen Formatierung abgeschnitten werden, und Telegram lehnt sie dann ab.

### Wenn aus einer Gruppe eine Supergruppe wird

Telegram gibt einer Gruppe eine neue Chat-ID, wenn es sie in eine Supergruppe umwandelt. Sendungen an die alte ID schlagen dann mit dem Fehler `400 group chat was upgraded to a supergroup chat` fehl. Die neue ID steht im Fehlertext unter `parameters.migrate_to_chat_id`.

Ersetzen Sie die alte ID überall, wo sie gespeichert ist:

1. Im Standard-Chat des Kanals, unter Administrieren » Herald » Kanäle, und in jedem Eintrag von `herald_topics`.
2. In jeder CiviRules-Aktion, die sie nennt. Bearbeiten Sie diese Aktionen in den CiviRules-Formularen. CiviRules speichert Aktionsparameter als serialisiertes PHP, und ein Textersatz per SQL beschädigt sie, weil sich die Länge der Zeichenkette ändert.
3. In wartenden Meldungen in der Tabelle `civicrm_herald_buffer`. Ihre Spalte `delivery` enthält JSON.
4. In geplanten Report-Jobs. Die Chat-ID steht in `actionParams` in den JSON-Parametern des Jobs.

Meldungen, die auf das Sammeln warten, bleiben im Puffer, bis eine Sendung gelingt. Sobald jede Kopie der ID korrigiert ist, werden sie von selbst zugestellt. Meldungen, die in der Zwischenzeit geparkt wurden, müssen Sie wieder aktivieren, siehe [Geparkte Meldungen](delivery.md#geparkte-meldungen).

## Webhook

Der Webhook-Kanal sendet eine HTTP-Anfrage an eine URL. Die URL ist ein Zustellfeld: Ein Kanal kann eine Standard-URL enthalten, und eine Aktion, ein Thema oder ein:e Abonnent:in kann eine eigene nennen.

| Schlüssel | Bedeutung |
|---|---|
| `webhook_url` | Endpunkt. Ohne Angabe gilt die Standard-URL des Kanals. |
| `webhook_method` | `POST` ist der Standard, `PUT` die Alternative. |
| `webhook_body_format` | Wie der Body aufgebaut wird, siehe unten. Der Standard ist `text`. |
| `webhook_body_key` | JSON-Schlüssel für das Format json. Der Standard ist `text`. |
| `webhook_headers` | Konto: zusätzliche Request-Header als JSON-Objekt, das Namen auf Text oder Zahlen abbildet. Alles andere lässt das Speichern scheitern. |
| `webhook_auth_token` | Konto: wird als Bearer-Token im Authorization-Header gesendet. Ein Authorization-Header in `webhook_headers` hat Vorrang. |

Die Body-Formate:

| Format | Request-Body |
|---|---|
| `text` | Der Klartext der Nachricht |
| `json` | `{"text": "<the HTML message>"}` oder Ihr eigener Schlüssel aus `webhook_body_key` |
| `slack` | `{"text": "<the plain text>"}`, wobei die Zeichen & < > so maskiert sind, wie Slack es erwartet |
| `discord` | `{"content": "<the plain text>"}` |

Ein Slack-Incoming-Webhook als Kanal:

```bash
cv api4 Herald.saveChannel name=slack isNew=1 \
  'channel={"type":"webhook","label":"Slack #ops","config":{"webhook_url":"https://hooks.slack.com/services/T0/B0/secret","webhook_body_format":"slack"}}'
```

Header und Token gehören zur Standard-URL des Kanals. herald sendet sie nur, wenn die Zustellung diese URL verwendet. Eine Zustellung, die eine andere URL nennt, etwa die eigene eines Kontakts, erhält sie nie.

herald prüft jede URL vor dem Senden:

- Sie muss http oder https verwenden und darf weder Benutzername noch Passwort enthalten.
- Standardmäßig darf sie nicht auf eine private, reservierte, link-lokale oder Cloud-Metadaten-Adresse auflösen.
- Anfragen folgen keinen Weiterleitungen, geben Sie also die endgültige URL an.
- Ohne Liste erlaubter Hosts verbinden sich Anfragen direkt mit der geprüften Adresse und umgehen jeden HTTP-Proxy; ein Server, der das Internet nur über einen Proxy erreicht, kann diese Webhooks daher nicht senden.

Um die Zustellung auf bekannte Dienste zu beschränken, tragen Sie deren Hostnamen unter Administrieren » Herald » Erlaubte Webhook-Hosts ein, einen pro Zeile. Beim Speichern werden ungültige Hostnamen und alle Einträge mit `https://`, einem Pfad oder einem Port abgelehnt. Mit cv setzen Sie `herald_webhook_allowed_hosts`, zum Beispiel `["hooks.slack.com"]`. Subdomains eines eingetragenen Hosts sind ebenfalls erlaubt. Sobald die Liste Einträge enthält, erreicht herald nur noch diese Hosts, und sie dürfen auch auf interne Adressen auflösen.

![Die erlaubten Hosts für Webhooks](images/de/hosts.png)

## ntfy

Der Server ist ein Kontofeld und standardmäßig `https://ntfy.sh`. Das Token ist nur für geschützte Topics nötig und wird als Bearer-Token gesendet. herald prüft den Server nicht gegen die Liste der Webhook-Hosts: Ihn setzt ein Admin, und ein selbst betriebenes ntfy läuft oft unter einer internen Adresse.

| Schlüssel | Bedeutung |
|---|---|
| `ntfy_server` | Konto: der Server. |
| `ntfy_token` | Konto: Zugriffstoken für geschützte Topics. |
| `ntfy_topic` | Erlaubt sind 1–64 Zeichen aus A–Z, a–z, 0–9, Bindestrich und Unterstrich. Ohne Angabe gilt der Standardwert des Kanals. |
| `ntfy_title` | Titel der Benachrichtigung. Ohne ihn der Betreff der Vorlage oder des Reports. |
| `ntfy_priority` | 1 für die niedrigste bis 5 für die höchste Priorität, oder einer der Prioritätsnamen von ntfy. |
| `ntfy_tags` | Kommagetrennte Tags. Emoji-Tag-Namen erscheinen als Emoji. |
| `ntfy_click` | URL, die sich beim Antippen der Benachrichtigung öffnet. |
| `ntfy_markdown` | Lässt ntfy den Body als Markdown darstellen. |

Der Body ist der Klartext der Nachricht. Titel, Priorität, Tags und die Klick-URL werden als ntfy-Header übertragen.

## Pushover

Legen Sie das App-Token auf pushover.net an und speichern Sie es im Kanal.

| Schlüssel | Bedeutung |
|---|---|
| `pushover_app_token` | Konto: das App-Token. Pflicht. |
| `pushover_user_key` | Benutzer- oder Gruppenschlüssel. Ohne Angabe gilt der Standardwert des Kanals. |
| `pushover_title` | Titel der Benachrichtigung. Ohne ihn der Betreff der Vorlage oder des Reports. |
| `pushover_priority` | Von -2 für lautlos bis 2 für Notfall. |
| `pushover_retry` | Nur bei Notfall: Sekunden zwischen den Wiederholungen. Der Standard ist 60, das Minimum 30. |
| `pushover_expire` | Nur bei Notfall: Sekunden, bis die Wiederholungen enden. Der Standard ist 3600, das Maximum 10800. |
| `pushover_sound` | Ein Klangname aus der [Pushover-Klangliste](https://pushover.net/api#sounds). |
| `pushover_url` | Ein Link, der unter der Nachricht erscheint. |
| `pushover_url_title` | Die Beschriftung dieses Links. |
| `pushover_html` | Die HTML-Nachricht statt des Klartexts senden. Pushover unterstützt eine kleine Teilmenge von HTML. |

Pushover verlangt für Notfallnachrichten retry und expire. herald setzt die Standardwerte ein, wenn Sie sie weglassen, und setzt Werte außerhalb der Grenzen auf die nächstliegende Grenze.

## E-Mail

Der E-Mail-Kanal sendet über den ausgehenden Mailversand von CiviCRM. Ihre SMTP-Einstellungen, die Mail-Protokollierung und eine etwaige Umleitung für die Entwicklung gelten also.

Die Absenderadresse ist ein Kontofeld und hat die Form `Name <address>`. Ist sie leer, verwendet herald die Standard-Absenderadresse der Site. Mehrere E-Mail-Kanäle können mit unterschiedlichen Absenderadressen senden.

| Schlüssel | Bedeutung |
|---|---|
| `email_from` | Konto: die Absenderadresse. |
| `email_to` | Empfängeradresse. Ohne Angabe gilt der Standardwert des Kanals. |
| `email_to_name` | Anzeigename zur Empfängeradresse. |
| `email_subject` | Betreff. Ohne ihn verwenden Aktionen und Themen den Betreff der Vorlage. Reports verwenden immer ihren eigenen. Der letzte Ersatz ist „Notification“. |
| `email_format` | `html` ist der Standard und erhält die Zeilenumbrüche der Vorlage. `text` sendet Klartext. |
| `email_cc` | Kommagetrennte CC-Adressen. |
| `email_bcc` | Kommagetrennte BCC-Adressen. |

Eine Sammelnachricht erhält die Kopfzeile mit der Anzahl als Betreff, zum Beispiel „📬 7 Meldungen, gesamt 385,00 € (gesammelt über 5 min)“. Wenn herald an Kontakte statt an feste Adressen sendet, verwendet es die eigene Adresse jedes Kontakts und überspringt Kontakte mit dem Vermerk „Do not email“ (keine E-Mails). Siehe [Zustellmodi](delivery.md#zustellmodi).

## Aktivität

Der Aktivitätskanal legt eine Benachrichtigung in CiviCRM als Aktivität an und weist sie einem Kontakt zu. Er braucht weder einen externen Dienst noch Kontofelder.

| Schlüssel | Bedeutung |
|---|---|
| `activity_assignee_contact_id` | Zugewiesener Kontakt. Pflicht, außer die externe Kennung ist gesetzt. |
| `activity_assignee_external_identifier` | Zugewiesener Kontakt über seine externe Kennung, für einen Kontakt, dessen ID von Site zu Site verschieden ist. Gilt nur, wenn keine Kontakt-ID gesetzt ist. Der Versand scheitert, wenn kein Kontakt außerhalb des Papierkorbs sie hat. |
| `activity_source_contact_id` | Der Kontakt unter „Added by“ (hinzugefügt von). Standard ist der zugewiesene Kontakt. |
| `activity_target_contact_id` | Der Kontakt, um den es in der Aktivität geht. Optional. |
| `activity_type` | Name des Aktivitätstyps. Der Standard `herald_notification` wird mit herald ausgeliefert. |
| `activity_status` | Name des Aktivitätsstatus. Der Standard ist `Scheduled`. |
| `activity_subject` | Betreff. Ohne ihn der Betreff der Vorlage oder des Reports, sonst der Anfang der Nachricht, bis zu 255 Zeichen. |
| `activity_format` | `html` ist der Standard, `text` die Alternative. |

Typ und Status sind Optionsnamen, keine Zahlen, und müssen auf der Site aktiv sein.

## Testnachricht

Die Seite Administrieren » Herald » Testnachricht sendet eine echte Nachricht. „Einen Kanal“ sendet über einen konfigurierten Kanal, mit dem Ziel und den Optionen, die Sie auf der Seite eintragen. Leere Felder übernehmen die Standardwerte des Kanals. „Ein Thema“ veröffentlicht die Nachricht in einem Thema, wie eine echte Meldung. Beide senden sofort, unabhängig vom Sammelfenster, damit ein Zustellfehler auf der Seite erscheint.

Eingabefehler listet die Seite auf. Einen Zustellfehler des Kanals selbst sehen Benutzer:innen mit der Berechtigung „view debug output“ vollständig. Alle anderen sehen eine Fehler-ID, unter der das CiviCRM-Protokoll die Fehlermeldung enthält.

Mit cv tun `Herald.send` und `Herald.publish` dasselbe. `aggregateMinutes=0` sendet sofort; ohne die Angabe wartet die Nachricht das [Sammelfenster](delivery.md#sammelnachrichten) ab, und das Ergebnis meldet `buffered`:

```bash
cv api4 Herald.send channel=ntfy message='herald works' config='{"ntfy_topic": "my-topic"}' aggregateMinutes=0
cv api4 Herald.send channel=telegram message='<b>herald works</b>' aggregateMinutes=0
cv api4 Herald.publish topic=ops message='herald works' aggregateMinutes=0
```

Die Seite Administrieren » Herald » Vorlagenvorschau rendert eine herald-Vorlage mit Beispielwerten als JSON-Objekt und sendet nichts, wie `Herald.renderTemplate`.

![Eine Testnachricht an die Abonnent:innen eines Themas](images/de/test.png)

![Eine Vorlage mit Beispielwerten](images/de/preview.png)

## Fehler

Diese Konfigurationsfehler melden die Kanäle. Bei einer direkten Zustellung erreichen sie den Aufrufer, also das API-Ergebnis oder das CiviRules-Protokoll. Bei gesammelten Zustellungen werden sie bei der wartenden Meldung gespeichert, siehe [Geparkte Meldungen](delivery.md#geparkte-meldungen).

| Fehler | Abhilfe |
|---|---|
| there is no channel "…" | Die Zustellung nennt einen Kanal, den es nicht gibt. Prüfen Sie den Namen unter Administrieren » Herald » Kanäle. |
| the channel "…" is switched off | Aktivieren Sie den Kanal oder nennen Sie einen anderen. |
| the delivery names no channel | Wählen Sie einen Kanal an der Aktion, am Thema oder im Aufruf. |
| the topic "…" names no channel | Geben Sie dem Thema oder dem Thema default einen Kanal. |
| … belong to the channel configuration, not to a delivery | Verschieben Sie den Schlüssel, etwa `bot_token`, von der Aktion, dem Thema oder dem Aufruf in den Kanal. |
| the Telegram channel has no bot_token | Setzen Sie das Bot-Token am Kanal. |
| no chat_id, neither on the delivery nor on the channel | Setzen Sie eine Chat-ID an der Aktion oder einen Standard-Chat am Kanal. |
| Telegram API returned HTTP 400 | Der Fehlertext nennt den Grund. Die üblichen Ursachen sind eine falsche Chat-ID, ein Bot, der nicht im Chat ist, und die [Umwandlung in eine Supergruppe](#wenn-aus-einer-gruppe-eine-supergruppe-wird). |
| no webhook_url, neither on the delivery nor on the channel | Setzen Sie eine URL an der Aktion oder eine Standard-URL am Kanal. |
| webhook host is not in herald_webhook_allowed_hosts | Ergänzen Sie den Host in der Liste oder verwenden Sie eine erlaubte URL. |
| webhook host resolves to a disallowed address | Die URL zeigt auf eine private oder interne Adresse. Tragen Sie den Host in `herald_webhook_allowed_hosts` ein, wenn das so gewollt ist. |
| webhook URL must use http or https | Korrigieren Sie die URL. |
| webhook URL must not contain credentials | Entfernen Sie Benutzername und Passwort aus der URL. Verwenden Sie stattdessen `webhook_auth_token` oder `webhook_headers`. |
| webhook_headers must map header names to text or numbers | Schreiben Sie die Header als JSON-Objekt aus Namen und Werten, zum Beispiel `{"X-Source": "civicrm"}`. `true`, `false`, `null`, Listen und verschachtelte Objekte sind keine Header-Werte. |
| could not resolve webhook host | Prüfen Sie den Hostnamen und das DNS des Servers. |
| no ntfy_topic, neither on the delivery nor on the channel | Setzen Sie ein ntfy-Topic an der Aktion oder ein Standard-Topic am Kanal. |
| the Pushover channel has no pushover_app_token | Setzen Sie das App-Token am Kanal. |
| no pushover_user_key, neither on the delivery nor on the channel | Setzen Sie einen Schlüssel an der Aktion oder einen Standardschlüssel am Kanal. |
| no email_to, neither on the delivery nor on the channel | Setzen Sie eine Empfängeradresse an der Aktion oder einen Standardwert am Kanal. |
| address lists go through an email channel | Der Zustellmodus „Adressliste“ braucht einen Kanal vom Typ email. |
| email delivery failed | Der Mailversand von CiviCRM hat die Nachricht abgelehnt. Prüfen Sie die Einstellungen für ausgehende Mails. |
| activity channel requires activity_assignee_contact_id or activity_assignee_external_identifier | Setzen Sie einen zugewiesenen Kontakt. |
| no contact outside the trash has the external identifier | Legen Sie den Kontakt an oder korrigieren Sie die Kennung. |
| activity channel option does not exist | Der Name des Aktivitätstyps oder -status ist falsch oder deaktiviert. |
| activity_format must be "html" or "text" | Korrigieren Sie das Format. |
| Channel "…" is not registered | Der Typ des Kanals ist nicht mehr verfügbar, zum Beispiel weil Code entfernt wurde. |

## Einen Kanaltyp hinzufügen

Kanaltypen sind Teil des Codes von herald. Implementieren Sie `Civi\Herald\Channel\ChannelInterface` und registrieren Sie die Klasse in `ChannelRegistry::default()`.

`getConfigSchema()` deklariert die Schlüssel des Typs und kennzeichnet jeden als Kontofeld (`scope: channel`), als Geheimnis, als Ziel oder als an einen anderen Schlüssel gebunden (`bound_to`). `Herald.getChannelTypes` listet sie auf; die Kanalseite, die Aktionsformulare und `Herald.send` bauen auf dieser Liste auf. `getSemanticFields()` bildet den gemeinsamen Betreff und das Format auf die Schlüssel des Typs ab, sodass Aufrufer sie nicht fest einprogrammieren müssen.
