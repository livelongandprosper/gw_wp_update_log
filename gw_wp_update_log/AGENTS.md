# AGENTS.md

Diese Datei richtet sich an AI-Coding-Agents (und menschliche Entwickler), die an diesem
WordPress-Plugin arbeiten. Sie beschreibt Zweck, Struktur, Konventionen und bekannte
Einschränkungen des Codes.

## Zweck des Plugins

`gw_wp_update_log` ("Update log") ist ein bewusst einfaches WordPress-Plugin. Es merkt sich,
welche Plugins, Themes und WordPress-Core-Versionen aktualisiert wurden (alte und neue
Versionsnummer), und bereitet daraus unter *Werkzeuge → Update-Log* die Update-E-Mail an
den Kunden vor. Es soll einfach bleiben: keine Raw-Dumps, kein vollständiges Protokoll.

## Projektstruktur

```
build.sh                      # Packaging (ZIP unter dist/)
tests/run.php                 # Test der Logik ohne WordPress (Funktionen sind gestubbt)
gw_wp_update_log/
├── gw_wp_update_log.php     # Haupt-Plugin-Datei, enthält die Klasse gw_wp_update_log
├── uninstall.php            # löscht die beiden Optionen beim Entfernen des Plugins
├── index.php                # Leere Schutzdatei gegen Directory-Listing
├── languages/               # Übersetzungsdateien (.po/.mo), Textdomain "gw_wp_update_log"
├── README.md                # WordPress-Plugin-Readme
├── CHANGELOG.md             # Detailliertes Changelog
└── LICENSE.txt              # GPL-3.0
```

Es gibt keinen Composer/NPM-Setup.

## Kernlogik

Alles steckt in der Klasse `gw_wp_update_log` in `gw_wp_update_log.php`:

- **Alte Version merken**: `on_upgrader_pre_download()` / `on_upgrader_pre_install()` lesen
  vor dem Update Name und Version des Plugins/Themes (`$hook_extra['plugin']` bzw.
  `['theme']`) direkt aus der Datei und legen sie in `$_pending` ab. Nur wofür dort etwas
  liegt, wurde ein Update versucht.
- **Eintrag schreiben**: `on_upgrader_process_complete()` liest danach die installierte
  Version und schreibt je Plugin/Theme einen Eintrag. Erfolg heißt: die Version hat sich
  geändert. Sammel-Updates liefern `plugins`/`themes`, einzelne `plugin`/`theme`.
- **Abgebrochene Einzel-Updates**: Scheitert ein einzelnes Update beim Herunterladen oder
  Entpacken, ruft WordPress `upgrader_process_complete` nicht auf. `on_shutdown()` schreibt
  deshalb alles, was dann noch in `$_pending` liegt, als Eintrag (in der Regel fehlgeschlagen).
- **Core**: `on_core_updated()` hängt an `_core_updated_successfully` (Priorität 1, weil
  WordPress dort nach manuellen Updates weiterleitet und beendet).
- **Speicher**: Option `gw_wp_update_log_entries` (nicht autoload, höchstens
  `MAX_ENTRIES`), Einstellungen in `gw_wp_update_log_settings`. Ein Eintrag hat die
  Schlüssel `time, type, slug, name, old, new, success, reported`.
  `get_entries()` normalisiert gespeicherte Daten (der Form der Option wird nie vertraut).
  Vor jedem Ändern wird über `get_entries_for_update()` frisch gelesen. Es gibt kein
  Locking: zwei exakt gleichzeitige Schreibzugriffe können einen Eintrag kosten. Das ist
  bewusst hingenommen, eine eigene Tabelle wäre für dieses Plugin zu viel.
- **Als berichtet markieren**: Das Formular überträgt die Schlüssel (`get_entry_key()`) der
  Einträge, aus denen die E-Mail gebaut wurde; nur diese werden markiert.
- **Formulardaten** immer über `get_post_string()` lesen (prüft auf String).
- **E-Mail**: `get_unreported_updates()`, `get_mail_subject()`, `get_mail_body()`. Die
  Texte der E-Mail sind absichtlich fest auf Deutsch (wahlweise in der Sie- oder Du-Form). Der Knopf
  baut per JavaScript einen `mailto:`-Link (nur reiner Text möglich).
- **Formulare**: laufen über `admin-post.php` → `handle_admin_action()` mit Nonce und
  `manage_options`-Prüfung.
- **Alte Log-Dateien** (bis v0.4, `wp-content/gw_wp_update_logs/`):
  `delete_legacy_log_files()` löscht ausschließlich reguläre Dateien, deren Name
  `LEGACY_FILE_PATTERN` entspricht. Diese Einschränkung darf nicht aufgeweicht werden.

## Konventionen

- **Coding Style**: WordPress-typisches PHP innerhalb einer einzigen Klasse (kein
  Namespacing, kein Autoloading), lauffähig ab PHP 7.0.
- **Textdomain**: `gw_wp_update_log`. Alle sichtbaren Strings müssen über `__()`/`_e()` mit
  dieser Textdomain lokalisiert werden.
- **Versionierung & Changelog (Pflicht bei jeder Änderung)**: Sobald etwas am Plugin geändert
  wird (Code, Texte, UI, Verhalten), muss **immer** die Versionsnummer nach Semantic
  Versioning (`X.Y.Z`) hochgezogen und alles Dazugehörige synchron mitgepflegt werden:
  1. `Version: X.Y.Z` im Plugin-Header von `gw_wp_update_log/gw_wp_update_log.php` erhöhen.
  2. `Stable tag: X.Y.Z` und einen neuen Abschnitt unter `## Changelog ##` in
     `gw_wp_update_log/README.md` ergänzen (englische Kurzfassung).
  3. Neuen Abschnitt `## [X.Y.Z]` in `gw_wp_update_log/CHANGELOG.md` ergänzen
     (deutsch, nach *Keep a Changelog*: `Hinzugefügt`, `Geändert`, `Behoben`, `Entfernt`).
  4. Bei neuen oder geänderten UI-Strings die Übersetzungsdateien in `languages/`
     (`.po` und `.mo`) aktualisieren.
  5. Tests (`php tests/run.php`) ausführen und bei Bedarf ergänzen.
- **Sprache**: UI-Texte englisch im Code und über die Textdomain übersetzt; nur die Texte
  der Kunden-E-Mail sind fest deutsch. Nach neuen Strings `.po` und `.mo` aktualisieren.
- **Einrückung**: Tabs (WordPress-Standard).

## Nicht abgedeckt

- Plugins, die per ZIP-Upload überschrieben werden (Aktion `install`), erscheinen nicht.
- Fehlgeschlagene Core-Updates erscheinen nicht.
- Multisite: Bei Netzwerk-Aktivierung werden Log-Einträge und Einstellungen netzwerkweit über `site_option` gespeichert und unter *Netzwerkverwaltung → Einstellungen → Update-Log* angezeigt; bei einer Deinstallation bleiben lediglich Optionen bestehen, falls das Plugin zuvor auf einzelnen Subsites separat aktiviert war.
- Der `mailto:`-Link kann bei sehr vielen Updates vom Mailprogramm gekürzt werden; dafür
  gibt es „Text kopieren“.

## Testen

`php tests/run.php` prüft Erfassung, E-Mail-Text, Speicherung, Formulare und das Löschen
der alten Log-Dateien mit gestubbten WordPress-Funktionen; `build.sh` führt es aus. Das
ersetzt keinen Test in einer echten WordPress-Installation (Plugin aktivieren, Updates
auslösen, Seite prüfen). In Testdaten gehören keine echten Kundennamen oder -domains.

## Release-Prozess

1. Sicherstellen, dass Version (`Version:` im Plugin-Header von `gw_wp_update_log.php` und `Stable tag:` in `README.md`), `CHANGELOG.md`, `README.md`-Changelog sowie ggf. `.po`/`.mo`-Sprachdateien auf dem aktuellen Stand sind (`GITHUB_REPO` zeigt auf `livelongandprosper/gw_wp_update_log`).
2. Release-Paket mit `./build.sh --clean` erstellen (prüft `tests/run.php` und `GITHUB_REPO`, erzeugt ZIP-Dateien unter `dist/`).
3. Änderungen committen, immer einen lokalen Tag (`vX.Y.Z`, z. B. `v0.7.0`) passend zur Plugin-Header-Version vergeben und nach `https://github.com/livelongandprosper/gw_wp_update_log` pushen.
4. Beim Push eines Tags `v*` erstellt `.github/workflows/release.yml` automatisch das GitHub-Release unter `https://github.com/livelongandprosper/gw_wp_update_log/releases` inklusive `gw_wp_update_log.zip` als Asset (alternativ manuell hochladen).
