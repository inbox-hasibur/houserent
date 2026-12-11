<?php
/**
 * HouseRent — To-Let Signboard OCR Extractor
 *
 * Purpose:
 *   Reads text from uploaded To-Let signboard images (Tesseract / OCR API)
 *   and parses contact phone numbers, monthly rent figures, and keywords
 *   (e.g., Flat, Room, Sublet, Godown/Gudam) to auto-fill post_tolet.php.
 *
 * Planned Business Logic: Sprint 3
 */

/**
 * Placeholder OCR extraction stub.
 *
 * @param string $imagePath Absolute or relative path to the uploaded signboard photo.
 * @return array{raw_text: string, phone: string, rent: string}
 */
function extract_signboard_info(string $imagePath): array
{
    // Placeholder for Sprint 3: invoke OCR engine and parse Bangladeshi phone/rent patterns.
    return [
        'raw_text' => '',
        'phone'    => '',
        'rent'     => '',
    ];
}
