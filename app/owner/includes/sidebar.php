<?php
$currentPage = basename($_SERVER['PHP_SELF']);

$menuGroups = [
    "MAIN MENU" => [
        ["dashboard.php", "Dashboard", "fa-house"],
        ["products.php", "Products", "fa-couch"],
        ["categories.php", "Categories", "fa-layer-group"],
        ["billing.php", "Create Bill", "fa-file-invoice-dollar"],
        ["bills.php", "All Bills", "fa-receipt"]
    ],
    "INVENTORY" => [
        ["inventory.php", "Inventory", "fa-boxes-stacked"],
        ["stock_adjustment.php", "Stock Adjustment", "fa-sliders"],
        ["stock_history.php", "Stock History", "fa-clock-rotate-left"]
    ],
    "BUSINESS" => [
        ["customers.php", "Customers", "fa-users"],
        ["suppliers.php", "Suppliers", "fa-truck-field"],
        ["purchases.php", "New Purchase", "fa-cart-shopping"],
        ["purchase_history.php", "Purchase History", "fa-clock"]
    ],
    "MANAGEMENT" => [
        ["reports.php", "Business Reports", "fa-chart-line"],
        ["staff.php", "Staff Management", "fa-user-gear"],
        ["audit_logs.php", "Audit Logs", "fa-clipboard-list"],
        ["settings.php", "Settings", "fa-gear"]
    ]
];
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" media="print" onload="this.media='all'"><noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"></noscript>



<aside class="sidebar">

    <div class="sidebar-logo">

        <div class="logo">
            Furni<span>Track</span>
        </div>

        <button class="collapse-btn" onclick="toggleSidebar()">
            <i class="fa-solid fa-angles-left"></i>
        </button>

    </div>

    <div class="sidebar-user">

        <div class="sidebar-user-name">
            <?= htmlspecialchars($_SESSION['name'] ?? 'Owner') ?>
        </div>

        <span class="sidebar-user-role">
            OWNER ACCOUNT
        </span>

    </div>

    <nav class="sidebar-menu">

        <?php foreach ($menuGroups as $heading => $links): ?>

            <div class="menu-heading">
                <?= htmlspecialchars($heading) ?>
            </div>

            <?php foreach ($links as $link): ?>

                <a href="<?= htmlspecialchars($link[0]) ?>"
                   class="menu-link <?= $currentPage === $link[0] ? 'active' : '' ?>">

                    <i class="fa-solid <?= htmlspecialchars($link[2]) ?>"></i>

                    <span>
                        <?= htmlspecialchars($link[1]) ?>
                    </span>

                </a>

            <?php endforeach; ?>

        <?php endforeach; ?>

    </nav>

    <div class="sidebar-bottom">

        <a href="../logout.php" class="menu-link logout-link">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>
        </a>

    </div>

</aside>

<div class="sidebar-overlay" onclick="closeMobileSidebar()"></div>

<script>

function toggleSidebar() {

    document.body.classList.toggle("collapsed");

    localStorage.setItem(
        "furnitrack_sidebar_collapsed",
        document.body.classList.contains("collapsed") ? "yes" : "no"
    );

}

function openMobileSidebar() {
    document.body.classList.add("mobile-sidebar-open");
}

function closeMobileSidebar() {
    document.body.classList.remove("mobile-sidebar-open");
}

if (localStorage.getItem("furnitrack_sidebar_collapsed") === "yes") {
    document.body.classList.add("collapsed");
}

document.querySelectorAll(".sidebar .menu-link").forEach(function(link) {

    link.addEventListener("click", function() {

        if (window.innerWidth <= 900) {
            closeMobileSidebar();
        }

    });

});

</script>
