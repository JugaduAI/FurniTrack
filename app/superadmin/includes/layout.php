<?php
require_once __DIR__ . "/auth.php";
requireSuperAdmin();

$pageTitle = $pageTitle ?? "Super Admin";

$adminName = $_SESSION["super_admin_name"] ?? "Super Admin";
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8") ?> | FurniTrack Super Admin</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
*{
    box-sizing:border-box;
}
html,body{
    margin:0;
    min-height:100%;
    background:#0b0f10;
    color:#f1f3f2;
    font-family:'DM Sans',sans-serif;
}
body{
    min-height:100vh;
}
.main-wrapper{
    margin-left:260px;
    min-height:100vh;
    display:flex;
    flex-direction:column;
    transition:margin-left .3s ease;
}
.super-header{
    height:75px;
    min-height:75px;
    background:#080C13;
    border-bottom:1px solid #25302e;
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:0 30px;
    position:sticky;
    top:0;
    z-index:500;
}
.header-left{
    display:flex;
    align-items:center;
    gap:16px;
}
.menu-toggle{
    width:38px;
    height:38px;
    border:1px solid #303d38;
    background:#131a1a;
    color:#d4b47c;
    border-radius:8px;
    cursor:pointer;
    font-size:16px;
}
.header-title{
    font-size:18px;
    font-weight:700;
    color:#f1f3f2;
}
.header-right{
    display:flex;
    align-items:center;
    gap:15px;
}
.admin-name{
    color:#d4b47c;
    font-size:14px;
    font-weight:600;
}
.admin-role{
    color:#899391;
    font-size:12px;
}
.page-content{
    padding:30px;
    flex:1;
    width:100%;
}
@media(max-width:900px){
    .main-wrapper{
        margin-left:0;
    }
    .super-header{
        padding:0 16px;
    }
    .page-content{
        padding:20px 16px;
    }
}
</style>
</head>

<body>

<?php require __DIR__ . "/sidebar.php"; ?>

<div class="main-wrapper">

    <header class="super-header">

        <div class="header-left">
            <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Toggle sidebar">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="header-title">
                <?= htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8") ?>
            </div>
        </div>

        <div class="header-right">
            <div>
                <div class="admin-name">
                    <?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?>
                </div>
                <div class="admin-role">Super Administrator</div>
            </div>
        </div>

    </header>

    <main class="page-content">
