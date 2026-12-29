<?php
/**
 * Swadista — Mapping Provider Configuration (Google Maps)
 * Configured via environment variable GOOGLE_MAPS_API_KEY or Admin -> Capacity & Fleet (config/maps_settings.json).
 */
$__mapsCfgFile = __DIR__ . '/maps_settings.json';
$__mapsCfg = file_exists($__mapsCfgFile) ? (json_decode(file_get_contents($__mapsCfgFile), true) ?: []) : [];

define('GOOGLE_MAPS_API_KEY', $__mapsCfg['api_key'] ?? (getenv('GOOGLE_MAPS_API_KEY') ?: ''));

function maps_is_configured() {
    return GOOGLE_MAPS_API_KEY !== '';
}
