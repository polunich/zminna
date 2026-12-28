<?php

/**
 * stands in for the service of Weglot that translates texts:
 * the web server of PHP answers each request by this script
 */

declare(strict_types=1);

require __DIR__ . '/translate-to-german.php';

$request = json_decode((string) file_get_contents('php://input'), true);
$words = is_array($request) ? $request['words'] ?? [] : [];
$texts = array_filter(
    array_column(is_array($words) ? $words : [], 'w'),
    is_string(...),
);

header('Content-Type: application/json');
echo json_encode([
    'from_words' => $texts,
    'to_words' => array_map(translateToGerman(...), $texts),
], JSON_THROW_ON_ERROR);
