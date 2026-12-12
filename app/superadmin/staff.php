<?php
require_once "includes/auth.php";
requireSuperAdmin();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../config/database.php";

$pageTitle = "Manage Staff";

if (empty($_SESSION["super_admin_csrf"])) {
    $_SESSION["super_admin_csrf"] = bin2hex(random_bytes(32));
}

$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT id, name, username, is_active, created_at
    FROM users
    WHERE role = 'staff'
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
$staffMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);

function staffListEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

require_once "includes/layout.php";
?>

<style>
.staff-container {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    padding: 22px;
}
.staff-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}
.staff-search {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
.staff-search input {
    padding: 11px 13px;
    background: #0b0f10;
    color: #f1f3f2;
    border: 1px solid #25302e;
    border-radius: 8px;
    outline: none;
}
.staff-btn {
    display: inline-block;
    padding: 10px 14px;
    background: #1b2422;
    color: #e6e9e6;
    border: 1px solid #303d38;
    border-radius: 8px;
    text-decoration: none;
    cursor: pointer;
    font-size: 13px;
}
.staff-btn:hover {
    border-color: #c9a46a;
    color: #d4b47c;
}
.staff-add {
    background: #c9a46a;
    color: #111;
    border-color: #c9a46a;
}
.staff-add:hover {
    background: #d4b47c;
    color: #111;
}
.staff-table-wrap {
    overflow-x: auto;
}
.staff-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}
.staff-table th {
    color: #d4b47c;
    text-align: left;
    padding: 14px 12px;
    border-bottom: 1px solid #25302e;
    font-size: 13px;
}
.staff-table td {
    color: #f1f3f2;
    padding: 14px 12px;
    border-bottom: 1px solid #25302e;
    font-size: 13px;
}
.staff-status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
}
.staff-active {
    background: #173327;
    color: #55c99a;
}
.staff-inactive {
    background: #351d1d;
    color: #ef8888;
}
.staff-actions {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
}
.staff-actions form {
    margin: 0;
}
.staff-danger {
    color: #ef8888;
}
.staff-success {
    color: #55c99a;
}
.staff-message {
    padding: 12px;
    border-radius: 8px;
    background: #173327;
    color: #55c99a;
    margin-bottom: 18px;
}
.staff-empty {
    color: #899391;
    text-align: center;
    padding: 30px;
}
@media(max-width:600px) {
    .staff-container {
        padding: 15px;
    }
    .staff-top {
        align-items: stretch;
    }
    .staff-search input {
        width: 100%;
    }
}
</style>

<div class="staff-top">
    <div>
        <h2 style="color:#f1f3f2; margin:0;">Staff Management</h2>
        <p style="color:#899391; margin:7px 0 0;">
            Manage all showroom staff accounts.
        </p>
    </div>

    <a href="add_staff.php" class="staff-btn staff-add">
        + Add New Staff
    </a>
</div>

<?php
$messages = [
    "created" => "Staff account created successfully.",
    "updated" => "Staff details updated successfully.",
    "password_reset" => "Staff password reset successfully.",
    "status_updated" => "Staff account status updated successfully."
];

foreach ($messages as $key => $message):
    if (isset($_GET[$key])):
?>
    <div class="staff-message">
        <?= staffListEscape($message) ?>
    </div>
<?php
    endif;
endforeach;
?>

<div class="staff-container">
    <div class="staff-top">
        <h3 style="color:#f1f3f2; margin:0;">All Staff Accounts</h3>

        <form method="GET" class="staff-search">
            <input
                type="text"
                name="search"
                placeholder="Search name or username"
                value="<?= staffListEscape($search) ?>"
            >
            <button type="submit" class="staff-btn">Search</button>
            <?php if ($search !== ""): ?>
                <a href="staff.php" class="staff-btn">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="staff-table-wrap">
        <table class="staff-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($staffMembers)): ?>
                    <tr>
                        <td colspan="6" class="staff-empty">
                            No staff accounts found.
                        </td>
                    </tr>
                <?php else: ?>

                    <?php foreach ($staffMembers as $staff): ?>
                        <tr>
                            <td>#<?= (int)$staff["id"] ?></td>

                            <td>
                                <?= staffListEscape($staff["name"]) ?>
                            </td>

                            <td>
                                <?= staffListEscape($staff["username"]) ?>
                            </td>

                            <td>
                                <?php if ((int)$staff["is_active"] === 1): ?>
                                    <span class="staff-status staff-active">
                                        Active
                                    </span>
                                <?php else: ?>
                                    <span class="staff-status staff-inactive">
                                        Inactive
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= staffListEscape($staff["created_at"]) ?>
                            </td>

                            <td>
                                <div class="staff-actions">

                                    <a
                                        href="edit_staff.php?id=<?= (int)$staff["id"] ?>"
                                        class="staff-btn"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        href="reset_staff_password.php?id=<?= (int)$staff["id"] ?>"
                                        class="staff-btn"
                                    >
                                        Reset Password
                                    </a>

                                    <form
                                        method="POST"
                                        action="set_staff_status.php"
                                        onsubmit="return confirm('Are you sure you want to change this staff account status?');"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= staffListEscape($_SESSION["super_admin_csrf"]) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="staff_id"
                                            value="<?= (int)$staff["id"] ?>"
                                        >

                                        <?php if ((int)$staff["is_active"] === 1): ?>
                                            <button
                                                type="submit"
                                                class="staff-btn staff-danger"
                                            >
                                                Deactivate
                                            </button>
                                        <?php else: ?>
                                            <button
                                                type="submit"
                                                class="staff-btn staff-success"
                                            >
                                                Activate
                                            </button>
                                        <?php endif; ?>
                                    </form>

                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once "includes/footer.php"; ?>
