<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=86400');

$allowedOrigins = ['https://voxcuriosa.no', 'https://www.voxcuriosa.no'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$rawWord = trim((string)($_GET['word'] ?? ''));
$lang = strtolower(trim((string)($_GET['lang'] ?? 'nb')));

$allowedLangs = [
    'nb' => 'Norsk bokmål', 'nn' => 'Norsk nynorsk', 'en' => 'Engelsk',
    'uk' => 'Ukrainsk', 'ar' => 'Arabisk', 'so' => 'Somali',
    'pl' => 'Polsk', 'ti' => 'Tigrinja', 'es' => 'Spansk',
    'ku' => 'Kurdisk', 'fa' => 'Persisk', 'vi' => 'Vietnamesisk',
    'tr' => 'Tyrkisk', 'th' => 'Thai', 'ur' => 'Urdu',
    'ru' => 'Russisk', 'prs' => 'Dari', 'ps' => 'Pashto',
    'sw' => 'Swahili', 'am' => 'Amharisk', 'fr' => 'Fransk', 'de' => 'Tysk',
];

if (!isset($allowedLangs[$lang])) {
    http_response_code(400);
    echo json_encode(['error' => 'Unsupported language']);
    exit;
}

$word = mb_strtolower($rawWord, 'UTF-8');
if (mb_strlen($word, 'UTF-8') < 2 || mb_strlen($word, 'UTF-8') > 40 || !preg_match('/^[\p{L}-]+$/u', $word)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid word']);
    exit;
}

$whitelistFile = __DIR__ . '/corpus_whitelist.json';
if (!file_exists($whitelistFile)) {
    http_response_code(503);
    echo json_encode(['error' => 'Whitelist unavailable']);
    exit;
}

$whitelist = json_decode(file_get_contents($whitelistFile), true);
if (!is_array($whitelist) || !in_array($word, $whitelist, true)) {
    http_response_code(404);
    echo json_encode(['error' => 'Word not in corpus']);
    exit;
}

$dbPath = __DIR__ . '/historien_lexicon.sqlite';
$db = new PDO('sqlite:' . $dbPath);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE IF NOT EXISTS translations (word_lemma TEXT NOT NULL, lang TEXT NOT NULL, json_payload TEXT NOT NULL, created_at INTEGER NOT NULL, PRIMARY KEY (word_lemma, lang))');
$db->exec('CREATE TABLE IF NOT EXISTS rate_limits (ip_hash TEXT NOT NULL, window_start INTEGER NOT NULL, count INTEGER NOT NULL, PRIMARY KEY (ip_hash, window_start))');
$db->exec('CREATE TABLE IF NOT EXISTS daily_quota (day TEXT PRIMARY KEY, ai_calls INTEGER NOT NULL)');

$stmt = $db->prepare('SELECT json_payload FROM translations WHERE word_lemma = :w AND lang = :l LIMIT 1');
$stmt->execute([':w' => $word, ':l' => $lang]);
$cached = $stmt->fetchColumn();
if ($cached !== false) {
    echo $cached;
    exit;
}

$ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . gmdate('Y-m-d'));
$hourWindow = (int)(floor(time() / 3600) * 3600);
$stmt = $db->prepare('SELECT count FROM rate_limits WHERE ip_hash = :ip AND window_start = :ws');
$stmt->execute([':ip' => $ipHash, ':ws' => $hourWindow]);
$ipCount = (int)($stmt->fetchColumn() ?: 0);
if ($ipCount >= 30) {
    http_response_code(429);
    echo json_encode(['error' => 'Rate limit exceeded', 'fallbackOnly' => true]);
    exit;
}

$today = gmdate('Y-m-d');
$stmt = $db->prepare('SELECT ai_calls FROM daily_quota WHERE day = :d');
$stmt->execute([':d' => $today]);
$dailyCount = (int)($stmt->fetchColumn() ?: 0);
if ($dailyCount >= 300) {
    http_response_code(429);
    echo json_encode(['error' => 'Daily AI cap reached', 'fallbackOnly' => true]);
    exit;
}

$endpoint = 'https://europe-west1-voxkunnskapeuropa.cloudfunctions.net/kunnskapstreetLookup';
$payload = json_encode(['word' => $word, 'lang' => $lang]);

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_TIMEOUT => 10,
]);
$response = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false || $httpCode < 200 || $httpCode >= 300) {
    http_response_code(502);
    echo json_encode(['error' => 'Upstream translation error', 'fallbackOnly' => true]);
    exit;
}

$parsed = json_decode($response, true);
if (!is_array($parsed) || !isset($parsed['translation'])) {
    http_response_code(502);
    echo json_encode(['error' => 'Invalid upstream JSON', 'fallbackOnly' => true]);
    exit;
}

$resultJson = json_encode([
    'word' => $word,
    'lang' => $lang,
    'definition' => (string)($parsed['definition'] ?? ''),
    'synonyms' => is_array($parsed['synonyms'] ?? null) ? array_values(array_slice($parsed['synonyms'], 0, 6)) : [],
    'translation' => (string)$parsed['translation'],
    'translatedDef' => (string)($parsed['translatedDef'] ?? ''),
], JSON_UNESCAPED_UNICODE);

$db->prepare('INSERT OR IGNORE INTO translations (word_lemma, lang, json_payload, created_at) VALUES (:w, :l, :j, :t)')
    ->execute([':w' => $word, ':l' => $lang, ':j' => $resultJson, ':t' => time()]);

$db->prepare('INSERT INTO rate_limits (ip_hash, window_start, count) VALUES (:ip, :ws, 1) ON CONFLICT(ip_hash, window_start) DO UPDATE SET count = count + 1')
    ->execute([':ip' => $ipHash, ':ws' => $hourWindow]);

$db->prepare('INSERT INTO daily_quota (day, ai_calls) VALUES (:d, 1) ON CONFLICT(day) DO UPDATE SET ai_calls = ai_calls + 1')
    ->execute([':d' => $today]);

echo $resultJson;
