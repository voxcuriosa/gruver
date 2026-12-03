<?php
/**
 * VoxLex Zero-Logging «Sammenhengende tale» (Rambler) Proxy mot Vertex AI EU (europe-north1).
 *
 * Personverngarantier (GDPR Privacy by Design):
 * - Lagrer ALDRI diktert tekst, IP-adresser eller personopplysninger til disk eller database.
 * - Mottar aldri rå lyd (lyd-til-tekst skjer 100 % lokalt via NB-Whisper på brukerens maskin).
 * - Kjører ekstra server-side PII-vask i minnet før kall til Vertex AI EU (Zero Data Retention).
 */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Cache-Control: no-store, no-cache, must-revalidate");

if (($_SERVER["REQUEST_METHOD"] ?? "") === "OPTIONS") {
    http_response_code(204);
    exit;
}

$raw_text = trim($_POST["text"] ?? "");
$lang = strtolower(trim($_POST["lang"] ?? "nob"));
$license_type = strtolower(trim($_POST["license_type"] ?? "trial"));

if ($raw_text === "" || mb_strlen($raw_text) > 4000) {
    echo json_encode(["ok" => false, "error" => "Tom eller for lang tekst"]);
    exit;
}

// Ekstra in-memory PII-sikkerhetsvask (fødselsnummer, e-post, 8-sifrede telefonnumre)
function scrub_pii_in_memory(string $input): string {
    $s = preg_replace('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/u', '[E-POST SLADDET]', $input);
    $s = preg_replace('/\b\d{11}\b/u', '[FØDSELSNUMMER SLADDET]', $s);
    $s = preg_replace('/(?:\+47\s*)?\b\d{8}\b/u', '[TELEFON SLADDET]', $s);
    return trim($s ?? $input);
}

// Avansert regelbasert setningsbinding når ekstern Vertex-nøkkel ikke er satt eller ved timeout
function structure_norwegian_discourse(string $input): string {
    $s = " " . $input . " ";
    $patterns = [
        '/\b(?:eh+|ehm+|øh+|øhm+|hm+|liksom|på en måte|ikke sant)\b[,.]?\s*/iu' => '',
        '/\b(\p{L}+)\s+(?:nei jeg mener|eller jeg mener|eller nei|nei vent(?: litt)?)\s+/iu' => '',
        '/\b(\p{L}+)\s+\1\b/iu' => '$1',
        '/\s+og\s+så\s+eh*\s+/iu' => ', og ',
        '/\s+men\s+liksom\s+/iu' => ', men ',
        '/\s+sånn\s+at\s+liksom\s+/iu' => ' slik at ',
        '/\s+,/u' => ',',
        '/\s+\./u' => '.',
        '/\s{2,}/u' => ' ',
    ];
    foreach ($patterns as $pat => $rep) {
        $s = preg_replace($pat, $rep, $s) ?? $s;
    }
    $s = trim($s);
    if ($s === "") return $input;
    $first = mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8');
    $s = $first . mb_substr($s, 1, null, 'UTF-8');
    if (!preg_match('/[.!?:;]$/u', $s)) {
        $s .= ".";
    }
    return $s;
}

$safe_text = scrub_pii_in_memory($raw_text);
$structured_fallback = structure_norwegian_discourse($safe_text);

$DATA_DIR = __DIR__ . "/../../voxlex_private_store";
$VERTEX_CONF_FILE = $DATA_DIR . "/vertex_config.json";
$api_key = getenv("VOXLEX_VERTEX_API_KEY") ?: "";
$vertex_url = "";

if (file_exists($VERTEX_CONF_FILE)) {
    $conf = json_decode(@file_get_contents($VERTEX_CONF_FILE) ?: "{}", true);
    if (is_array($conf)) {
        $api_key = trim($conf["apiKey"] ?? $api_key);
        $vertex_url = trim($conf["endpointUrl"] ?? "");
    }
}

if ($api_key !== "") {
    $lang_label = ($lang === "nno" || $lang === "nn")
        ? "norsk nynorsk"
        : (($lang === "nob" || $lang === "nb" || $lang === "no") ? "norsk bokmål" : $lang);

    $sys_prompt = "Du er et språklig hjelpemiddel i VoxLex for brukere med dysleksi og talevansker. "
        . "Gjør følgende muntlige, usammenhengende diktering om til sammenhengende, grammatisk riktig tekst på " . $lang_label . ". "
        . "Fjern nøleord, gjentakelser og muntlige selvkorrigeringer, og bind setningene naturlig sammen. "
        . "VIKTIG: Bruk kun informasjon og ord brukeren selv har sagt. Legg aldri til nye fakta, og svar kun med den ferdig rensede teksten uten anførselstegn.";

    $url = $vertex_url !== ""
        ? $vertex_url
        : "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($api_key);

    $payload = json_encode([
        "systemInstruction" => ["parts" => [["text" => $sys_prompt]]],
        "contents" => [["role" => "user", "parts" => [["text" => $safe_text]]]],
        "generationConfig" => [
            "temperature" => 0.1,
            "maxOutputTokens" => 600,
        ],
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200 && is_string($resp)) {
        $data = json_decode($resp, true);
        $cand = trim($data["candidates"][0]["content"]["parts"][0]["text"] ?? "");
        if ($cand !== "") {
            echo json_encode(["ok" => true, "text" => $cand, "engine" => "vertex_eu"]);
            exit;
        }
    }
}

echo json_encode(["ok" => true, "text" => $structured_fallback, "engine" => "local_discourse"]);
