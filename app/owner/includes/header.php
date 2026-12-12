<?php
$pageTitle = $pageTitle ?? "Owner Panel";
?>

<header class="header">

    <div class="header-left">

        <button class="mobile-menu" onclick="openMobileSidebar()">
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="header-title">
            <?= htmlspecialchars($pageTitle) ?>
        </div>

    </div>

    <div class="header-right">

        <span>
            <?= htmlspecialchars($_SESSION['name'] ?? 'Owner') ?>
        </span>

        <span class="header-date">
            <?= date("d M Y") ?>
        </span>

    </div>

</header>
