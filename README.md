# Veiser Telefonbuch Verwaltung 2.4 (Symcon 9)

Repository: Alten Ordner `Telefonbuch` vollstaendig entfernen und durch `Veiser Telefonbuch Verwaltung` ersetzen. Nicht beide Ordner gleichzeitig im Repository behalten. library.json ersetzen. GUIDs unveraendert. Bestehende Instanz nicht loeschen. Modul aktualisieren, Instanzkonfiguration uebernehmen. Alte HTMLBox bleibt als ausgeblendetes Objekt erhalten, wird nicht mehr benutzt. In der Visualisierung die Instanz selbst verwenden, nicht die alte HTMLBox.

Importquelle 53680 auswaehlen und Import starten, falls noch nicht erfolgt. VoIP-Ziele per Instanzauswahl hinzufuegen; eigene Rufnummer bei Bedarf eintragen. Bestehende Incoming-Skripte bleiben unveraendert, bis die Anbindung erfolgt. VTB_NameSuchen($instanzID, $nummer) nutzt die letzten sieben Ziffern. VTB_AnrufSpeichern($instanzID, $vollstaendigeNummer, $voipID, $freigabe) protokolliert den tatsaechlich gemeldeten Freigabestatus. Keine Torsteuerung im Modul.

Tests: php tests/test.php (simulierte Symcon-API, kein echter Symcon-Lauf).
