<?php
declare(strict_types=1);

$rawWord = trim((string)($_GET['word'] ?? ''));
$word = mb_strtolower($rawWord, 'UTF-8');

if (mb_strlen($word, 'UTF-8') < 2 || mb_strlen($word, 'UTF-8') > 40 || !preg_match('/^[\p{L}-]+$/u', $word)) {
    http_response_code(400);
    exit;
}

$whitelistFile = __DIR__ . '/corpus_whitelist.json';
if (!file_exists($whitelistFile)) {
    http_response_code(503);
    exit;
}

$whitelist = json_decode(file_get_contents($whitelistFile), true);
if (!is_array($whitelist) || !in_array($word, $whitelist, true)) {
    http_response_code(404);
    exit;
}

$cacheDir = __DIR__ . '/tts_cache';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0755, true);
}

$cacheFile = $cacheDir . '/' . hash('sha256', $word) . '.mp3';
if (file_exists($cacheFile) && filesize($cacheFile) > 100) {
    header('Content-Type: audio/mpeg');
    header('Cache-Control: public, max-age=2592000');
    readfile($cacheFile);
    exit;
}

$ch = curl_init('https://kunnskapstreet-tts-896645920854.europe-west1.run.app/tts');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['word' => $word]),
    CURLOPT_TIMEOUT => 15,
]);
$audio = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($audio === false || $httpCode !== 200 || strlen($audio) < 100) {
    http_response_code(502);
    exit;
}

@file_put_contents($cacheFile, $audio, LOCK_EX);

header('Content-Type: audio/mpeg');
header('Cache-Control: public, max-age=2592000');
echo $audio;
