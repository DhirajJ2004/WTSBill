<?php

use WTSBill\Core\Config;
use WTSBill\Core\Session;
use WTSBill\Core\View;

$pageTitle = isset($title) && $title !== '' ? $title . ' — ' . Config::get('app.name', 'BillPro') : Config::get('app.name', 'BillPro');
$csrfToken = Session::csrfToken();
?>
<?php
$userTheme = \WTSBill\Core\Session::get('theme') ?? 'dark';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($userTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="/assets/images/logo.png">

    <!-- Native Design System Stylesheet -->
    <link rel="stylesheet" href="/assets/css/app.css">
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/ca-report.css">
    <script>
        (function() {
            try {
                var savedTheme = localStorage.getItem('wtsbill_theme') || 'light';
                document.documentElement.setAttribute('data-theme', savedTheme);
                if (localStorage.getItem('wtsbill_sidebar_collapsed') === '1' && window.innerWidth > 768) {
                    if (document.body) {
                        document.body.classList.add('sidebar-collapsed');
                    } else {
                        document.addEventListener('DOMContentLoaded', function() {
                            document.body.classList.add('sidebar-collapsed');
                        });
                    }
                }
            } catch(e) {}
        })();
        window.WTS_BASE_URL = <?= json_encode(app_base_path()) ?>;
    </script>
</head>
<body>
    <div class="erp-container">
        <!-- Sidebar Navigation Partial -->
        <?php include View::resolvePath('partials/sidebar'); ?>

        <!-- Main ERP Workspace -->
        <div class="erp-main">
            <!-- Header Partial -->
            <?php include View::resolvePath('partials/header'); ?>

            <!-- Page Content Slot -->
            <main class="erp-content">
                <?= $content ?? '' ?>
            </main>

            <!-- Footer Partial -->
            <?php include View::resolvePath('partials/footer'); ?>
        </div>
    </div>

    <!-- Toast Notifications Partial -->
    <?php include View::resolvePath('partials/toast'); ?>

    <!-- Native Client Script -->
    <script src="/assets/js/app.js"></script>
    <script src="/assets/js/jsQR.min.js"></script>
    <script src="/assets/js/qr-scanner.js"></script>
    <script src="/assets/js/session-idle.js"></script>
</body>
</html>
