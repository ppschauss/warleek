=== Warleek Core ===
Contributors: warleek
Tags: guides, gaming, steam, patch notes
Requires at least: 6.6
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 2.46.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Funktionskern und Installer der Warleek-Guide-Seite: Guides mit Themenfilter, Patch Notes von Steam, Partner-Verwaltung, eigene Blöcke – plus Klick-Installer für alle Inhalte.

== Description ==

Warleek Core enthält alles Funktionale der Website warleek.de:

* Inhaltstypen **Guides** und **Patch Notes** samt Themen-Taxonomie
* **Steam-Sync**: holt die offiziellen WARDOGS-Ankündigungen stündlich, wandelt Steam-BBCode in saubere Blöcke um und lädt enthaltene Bilder in die eigene Mediathek (kein Request an Valve beim Besucher)
* **Optionsseite** für Discord, WhatsApp, Telegram, Clan-Tag, Social-Profile und Steam-AppID
* **Eigene Blöcke**: Chat-Buttons, neueste Patch Notes, Guides-Raster
* **SEO-Metas**: Dublin Core, Open Graph, Twitter Cards, Organization-Schema – tritt automatisch zurück, sobald Rank Math eingerichtet ist
* **Deutsche Patch Notes**: Übersetzung und Kurzfassung über die Claude-API (serverseitig; es werden nur die öffentlichen Ankündigungstexte übertragen, keine Besucherdaten)
* **Datenschutz**: keine Emoji-Skripte, kein oEmbed, kein XML-RPC, keine Kommentare, keine externen Requests im Browser
* **Guide-Import**: Markdown-Dateien oder ZIPs per Backend-Formular oder WP-CLI einspielen – mit Trockenlauf, Bildern aus dem Archiv und Themenerkennung aus den Stichwörtern
* **Installer**: legt Seiten, Guides, Partner, Menüs, Startseite, Logo und Favicon an, zieht alte Seiten zurück und installiert Rank Math – wiederholbar, ohne Doppelte anzulegen

== Installation ==

1. Plugin hochladen und aktivieren.
2. Theme *Warleek* aktivieren (Design → Themes).
3. Menü **Warleek → Installation** öffnen und auf *Komplett installieren* klicken.
4. Unter **Warleek → Einstellungen** die Chat-Links eintragen.

Per WP-CLI: `wp warleek install`, `wp warleek status`, `wp warleek sync-patchnotes`, `wp warleek translate-patchnotes`, `wp warleek import-guides <pfad>`.

== Frequently Asked Questions ==

= Überschreibt ein zweiter Durchlauf meine Texte? =
Nein. Standardmäßig werden vorhandene Seiten anhand ihres Permalinks aktualisiert, aber nicht ersetzt. Nur mit der Option *Inhalte überschreiben* bzw. `--force` werden die mitgelieferten Texte erneut eingespielt.

= Was passiert, wenn Steam nicht erreichbar ist? =
Bestehende Patch Notes bleiben unverändert, im Backend erscheint ein Hinweis, und der stündliche Cron versucht es erneut.

= Brauche ich Rank Math? =
Nein. Ohne SEO-Plugin liefert Warleek Core Titles, Descriptions, Open Graph und Dublin Core selbst.

== Changelog ==

= 2.46.0 =
* **Fernausloesung: Veroeffentlichen reicht.** Neuer Endpunkt `POST /wp-json/warleek/v1/deploy`. Der Build-Rechner ruft die Seite nach jeder Veroeffentlichung an, die Seite holt sich Update und Inhalte selbst. Kein ZIP, kein Klick, keine Wartezeit auf den naechsten Update-Lauf. Einrichtung: *Warleek -> Installation -> Fernausloesung*, Anleitung in README-Deploy.md.
* Automatisch laufen nur unschaedliche Schritte und **nie mit „Inhalte ueberschreiben"**: Bilder, Seiten, Guides, Datenbank, Partner, Autoren, Navigation, Blog. **„Alte Seiten zurueckziehen" laeuft nie automatisch** – der Schritt loescht und leitet um und bleibt Handarbeit.
* Der Schluessel wird nie im Klartext gespeichert. Konstante `WARLEEK_DEPLOY_KEY` in der wp-config.php hat Vorrang, sonst liegt in der Datenbank nur ein Hash. Das Backend zeigt ihn genau einmal.
* Ein Lauf arbeitet in mehreren Aufrufen: Nach dem Selbst-Update liegt neuer Code auf der Platte, waehrend im Speicher noch der alte laeuft – der Lauf endet dort und wird fortgesetzt. Ebenso bei 20 Sekunden Zeitbudget, damit Shared Hosting nicht mitten im Schritt abbricht.
* Neu auf der Kommandozeile: `wp warleek deploy` macht dasselbe direkt auf dem Server.
* Neu im Backend: Abschnitt „Fernausloesung" auf der Installationsseite mit Schluesselverwaltung und den letzten acht Laeufen samt Fehlern.
* Neu im Repository: `bin/deploy-ausloesen.sh` (von `bin/release.sh --publish` aufgerufen) und `.github/workflows/deploy.yml` als zweite Leitung.

= 2.45.0 =
* **Sechs Beitraege zum Ausblick auf 2027.** BULKHEAD hat am 10.12.2026 ein Video zu den Plaenen fuer 2027 veroeffentlicht: doppelt so viele Waffen, neue Fahrzeuge einschliesslich Jets, ein Nachtmodus und eine neue Karte. Ein grosser Beitrag arbeitet das Ganze ab, fuenf kleinere gehen in die Tiefe (Nachtmodus, Jets, Waffen, Karte, Content-Flaute vor Season 4). Alle sofort veroeffentlicht, neue Kategorie „neuigkeiten".
* **19 Standbilder aus dem Video.** Von 143 Sekunden sind 37 reine Bildstrecke ohne ein Wort – dort steht das Meiste. Belege im Bild: Nachtsicht mit ueberstrahlendem Rotpunktvisier, zwei Jets mit Cockpit-Anzeige „GEAR UP / THR 100%", ein Referenzblatt mit der Ueberschrift „SCAR-L MK 16 MOD 0", ein Kartenentwurf mit Begrenzungsring.
* Neues Werkzeug `bin/video-standbild.py` bringt Einzelbilder aus einem Video ins Hausformat (1024x576 WebP).
* **Neuer Kopfblock-Schluessel `bildquelle:`** – gilt fuer Titelbild und Textbilder derselben Datei und landet als Credit am Medium. Fremdes Material braucht einen Nachweis unter dem Bild.
* **Z20 Lakota [Miniguns] kostet jetzt $12.000** statt $15.000 (Patch 0.3.3 vom 10.12.2026). Da die Preise ueber Platzhalter aufgeloest werden, aendert sich die Zahl in allen Texten mit, und der Eintrag bekommt das Siegel „Zuletzt korrigiert am".
* Die Fehlermeldung fuer fehlende Textbilder nannte immer `content-src/guides/img/`, auch wenn der Blog gebaut wurde.

= 2.44.0 =
* **13 neue Bilder, 11 davon für die Munition.** Freigestellte Spielsymbole – Munitionsschachteln für alle elf Kaliber, dazu Pilotenhelm und Panzerhaube. Damit sinkt die Zahl der Einträge ohne Bild von 27 auf 16; für die restlichen 16 hat auch keine uns bekannte Quelle eines.
* Die Bilddateien stammen von wardogshub.uk, deren Betreiber der Nutzung zugestimmt haben, solange wir die Seite nicht nachbauen. Credit-Zeile: „Spielinterne Darstellung · © BULKHEAD / Team17 · Bilddatei von wardogshub.uk, mit Erlaubnis der Betreiber." Neues Werkzeug `bin/item-bild-einpassen.py` bringt freigestellte Symbole ins Hausformat (1024×576 auf der Flächenfarbe des Themes).
* Die Bilder der UH-1Y heißen jetzt nach dem Z20 Lakota – sonst hätten die beiden umbenannten Einträge dauerhaft nur das Gruppenbild bekommen.
* **Alle elf Munitionskaliber haben jetzt einen Preis** (je Schachtel, $10 bis $250). Bei 12 Gauge trägt nicht das Kaliber den Preis, sondern die Sorten: Buckshot $60, Rifled Slug $200.
* **Zwei Einträge, die uns gefehlt haben:** Pilotenhelm ($6.400) und Panzerhaube ($5.000). Beide belegen den Helm-Platz, beide ohne belegte Schutzwirkung – das steht so auch in ihren Texten.
* **Preisabgleich gegen wardogshub.uk: 125 Einträge zugeordnet, null Abweichungen.** Die Preise dieser Datenbank sind damit unabhängig bestätigt. Offene Freischaltwerte: 10 statt 22; offene Pflichtfelder: 1 statt 5. Startausrüstung ohne Preis gilt nicht mehr als Lücke – sie ist kostenlos, und wardogshub führt sie mit $0.

= 2.43.0 =
* **Das Kategoriebild ist keine Rückfallebene mehr.** Die `item-typ-*`-Bilder sind Stimmungsbilder: `item-typ-munition` zeigt ein gurtgefüttertes Maschinengewehr und stand damit auf allen elf Kalibern, auch auf `.45 Colt` – einer Revolverpatrone. `item-typ-wurfwaffe` zeigt eine aufgerissene Gebäudefassade und stand auf der Blendgranate, die nichts aufreißt. Betroffen waren 27 Einträge.
* Wo kein eigenes und kein Gruppenbild da ist, zeigt die Karte jetzt einen schlichten Platzhalter mit der Kategorie. Ein zuvor gesetztes Kategoriebild wird beim Einspielen entfernt – ein von Hand gewähltes bleibt. Die sieben Gruppenbilder bleiben ebenfalls: Sie zeigen die Klasse tatsächlich.
* **Einträge, die einen zurückgezogenen ersetzen, erscheinen sofort.** Beim Z20 Lakota hat die Weiterleitung von der alten UH-1Y-Adresse tagelang auf einen 404 gezeigt: Der neue Eintrag war für den Installer ein neuer Inhalt und landete im Veröffentlichungsplan. Wer per `retired.json` ein Weiterleitungsziel ist, überspringt die Warteschlange.
* Theme auf 2.42.0 – Stil für den Bildplatzhalter.

= 2.42.0 =
* **Der Blog ist da, mit zwölf Beiträgen bis zum 12. Januar.** Gewöhnliche WordPress-Beiträge unter `/blog/`, kein vierter Beitragstyp – datierte Texte in Kategorien sind genau das, wofür `post` gedacht ist. Der erste Beitrag erscheint sofort, die übrigen elf sind auf Dienstag und Freitag terminiert und veröffentlichen sich selbst.
* Fünf Kategorien: Einordnung, Rechnung, Community, Taktik und Hinter den Kulissen. Die Themen kommen aus Steam-Rezensionen, aus den Patch Notes und aus unserer eigenen Prüfliste – darunter „Zehn Zahlen, die niemand nachprüft“ und „Warum wir die Patch Notes nicht mehr vollständig übersetzen“.
* **Was den Blog von den Guides unterscheidet:** Ein Guide beantwortet eine Frage dauerhaft und wird gepflegt. Ein Beitrag ist ein Standpunkt zu einem Zeitpunkt – er bleibt stehen, wie er war.
* Beiträge liegen unter `/blog/<slug>/`. Ohne dieses Präfix lägen sie auf der obersten Ebene und könnten Seiten verdrängen; die eigenen Beitragstypen sind davon unberührt, sie tragen ihr eigenes Rewrite.
* `bin/guides-build.php --blog` baut sie aus `content-src/blog/*.md` – dieselbe Maschinerie wie bei den Guides, mit denselben Prüfungen.
* **Neu für alle Texte:** Der Build prüft jetzt Querverweise auf die Datenbank und jeden Werte-Platzhalter. Ein `/datenbank/<slug>/` mit Tippfehler wird sonst zum 404, ein `{preis:…}` auf einen Eintrag, den es nicht gibt, bleibt wörtlich auf der Seite stehen.
* Dritte Quelle abgeglichen (wardogshub.uk): Die Kaufpreise sind damit unabhängig bestätigt. Bei den Freischaltungen bleiben von 22 strittigen Werten zehn – zwölf Abweichungen erklären sich aus Season-2- und Season-3-Verschiebungen, die wir selbst belegt haben.
* Theme auf 2.41.0 – neue Templates `home.html` und `single-post.html`.

= 2.41.0 =
* **33 Vergleichsseiten, eine je Gruppe.** Neue Taxonomie `item-gruppe` mit eigener Seite unter `/datenbank-gruppe/<slug>/`: oben die Tabelle aller Einträge der Gruppe, darunter 223 bis 330 Wörter geschriebener Vergleich mit Empfehlung. „Wardogs Pistolen im Vergleich“ ist damit eine Seite statt fünf dünner.
* Jede Seite beginnt mit einer kurzen Antwort und sagt, **wofür man mehr bezahlt**: bei Scharfschützengewehren für Reichweite und Fehlertoleranz, nicht für Wirkung; bei Rucksäcken für Platz, den man mit Gewicht bezahlt; bei Pistolen für Wucht, die in der einen Sekunde, um die es geht, weniger zählt als die Zahl der Versuche.
* Unter jedem Datenbank-Eintrag steht jetzt „Alle X im Vergleich“ (`[warleek_item_gruppe]`), auf `/datenbank/` eine Kachelleiste aller Gruppen.
* Die Gruppentexte liegen als `content-src/items/gruppen/<slug>.md` und werden von `bin/gruppen-setzen.py` nach `content/_content/gruppen.json` gebaut – mit Prüfung jedes Platzhalters und jedes Querverweises.
* Der lange Text steht in der Term-Meta, nicht in der Term-Beschreibung: Die filtert WordPress je nach Benutzerrecht durch `wp_filter_kses` und macht aus einer Tabelle einen Absatz. Die Beschreibung trägt die Kurzfassung für Suchergebnisse.
* Theme auf 2.40.0 – neues Template `taxonomy-item-gruppe.html` und Stile für Kachelleiste und Hinweis.

= 2.40.0 =
* **Alle 198 Datenbank-Einträge haben einen geschriebenen Text und eigene Fragen.** Vorher waren es im Median 44 Wörter aus der Vorlage, jetzt 108 bis 238 Wörter je Eintrag plus mindestens eine eigene Frage hinter den drei, die aus den Feldern entstehen. Auf der Seite stehen damit rund 250 bis 400 Wörter statt 178.
* Jeder Text beantwortet eine andere Frage. Beim Operator-Rucksack steht, dass wir den Aufpreis nicht rechtfertigen können, weil keine Quelle die Fächerzahl nennt; bei Enox, Amphetamin und dem Bauradio, dass die Wirkung nicht belegt ist. Lücken mit Begründung sind mehr wert als erfundene Zahlen.
* **Preise stehen nicht mehr im Text.** `{preis}`, `{preis:slug}`, `{aufpreis:slug}` und `{titel:slug}` werden beim Ausliefern aus dem Datenblatt gelesen – ändert sich ein Wert im Backend, stimmt jeder Satz auf jeder Seite sofort. Historische Angaben („in Season 1 waren es $75“) bleiben ausgeschrieben, weil sie sich nicht mehr ändern.
* **Das `noindex` hängt an der Länge, nicht am Beitragstyp** (220 Wörter). Die Einträge kommen damit von selbst zurück in den Index, sobald sie geschrieben sind.
* **Unter dem Stand-Hinweis steht „Zuletzt korrigiert am …“**, sobald sich ein Wert geändert hat. Quelle ist der Änderungsverlauf, nicht `post_modified` – ein Tippfehler im Text ist keine Korrektur am Wert. Geänderte Werte stupsen jetzt zusätzlich `post_modified` an, damit `dateModified` und `article:modified_time` mitziehen.
* **Z20 Lakota statt UH-1Y**, die alten Adressen leiten weiter. Der Rückzug kennt dafür `typ` und `loeschen`; damit räumt er auch die neun `-2`-Dubletten weg, die in der Datenbank standen.
* Belegte Korrekturen: sechs Bauwerke nannten weiter „großer Hammer (Support 8)“ statt 14, der Wolf-110 [M2 Browning] stand mit $7.800 statt $6.800, und der im Backend angelegte Z20 Lakota [Miniguns] trug die Season-1-Werte.
* Neue Werkzeuge: `bin/item-texte-bauen.py` (Texte je Gruppe, prüft Platzhalter und Querverweise), `bin/gruppen-setzen.py` (33 Gruppen), `bin/datenbank-pruefen.py` (Prüfliste, auch gegen die veröffentlichte Seite).
* Theme auf 2.39.0 – das Siegel am Stand-Hinweis braucht das Stylesheet.

= 2.39.0 =
* **Antwort auf die AdSense-Ablehnung vom 24.11.2026 („minderwertige Inhalte“).** Der Befund war nachrechenbar: 210 der 299 Adressen in der Sitemap waren Datenbank-Einträge mit im Median 288 Wörtern, davon rund 44 Wörter eigener Text; der Rest war Werte-Tabelle und auf jeder Seite derselbe Rahmen.
* **Datenbank-Einträge und Themen-Archive stehen auf `noindex, follow`** und fallen aus der Sitemap. Sie bleiben erreichbar und verlinkt – als Nachschlagewerk, nicht als eigenständige Lesestücke. Die Hub-Seite `/datenbank/` bleibt ausdrücklich im Index. Abschaltbar über den Filter `warleek_noindex_objekt`.
* Die sechs Themen-Archive (`/thema/gameplay/` …) haben je eine kuratierte Seite gedoppelt (`/wardogs/gameplay/`, 135 gegen 879 Wörter). Jetzt gewinnt die kuratierte.
* **`/datenbank/` bekommt 650 Wörter eigenen Text:** was Freischaltung, Freischaltgebühr und Preis unterscheidet, was die drei Stufen im Prüfstand bedeuten, was die Werte nicht sagen, und der Stand nach Season 3.
* **Patch Notes zeigen eine Kurzfassung statt der vollständigen Übersetzung.** Ab 500 Wörtern bleiben: unsere Zusammenfassung, die Abschnitte der Ankündigung, unsere Guides aus den sechs Wochen danach und der Link zur Quelle. Die Season-03-Notes standen hier mit 12.349 Wörtern. Der übersetzte Wortlaut bleibt in der Datenbank, er wird nur nicht mehr veröffentlicht; eine eigene Einordnung in `_warleek_kurzfassung` ersetzt die Gliederung.
* Der Aufklapper mit dem **englischen Original** steht nicht mehr im Template – er hat denselben fremden Text ein zweites Mal auf die Seite gebracht. `<details>` verbirgt ihn vor Lesern, nicht vor einem Crawler.
* **`/ads.txt` wird wieder ausgeliefert**, diesmal über Rewrite-Regel und `template_redirect` wie `/herkunft.json`, nicht über einen `init`-Hook auf `REQUEST_URI`. Die Kennung steht fest im Quelltext, nicht hinter einer Option.
* Nach einem Update werden die Rewrite-Regeln einmal pro Version neu geschrieben. Ein Update über „Plugin hochladen“ führt den Aktivierungs-Hook nicht aus; neue Adressen liefen sonst bis zum nächsten Speichern der Permalinks in den 404.
* Impressum: „nicht-kommerzielles Fan-Projekt“ ist raus, dafür ein Abschnitt zur Werbefinanzierung. Der Satz zu den Patch Notes nennt jetzt Zusammenfassung statt Volltext-Übersetzung.
* Theme auf 2.38.0 – `archive-item.html` und `single-patchnote.html` haben sich geändert, beide Pakete gehören zusammen.

= 2.38.0 =
* **Neuer Guide „Wardogs Season 4" (`wardogs-season-4`)** zum unbestätigten Leak aus r/WarDogs: Freischaltstufen für Minigun-Littlebird (Pilot 8 → 15), Minigun-Lakota (25 → 8) und großen Hammer (Support 14 → 10) sowie ein 300-Schuss-Magazin für die Helikopter-Minigun.
* Der Beitrag prüft die Ausgangswerte gegen die Datenbank – alle drei stimmen mit dem Stand nach Season 3 überein – und nennt ebenso, was gegen den Leak spricht. Als Leak ist er in jedem Abschnitt gekennzeichnet; die Datenbank-Einträge bleiben unberührt.
* Dazu die Herleitung des Starttermins aus Season-Länge, Preiserhöhung und Wochentag (Fenster 28.01. – 11.02.2027) und eine Übersicht dessen, was zu Season 4 bereits belegt ist.
* Fünf bestehende Guides verweisen mit „unbestätigt"-Hinweis darauf: Season-3-Überblick, Helikopter fliegen, Support/Hammer, Progression, Nerfs und Buffs.
* Korrektur in `wardogs-helikopter-fliegen`: Die AH-6M [Miniguns] stand noch mit dem Season-2-Preis von $12.000 in der Tabelle, Season 3 hat sie auf $10.480 gesenkt. Dazu ein Hinweis auf die stärkeren Miniguns und das besser geschützte Cockpit.
* Neues Titelbild `guide-s4-leak` samt Rezept in `bin/guide-bild-bauen.py`.

= 2.37.3 =
* **Das Meta-Tag zur AdSense-Bestätigung sitzt jetzt fest im Theme** (`theme/warleek/functions.php`) statt im Plugin. Dafür muss das Theme mit aktualisiert werden – das Plugin allein reicht hier nicht.
* Grund: Die Plugin-Fassung las die Kennung über `warleek_opt( 'ads_client', '' )`. Ein ausdrücklich übergebener Fallback schlägt dort die Vorgabe aus den Feldern, die hinterlegte Kennung kam nie zum Zug, und das Tag blieb drei Versionen lang unsichtbar – ohne dass etwas fehlschlug. Google prüft die Bestätigung nach; ein Tag hinter Optionswert, Schalter und Vorrangregel kann dabei unbemerkt verschwinden.
* Derselbe überflüssige Fallback ist auch beim Schalter und den beiden Platz-Kennungen entfernt.
* Der Test lief grün, weil sein Stub nachsichtiger war als `warleek_opt()`. Er bildet die Vorrangregel jetzt nach; ein neuer Fall prüft den Zustand „nichts gespeichert". Gegenprobe gemacht: Mit wieder eingebautem Fehler schlägt er fehl.

= 2.37.2 =
* Die Domain wird über das Meta-Tag `google-adsense-account` bestätigt. Die Auslieferung einer `/ads.txt` aus dem Plugin ist entfallen – sie lief auf All-Inkl in den WordPress-404 und half damit nicht weiter.
* Das Tag hängt an der Konto-Kennung, nicht am Schalter „Anzeigen ein": Bestätigt wird, bevor das Konto freigegeben ist.

= 2.37.1 =
* Zwischenschritt, von 2.37.2 abgelöst: Versuch, die Bestätigung über eine aus dem Plugin ausgelieferte `/ads.txt` zu lösen.

= 2.37.0 =
* Google AdSense eingebunden (`inc/ads.php`): Anzeigen an zwei festen Plätzen in Guides und Patch Notes – nach dem zweiten Abschnitt und vor den häufigen Fragen. Eingefügt beim Ausliefern, damit nichts davon im gespeicherten Inhalt, im JSON-LD oder im Reddit-Beitrag landet. Auto Ads bewusst nicht.
* Jede Anzeige trägt die Beschriftung „Anzeige" im Markup – Trennungsgebot, und ein ausgefallenes Stylesheet darf das nicht aushebeln.
* Einwilligung läuft über Googles zertifizierte CMP („Privacy & messaging"). Meldet das TCF-API, dass die DSGVO greift, bleibt unser eigenes Banner verborgen und der Stand für Videos und Statistik wird aus den TCF-Zwecken abgeleitet; ohne TCF-API übernimmt nach drei Sekunden wieder unser Banner. „Einwilligung ändern" öffnet dann Googles Widerrufsdialog.
* Consent Mode v2: `ad_storage`, `ad_user_data` und `ad_personalization` starten weiter auf `denied`, bleiben aber nicht mehr dauerhaft dort – Googles CMP hebt sie nach der Zustimmung an. Der Block läuft jetzt auch ohne Google Analytics.
* `/ads.txt` wird vom Plugin ausgeliefert, sofern keine echte Datei im Web-Verzeichnis liegt.
* Vier neue Einstellungen: Anzeigen ein/aus, Konto-Kennung, zwei Platz-Kennungen.
* Die Zusagen zur Werbefreiheit sind raus – Startseite, About us, Datenschutzerklärung und Bannertext. Die Datenschutzerklärung hat einen neuen Abschnitt 6 zu AdSense, der auch den Aufruf vor der Einwilligung benennt; die folgenden Abschnitte sind umnummeriert.
* Ein gespeicherter Bannertext wird einmalig ersetzt, sofern er unverändert war; ein selbst geschriebener bleibt stehen und wird im Backend angemahnt.

= 2.36.0 =
* Neun Guides zu den Season-03-Patch-Notes vom 11.11.2026: Überblick, Was neu ist, Waffen und Ausrüstung, Limited Mode mit Für und Wider, Twitch Drops, Preise, Nerfs und Buffs, Movember-DLC sowie Technik und Bann-Regeln. Fünf erscheinen sofort, vier terminiert bis zum 16.11.
* 43 Datenbank-Einträge auf Season-3-Werte gebracht: vier Fahrzeugpreise, beide Fallschirme, sieben Track-Verschiebungen, drei Gewichte und die halbierte Freischaltgebühr des Molotow. Jede Änderung steht im Verlauf des Eintrags.
* 14 bestehende Guides tragen jetzt einen Season-3-Hinweis, darunter „Entfernungsmesser im Heli" (Gerät entfernt), „Der Wager Vendor" (ersatzlos gestrichen) und „Beste Einstellungen" (Grafik-Manipulation ist bannbar).
* Bilder im Guide-Fließtext lassen sich auf halbe Breite setzen oder umfließen: `![Alt](schluessel){schmal|links|rechts}`. Unter 48rem wird wieder jedes Bild voll breit.
* Übersetzung der Patch Notes lief bei langen Dokumenten in den Timeout: Das Zeitlimit ist jetzt einstellbar (Standard 300 s statt fest 120 s), und eine Zeitüberschreitung lässt das Stück halbieren, statt die ganze Note englisch zu lassen.
* `warleek_item_stand()` kennt Season 3 – aktualisierte Einträge zeigten sonst weiter „Oktober 2026 (Season 2)".

= 2.35.0 =
* Zwei Guides zum Devlog „Road to Season 03" vom 06.11.2026: Überblick zu Season 3 und die Ban-Welle mit 185.000 Konten, mit zwölf Bildern aus dem Video.

= 2.34.0 =
* Neuer Guide „FOB-Grundlagen": kaufen, aufstellen, versorgen – Anstoß war ein englischer Artikel von GHBSmith, Zahlen und Gliederung sind eigene.
* Der Lonestar-Bonus ist nach einem Tag gestrichen worden; der Guide dazu und die Season-2-Übersicht sagen das jetzt.
* Sieben Guides trugen nach der Datenkorrektur weiter Season-1-Zahlen: Baukosten in „Support und Hammer", „FOB verteidigen", „Flugabwehr" und „FOB bauen Schritt für Schritt", der Palettenertrag von $2.500 in „Anfängerfehler", „Geld ohne Schuss" und „Logistik-Fahrzeuge".
* FOB-Kaufpreis von rund $4.887 auf rund $7.500 berichtigt.
* Zehnerblock des Themas FOB um eins verschoben, damit die Grundlagen vorn stehen.

= 2.33.0 =
* Season 2: 98 Datenbank-Einträge auf die Werte der Patch Notes vom 14.10.2026 gebracht – 79 Preise, 96 Track-Verschiebungen, 22 Freischaltgebühren und die Baukosten. Jede Änderung steht im Verlauf des Eintrags.
* Fünf neue Guides zu Season 2 (Schadens-Rework, Progression, Preise, Bauen, Lonestar-Bonus); zwölf bestehende Guides auf die neuen Zahlen gezogen.
* Patch Notes: Platzhalter eines Blocks, der in einem Zitat steckte, stand sichtbar im Text und in der Meta-Beschreibung – wird jetzt aufgelöst.
* Patch Notes: Markdown-Fluchtzeichen aus dem Steam-Rohtext („Kodiak \[M249]") werden entfernt.
* Patch Notes: Der Auszug wird beim Übersetzen neu gesetzt – vorher blieb die englische Fassung in der Meta-Beschreibung stehen. Bestehende Notes repariert ein einmaliger Durchlauf.
* Quellen eines Eintrags stehen zeilenweise statt mit „ | “ getrennt; eine Quelle mit senkrechtem Strich im Titel wurde sonst zerlegt.
* Der Stand eines Eintrags kommt aus seinen Quellen, statt an zwei Stellen verschieden zu behaupten.

= 2.32.2 =
* Reddit: Der Beitrag zu einem Datenbank-Eintrag trägt jetzt das Datenblatt als Tabelle. Vorher bestand er aus einem Satz und einem Link – bei einem Eintrag pro Tag wäre das als Spam gelesen worden.
* Reddit: Der Titel eines Eintrags nennt Preis bzw. Baukosten und die Freischaltstufe, statt bei allen Einträgen gleich zu enden.
* Reddit: Keine Wiederholungen mehr im selben Beitrag – Einträge bekommen keinen FAQ-Abschnitt (er entsteht aus denselben Werten wie die Tabelle), und Sätze der Direktantwort, die nur das Datenblatt wiederholen, fallen weg.
* Reddit: Fehlende Leerzeile vor dem Trennstrich ergänzt; ohne sie klebte er an der Tabelle.
* Neu: `tests/reddit-test.php` (stellt keine Netzanfrage) und `docs/reddit-start.md` für die Inbetriebnahme.

= 2.32.1 =
* Lange Patch Notes: Ein Stück, dessen Übersetzung die Struktur verändert, wird nachgebessert statt verworfen – zweiter Versuch mit der Abweichung im Klartext, danach wird das Stück halbiert. Erst wenn auch das scheitert, bleibt die Note englisch.
* Bei mehreren Stücken nennt die Anweisung die Elementzahlen des Ausschnitts; reine Zahlenzeilen werden Zeichen für Zeichen übernommen.
* Gelungene Stücke werden zwischengespeichert: Ein Fehlschlag am letzten Stück lässt die vorherigen nicht noch einmal kosten.
* Das Protokoll weist aus, wenn eine Note nachgebessert werden musste.
* Community-Seite: Hero-Vorspann und die beiden Schaltflächen waren leer – Angaben standen unter anderem Namen im Inhalt.

= 2.32.0 =
* **Lange Patch Notes werden jetzt übersetzt.** Dokumente über der Stückgröße werden an Elementgrenzen geschnitten und stückweise übersetzt, danach wieder zusammengesetzt; die Kurzfassung entsteht aus dem ersten Stück plus der Gliederung des ganzen Dokuments. Die Season-02-Note (45.438 Zeichen) blieb vorher komplett englisch.
* **Prüfstand und Quellen sind im Backend änderbar.** Neuer Kasten „Herkunft & Prüfstand" am Datenbank-Eintrag (Auswahl, „wer und wann", Quellen je Zeile, dazu die Lesart des gespeicherten Textes), Sammelbearbeitung für mehrere Einträge und ein Filter „nicht nachgeprüft" über der Liste. Bisher ließ sich das nur im Code ändern.
* **Behoben:** Der Bearbeitungsschutz arbeitete beim ersten Lauf gegen sich selbst. Datenblatt, Herkunft und SEO-Felder werden nach dem Anlegen geschrieben, standen bei der Prüfung also noch leer und galten als „von Hand bearbeitet" – ein neu hinzugekommener Eintrag blieb bis zum zweiten Seed-Lauf ohne Werte.

= 2.31.3 =
* Fest verdrahtete `loading="lazy"`-Attribute in Partner-, Item- und Autoren-Karten respektieren jetzt den Schnappschuss-Modus (`warleek_lazy()`).
* Der eigene Discord steht nicht mehr in der Partnerliste – der Kanal der Seite ist der Subreddit, und er steht auf derselben Seite schon oben.
* Neu: `bin/seiten-screenshot.cjs` für Aufnahmen ganzer Seiten, inklusive Prüfung auf nicht geladene Bilder.

= 2.31.2 =
* Die Community-Seite hat jetzt zwei Bildstrecken statt nur eines Headers: drei Karten zum Spiel (Kontrollzone, Ballistik, Wirtschaft) und drei zu den Inhalten (Guides, Datenbank, Patch Notes). Neues Composite „community-datenbank" aus vorhandenen Assets.
* **Behoben:** `?snap=1` schaltet jetzt tatsächlich das Lazy-Loading ab. Bisher stand das nur in den Projektnotizen – Bilder unterhalb des sichtbaren Bereichs blieben im Screenshot leer und wirkten kaputt.

= 2.31.1 =
* Die Community-Seite ist jetzt die Reddit-Seite, nicht mehr die Partnerseite mit Reddit-Kasten. Eigener Abschnitt zum Spiel als Taktik-Shooter, „Warum Reddit und kein Discord", Mitmach-Regeln und sieben häufige Fragen. Die Partner stehen kompakt am Ende – gelöscht wird die Funktion nicht, ohne diesen Abschnitt wären die Einträge nirgends sichtbar.
* `/guides/` zeigt 20 statt 12 Guides und sortiert nach Datum absteigend. Themenseiten behalten die redaktionelle Reihenfolge – nach Datum stünde dort der Satire-Guide vor „Deine erste Runde".

= 2.31.0 =
* Reddit ist der Community-Kanal der Seite. Kopfbereich, Fußzeile, Organization-Schema und die neu gebaute Community-Seite verweisen auf r/WardogsDeutsch; Discord erscheint nur noch, wenn ein Link hinterlegt ist.
* Neu: Posten aus WordPress (`inc/reddit.php`). Neue Guides automatisch, ältere Guides und Datenbank-Einträge täglich einer. Trockenlauf über `wp warleek reddit <slug> --probe`.
* Community-Seite auf die Fokus-Begriffe gebaut, mit eigenem Hero aus vorhandenen Assets und sechs häufigen Fragen.
* **Behoben:** Season-2-Einträge behaupteten, sie seien Startausrüstung ohne Kosten – `start` wurde für zwei Dinge benutzt. Jetzt trennt `sofort` das Veröffentlichen vom Freischaltstatus.
* **Behoben:** Der Subreddit-Name wurde mit `trim($v, " /r")` zerlegt, was die Zeichen `r` und `/` an beiden Enden abschneidet.
* Titelbilder passen die Schriftgröße der Breite an und lassen sich ohne Text erzeugen.

= 2.30.1 =
* **Behoben:** Der Kopfblock-Parser trennte Listen an jedem Komma, auch innerhalb von Anführungszeichen. Dadurch stand in den Herkunftskästen jede Jahreszahl als eigene Quelle („09.10.2026"). Betraf jeden Guide mit Komma in der Quellenangabe.
* Neu: `bin/reddit-post.php` erzeugt aus einem Guide einen Reddit-fertigen Beitrag mit Quellenblock.

= 2.30.0 =
* Season 2: vier neue Beiträge (Überblick, Arsenal, Regen, Wager Vendor) auf Basis der offiziellen Steam-Ankündigung vom 09.10.2026, mit eingebettetem DEVLOG.
* Elf neue Datenbank-Einträge, sofort veröffentlicht und als angekündigt statt geprüft ausgewiesen – ohne Preise, weil es noch keine gibt.
* **Korrektur:** Der alte Season-2-Guide stellte einen Wipe als gesetzt dar und riet, vorher das Cash auszugeben. Dafür gibt es keine Quelle; die Stelle ist samt Richtigstellung ersetzt.
* Bildmaterial aus der offiziellen Ankündigung, mit Credit je Datei.

= 2.29.2 =
* Einstellungsseite gegliedert: statt 33 Feldern in einer Liste unter „Community & Spiel" jetzt fünf Abschnitte (Community & Spiel, Autor & Vertrauen, Soziale Profile, Patch Notes übersetzen, Einwilligung & Statistik). Die Autorenfelder lagen vorher zwischen Kontakt-E-Mail und Twitter-Handle und waren praktisch nicht auffindbar.
* Felder ohne Gruppe fallen unter „Sonstiges" statt unsichtbar zu werden.

= 2.29.1 =
* Google Consent Mode v2: Im Seitenkopf stehen alle vier Signale auf `denied` – reines JavaScript, kein Aufruf bei Google. Die Einwilligung hebt `analytics_storage` auf `granted`, der Widerruf setzt es zurück; die drei Werbe-Signale bleiben dauerhaft abgelehnt.
* Googles „Advanced"-Modus bewusst **nicht** übernommen: Dort gingen schon vor der Einwilligung Signale an Google. Begründung in CLAUDE.md und in der Datenschutzerklärung.
* Neu: `bin/consent-mode-check.cjs` prüft alle drei Zustände (ohne Einwilligung, nach Zustimmung, nach Widerruf).

= 2.29.0 =
* Google Analytics 4 (G-QDSF1KLBMM) eingebunden – **erst nach Einwilligung**. Ohne Zustimmung wird kein Skript von Google geladen und keine Verbindung aufgebaut.
* Einwilligungsbanner hat jetzt zwei Kategorien (externe Videos, Reichweitenmessung), einzeln wählbar. Texte überarbeitet: Die alte Fassung sagte „lädt nichts von fremden Servern", was mit Analytics nicht mehr stimmt.
* Datenschutzerklärung: Abschnitt 5 nennt Anbieter, Mess-ID, verarbeitete Daten, Cookies, Speicherdauer, Rechtsgrundlage, Widerruf und Opt-out.
* **Sicherheitsrelevante Korrektur:** Der Analyse-Code lag in einem `<script type="text/plain">`. Das `</script>` des GA-Schnipsels beendete den Platzhalter vorzeitig, wodurch der zweite Teil zu einem echten, sofort ausgeführten Skript wurde – die Einwilligung wurde umgangen. Der Code steht jetzt in einem `<template>`, dessen Inhalt inert bleibt.
* Neu: `bin/ga-check.cjs` prüft automatisiert, dass vor der Zustimmung nichts an Google geht.

= 2.28.1 =
* Eigenes Titelbild für den Munitions-Guide: Composing aus vorhandenen Pressekit-Assets (Sturmgewehr, Munitionspalette, MG), abgedunkelt, mit Titel in der Hausschrift. Neues Skript `bin/guide-bild-bauen.py` macht das wiederholbar.

= 2.28.0 =
* Batch 3: elf Kaliber-Einträge (neue Kategorie „Munition") plus ein Guide zu FMJ, Flesh Damage und Armor Piercing – mit der Trennung zwischen gemessenen Werten (gegen Ungepanzerte) und hergeleiteten (gegen Rüstung).
* Batch 4: die vier Anbauteil-Steckplätze als Einträge (neue Kategorie „Anbauteile") plus Guide. **Bewusst ohne Einzelteile**: Drei Quellen nennen 21/8 Optiken und 42/23 Magazine, und ihre Teilelisten überschneiden sich fast nicht. Der Widerspruch ist in docs/research/wardogs-facts.md festgehalten.
* 187 Datenbank-Einträge gesamt, 40 Guides.

= 2.27.0 =
* Antwort-Optimierung: Jeder Guide trägt oben einen Antwortkasten (`frage:`/`antwort:` im Kopfblock) – bisher stand dort ein Teaser, also eine Frage statt einer Auskunft.
* Abschnitt „Häufige Fragen" in allen 38 Guides, 173 Frage-Antwort-Paare. Datenbank-Einträge bekommen Kasten und bis zu drei Fragen aus ihren Feldern erzeugt.
* `FAQPage` und `speakable` als JSON-LD – abgeleitet aus dem **gespeicherten Inhalt**, damit Auszeichnung und sichtbarer Text nicht auseinanderlaufen können.
* Neue Autorenrollen (CPT `autor`): AdminLeek, StarterLeek, TacticLeek, EngineerLeek, LogisticLeek, ArmoryLeek, MedicLeek, PilotLeek, TechLeek – mit eigener Seite, Verfasserzeile und `author` als Person. `reviewedBy` bleibt die reale Person.
* Wegweiser für Sprachmodelle unter `/llms.txt`, bei jedem Abruf erzeugt.
* Behoben: Die letzte FAQ-Antwort einer Seite zog alles Nachfolgende in das Schema – im Guide den Herkunftskasten, beim Datenbank-Eintrag die Shortcodes.

= 2.26.0 =
* Der Griefing-Beitrag ist auf die eigentlich nützliche Information ausgerichtet: Inventar öffnen sperrt im Downed-Zustand das eigene Kit. Titel, SEO und Aufbau folgen dem.
* `bin/guides-build.php` prüft jetzt die SEO-Längen (Titel 62, Beschreibung 158) – zehn bestehende Guides lagen darüber und sind gekürzt.

= 2.25.0 =
* Ausrüstung vollständig: 34 weitere Einträge (Panzerung, Helme, Westen, Paletten, Kisten, Ghillie, Fallschirme, Werkzeug). 172 Einträge gesamt.
* Neuer Standpunkt-Beitrag zu Team-Griefing und Looting – terminiert auf den 6. Oktober.
* Guides lassen sich jetzt terminieren: Kopfblock-Feld `veroeffentlichen`.
* Veröffentlichung der Datenbank auf 7–12 Einträge pro Tag erhöht, damit die Warteschlange im Zwei-Wochen-Fenster bleibt.

= 2.24.1 =
* Behoben: Nach einem Update standen neue Datenbank-Einträge ohne Bild da, wenn der Medien-Schritt nicht mitlief. „Datenbank anlegen" holt fehlende Bilder jetzt selbst nach und meldet, wie viele Einträge ohne blieben.
* Karten ohne Bild zeigen keine leere Fläche mehr.

= 2.24.0 =
* Neu: **Änderungsverlauf** an jedem Datenbank-Eintrag. Ändert ein Patch einen Wert, steht künftig unter dem Eintrag, was vorher galt, seit wann nicht mehr und welche Patch Note zeitlich am nächsten lag.
* Dazu ein Veralterungshinweis: Sind seit der letzten Änderung am Eintrag Patch Notes erschienen, sagt der Eintrag das selbst.

= 2.23.0 =
* Zwei neue Kategorien: **Ausrüstung** und **Wurfwaffen**. Erster Schwung mit 40 Einträgen – Verbände, Stims, Defibrillator, Ferngläser, Entfernungsmesser, Rucksäcke, Rauch- und Signalgranaten, C4.
* Medic-Guide: Batterie-Abschnitt korrigiert. Standard 4 Ladungen (1 Feld), große 10 Ladungen (2 Felder) – direkt tauschen gewinnt ein Feld.
* 138 Datenbank-Einträge, Veröffentlichung bis zum 18. Oktober verteilt.

= 2.22.0 =
* „Weiter in der Datenbank" zeigt jetzt Karten mit Bild, Titel und Preis statt einer Textliste – eine Waffe erkennt man an der Silhouette schneller als am Namen.
* Zweite Kartenzeile zeigt Preis, sonst Baukosten, sonst „kostenlos" bei Startwaffen, sonst die Rolle. Jede Karte sagt etwas.

= 2.21.0 =
* Fünf neue Guides: RoI-Vergleich (was eine Minute wirklich einbringt), Geld verdienen ohne einen Schuss, Die Palette als beste Investition, Season 2 am 15. Oktober, und Team-Switching/FOB-Sabotage.
* Doppelte Reihenfolge im Einsteiger-Bereich behoben – zwei Guides lagen auf Position 1.
* 37 Guides gesamt.

= 2.20.1 =
* Medic-Guide: Eine Rauchgranate hält lang genug für Wiederbeleben **und** Heilen – der Rat, eine zweite für den Rückweg zu werfen, war falsch und ist ersetzt.

= 2.20.0 =
* Neuer Guide „Der Medic-Rucksack": Pistole statt Gewehr, Rauch als Werkzeug, und der Griff, mit dem die eingesetzte Batterie einen Rucksackplatz freigibt.
* Korrigiert: Der Guide zum Entfernungsmesser im Heli beschrieb eine Mechanik, die seit dem Hotfix vom 02.10. nicht mehr im Spiel ist. Jetzt mit Hinweis und einem Abschnitt zu Season 2.
* Korrigiert: Der Drill Rig fördert keinen Nachschub – er zieht die Hot Zone zur FOB.

= 2.19.0 =
* **Wichtig:** SEO-Titel, SEO-Beschreibungen, Beitragstitel und Datenblatt-Werte wurden bei jedem Einspielen überschrieben – auch ohne „überschreiben". Nur die Texte waren geschützt. Das ist behoben: Was im Backend geändert wurde, bleibt.
* Gilt auch für Installationen, die älter sind als dieser Schutz: Weicht ein Wert von dem ab, was mitgeliefert wird, gilt er als bearbeitet und bleibt.
* „Auswahl neu einspielen" überschreibt weiterhin alles – das ist der Zweck.
* Neuer Test `seed-schutz-test.php` sichert das ab.

= 2.18.0 =
* Neu: Herkunftsnachweis unter `/herkunft.json` – Quellen, Prüfstand, Bildherkunft und Änderungsdatum je Eintrag, maschinenlesbar als JSON-LD. Wird bei jedem Abruf erzeugt und kann deshalb nicht veralten.
* Datenbank-Seiten hatten bisher **kein** eigenes Schema. Jetzt `TechArticle` mit allen Datenblatt-Werten als `PropertyValue`, dazu Quellen (`citation`), Prüfer (`reviewedBy`) und Brotkrumen.
* Die Datenbank als Ganzes ist ein `Dataset` mit Stand, Umfang und Verweis auf den Nachweis.
* Neue Optionen für die prüfende Person (Name, Autorenseite, Profile) – ohne Namen entfällt die Angabe, statt anonym zu behaupten.

= 2.17.0 =
* 25 neue Datenbank-Einträge: die drei Hämmer, FOB, Claymore, AT-Mine, Munitionskiste, Bunkerboden und -dach, Mörser-Unterstand, acht Fahrzeugbewaffnungen, 9K333 Verba und M12G. Jetzt 98 statt 73.
* Fehler behoben: Nachgelieferte Einträge bekamen einen eigenen Plan ab morgen und stapelten sich auf die bestehenden Termine (20 an einem Tag statt 5–10). Die Warteschlange wird jetzt immer gemeinsam verteilt.
* 97 von 98 Einträgen haben ihr eigenes Symbol aus dem Spiel.

= 2.16.0 =
* 72 von 73 Datenbank-Einträgen haben jetzt ihr eigenes Symbol aus dem Spiel, freigestellt auf einem abgedunkelten Spiel-Hintergrund.
* Jeder Link auf einen Eintrag trägt `title="Wardogs <Name>"` – in der Tabelle, in den Listen und auf den Kategorie-Chips.
* Z20 Lakota heißt im Spiel inzwischen UH-1Y; beide Einträge umbenannt.
* Umbenannte Einträge werden sauber zurückgezogen, statt als Dublette liegen zu bleiben.

= 2.15.0 =
* Datenbank-Bilder jetzt dreistufig: eigenes Bild, sonst Gruppenbild (Scharfschützengewehre, Helikopter, Panzer …), sonst Kategoriebild. Statt zwei Motiven auf 73 Einträgen sind es elf.
* Neue Gruppen- und Kategoriebilder aus den offiziellen Trailern des Pressekits – Maschinengewehr, Logistik-LKW, gepanzertes Fahrzeug, Stellungen, Bauwerke.
* Alle 73 Einträge sind im Spiel abgeglichen; der Kasten „Woher die Angaben stammen" weist das jetzt aus, statt „nicht nachgeprüft" zu melden.
* Neu: `bin/items-bilder-holen.php` holt die Einzel-Symbole je Gegenstand.

= 2.14.0 =
* Datenbank: Die 15 Einträge, die im Spiel ohne Freischaltung verfügbar sind, erscheinen sofort statt in der Warteschlange.
* Veröffentlichungsplan auf 5–10 Einträge pro Tag erhöht (vorher 3). Ein geänderter Plan verteilt die Warteschlange neu, ohne Veröffentlichtes zurückzunehmen.
* Zwei neue Guides: „Was du ohne Freischaltung schon hast" und „Entfernungsmesser im Heli: der Pilot sieht alles Markierte".
* Verlinkung: Vorgabe für Links je Beitrag von 8 auf 15 erhöht.

= 2.13.0 =
* Neu: **Warleek → Verlinkung**. Gegenstände aus der Datenbank werden im Fließtext automatisch verlinkt, mit `title="Wardogs <Name>"`. Das Werkzeug zeigt vorher, wo jeder Gegenstand vorkommt, und schaltet einzelne ab.
* Verlinkt wird beim Anzeigen, nicht im gespeicherten Text: Beiträge bleiben unverändert, es entstehen keine Links auf noch nicht veröffentlichte Einträge, Abschalten stellt den alten Zustand her.
* Erste Fundstelle je Gegenstand, Deckel je Beitrag, nie in Überschriften, Code, vorhandenen Links oder Attributen – und kein Eintrag verlinkt sich selbst.

= 2.12.0 =
* Installation: Schritte lassen sich einzeln ankreuzen und ausführen – „Auswahl ausführen" oder „Auswahl neu einspielen" (mit Rückfrage). Jeder Schritt sagt, was ein erzwungener Lauf überschreibt.
* Der Medien-Schritt ersetzt mit „neu einspielen" jetzt wirklich geänderte Dateien – die Anhang-ID bleibt, Beitragsbilder und Bild-URLs in Seitentexten also gültig.
* WP-CLI: `wp warleek install --steps=media,items [--force]`.

= 2.11.0 =
* Datenbank: Kategoriebilder aus dem offiziellen Pressematerial von BULKHEAD/Team17 – alle 73 Einträge haben jetzt ein Beitragsbild.
* Jedes Bild kann eine Quellenangabe tragen (`credits.json` → `_warleek_credit`); sie erscheint im Kasten „Woher die Angaben stammen".
* Neu: Shortcode `[warleek_bildquelle]` und Funktion `warleek_bildquelle()` für Bildquellen an beliebigen Beiträgen.

= 2.10.0 =
* **Jeder Datenbank-Eintrag hat jetzt eine eigene Beschreibung** – Freischaltstufe, einmalige Freischaltgebühr, Preis pro Leben und wofür man den Gegenstand überhaupt nimmt. 73 Texte, keiner davon ein Platzhalter.
* Neues Feld **Freischaltgebühr**: Die einmalige Gebühr beim Erreichen einer Track-Stufe ist etwas anderes als der Preis pro Leben – 34 Einträge tragen jetzt beides getrennt.
* Bilder je Eintrag vorbereitet: Dateien aus `content-src/items/img/` werden über den Dateinamen zugeordnet (`wardogs-ak-74.webp` für einen Eintrag, `typ-waffe.webp` als Ersatzbild der Kategorie), eingespielt mit `php bin/items-media.php`.
* **Keine erzeugten Bilder für Gegenstände.** Solange kein Originalmaterial vorliegt, bleiben die Einträge bildlos – ein KI-Bild zeigt nicht die Waffe, um die es geht.
* Faktenbasis deutlich erweitert: Freischaltgebühren aller Waffen und Fahrzeuge, Schadens- und Reichweitenwerte, Fahrzeugpanzerung.

= 2.9.0 =
* **Datenbank** unter `/datenbank/`: neuer Inhaltstyp für Waffen, Fahrzeuge, Emplacements und Bauwerke, mit Kategorien, Datenblatt je Eintrag und Querverweisen auf die passenden Guides.
* **73 Einträge terminiert angelegt** – drei pro Tag, verteilt über gut drei Wochen. Veröffentlicht wird von WordPress selbst; vorhandene Einträge bleiben beim erneuten Lauf unberührt.
* Jeder Eintrag trägt denselben Herkunftskasten wie die Guides: Quelle genannt, „im Spiel nachgeprüft: nein", bis jemand nachmisst. In der Backend-Übersicht gibt es dafür eine eigene Spalte.
* Übersicht als gruppierte Tabelle statt Kartenraster – bei Preisen und Freischaltungen will man vergleichen, nicht blättern. Spalten erscheinen nur, wenn die Gruppe sie füllt.
* Guide-Archiv und Quelltext-Gruß behaupteten weiterhin „selbst gespielt" – berichtigt.

= 2.8.0 =
* **Herkunftskasten in jedem Guide.** Am Ende steht jetzt, aus welchen Quellen die Angaben stammen und ob sie im Spiel nachgeprüft sind. Erzeugt wird er aus den Daten (`quellen`, `geprueft` im Kopfblock), nicht von Hand getippt – fehlt die Angabe, gilt „nicht nachgeprüft".
* **About-us richtiggestellt.** Dort stand „Jeder Ablauf in einem Guide ist im Spiel durchgegangen". Das traf auf die recherchierten Guides nicht zu. Der Text beschreibt jetzt, wie die Guides wirklich entstehen.
* 27 von 29 Guides sind als recherchiert gekennzeichnet, der HOTAS-Dual-Stick-Guide als selbst geprüft.

= 2.7.0 =
* **Hell/Dunkel-Modus** mit drei Einstellungen: System, Hell, Dunkel. Ohne Wahl folgt die Seite dem Betriebssystem.
* **Sechs Farbwelten** zur Auswahl: Warleek (Lauchgrün), Monochrom, Valkyra (Rot), Lonestar (Blau), Manticore (Grün) und Pastell (Rosa/Violett) – die drei Fraktionsfarben nach den Teams benannt.
* Umschalter im Fußbereich, als Block „Darstellung umschalten" oder Shortcode `[warleek_appearance]` überall platzierbar. Die Wahl liegt im localStorage und wird im Kopfbereich gesetzt, also ohne Aufblitzen der Standardfarbe.
* Alle zwölf Kombinationen aus Farbwelt und Modus sind auf Kontrast gemessen und bestehen WCAG AA; der schwächste Wert liegt bei 5,15:1.
* Held-Bereiche und der Sperrkasten über Videos bleiben im Hell-Modus dunkel – darunter liegen dunkle Fotos.
* Zwei fehlende Schriftschnitte werden jetzt vorgeladen: Das Layout sprang beim Nachladen, CLS auf der Guide-Übersicht von 0,10 auf 0.

= 2.6.0 =
* **Navigation entdoppelt.** Fünf Themen standen zweimal im Menü – einmal als Guide-Filter, einmal als Themenseite. Jetzt führt „Das Spiel" die Themen, „Guides" ist ein einfacher Link auf die Bibliothek mit ihren Filter-Chips.
* **Technik war überhaupt nicht verlinkt** – das zweitgrößte Thema mit sechs Guides war über das Menü nicht erreichbar. Jetzt drin, im Menü wie im Footer.
* Mobiles Menü: Untermenü klappt auf Tipp auf statt dauerhaft offen zu stehen – aus 17 Zeilen werden 5. Ohne JavaScript bleibt alles offen und bedienbar.
* Suchfeld oben im mobilen Menü, auf Guides eingeschränkt.
* Die aktuelle Seite wird im Menü hervorgehoben, mit `aria-current` für Screenreader.

= 2.5.1 =
* Die Schaltfläche „Jetzt nach Updates suchen" fehlte in der Oberfläche – der Handler war da, nur verlinkt hat ihn niemand. Sie steht jetzt samt Versionszeile über allen drei Registerkarten.
* „Erneut prüfen" auf Dashboard → Aktualisierungen leert jetzt auch unseren Manifest-Zwischenspeicher. Vorher klickte man dort und bekam bis zu sechs Stunden lang die alte Antwort.

= 2.5.0 =
* **Mobiles Menü lesbar.** Die obersten Menüpunkte standen schwarz auf schwarz, weil eine Core-Regel `color:#000` auf das offene Overlay setzt und spezifischer war als die eigene. Kontrast jetzt 12:1 bis 17:1 statt 1,1:1.
* Das Einwilligungsbanner verschwindet, solange das mobile Menü offen ist – ein höherer z-index half nicht, weil der sticky Header einen eigenen Stapelkontext aufmacht.
* Einwilligung kennt jetzt zwei Kategorien: externe Medien und Statistik, bei mehreren Kategorien mit Einzelauswahl im Banner.
* Neues Feld für den Einbindungscode einer Reichweitenmessung. Der Code liegt bis zur Einwilligung wirkungslos im Quelltext und wird erst danach ausgeführt.
* `[warleek_video]` unterstützt Vimeo (`plattform="vimeo"`, numerische IDs werden erkannt) mit „Do Not Track“.
* Externe Links in Guides und Patch Notes bekommen `rel="nofollow noopener noreferrer"` – abschaltbar in den Einstellungen.
* Die beiden HOTAS-Guides zeigen statt eingebetteter Videos jetzt Bildschirmfotos daraus, jeweils mit Kanal und Zeitangabe.
* Datenschutzerklärung um Reichweitenmessung und Vimeo erweitert.

= 2.4.0 =
* SEO auf DACH umgestellt: Titel und Beschreibungen aller Guides und Seiten neu geschrieben nach dem Muster Wardogs + Thema + Sprache/Land, Titel und Beschreibung bewusst unterschiedlich formuliert und auf Suchergebnis-Länge geprüft.
* Echte DACH-Signale: hreflang für de-DE, de-AT, de-CH, de und x-default, dazu og:locale:alternate und geo.region für alle drei Länder.
* Patch Notes tragen jetzt Datum und Version in Titel und Beschreibung; die Übersichtsseite nennt das Datum der jüngsten Patch Note.
* Strukturierte Daten für Patch Notes (Article mit Bezug auf das Spiel), für die Übersicht (CollectionPage mit ItemList) und Brotkrumen auf allen Inhaltsseiten.
* Impressum und Datenschutzerklärung mit den echten Betreiberdaten gefüllt, Datenschutz um Einwilligung, externe Videos und Aufbewahrungsfristen erweitert.
* Neu: Einwilligung für externe Medien (`inc/consent.php`) samt Shortcode `[warleek_video]`. Vor der Zustimmung entsteht keine Verbindung zu YouTube – zu sehen ist nur eine Vorschau vom eigenen Server. Die Entscheidung liegt im localStorage, nicht in einem Cookie.
* Markdown erkennt Warleek-Shortcodes als eigene Blöcke.

= 2.3.0 =
* Zwei neue HOTAS-Guides, ausgewertet aus zwei englischsprachigen Video-Guides: Empfindlichkeit, Deadzone und Kurven – sowie Flugtechnik mit Combat Orbit und schneller Landung.
* Drei eigene Schaubilder (Kennlinien, Combat Orbit, Landeprofil) als SVG gezeichnet und gerendert – statt Bildschirmfotos aus fremden Videos.
* Faktenbasis um den HOTAS-Abschnitt erweitert, inklusive des offenen Widerspruchs zwischen beiden Quellen zum Thema Kurven.

= 2.2.0 =
* Bilder im Fließtext: Guides können Bilder mitten im Text tragen, referenziert über einen Asset-Schlüssel (`![Alt](bild-hot-zone)`), optional mit Bildunterschrift (`![Alt](schluessel "Unterschrift")`).
* 20 neue Bilder im Text verteilt – jeder neue Guide hat jetzt mindestens eines.
* Der Guide-Import holt Bilder aus dem Fließtext mit: Datei neben der Markdown-Datei oder in `images/` im ZIP.
* Unbekannte Bild-Schlüssel werden entfernt statt als kaputtes Bild ausgeliefert.

= 2.1.0 =
* 20 neue Guides: Fraktionen, Anfängerfehler, Fortschritts-Tracks, Spawnen, Kontrollzone, Medic, Recon, Panzerabwehr, Bauen, FOB-Verteidigung, Flugabwehr, Logistik-Fuhrpark, Waffenkauf, Zeroing, Gewichtsklassen, Helikopter, Einstellungen, Ruckler, Tastenbelegung – und ein Satire-Guide für Team Blau.
* Guides werden jetzt aus Markdown gebaut: `content-src/guides/*.md` plus `bin/guides-build.php` schreiben Inhalts-JSON und Medien-Manifest.
* Markdown kennt `> [!stand] …` für die Datumszeile über jedem Guide.
* 20 neue Guide-Bilder, Reihenfolge der Guides thematisch in Zehnerblöcken.
* Faktenbasis in `docs/research/wardogs-facts.md` erweitert (Fraktionen, Kontrollzone, Waffen- und Fahrzeugpreise, Spawn, Ballistik, Gewicht).

= 2.0.0 =
* Updates über GitHub-Releases: Theme und Plugin melden neue Versionen im WordPress-Dashboard und lassen sich dort mit einem Klick aktualisieren.
* Guide-Import aus Markdown (Backend-Tab und WP-CLI) samt ZIP, Bildern, Trockenlauf und Themenerkennung.
* Patch Notes werden ins Deutsche übersetzt (Claude-API) und bekommen eine Kurzfassung „Das Wichtigste in Kürze"; das englische Original bleibt zum Aufklappen erhalten.
* Umbau zur Guide- und Tipps-Seite: Community-, Team- und Clan-Seiten entfallen, `/community/` wird zur Partner-Seite.
* Neuer Inhaltstyp **Partner** mit Karten-Block, Plattform-Chip und Sortierung.
* Guide-Bibliothek mit Themen-Chips, Suche, einheitlicher Sortierung, Seitenumbruch und Lesezeit; verwandte Guides zeigen dasselbe Thema ohne den gerade gelesenen.
* Neues Thema **Technik** samt Themenseite; neue Themenseite **Einsteiger**.
* Entfernte Seiten wandern in den Papierkorb und bekommen eine 301-Weiterleitung statt verwaist online zu bleiben.
* Der Installer überschreibt von Hand bearbeitete Texte nicht mehr; `--force` wirkt jetzt wirklich.
* Markdown-Modul (`inc/markdown.php`) als Grundlage für den Guide-Import.
* SEO auf Guide-Suchintention umgestellt, WebSite- und TechArticle-Schema ergänzt.

= 1.1.0 =
* Inhalte kleben nicht mehr auf einer festen Breite: Der Seed schreibt keine Pixelbreiten mehr ins Blockmarkup, und vorhandene Seiten werden beim Rendern davon befreit. Die Breite kommt jetzt aus dem Theme (theme.json/CSS) und lässt sich jederzeit ändern.

= 1.0.2 =
* Bilder aus Patch Notes werden in Originalgröße mit srcset eingebunden (vorher „large“, dadurch auf breiten Layouts unscharf).

= 1.0.1 =
* Verträglich mit älteren Warleek-Themes (0.1.x), die die Funktionsmodule noch selbst mitbrachten: das Plugin erkennt das, überlässt dem Theme den Funktionsteil, stellt nur den Installer bereit und weist auf das Theme-Update hin. Vorher schlug die Aktivierung mit einem Fatal Error fehl.
* WP-CLI-Klasse umbenannt (Warleek_Core_CLI), damit sie nie mit einer Theme-Variante kollidiert.
* Keine PHP-Warnung mehr wegen doppelt definierter Konstante WARLEEK_VERSION.

= 1.0.0 =
* Erste Veröffentlichung: CPTs, Steam-Sync, Optionen, Blöcke, SEO-Metas, Datenschutz-Hardening und Klick-Installer.
