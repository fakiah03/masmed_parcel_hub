<?php
/**
 * MASMED Parcel Hub System
 * Shared HTML Header — included at the top of every page.
 * Expects $pageTitle to be set before including.
 * Expects $bodyClass (optional) and $currentPage (optional).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

$user        = isLoggedIn() ? getCurrentUser() : null;
$unreadCount = ($user) ? getUnreadCount((int)$user['user_id']) : 0;
$csrfToken   = $_SESSION['csrf_token'] ?? '';
$pageTitle   = $pageTitle ?? APP_NAME;
$bodyClass   = $bodyClass ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e($csrfToken) ?>">
  <meta name="description" content="MASMED Parcel Hub — University Parcel Management System">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($pageTitle) ?> | <?= APP_NAME ?></title>

  <!-- Bootstrap 5 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <!-- Google Fonts: Montserrat & Inter -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <!-- Custom CSS -->
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= time() ?>">
  <!-- Favicon -->
  <link rel="icon" href="<?= APP_URL ?>/assets/img/favicon.ico" type="image/x-icon">
</head>
<body class="<?= e($bodyClass) ?>">
