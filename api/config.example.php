<?php
/**
 * SnapShop – Konfiguration
 * ------------------------------------------------------------------
 * 1. Diese Datei nach  config.php  kopieren
 * 2. API-Key eintragen
 * 3. config.php NICHT ins Git committen (steht in .gitignore)
 *
 * Zwei Betriebsarten:
 *
 *  A) Google Gemini API (am einfachsten, sehr günstig)
 *     Key holen: https://aistudio.google.com/apikey
 *     PROVIDER = 'gemini'
 *
 *  B) Google Vertex AI (EU-Region, für strenge DSGVO-Anforderungen)
 *     PROVIDER = 'vertex'  und die VERTEX_* Werte setzen.
 *     Statt API-Key wird hier ein OAuth-Access-Token erwartet
 *     (z. B. über eine Service-Account-Kette erzeugt).
 */

return [
    // 'gemini' oder 'vertex'
    'provider' => 'gemini',

    // Vision-fähiges, günstiges Modell
    'model' => 'gemini-2.0-flash',

    // ---- Variante A: Gemini API ----
    'gemini_api_key' => 'HIER_DEINEN_GEMINI_API_KEY_EINTRAGEN',

    // ---- Variante B: Vertex AI (nur wenn provider = 'vertex') ----
    'vertex_project'      => '',          // GCP-Projekt-ID
    'vertex_location'     => 'europe-west4',
    'vertex_access_token' => '',          // gültiges OAuth2-Access-Token

    // Sicherheit: maximale Bildgröße in Bytes (nach Base64-Dekodierung)
    'max_image_bytes' => 6 * 1024 * 1024, // 6 MB
];
