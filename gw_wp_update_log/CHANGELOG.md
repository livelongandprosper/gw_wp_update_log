# Changelog

Alle nennenswerten Änderungen an diesem Plugin werden in dieser Datei dokumentiert.

Das Format orientiert sich an [Keep a Changelog](https://keepachangelog.com/de/1.0.0/),
die Versionierung folgt so weit sinnvoll [Semantic Versioning](https://semver.org/lang/de/).

## [0.4]

### Hinzugefügt
- Automatisiertes Build- und Packaging-Skript (`build.sh`) zur Erstellung von installationsfertigen WordPress-Plugin-ZIP-Dateien unter `dist/` samt LESS-Kompilierung.
- Schutz des Log-Verzeichnisses (`wp-content/gw_wp_update_logs/`) gegen direkten
  Web-Zugriff durch automatisch angelegte `index.php` und `.htaccess`.
- Automatische Log-Rotation: Log-Dateien werden per täglichem WP-Cron-Job
  (`gw_wp_update_log_cleanup`) gelöscht, sobald sie älter als
  `GW_WP_UPDATE_LOG_RETENTION_DAYS` (Standard: 90 Tage) sind.
- Fehlerbehandlung für `mkdir()` und `file_put_contents()`: Schreibfehler werden nun via
  `error_log()` protokolliert statt stillschweigend ignoriert.
- Schutz gegen Race Conditions beim Schreiben der Log-Dateien durch `LOCK_EX`.
- Unterstützung für Bulk-Updates mehrerer Plugins in einem Vorgang.

### Geändert
- Ausgabe von Dateinamen und Dateiinhalten in `gw_wp_display_update_log_page()` wird jetzt
  über `esc_html()`/`esc_textarea()` escaped (Schutz gegen XSS).
- Der `raw`-Parameter der Log-Seite wird nun über `isset()`/`sanitize_text_field()` geprüft;
  zusätzlich wird die Berechtigung explizit per `current_user_can( 'manage_options' )`
  verifiziert.
- Die im Admin-Menü verwendete Capability wurde von der ungültigen Rollen-Bezeichnung
  `administrator` auf die korrekte Capability `manage_options` korrigiert.
- Namensraum-Bereinigung: Konstanten wurden von `GW_WP_UPDATEURLS_*` zu `GW_WP_UPDATE_LOG_*` korrigiert.

### Behoben
- PHP 8+ Kompatibilität und Warning-Behebung bei WordPress-Core-Updates (fehlender `$options['plugins']`-Schlüssel).
- Absicherung der `get_plugin_data()`-Verfügbarkeit bei Cron- und CLI-Aufrufen via `require_once`.

## [0.3]

### Geändert
- Log-Nachricht bei Plugin-Aktivierung angepasst, um klarer zu kennzeichnen, dass es sich
  um die Aktivierung des Plugins handelt.
- Interne Initialisierung von Variablen bereinigt.
- Veraltete `WP_DEBUG`-Definition entfernt.
- Code-Kommentare aktualisiert.

### Behoben
- Diverse kleinere Bugfixes bei der Erzeugung der Log-Dateien.

## [0.2]

### Hinzugefügt
- Zusätzliche "short"-Log-Datei, die Updates kommagetrennt in einer Zeile zusammenfasst,
  um den Text leichter in E-Mails kopieren zu können.
- Kurztext wird beim Anzeigen zusätzlich in einem `<textarea>` dargestellt, damit er sich
  leichter markieren und kopieren lässt.

### Geändert
- Backend-Stylesheet überarbeitet (Umstellung auf LESS-Quelle unter `src/css/`).
- Sprachdateien (`.po`/`.mo`) aktualisiert; nicht mehr benötigte CSS-Dateien entfernt.

### Behoben
- Bugfix bei der Erkennung von Plugin- bzw. Core-Updates.

## [0.1]

### Hinzugefügt
- Initiale Veröffentlichung.
- Protokollierung von Plugin- und WordPress-Core-Updates über den
  `upgrader_process_complete`-Hook.
- Backend-Seite unter *Werkzeuge → Update log* zur Anzeige der Log-Dateien.
