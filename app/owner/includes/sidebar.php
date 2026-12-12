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

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 260px;
    height: 100vh;
    background: #111718;
    border-right: 1px solid #25302e;
    display: flex;
    flex-direction: column;
    z-index: 1000;
    transition: width 0.3s ease, transform 0.3s ease;
    overflow-y: auto;
    overflow-x: hidden;
}

.sidebar-logo {
    height: 75px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 22px;
    border-bottom: 1px solid #25302e;
    flex-shrink: 0;
}

.sidebar-logo .logo {
    font-size: 23px;
    font-weight: 700;
    white-space: nowrap;
}

.sidebar-logo .logo span {
    color: #c9a46a;
}

.collapse-btn {
    background: transparent;
    border: none;
    color: #c9a46a;
    font-size: 17px;
    cursor: pointer;
    padding: 8px;
}

.sidebar-user {
    padding: 20px;
    border-bottom: 1px solid #25302e;
}

.sidebar-user-name {
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 7px;
}

.sidebar-user-role {
    display: inline-block;
    background: #c9a46a18;
    color: #d7b67e;
    padding: 5px 11px;
    border-radius: 20px;
    font-size: 10px;
    letter-spacing: 1px;
}

.sidebar-menu {
    padding: 18px 12px;
    flex: 1;
}

.menu-heading {
    color: #68736f;
    font-size: 10px;
    letter-spacing: 1.5px;
    padding: 10px 12px;
    margin-bottom: 5px;
}

.menu-link {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 14px;
    margin-bottom: 5px;
    color: #9ba5a0;
    text-decoration: none;
    font-size: 12px;
    border-radius: 8px;
    transition: 0.25s;
    white-space: nowrap;
}

.menu-link i {
    width: 18px;
    text-align: center;
    font-size: 14px;
}

.menu-link:hover {
    background: #1c2825;
    color: #d4b47c;
}

.menu-link.active {
    background: #c9a46a20;
    color: #d4b47c;
    border-left: 3px solid #c9a46a;
}

.sidebar-bottom {
    padding: 15px 12px;
    border-top: 1px solid #25302e;
}

.logout-link {
    color: #e58b8b;
}

.logout-link:hover {
    background: #482626;
    color: #ffaaaa;
}

body.collapsed .sidebar {
    width: 78px;
}

body.collapsed .sidebar-logo {
    justify-content: center;
    padding: 0;
}

body.collapsed .sidebar-logo .logo,
body.collapsed .sidebar-user,
body.collapsed .menu-heading,
body.collapsed .menu-link span {
    display: none;
}

body.collapsed .collapse-btn {
    transform: rotate(180deg);
}

body.collapsed .menu-link {
    justify-content: center;
    padding: 14px 8px;
}

body.collapsed .menu-link i {
    font-size: 16px;
}

body.collapsed .sidebar-menu {
    padding: 18px 10px;
}

.sidebar-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.65);
    z-index: 999;
}

.mobile-menu {
    display: none;
    background: transparent;
    border: none;
    color: #d4b47c;
    font-size: 20px;
    cursor: pointer;
}

@media(max-width: 900px) {

    .sidebar {
        transform: translateX(-100%);
        width: 260px;
    }

    body.mobile-sidebar-open .sidebar {
        transform: translateX(0);
    }

    body.mobile-sidebar-open .sidebar-overlay {
        display: block;
    }

    body.collapsed .sidebar {
        width: 260px;
    }

    body.collapsed .sidebar-logo {
        justify-content: space-between;
        padding: 0 22px;
    }

    body.collapsed .sidebar-logo .logo,
    body.collapsed .sidebar-user,
    body.collapsed .menu-heading,
    body.collapsed .menu-link span {
        display: block;
    }

    body.collapsed .menu-link {
        justify-content: flex-start;
        padding: 12px 14px;
    }

    .mobile-menu {
        display: block;
    }
}

</style>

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
