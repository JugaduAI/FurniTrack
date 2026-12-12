<?php

$pageTitle = $pageTitle ?? "Staff Panel";

?>

<header class="header">

    <div class="header-left">

        <button
            type="button"
            class="mobile-menu"
            onclick="toggleSidebar()"
        >
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="header-title">
            <?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8") ?>
        </div>

    </div>

    <div class="header-right">

        <span>
            <?= htmlspecialchars($_SESSION["name"] ?? "Staff", ENT_QUOTES, "UTF-8") ?>
        </span>

        <span class="header-date">
            <?= date("d M Y") ?>
        </span>

    </div>

</header>
