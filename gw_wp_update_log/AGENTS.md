# AGENTS.md

Diese Datei richtet sich an AI-Coding-Agents (und menschliche Entwickler), die an diesem
WordPress-Plugin arbeiten. Sie beschreibt Zweck, Struktur, Konventionen und bekannte
Einschränkungen des Codes.

## Zweck des Plugins

`gw_wp_update_log` ("Update log") ist ein einfaches WordPress-Plugin, das protokolliert,
wenn Plugins oder der WordPress-Core aktualisiert werden. Die Protokolle werden als
Textdateien im Verzeichnis `wp-content/gw_wp_update_logs/` abgelegt und können über eine
Backend-Seite unter *Werkzeuge → Update log* eingesehen werden.

## Projektstruktur

```
gw_wp_update_log/
├── gw_wp_update_log.php     # Haupt-Plugin-Datei, enthält die Klasse gw_wp_update_log
├── index.php                # Leere Schutzdatei gegen Directory-Listing
├── languages/                # Übersetzungsdateien (.po/.mo), Textdomain "gw_wp_update_log"
├── src/css/                  # Backend-Stylesheet (LESS-Quelle + kompiliertes CSS)
├── README.md                 # WordPress-Plugin-Readme (Installation, Changelog)
├── CHANGELOG.md               # Detailliertes Changelog (dieses Dokument ergänzend)
└── LICENSE.txt                # GPL-3.0
```

Es gibt aktuell keinen Composer/NPM-Setup und keine automatisierten Tests.
Für das automatisierte Packaging und die LESS-Kompilierung steht das Skript
`./build.sh` zur Verfügung.

## Kernlogik

Die gesamte Funktionalität steckt in der Klasse `gw_wp_update_log` in
`gw_wp_update_log.php`:

- `on_plugin_activate()` / `on_plugin_deactivate()` – schreiben einen Log-Eintrag bei
  Aktivierung/Deaktivierung; die Aktivierung richtet zusätzlich den geschützten
  Log-Ordner ein und entfernt eventuell vorhandene alte Cleanup-Cron-Jobs.
- `on_upgrader_process_complete()` – Hook auf `upgrader_process_complete`; schreibt bei
  Plugin- oder Core-Updates drei Dateien pro Tag: eine "raw"-Datei (Debug-Dump via
  `print_r`), eine normale Log-Datei und eine "short"-Datei (kommagetrennte Kurzfassung,
  gedacht zum Copy-Paste in E-Mails). Unterstützt Bulk-Updates aller übergebenen Plugins.
- `ensure_log_dir_exists_and_protected()` – legt das Log-Verzeichnis samt `index.php` und
  `.htaccess` an, falls diese fehlen.
- `write_log_file()` – zentrale Schreibmethode für alle Log-Dateien; nutzt `LOCK_EX` gegen
  Race Conditions und protokolliert Schreibfehler via `error_log()`.
- `gw_wp_display_update_log_page()` – rendert die Backend-Seite und listet alle Dateien im
  Log-Verzeichnis auf; mit `?raw=1` werden auch die Raw-Dateien angezeigt. Prüft
  `current_user_can( 'manage_options' )` und escaped Dateinamen/-inhalte.
- `enqueue_backend_css()` – bindet `src/css/backend_style.css` inline im Backend ein.

## Konventionen

- **Coding Style**: prozedurales WordPress-typisches PHP innerhalb einer einzigen Klasse
  (kein Namespacing, kein Autoloading). Einrückung im Bestand ist uneinheitlich (Tabs und
  Leerzeichen gemischt) – neuer Code sollte sich an die unmittelbare Umgebung anpassen,
  langfristig aber auf konsistente Einrückung (Tabs, WordPress-Standard) vereinheitlicht
  werden.
- **Textdomain**: `gw_wp_update_log`. Alle sichtbaren Strings müssen über `__()`/`_e()` mit
  dieser Textdomain lokalisiert werden.
- **Konstanten**: `GW_WP_UPDATE_LOG_PLUGIN_ROOT_PATH` und `GW_WP_UPDATE_LOG_PLUGIN_ROOT_URI`
  sind definiert und sollten für Pfad-/URL-Bildung genutzt werden statt neuer
  hartcodierter Pfade.
- **Versionierung**: Die Versionsnummer steht im Plugin-Header von
  `gw_wp_update_log.php` (`Version: x.y`) und muss beim Release synchron mit
  `CHANGELOG.md` und dem Changelog-Abschnitt in `README.md` gepflegt werden.
- **Sprache**: Code-Kommentare sind gemischt Deutsch/Englisch, UI-Texte teils Deutsch
  hartkodiert (siehe `on_upgrader_process_complete()`); neue UI-Texte sollten über die
  Textdomain lokalisiert werden statt hartkodiert zu sein.

## Behobene Schwachstellen & Verbesserungen (Stand v0.4)

Die folgenden Punkte wurden in v0.4 behoben bzw. implementiert:

1. **Escaping**: `gw_wp_display_update_log_page()` gibt Dateinamen und -inhalte jetzt über
   `esc_html()`/`esc_textarea()` aus.
2. **Capability-/Parameter-Check** bei `?raw=1`: Der Parameter wird nun über
   `isset()`/`sanitize_text_field()` geprüft, zusätzlich erfolgt ein expliziter
   `current_user_can( 'manage_options' )`-Check zu Beginn der Methode.
3. **Verzeichnisschutz**: `ensure_log_dir_exists_and_protected()` legt `index.php` und
   `.htaccess` im Log-Ordner an.
4. **Fehlerbehandlung**: `write_log_file()` und `ensure_log_dir_exists_and_protected()`
   prüfen Rückgabewerte und protokollieren Fehler via `error_log()`.
5. **Race Conditions**: Alle Schreibvorgänge laufen über `write_log_file()` mit `LOCK_EX`.
6. **Bulk-Updates & Core-Update-Robustheit**: `on_upgrader_process_complete()` unterstützt
   Massen-Updates mehrerer Plugins via Schleife und ist unter PHP 8+ gegen fehlende Keys
   bei Core-Updates abgesichert.
7. **Dauerhafte Log-Aufbewahrung**: Log-Dateien werden dauerhaft im Log-Ordner aufbewahrt
   (keine automatische Löschung/Rotation).

Zusätzlich wurde die im Admin-Menü verwendete, ungültige Capability `administrator` durch
`manage_options` ersetzt und der Konstanten-Präfix auf `GW_WP_UPDATE_LOG_*` vereinheitlicht.

## Offene Punkte / worauf Agents weiterhin achten sollten

- Es gibt weiterhin **keine automatisierten Tests** (siehe Abschnitt "Testen").
- Die Einrückung im Bestandscode ist weiterhin uneinheitlich (Tabs/Leerzeichen gemischt).

## Testen

Es gibt aktuell keine automatisierten Tests. Manuelle Tests laufen über eine lokale
WordPress-Installation:

1. Plugin in `wp-content/plugins/gw_wp_update_log/` verlinken/kopieren.
2. Aktivieren und ein Plugin-/Core-Update auslösen.
3. Prüfen, ob unter *Werkzeuge → Update log* neue Logeinträge erscheinen.

Agents, die Testabdeckung hinzufügen, sollten PHPUnit mit `WP_Mock` oder Brain Monkey
verwenden, um WordPress-Hooks zu mocken, statt eine vollständige WP-Instanz vorauszusetzen.

## Release-Prozess

1. Version im Plugin-Header (`gw_wp_update_log.php`) erhöhen.
2. Neuen Abschnitt in `CHANGELOG.md` (und ggf. `README.md`) ergänzen.
3. Release-Paket mit `./build.sh` erstellen (erzeugt ZIP-Dateien unter `dist/`).
4. Änderungen committen und taggen (`vX.Y`).
