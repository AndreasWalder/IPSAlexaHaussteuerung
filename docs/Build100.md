# Build 100 – Abschluss Jalousiesteuerung

- Alexa-Sprache über vorhandene GetHaus/HausBefehlIntent/SearchQuery-Slots:
  Einzeljalousie, Raum, Etage, Haus, Öffnen/Schließen/Stopp/Mitte/Lüften/Beschattung,
  Prozentposition, Position mit Lamelle, gespeicherte Szenen und Rückfragen.
- Namen/Synonyme aus dem bestätigten Bestand; keine generierten KNX-IDs.
  Unbekannte oder nicht eindeutige Aufträge werden abgelehnt. Die bestehende
  Alexa-Aktionsfreigabe sowie zentrale Wind-, Tür-, Sperr-, Zuordnungs- und
  Rückmeldeprüfungen bleiben wirksam. Wintergarten-Tür nur einzeln oder
  explizit in einer gespeicherten Szene. Reine Lamellenverstellung benötigt
  eine aktuelle bestätigte Position; kein zusätzlicher Höhenbefehl.
- Echo Show zeigt im bestehenden APL-Dialog den Auftrag mit Sollwerten und
  Sperrhinweisen bzw. die Ist-Rückmeldungen. Vorgemerkt ist nicht gefahren;
  erneute Statusfrage liest neue Rückmeldungen. Keine dauerhafte Live-Ansicht.
- Nach abgeschlossener Altbereinigung: optionaler geprüfter Abgleich der
  RoomsCatalog-Rückmeldungen in EDIT und PROD, nur bei identischem Inhalt,
  26 bestätigten Kanälen und Stillstand; mit Sicherungen und Schreibprüfung.
  DPT20-Byte-Lamellenrückmeldungen werden lokal in Prozent normalisiert;
  keine KNX-Schreibaktion. Nicht verfügbare Rückmeldungen werden angezeigt.
- Hausanalyse kennzeichnet exakte Fehler-Callbacks entfernter Altcontroller,
  ohne Meldungen auszufiltern. Schutzwerte und bestehende Fahrzeit-Lernlogik
  bleiben unverändert.

## Inbetriebnahme
Modul aktualisieren, Alexa-Instanz übernehmen (Aktionsskript aktualisieren),
Jalousie-Instanz prüfen: RoomsCatalog – aktuelle Jalousierückmeldungen.
Vorschau, Formular neu laden, bei passenden Änderungen bestätigen.
Beispiele: „Schließe alle Jalousien im Erdgeschoss“, „Fahre die Jalousie
Küche Fenster auf 32 Prozent und die Lamellen auf 0 Prozent“, „Starte
die Szene Abend“, „Welche Jalousien sind geschlossen?“, „Welche
Jalousienszenen gibt es?“. Dafür ist das bestehende Alexa-Modell mit
freier Spracheingabe erforderlich. Keine Fahrt bei Installation.
