<?php

// router for the PHP built-in server in transport tests: echoes the request method and body
header('Content-Type: application/json');
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'body' => file_get_contents('php://input'),
    'contentType' => $_SERVER['CONTENT_TYPE'] ?? null,
]);
