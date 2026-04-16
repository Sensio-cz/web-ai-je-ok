<?php
/**
 * Synchronizace prezentace OHK Přerov 16. 4. 2026
 *
 * Inspirováno: c:/weby/izus/docs/prezentace/celostatni-skoleni-2026-den1/sync.php
 *
 * GET  = vrátí aktuální stav (slide + break)
 * POST = zapíše stav (vyžaduje secret, JSON body)
 *
 * Stav (JSON):
 * {
 *   "slide": { "h": <int>, "v": <int>, "f": <int> },
 *   "break": {
 *     "active": <bool>,
 *     "startedAtMs": <int|null>,    // unix ms když byl spuštěn timer
 *     "totalSeconds": <int>,         // počáteční délka v sekundách
 *     "elapsedAtPause": <int|null>   // pokud paused, kolik sekund uplynulo
 *   },
 *   "ts": <unix timestamp>
 * }
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

// === Konfigurace ===
// Secret pro prezentujícího – PŘED NASAZENÍM ZMĚŇ!
$secret_default = 'OHK-PREROV-2026';
$env_file = __DIR__ . '/.env';
$secret = $secret_default;
if (file_exists($env_file)) {
  foreach (file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') continue;
    if (strpos($line, 'SYNC_SECRET=') === 0) {
      $secret = trim(substr($line, strlen('SYNC_SECRET=')));
    }
  }
}

// State soubor v podsložce – jen tahle podsložka potřebuje write permission, ne celá prezentace
$state_dir = __DIR__ . '/state';
if (!is_dir($state_dir)) { @mkdir($state_dir, 0775, true); }
$file = $state_dir . '/state.json';

// Diagnostický mode – pomáhá odhalit permission problémy
if (isset($_GET['diag'])) {
  echo json_encode([
    'php_user'        => function_exists('posix_geteuid') ? @posix_getpwuid(posix_geteuid())['name'] : 'unknown',
    'php_uid'         => function_exists('posix_geteuid') ? posix_geteuid() : null,
    'state_dir'       => $state_dir,
    'state_dir_exists'=> is_dir($state_dir),
    'state_dir_writable' => is_writable($state_dir),
    'parent_writable' => is_writable(__DIR__),
    'state_file'      => $file,
    'state_file_exists' => file_exists($file),
    'state_file_writable' => file_exists($file) ? is_writable($file) : null
  ], JSON_PRETTY_PRINT);
  exit;
}

// === GET = read ===
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  if (file_exists($file)) {
    readfile($file);
  } else {
    echo json_encode([
      'slide' => ['h' => 0, 'v' => 0, 'f' => -1],
      'break' => ['active' => false, 'startedAtMs' => null, 'totalSeconds' => 600, 'elapsedAtPause' => null],
      'ts' => time()
    ]);
  }
  exit;
}

// === POST = write ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $raw = file_get_contents('php://input');
  $data = json_decode($raw, true);

  if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid JSON']);
    exit;
  }
  if (($data['secret'] ?? '') !== $secret) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
  }
  unset($data['secret']);

  // Validate shape
  $state = [
    'slide' => [
      'h' => (int)($data['slide']['h'] ?? 0),
      'v' => (int)($data['slide']['v'] ?? 0),
      'f' => (int)($data['slide']['f'] ?? -1)
    ],
    'break' => [
      'active'         => (bool)($data['break']['active'] ?? false),
      'startedAtMs'    => isset($data['break']['startedAtMs']) ? (int)$data['break']['startedAtMs'] : null,
      'totalSeconds'   => (int)($data['break']['totalSeconds'] ?? 600),
      'elapsedAtPause' => isset($data['break']['elapsedAtPause']) ? (int)$data['break']['elapsedAtPause'] : null
    ],
    'ts' => time()
  ];

  if (file_put_contents($file, json_encode($state)) === false) {
    http_response_code(500);
    echo json_encode(['error' => 'write failed']);
    exit;
  }
  echo json_encode(['ok' => true, 'ts' => $state['ts']]);
  exit;
}

http_response_code(405);
echo json_encode(['error' => 'method not allowed']);
