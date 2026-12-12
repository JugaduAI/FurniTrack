<?php
require_once "includes/auth.php";
requireSuperAdmin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../config/database.php";

$pageTitle = "All Owners";

if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT id, name, username, is_active, created_at
    FROM users
    WHERE role = 'owner'
";

$params = [];

if ($search !== "") {
    $sql .= " AND (name ILIKE ? OR username ILIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$owners = $stmt->fetchAll(PDO::FETCH_ASSOC);

function ownerPageEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

require_once "includes/layout.php";
?>

<style>
.page-heading{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    flex-wrap:wrap;
    margin-bottom:25px;
}
.page-heading h2{
    margin:0 0 6px;
    font-size:23px;
}
.page-heading p{
    margin:0;
    color:#899391;
    font-size:13px;
}
.primary-btn{
    display:inline-block;
    padding:11px 18px;
    background:#c9a46a;
    color:#111;
    text-decoration:none;
    border-radius:8px;
    font-size:13px;
    font-weight:700;
}
.primary-btn:hover{
    background:#d4b47c;
}
.owner-card{
    background:#131a1a;
    border:1px solid #25302e;
    border-radius:12px;
    overflow:hidden;
}
.search-bar{
    padding:20px;
    border-bottom:1px solid #25302e;
    display:flex;
    gap:10px;
}
.search-bar input{
    flex:1;
    min-width:0;
    background:#0b0f10;
    border:1px solid #25302e;
    color:#f1f3f2;
    border-radius:8px;
    padding:11px 13px;
    outline:none;
}
.search-bar input:focus{
    border-color:#c9a46a;
}
.search-btn{
    background:#1b2422;
    color:#e6e9e6;
    border:1px solid #303d38;
    border-radius:8px;
    padding:10px 18px;
    cursor:pointer;
    font-weight:700;
}
.search-btn:hover{
    background:#c9a46a;
    color:#111;
}
.table-wrap{
    overflow-x:auto;
}
.owner-table{
    width:100%;
    border-collapse:collapse;
    min-width:1050px;
}
.owner-table th{
    padding:16px 20px;
    background:#0f1515;
    color:#929c98;
    text-align:left;
    font-size:12px;
}
.owner-table td{
    padding:16px 20px;
    border-top:1px solid #25302e;
    color:#e6e9e6;
    font-size:13px;
}
.owner-table tr:hover td{
    background:#17201e;
}
.owner-id{
    color:#d4b47c!important;
    font-weight:700;
}
.edit-btn,
.reset-btn,
.status-btn{
    display:inline-block;
    padding:7px 12px;
    border:1px solid #303d38;
    border-radius:7px;
    background:#1b2422;
    color:#d4b47c;
    text-decoration:none;
    font-size:12px;
    font-weight:700;
    cursor:pointer;
}
.edit-btn:hover,
.reset-btn:hover{
    background:#c9a46a;
    color:#111;
}
.status-btn.deactivate{
    color:#ef8888;
}
.status-btn.activate{
    color:#55c99a;
}
.status-btn:hover{
    background:#c9a46a;
    color:#111;
}
.owner-status{
    display:inline-block;
    padding:5px 10px;
    border-radius:20px;
    font-size:11px;
    font-weight:700;
}
.status-active{
    background:#173327;
    color:#55c99a;
}
.status-inactive{
    background:#351d1d;
    color:#ef8888;
}
.owner-actions{
    display:flex;
    align-items:center;
    gap:7px;
    flex-wrap:wrap;
}
.owner-actions form{
    margin:0;
}
.empty-state{
    text-align:center;
    padding:35px!important;
    color:#899391!important;
}
.owner-count{
    padding:14px 20px;
    color:#899391;
    font-size:12px;
    border-top:1px solid #25302e;
}
.owner-message{
    padding:12px 16px;
    margin-bottom:18px;
    border-radius:8px;
    background:#173327;
    color:#55c99a;
    font-size:13px;
}
@media(max-width:600px){
    .search-bar{
        flex-direction:column;
    }
    .search-btn{
        width:100%;
    }
}
</style>

<div class="page-heading">

    <div>
        <h2>Owner Management</h2>
        <p>View and manage all Owner accounts.</p>
    </div>

    <a href="add_owner.php" class="primary-btn">
        <i class="fa-solid fa-plus"></i> Create New Owner
    </a>

</div>

<?php
$messages = [
    "created" => "Owner account created successfully.",
    "updated" => "Owner details updated successfully.",
    "password_reset" => "Owner password reset successfully.",
    "status_updated" => "Owner account status updated successfully."
];

foreach ($messages as $key => $message):
    if (isset($_GET[$key])):
?>
    <div class="owner-message">
        <?= ownerPageEscape($message) ?>
    </div>
<?php
    endif;
endforeach;
?>

<div class="owner-card">

    <form method="GET" class="search-bar">

        <input
            type="text"
            name="search"
            placeholder="Search by owner name or username..."
            value="<?= ownerPageEscape($search) ?>"
        >

        <button type="submit" class="search-btn">
            <i class="fa-solid fa-search"></i> Search
        </button>

    </form>

    <div class="table-wrap">

        <table class="owner-table">

            <thead>
                <tr>
                    <th>OWNER ID</th>
                    <th>OWNER NAME</th>
                    <th>USERNAME</th>
                    <th>STATUS</th>
                    <th>CREATED DATE</th>
                    <th>ACTIONS</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!empty($owners)): ?>

                    <?php foreach ($owners as $owner): ?>

                        <tr>
                            <td class="owner-id">
                                #<?= (int)$owner["id"] ?>
                            </td>

                            <td>
                                <?= ownerPageEscape($owner["name"]) ?>
                            </td>

                            <td>
                                <?= ownerPageEscape($owner["username"]) ?>
                            </td>

                            <td>
                                <?php if ((int)$owner["is_active"] === 1): ?>
                                    <span class="owner-status status-active">
                                        Active
                                    </span>
                                <?php else: ?>
                                    <span class="owner-status status-inactive">
                                        Inactive
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= ownerPageEscape($owner["created_at"]) ?>
                            </td>

                            <td>
                                <div class="owner-actions">

                                    <a
                                        href="edit_owner.php?id=<?= (int)$owner["id"] ?>"
                                        class="edit-btn"
                                    >
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </a>

                                    <a
                                        href="reset_password.php?id=<?= (int)$owner["id"] ?>"
                                        class="reset-btn"
                                    >
                                        Reset Password
                                    </a>

                                    <form
                                        method="POST"
                                        action="set_owner_status.php"
                                        onsubmit="return confirm('Are you sure you want to change this Owner account status?');"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= ownerPageEscape($_SESSION["super_admin_csrf"]) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="owner_id"
                                            value="<?= (int)$owner["id"] ?>"
                                        >

                                        <?php if ((int)$owner["is_active"] === 1): ?>
                                            <button
                                                type="submit"
                                                class="status-btn deactivate"
                                            >
                                                Deactivate
                                            </button>
                                        <?php else: ?>
                                            <button
                                                type="submit"
                                                class="status-btn activate"
                                            >
                                                Activate
                                            </button>
                                        <?php endif; ?>
                                    </form>

                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty-state">
                            No Owner accounts found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <div class="owner-count">
        Total Owners Found: <?= count($owners) ?>
    </div>

</div>

<?php require_once "includes/footer.php"; ?>
