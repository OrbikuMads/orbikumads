# 📸 SnapShop – Foto knipsen, günstig kaufen

Mobile Web-App: Fotografiere ein Objekt, die KI erkennt es und du bekommst
sofort **Direkt-Links zum günstigsten Kauf im Internet** (Preisvergleich zuerst).

## So funktioniert's

1. **Foto** vom Gegenstand aufnehmen oder Bild auswählen
2. **KI-Erkennung** (Google Gemini Vision) bestimmt Produkt, Marke, Modell
3. **Günstig kaufen** – Buttons zu idealo, Google Shopping, Amazon, eBay,
   Kleinanzeigen mit dem passenden Suchbegriff. idealo/Google Shopping stehen
   oben, weil sie den **günstigsten Händlerpreis** liefern.

Wird kein Objekt sicher erkannt, kann man es manuell eingeben.

## Warum dieser Ansatz „so günstig wie möglich"

- **Betrieb:** kein Preisvergleich-Abo nötig. Es werden nur Such-Deeplinks
  gebaut (kostenlos). Einziger laufender Kostenpunkt ist die Bilderkennung –
  mit `gemini-2.0-flash` nur **Bruchteile eines Cents pro Foto**.
- **Ergebnis:** die App führt gezielt zu Preisvergleichen, die den
  **billigsten Anbieter** anzeigen.

## Aufbau

```
index.html            Mobile UI
assets/styles.css     Styling (dark, mobil)
assets/app.js         Kamera, Bild verkleinern, Anfrage, Links
api/recognize.php     Serverseitige Erkennung (API-Key bleibt geheim)
api/config.example.php  Konfig-Vorlage
```

## Einrichtung

1. `api/config.example.php` → `api/config.php` kopieren
2. Gemini-API-Key eintragen (kostenlos erstellen:
   <https://aistudio.google.com/apikey>)
3. Auf einen Server mit PHP + cURL legen (z. B. all-inkl / KAS via FTPS).

Für strenge DSGVO-Anforderungen kann in `config.php` auf `provider => 'vertex'`
(Google Vertex AI, EU-Region `europe-west4`) umgestellt werden – dann bleibt die
Bildverarbeitung in der EU.

## Datenschutz

- Fotos werden **nicht gespeichert** – nur zur Erkennung durchgereicht.
- Das Bild wird vor dem Upload im Browser auf max. 1024 px verkleinert.
- Der API-Key liegt ausschließlich serverseitig in `config.php` (nie im Browser,
  nicht im Git).

## Lokal testen

```bash
# im Projektordner
cp api/config.example.php api/config.php   # Key eintragen
php -S localhost:8000
# Browser: http://localhost:8000
```

Ohne konfigurierten Key funktioniert die **manuelle Suche** trotzdem
(Objekt eintippen → Kauf-Links).
