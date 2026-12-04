<?php
/**
 * Обработчик формы заявки: проверяет данные и отправляет заявку в Telegram.
 *
 * Требования: PHP 7.4+ с расширением curl (есть почти на любом хостинге).
 * Ключ бота хранится в config.php уровнем выше публичной папки, поэтому
 * его не видно ни в коде страницы, ни по прямой ссылке.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

const MONTHS = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function load_config(): array
{
    // Сначала ищем конфиг вне публичной папки, запасной вариант — рядом со скриптом
    foreach ([__DIR__ . '/../config.php', __DIR__ . '/config.php'] as $path) {
        if (is_file($path)) {
            $config = require $path;
            if (is_array($config)) {
                return $config;
            }
        }
    }
    return [];
}

function storage_dir(array $cfg): string
{
    return rtrim($cfg['storage_dir'] ?? (__DIR__ . '/../storage'), '/\\');
}

function log_line(array $cfg, string $file, string $text): void
{
    $dir = storage_dir($cfg);
    if (is_dir($dir) || @mkdir($dir, 0700, true)) {
        @file_put_contents($dir . '/' . $file, '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n", FILE_APPEND | LOCK_EX);
    }
}

/** Строка из POST: только текст, валидный UTF-8, без управляющих символов, обрезанная по длине. */
function field(string $key, int $max, bool $multiline = false): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || !preg_match('//u', $value)) {
        return '';
    }
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = (string) preg_replace($multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', ' ', $value);
    $value = (string) preg_replace('/[ \t]{2,}/u', ' ', $value);
    $value = (string) preg_replace('/\n{3,}/u', "\n\n", $value);
    $value = trim($value);
    if (preg_match_all('/./us', $value) > $max) {
        preg_match('/^.{0,' . $max . '}/us', $value, $m);
        $value = rtrim($m[0]) . '…';
    }
    return $value;
}

function normalize_phone(string $raw): ?string
{
    $d = (string) preg_replace('/\D/', '', $raw);
    if (strlen($d) === 10) {
        $d = '7' . $d;
    }
    if (strlen($d) !== 11 || ($d[0] !== '7' && $d[0] !== '8')) {
        return null;
    }
    return sprintf('+7 (%s) %s-%s-%s', substr($d, 1, 3), substr($d, 4, 3), substr($d, 7, 2), substr($d, 9, 2));
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Не больше $max заявок с одного IP за $window секунд. */
function rate_limited(array $cfg, string $ip): bool
{
    $max = (int) ($cfg['rate_limit_max'] ?? 5);
    $window = (int) ($cfg['rate_limit_window'] ?? 600);
    $dir = storage_dir($cfg) . '/ratelimit';
    if ($max <= 0 || (!is_dir($dir) && !@mkdir($dir, 0700, true))) {
        return false; // учёт вести негде — лучше принять заявку, чем потерять клиента
    }
    $fh = @fopen($dir . '/' . hash('sha256', $ip) . '.json', 'c+');
    if (!$fh) {
        return false;
    }
    flock($fh, LOCK_EX);
    $now = time();
    $hits = json_decode((string) stream_get_contents($fh), true);
    $hits = array_values(array_filter(is_array($hits) ? $hits : [], function ($t) use ($now, $window) {
        return is_int($t) && $t > $now - $window;
    }));
    $limited = count($hits) >= $max;
    if (!$limited) {
        $hits[] = $now;
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) json_encode($hits));
    flock($fh, LOCK_UN);
    fclose($fh);
    return $limited;
}

/** @return string|null текст ошибки или null, если сообщение доставлено */
function telegram_send(array $cfg, string $chatId, string $text): ?string
{
    if (!function_exists('curl_init')) {
        return 'на сервере не включено расширение curl';
    }
    $ch = curl_init('https://api.telegram.org/bot' . $cfg['bot_token'] . '/sendMessage');
    $options = [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => 'true',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
    ];
    // Проверку сертификата не отключаем. Можно указать свой файл корневых сертификатов,
    // а на Windows — взять их из системного хранилища.
    if (!empty($cfg['ca_bundle'])) {
        $options[CURLOPT_CAINFO] = $cfg['ca_bundle'];
    } elseif (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
    }
    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return 'нет связи с Telegram: ' . $error;
    }
    $data = json_decode((string) $response, true);
    if (!is_array($data) || ($data['ok'] ?? false) !== true) {
        return 'Telegram ответил ошибкой: ' . (is_array($data) ? ($data['description'] ?? 'без описания') : 'не JSON');
    }
    return null;
}

function page_label(string $url): string
{
    $parts = parse_url($url);
    if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
        return '';
    }
    return $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '/');
}

// ---------------------------------------------------------------------------

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'error' => 'Метод не поддерживается']);
}

$cfg = load_config();
date_default_timezone_set($cfg['timezone'] ?? 'Europe/Moscow');
$dryRun = !empty($cfg['dry_run']);
$chatIds = array_values(array_filter(array_map('strval', (array) ($cfg['chat_ids'] ?? []))));

if (!$dryRun && (empty($cfg['bot_token']) || !$chatIds)) {
    log_line($cfg, 'errors.log', 'Не заполнены bot_token или chat_ids в config.php');
    respond(500, ['ok' => false, 'error' => 'Форма временно не работает. Пожалуйста, позвоните нам.']);
}

// Заявки принимаем только со своего сайта, если список адресов задан
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = (array) ($cfg['allowed_origins'] ?? []);
if ($allowed && $origin !== '' && !in_array($origin, $allowed, true)) {
    respond(403, ['ok' => false, 'error' => 'Запрос с чужого сайта']);
}

// Спам-боты: заполнили скрытое поле или отправили форму быстрее, чем её можно заполнить.
// Отвечаем «успешно», чтобы бот не понял, что его отсеяли.
$started = (int) ($_POST['started'] ?? 0);
$minSeconds = (int) ($cfg['min_fill_seconds'] ?? 3);
if (field('website', 200) !== '' || $started <= 0 || (time() * 1000 - $started) < $minSeconds * 1000) {
    log_line($cfg, 'spam.log', 'Отсеяна заявка с IP ' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''));
    respond(200, ['ok' => true]);
}

$name = field('name', 60);
$phoneRaw = field('phone', 40);
$service = field('service', 100);
$comment = field('comment', 1000, true);
$page = page_label(field('page', 300)) ?: page_label($_SERVER['HTTP_REFERER'] ?? '');

$errors = [];
if (preg_match_all('/./us', $name) < 2) {
    $errors['name'] = 'Введите имя (минимум 2 буквы)';
}
$phone = normalize_phone($phoneRaw);
if ($phone === null) {
    $errors['phone'] = 'Введите телефон полностью';
}
if (($_POST['consent'] ?? '') !== '1') {
    $errors['consent'] = 'Нужно согласие на обработку данных';
}
if ($errors) {
    respond(422, ['ok' => false, 'errors' => $errors, 'error' => 'Проверьте поля формы']);
}

if (rate_limited($cfg, $_SERVER['REMOTE_ADDR'] ?? '')) {
    respond(429, ['ok' => false, 'error' => 'Слишком много заявок подряд. Попробуйте через несколько минут.']);
}

$now = new DateTimeImmutable();
$lines = [
    '📩 <b>' . h($cfg['title'] ?? 'Новая заявка с сайта') . '</b>',
    '',
    'Имя: ' . h($name),
    'Телефон: ' . h($phone),
];
if ($service !== '') {
    $lines[] = 'Услуга: ' . h($service);
}
if ($comment !== '') {
    $lines[] = 'Комментарий: ' . h($comment);
}
if ($page !== '') {
    $lines[] = 'Страница: ' . h($page);
}
$lines[] = 'Время: ' . (int) $now->format('j') . ' ' . MONTHS[(int) $now->format('n') - 1] . ', ' . $now->format('H:i');
$text = implode("\n", $lines);

if ($dryRun) {
    log_line($cfg, 'outbox.log', "\n" . $text);
    respond(200, ['ok' => true]);
}

$delivered = 0;
foreach ($chatIds as $chatId) {
    $error = telegram_send($cfg, $chatId, $text);
    if ($error === null) {
        $delivered++;
    } else {
        log_line($cfg, 'errors.log', 'Чат ' . $chatId . ': ' . $error);
    }
}

if ($delivered === 0) {
    respond(502, ['ok' => false, 'error' => 'Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам.']);
}
respond(200, ['ok' => true]);
