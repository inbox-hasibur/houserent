<?php
/**
 * HouseRent — To-Let Signboard OCR Extractor & Regex Parser
 *
 * Reads text from uploaded To-Let signboard photos using optional local Tesseract
 * or free-tier OCR.space cURL API (configured via core/local_config.php or .env),
 * extracts Bangladeshi/international phone numbers and rent clues, and falls back
 * gracefully to manual entry if OCR is offline or returns no matches.
 */

/**
 * Loads optional OCR settings from core/local_config.php or environment variables.
 */
function get_ocr_config(): array
{
    $config = [
        'ocr_api_key'  => (string) (getenv('OCR_SPACE_API_KEY') ?: 'helloworld'),
        'ocr_endpoint' => 'https://api.ocr.space/parse/image',
        'ocr_enabled'  => true,
    ];

    $localConfigPath = __DIR__ . '/local_config.php';
    if (file_exists($localConfigPath)) {
        $overrides = require $localConfigPath;
        if (is_array($overrides)) {
            foreach (['ocr_api_key', 'ocr_endpoint', 'ocr_enabled'] as $key) {
                if (array_key_exists($key, $overrides)) {
                    $config[$key] = $overrides[$key];
                }
            }
        }
    }

    return $config;
}

/**
 * Parses raw OCR text to detect phone numbers, monthly rent, and category clues.
 *
 * @return array{phone: string, rent: string, category: string}
 */
function parse_signboard_text(string $rawText): array
{
    $phone    = '';
    $rent     = '';
    $category = '';

    // 1. Prioritize Bangladeshi mobile numbers (+8801..., 8801..., 01...)
    if (preg_match('/(?:\+?88[\s.-]?)?0?1[3-9](?:[\s.-]?\d){8}\b/', $rawText, $bdMatch)) {
        $digits = preg_replace('/\D+/', '', $bdMatch[0]) ?? '';
        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            $digits = '0' . substr($digits, 3);
        } elseif (str_starts_with($digits, '1') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }
        if (strlen($digits) === 11) {
            $phone = $digits;
        }
    }

    // 2. Fallback to international phone patterns (8 to 15 digits, e.g. +34 612 345 678)
    if ($phone === '' && preg_match_all('/(?:\+\d{1,3}[\s.-]?)?(?:\(?\d{2,4}\)?[\s.-]?){2,4}\d{3,4}/', $rawText, $intlMatches)) {
        foreach ($intlMatches[0] as $candidate) {
            $digits = preg_replace('/\D+/', '', $candidate) ?? '';
            $len    = strlen($digits);
            if ($len >= 8 && $len <= 15) {
                $phone = str_starts_with(trim($candidate), '+') ? '+' . $digits : $digits;
                break;
            }
        }
    }

    // 3. Extract rent clue near currency/rent keywords (supports 18,000, 18k, 6.5k)
    if (preg_match('/(?:rent|bdt|tk|taka|eur|€|৳|\$)\s*[:=\-]?\s*(?:(?:bdt|tk|taka|eur|€|৳|\$)\s*)?(\d+(?:\.\d+)?)\s*k\b/i', $rawText, $kMatch)) {
        $num = (int) round(((float) $kMatch[1]) * 1000);
        if ($num >= 500 && $num <= 500000) {
            $rent = (string) $num;
        }
    } elseif (preg_match('/(?:rent|bdt|tk|taka|eur|€|৳|\$)\s*[:=\-]?\s*(?:(?:bdt|tk|taka|eur|€|৳|\$)\s*)?(\d{1,3}(?:,\d{3})+|\d{3,6})\b/i', $rawText, $rentMatch)) {
        $num = (int) str_replace(',', '', $rentMatch[1]);
        if ($num >= 500 && $num <= 500000) {
            $rent = (string) $num;
        }
    } elseif (preg_match('/(\d+(?:\.\d+)?)\s*k\s*(?:\/-|\s*tk|\s*bdt|\s*taka|\s*per\s*month|\/mo)/i', $rawText, $kSuffixMatch)) {
        $num = (int) round(((float) $kSuffixMatch[1]) * 1000);
        if ($num >= 500 && $num <= 500000) {
            $rent = (string) $num;
        }
    } elseif (preg_match('/(\d{1,3}(?:,\d{3})+|\d{4,6})\s*(?:\/-|\s*tk|\s*bdt|\s*taka|\s*per\s*month|\/mo)/i', $rawText, $rentSuffixMatch)) {
        $num = (int) str_replace(',', '', $rentSuffixMatch[1]);
        if ($num >= 500 && $num <= 500000) {
            $rent = (string) $num;
        }
    }

    // 4. Detect rental category keyword hints
    $lower = strtolower($rawText);
    if (preg_match('/\b(godown|gudam|warehouse|storage)\b/', $lower)) {
        $category = 'godown_sublet';
    } elseif (preg_match('/\b(sublet|sub-let|single room|seat)\b/', $lower)) {
        $category = 'room_sublet';
    } elseif (preg_match('/\b(office|commercial)\b/', $lower)) {
        $category = 'office';
    } elseif (preg_match('/\b(bachelor|mess|student)\b/', $lower)) {
        $category = 'bachelor';
    } elseif (preg_match('/\b(flat|family|apartment|to-let|tolet)\b/', $lower)) {
        $category = 'flat';
    }

    return [
        'phone'    => $phone,
        'rent'     => $rent,
        'category' => $category,
    ];
}

/**
 * Calls OCR.space via PHP cURL to read text from a local signboard image file.
 */
function run_ocr_space_curl(string $imagePath, array $config): string
{
    if (!function_exists('curl_init') || empty($config['ocr_enabled']) || empty($config['ocr_api_key'])) {
        return '';
    }

    $mimeType = 'image/jpeg';
    $info     = @getimagesize($imagePath);
    if (is_array($info) && !empty($info['mime'])) {
        $mimeType = (string) $info['mime'];
    }

    $ch = curl_init((string) $config['ocr_endpoint']);
    if ($ch === false) {
        return '';
    }

    $postFields = [
        'apikey'            => (string) $config['ocr_api_key'],
        'language'          => 'eng',
        'isOverlayRequired' => 'false',
        'OCREngine'         => '2',
        'file'              => new CURLFile($imagePath, $mimeType, basename($imagePath)),
    ];

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($response) || $httpCode !== 200) {
        return '';
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded) || !empty($decoded['IsErroredOnProcessing'])) {
        return '';
    }

    return trim((string) ($decoded['ParsedResults'][0]['ParsedText'] ?? ''));
}

/**
 * Extracts phone number, rent, and category clues from an uploaded signboard photo.
 *
 * @return array{ok: bool, raw_text: string, phone: string, rent: string, category: string, source: string, message: string}
 */
function extract_signboard_info(string $imagePath): array
{
    if ($imagePath === '' || !file_exists($imagePath)) {
        return [
            'ok'       => false,
            'raw_text' => '',
            'phone'    => '',
            'rent'     => '',
            'category' => '',
            'source'   => 'manual_fallback',
            'message'  => 'Image file not found. Please enter details manually.',
        ];
    }

    $rawText = run_ocr_space_curl($imagePath, get_ocr_config());
    $source  = ($rawText !== '') ? 'ocr_space' : 'manual_fallback';
    $parsed  = parse_signboard_text($rawText);

    if ($parsed['phone'] !== '') {
        $message = 'Detected phone number from signboard. Please verify before submitting.';
    } elseif ($rawText !== '') {
        $message = 'Text scanned, but no phone number matched. Please enter the phone manually.';
    } else {
        $message = 'Auto-scan did not detect text (offline or unclear photo). Please enter the phone manually.';
    }

    return [
        'ok'       => true,
        'raw_text' => $rawText,
        'phone'    => $parsed['phone'],
        'rent'     => $parsed['rent'],
        'category' => $parsed['category'],
        'source'   => $source,
        'message'  => $message,
    ];
}
