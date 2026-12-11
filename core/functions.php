<?php
/**
 * HouseRent — Shared Helper Functions
 *
 * Purpose:
 *   Centralizes HTML escaping, session/auth checks, phone normalization,
 *   and contributor points helper utilities used across all pages.
 *
 * Planned Business Logic: Sprint 2–5
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Escapes output safely for HTML rendering to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Checks whether a user is currently logged in.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}
