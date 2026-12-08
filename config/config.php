<?php
/*
 * Central settings for Stockify.
 * Change the database details to match your local MySQL or hosting database.
 */

return [
    // Display name used in titles and emails
    'app_name'   => 'Stockify',

    // Database connection
    'db_host'    => 'localhost',
    'db_name'    => 'stockify',
    'db_user'    => 'root',
    'db_pass'    => '',
    'db_charset' => 'utf8mb4',

    // Monthly subscription price in PKR
    'plan_price' => 6000,
];