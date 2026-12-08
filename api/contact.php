<?php
// Saves the public contact form to the database.
require_once __DIR__ . '/bootstrap.php';

$data = input();
$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$message = trim($data['message'] ?? '');

if ($name === '' || $message === '') json_error('Please fill in your name and message.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Enter a valid email address.');
if (mb_strlen($message) > 2000) json_error('Message is too long (max 2000 characters).');

db()->prepare('INSERT INTO contact_messages (name, email, message) VALUES (?,?,?)')
    ->execute([mb_substr($name, 0, 120), $email, $message]);

json_out(['ok' => true, 'message' => 'Thank you! Your message has been received.']);