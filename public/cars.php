<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
$params = $_GET;
$params['tab'] = 'cars';
header('Location: ' . BASE_URL . '/reception.php?' . http_build_query($params));
exit;
