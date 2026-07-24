<?php
/**
 * SnapShop – Objekterkennung
 * ------------------------------------------------------------------
 * Nimmt ein Base64-JPEG entgegen, lässt es von einem Vision-Modell
 * analysieren und gibt strukturiertes JSON mit Produktinfos +
 * Suchbegriff zurück. Der API-Key bleibt serverseitig.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

/* ---- nur POST erlauben ---- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Nur POST erlaubt.']);
    exit;
}

/* ---- Konfiguration laden ---- */
$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    echo json_encode(['error' => 'Server nicht konfiguriert (config.php fehlt).']);
    exit;
}
$cfg = require $configFile;

/* ---- Eingabe lesen ---- */
$body = json_decode(file_get_contents('php://input'), true);
$imageB64 = $body['image'] ?? null;
if (!$imageB64 || !is_string($imageB64)) {
    http_response_code(400);
    echo json_encode(['error' => 'Kein Bild übermittelt.']);
    exit;
}

// evtl. data:-Prefix entfernen
if (strpos($imageB64, ',') !== false) {
    $imageB64 = substr($imageB64, strpos($imageB64, ',') + 1);
}
$decoded = base64_decode($imageB64, true);
if ($decoded === false) {
    http_response_code(400);
    echo json_encode(['error' => 'Ungültige Bilddaten.']);
    exit;
}
if (strlen($decoded) > ($cfg['max_image_bytes'] ?? 6291456)) {
    http_response_code(413);
    echo json_encode(['error' => 'Bild zu groß.']);
    exit;
}

/* ---- Prompt ---- */
$prompt = <<<PROMPT
Du bist ein Produkt-Erkennungs-Assistent für eine Shopping-App.
Analysiere das Bild und identifiziere das EINE zentrale, kaufbare Objekt.
Ignoriere Hintergrund, Hände und Nebensächliches.

Antworte AUSSCHLIESSLICH mit einem JSON-Objekt, ohne Markdown, ohne Erklärung,
in exakt dieser Struktur:

{
  "erkannt": true | false,
  "produkt": "kurzer, klarer Produktname",
  "marke": "Marke, falls erkennbar, sonst \"\"",
  "modell": "Modell/Variante, falls erkennbar, sonst \"\"",
  "kategorie": "Produktkategorie (z. B. Kopfhörer, Sneaker, Werkzeug)",
  "beschreibung": "ein kurzer Satz zu Farbe/Material/Merkmalen",
  "suchbegriff": "optimaler Suchbegriff für einen Preisvergleich (Marke + Modell + Typ)",
  "konfidenz": "hoch" | "mittel" | "niedrig"
}

Wenn kein kaufbares Objekt sicher erkennbar ist: "erkannt": false und in
"beschreibung" kurz begründen. Sprache: Deutsch.
PROMPT;

/* ---- Anbieter aufrufen ---- */
$provider = $cfg['provider'] ?? 'gemini';
$model = $cfg['model'] ?? 'gemini-2.0-flash';

try {
    if ($provider === 'vertex') {
        $rawText = callVertex($cfg, $model, $prompt, $imageB64);
    } else {
        $rawText = callGemini($cfg, $model, $prompt, $imageB64);
    }
} catch (Exception $e) {
    http_response_code(502);
    echo json_encode(['error' => 'Erkennung fehlgeschlagen: ' . $e->getMessage()]);
    exit;
}

/* ---- Modell-Text -> JSON ---- */
$parsed = extractJson($rawText);
if ($parsed === null) {
    echo json_encode([
        'erkannt'      => false,
        'beschreibung' => 'Antwort konnte nicht ausgewertet werden.',
    ]);
    exit;
}

echo json_encode($parsed, JSON_UNESCAPED_UNICODE);
exit;


/* ================================================================== *
 * Anbieter: Google Gemini API
 * ================================================================== */
function callGemini(array $cfg, string $model, string $prompt, string $imageB64): string {
    $key = $cfg['gemini_api_key'] ?? '';
    if (!$key || strpos($key, 'HIER_') === 0) {
        throw new Exception('Kein gültiger Gemini-API-Key konfiguriert.');
    }
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($key);

    $payload = [
        'contents' => [[
            'parts' => [
                ['text' => $prompt],
                ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $imageB64]],
            ],
        ]],
        'generationConfig' => [
            'temperature'      => 0.2,
            'responseMimeType' => 'application/json',
        ],
    ];

    $resp = httpPostJson($url, $payload, []);
    $json = json_decode($resp, true);
    $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if ($text === null) {
        $reason = $json['error']['message'] ?? 'unbekannter Fehler';
        throw new Exception($reason);
    }
    return $text;
}

/* ================================================================== *
 * Anbieter: Google Vertex AI (EU)
 * ================================================================== */
function callVertex(array $cfg, string $model, string $prompt, string $imageB64): string {
    $project  = $cfg['vertex_project'] ?? '';
    $location = $cfg['vertex_location'] ?? 'europe-west4';
    $token    = $cfg['vertex_access_token'] ?? '';
    if (!$project || !$token) {
        throw new Exception('Vertex AI nicht vollständig konfiguriert.');
    }
    $url = "https://{$location}-aiplatform.googleapis.com/v1/projects/{$project}"
         . "/locations/{$location}/publishers/google/models/{$model}:generateContent";

    $payload = [
        'contents' => [[
            'role'  => 'user',
            'parts' => [
                ['text' => $prompt],
                ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => $imageB64]],
            ],
        ]],
        'generationConfig' => [
            'temperature'      => 0.2,
            'responseMimeType' => 'application/json',
        ],
    ];

    $resp = httpPostJson($url, $payload, ['Authorization: Bearer ' . $token]);
    $json = json_decode($resp, true);
    $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if ($text === null) {
        $reason = $json['error']['message'] ?? 'unbekannter Fehler';
        throw new Exception($reason);
    }
    return $text;
}

/* ================================================================== *
 * Helfer
 * ================================================================== */
function httpPostJson(string $url, array $payload, array $extraHeaders): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $extraHeaders),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 45,
    ]);
    $resp = curl_exec($ch);
    if ($resp === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception('Netzwerkfehler: ' . $err);
    }
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 400) {
        $j = json_decode($resp, true);
        $msg = $j['error']['message'] ?? ('HTTP ' . $code);
        throw new Exception($msg);
    }
    return $resp;
}

/** Robustes Extrahieren des ersten JSON-Objekts aus einem Text. */
function extractJson(string $text): ?array {
    $text = trim($text);
    // ```json ... ``` Zäune entfernen
    $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);

    $decoded = json_decode($text, true);
    if (is_array($decoded)) return $decoded;

    // Fallback: erstes {...} herausschneiden
    $start = strpos($text, '{');
    $end   = strrpos($text, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $slice = substr($text, $start, $end - $start + 1);
        $decoded = json_decode($slice, true);
        if (is_array($decoded)) return $decoded;
    }
    return null;
}
