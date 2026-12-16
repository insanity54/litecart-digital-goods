<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/digital_goods/bootstrap.php';

use LiteCartDigitalGoods\LiteCart\FulfillmentService;
use LiteCartDigitalGoods\LiteCart\Settings;
use LiteCartDigitalGoods\Logger;

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$expectedKey = trim((string) Settings::get('cron_key', ''));
$providedKey = isset($_GET['key']) ? (string) $_GET['key'] : '';

if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden']);
    exit;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (method_exists('session', 'close')) {
    session::close();
}

try {
    $result = (new FulfillmentService())->processDueWebhooks(100);

    echo json_encode([
        'ok' => true,
        'processed' => $result['processed'],
        'delivered' => $result['delivered'],
        'failed' => $result['failed'],
    ]);
} catch (\Throwable $e) {
    Logger::error('Digital goods cron endpoint failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Cron processing failed']);
}

exit;
