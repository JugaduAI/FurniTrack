<?php
require_once "../config/database.php";
require_once "includes/auth.php";
requireSuperAdmin();

$pageTitle = "Dashboard";

$totalOwners = (int)$conn->query("
    SELECT COUNT(*) FROM users WHERE role = 'owner'
")->fetchColumn();

$totalStaff = (int)$conn->query("
    SELECT COUNT(*) FROM users WHERE role = 'staff'
")->fetchColumn();

$totalAdmins = (int)$conn->query("
    SELECT COUNT(*) FROM super_admins
")->fetchColumn();

$recentOwners = $conn->query("
    SELECT id, name, username, created_at
    FROM users
    WHERE role = 'owner'
    ORDER BY id DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

require_once "includes/layout.php";
?>

<style>
.dashboard-welcome{
    margin-bottom:28px;
}
.dashboard-welcome h2{
    font-size:25px;
    margin:0 0 7px;
    color:#f1f3f2;
}
.dashboard-welcome p{
    margin:0;
    color:#899391;
    font-size:14px;
}
.stats-grid{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:20px;
}
.stat-card{
    background:#131a1a;
    border:1px solid #25302e;
    border-radius:12px;
    padding:24px;
}
.stat-top{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:20px;
}
.stat-label{
    color:#929c98;
    font-size:14px;
    font-weight:600;
}
.stat-icon{
    width:42px;
    height:42px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#25251f;
    color:#d4b47c;
    border-radius:9px;
    font-size:17px;
}
.stat-number{
    color:#d4b47c;
    font-size:32px;
    font-weight:700;
}
.section-card{
    background:#131a1a;
    border:1px solid #25302e;
    border-radius:12px;
    margin-top:28px;
    overflow:hidden;
}
.section-header{
    padding:20px 22px;
    border-bottom:1px solid #25302e;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
}
.section-header h3{
    margin:0;
    font-size:17px;
}
.gold-link{
    color:#d4b47c;
    text-decoration:none;
    font-size:13px;
    font-weight:700;
}
.table-wrap{
    overflow-x:auto;
}
.owner-table{
    width:100%;
    border-collapse:collapse;
    min-width:550px;
}
.owner-table th{
    text-align:left;
    padding:15px 22px;
    color:#899391;
    font-size:12px;
    font-weight:600;
    background:#0f1515;
}
.owner-table td{
    padding:16px 22px;
    border-top:1px solid #25302e;
    font-size:13px;
    color:#e6e9e6;
}
.owner-table tr:hover td{
    background:#17201e;
}
.empty-state{
    padding:30px;
    text-align:center;
    color:#899391;
    font-size:14px;
}
@media(max-width:900px){
    .stats-grid{
        grid-template-columns:1fr;
    }
}
</style>

<div class="dashboard-welcome">
    <h2>Welcome to Super Admin Panel</h2>
    <p>Manage your FurniTrack Owner accounts and system access.</p>
</div>

<div class="stats-grid">

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-label">Total Owners</div>
            <div class="stat-icon"><i class="fa-solid fa-user-tie"></i></div>
        </div>
        <div class="stat-number"><?= $totalOwners ?></div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-label">Total Staff</div>
            <div class="stat-icon"><i class="fa-solid fa-users"></i></div>
        </div>
        <div class="stat-number"><?= $totalStaff ?></div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-label">Super Admin Accounts</div>
            <div class="stat-icon"><i class="fa-solid fa-shield-halved"></i></div>
        </div>
        <div class="stat-number"><?= $totalAdmins ?></div>
    </div>

</div>

<div class="section-card">

    <div class="section-header">
        <h3>Recently Added Owners</h3>
        <a href="owners.php" class="gold-link">View All Owners →</a>
    </div>

    <div class="table-wrap">
        <table class="owner-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Owner Name</th>
                    <th>Username</th>
                    <th>Created At</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($recentOwners): ?>

                    <?php foreach ($recentOwners as $owner): ?>
                        <tr>
                            <td>#<?= (int)$owner["id"] ?></td>
                            <td><?= htmlspecialchars($owner["name"], ENT_QUOTES, "UTF-8") ?></td>
                            <td><?= htmlspecialchars($owner["username"], ENT_QUOTES, "UTF-8") ?></td>
                            <td><?= htmlspecialchars($owner["created_at"], ENT_QUOTES, "UTF-8") ?></td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4" class="empty-state">
                            No Owner accounts found.
                        </td>
                    </tr>

                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<?php require_once "includes/footer.php"; ?>
