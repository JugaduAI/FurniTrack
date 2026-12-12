<?php
$currentPage = basename($_SERVER["PHP_SELF"]);
?>

<style>
.super-sidebar{
    width:260px;
    min-width:260px;
    height:100vh;
    position:fixed;
    top:0;
    left:0;
    background:#080C13;
    border-right:1px solid #25302e;
    display:flex;
    flex-direction:column;
    z-index:1000;
    transition:all .3s ease;
}
.super-sidebar-brand{
    height:75px;
    min-height:75px;
    display:flex;
    align-items:center;
    padding:0 24px;
    border-bottom:1px solid #25302e;
    color:#d4b47c;
    font-size:19px;
    font-weight:700;
}
.super-sidebar-menu{
    padding:22px 14px;
    flex:1;
}
.super-sidebar-label{
    color:#78817e;
    font-size:11px;
    font-weight:700;
    letter-spacing:1.2px;
    padding:0 12px;
    margin:12px 0;
}
.super-sidebar-link{
    display:flex;
    align-items:center;
    gap:12px;
    padding:12px 14px;
    margin-bottom:6px;
    border-radius:8px;
    color:#899391;
    text-decoration:none;
    font-size:14px;
    font-weight:600;
    transition:.2s;
}
.super-sidebar-link:hover{
    background:#1b2422;
    color:#d4b47c;
}
.super-sidebar-link.active{
    background:#25251f;
    color:#d4b47c;
    border:1px solid #c9a46a40;
}
.super-sidebar-link .sidebar-icon{
    width:20px;
    text-align:center;
    font-size:17px;
}
.super-sidebar-bottom{
    padding:16px 14px;
    border-top:1px solid #25302e;
}
.super-sidebar-logout{
    color:#ef8888;
}
.super-sidebar-logout:hover{
    background:#2a1919;
    color:#ef8888;
}
@media(max-width:900px){
    .super-sidebar{
        transform:translateX(-100%);
    }
    .super-sidebar.open{
        transform:translateX(0);
    }
}
</style>

<aside class="super-sidebar" id="superSidebar">

    <div class="super-sidebar-brand">
        FurniTrack
    </div>

    <nav class="super-sidebar-menu">

        <div class="super-sidebar-label">
            MAIN MENU
        </div>

        <a href="dashboard.php"
           class="super-sidebar-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <span class="sidebar-icon">▦</span>
            Dashboard
        </a>

        <div class="super-sidebar-label">
            OWNER MANAGEMENT
        </div>

        <a href="owners.php"
           class="super-sidebar-link <?= $currentPage === 'owners.php' ? 'active' : '' ?>">
            <span class="sidebar-icon">♙</span>
            All Owners
        </a>

        <a href="add_owner.php"
           class="super-sidebar-link <?= $currentPage === 'add_owner.php' ? 'active' : '' ?>">
            <span class="sidebar-icon">＋</span>
            Create Owner
        </a>

        <div class="super-sidebar-label">
            STAFF MANAGEMENT
        </div>

        <a href="staff.php"
           class="super-sidebar-link <?= $currentPage === 'staff.php' ? 'active' : '' ?>">
            <span class="sidebar-icon">♧</span>
            All Staff
        </a>

        <a href="add_staff.php"
           class="super-sidebar-link <?= $currentPage === 'add_staff.php' ? 'active' : '' ?>">
            <span class="sidebar-icon">＋</span>
            Create Staff
        </a>

    </nav>

    <div class="super-sidebar-bottom">

        <a href="logout.php" class="super-sidebar-link super-sidebar-logout">
            <span class="sidebar-icon">↪</span>
            Logout
        </a>

    </div>

</aside>
