<?php
declare(strict_types=1);

/**
 * OOP MVC Medical Management System
 * Application configuration settings.
 */

$environment = strtolower(trim((string) (getenv('APP_ENV') ?: 'production')));
if (!in_array($environment, ['production', 'development', 'testing'], true)) {
    $environment = 'production';
}

define('APP_ENV', $environment);
define(
    'APP_DEBUG',
    in_array(APP_ENV, ['development', 'testing'], true)
);

define(
    'SESSION_NAME',
    trim((string) (getenv('SESSION_NAME') ?: 'medical_session'))
);

$timezone = trim((string) (getenv('APP_TIMEZONE') ?: 'UTC'));
try {
    $timezoneObject = new DateTimeZone($timezone);
    $timezone = $timezoneObject->getName();
} catch (Exception) {
    $timezone = 'UTC';
}

define('APP_TIMEZONE', $timezone);
date_default_timezone_set(APP_TIMEZONE);