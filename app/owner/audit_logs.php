<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("owner");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = "Audit Logs";

/* ---------------------------------
   HELPER FUNCTIONS
--------------------------------- */

function auditEscape($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function validAuditDate($date)
{
    if ($date === "") {
        return "";
    }

    $dateObject = DateTime::createFromFormat("Y-m-d", $date);

    if (!$dateObject || $dateObject->format("Y-m-d") !== $date) {
        return "";
    }

    return $date;
}

/* ---------------------------------
   FILTER VALUES
--------------------------------- */

$search = trim($_GET["search"] ?? "");
$userFilter = trim($_GET["user"] ?? "");
$actionFilter = trim($_GET["action"] ?? "");
$moduleFilter = trim($_GET["module"] ?? "");

$fromDate = validAuditDate($_GET["from_date"] ?? "");
$toDate = validAuditDate($_GET["to_date"] ?? "");

$error = "";

/* ---------------------------------
   BUILD FILTER QUERY
--------------------------------- */

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(
        user_name ILIKE :search_name
        OR description ILIKE :search_description
        OR ip_address ILIKE :search_ip
        OR user_agent ILIKE :search_agent
    )";

    $searchValue = "%" . $search . "%";

    $params[":search_name"] = $searchValue;
    $params[":search_description"] = $searchValue;
    $params[":search_ip"] = $searchValue;
    $params[":search_agent"] = $searchValue;
}

if ($userFilter !== "" && ctype_digit($userFilter)) {
    $where[] = "user_id = :user_id";
    $params[":user_id"] = (int)$userFilter;
}

if ($actionFilter !== "") {
    $where[] = "action = :action";
    $params[":action"] = $actionFilter;
}

if ($moduleFilter !== "") {
    $where[] = "module = :module";
    $params[":module"] = $moduleFilter;
}

if ($fromDate !== "") {
    $where[] = "DATE(created_at) >= :from_date";
    $params[":from_date"] = $fromDate;
}

if ($toDate !== "") {
    $where[] = "DATE(created_at) <= :to_date";
    $params[":to_date"] = $toDate;
}

$whereSQL = "";

if (!empty($where)) {
    $whereSQL = "WHERE " . implode(" AND ", $where);
}

/* ---------------------------------
   FETCH FILTER OPTIONS
--------------------------------- */

$stmt = $conn->query("
    SELECT DISTINCT user_id, user_name, user_role
    FROM audit_logs
    WHERE user_id IS NOT NULL
    ORDER BY user_name ASC
");

$auditUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $conn->query("
    SELECT DISTINCT action
    FROM audit_logs
    WHERE action != ''
    ORDER BY action ASC
");

$auditActions = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $conn->query("
    SELECT DISTINCT module
    FROM audit_logs
    WHERE module != ''
    ORDER BY module ASC
");

$auditModules = $stmt->fetchAll(PDO::FETCH_COLUMN);

/* ---------------------------------
   FETCH AUDIT STATISTICS
--------------------------------- */

$totalLogs = (int)$conn->query("
    SELECT COUNT(*) FROM audit_logs
")->fetchColumn();

$todayLogs = (int)$conn->query("
    SELECT COUNT(*)
    FROM audit_logs
    WHERE DATE(created_at) = CURRENT_DATE
")->fetchColumn();

$ownerLogs = (int)$conn->query("
    SELECT COUNT(*)
    FROM audit_logs
    WHERE user_role = 'owner'
")->fetchColumn();

$staffLogs = (int)$conn->query("
    SELECT COUNT(*)
    FROM audit_logs
    WHERE user_role = 'staff'
")->fetchColumn();

/* ---------------------------------
   FETCH FILTERED RECORDS
--------------------------------- */

$countStmt = $conn->prepare("
    SELECT COUNT(*)
    FROM audit_logs
    $whereSQL
");

$countStmt->execute($params);

$filteredLogs = (int)$countStmt->fetchColumn();

$stmt = $conn->prepare("
    SELECT
        id,
        user_id,
        user_name,
        user_role,
        action,
        module,
        description,
        ip_address,
        user_agent,
        created_at
    FROM audit_logs
    $whereSQL
    ORDER BY created_at DESC, id DESC
    LIMIT 500
");

$stmt->execute($params);

$auditLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ---------------------------------
   ACTION COLOR
--------------------------------- */

function auditActionColor($action)
{
    $action = strtoupper($action);

    if (
        strpos($action, "DELETE") !== false ||
        strpos($action, "REMOVE") !== false ||
        strpos($action, "FAILED") !== false
    ) {
        return "danger";
    }

    if (
        strpos($action, "CREATE") !== false ||
        strpos($action, "ADD") !== false ||
        strpos($action, "LOGIN") !== false
    ) {
        return "success";
    }

    if (
        strpos($action, "UPDATE") !== false ||
        strpos($action, "EDIT") !== false ||
        strpos($action, "ADJUST") !== false
    ) {
        return "warning";
    }

    return "neutral";
}

/* ---------------------------------
   DEVICE LABEL
--------------------------------- */

function auditDeviceLabel($userAgent)
{
    if (!$userAgent) {
        return "Unknown Device";
    }

    $browser = "Unknown Browser";
    $device = "Desktop";

    if (stripos($userAgent, "Edg/") !== false) {
        $browser = "Microsoft Edge";
    } elseif (stripos($userAgent, "Chrome/") !== false) {
        $browser = "Google Chrome";
    } elseif (stripos($userAgent, "Firefox/") !== false) {
        $browser = "Mozilla Firefox";
    } elseif (stripos($userAgent, "Safari/") !== false) {
        $browser = "Safari";
    }

    if (
        stripos($userAgent, "Android") !== false ||
        stripos($userAgent, "iPhone") !== false ||
        stripos($userAgent, "Mobile") !== false
    ) {
        $device = "Mobile";
    } elseif (stripos($userAgent, "Tablet") !== false ||
        stripos($userAgent, "iPad") !== false) {
        $device = "Tablet";
    }

    return $browser . " / " . $device;
}

require_once __DIR__ . "/includes/layout.php";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap');

/* PAGE */

.main-wrapper {
    background: #0b0f10 !important;
    min-height: 100vh;
}

.audit-page {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
    padding: 30px;
    box-sizing: border-box;
    color: #d5dcd8;
    font-family: 'DM Sans', sans-serif;
}

/* HEADING */

.audit-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 28px;
}

.audit-heading h1 {
    margin: 0 0 7px;
    color: #e0e5e1;
    font-size: 27px;
    font-weight: 700;
}

.audit-heading p {
    margin: 0;
    color: #899391;
    font-size: 13px;
}

.audit-date {
    color: #c9a46a;
    font-size: 13px;
}

/* STATISTICS */

.audit-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 25px;
}

.audit-stat {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 11px;
    padding: 21px;
    transition: 0.25s;
}

.audit-stat:hover {
    border-color: #c9a46a70;
    transform: translateY(-2px);
}

.audit-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}

.audit-stat-label {
    color: #899391;
    font-size: 12px;
    font-weight: 600;
}

.audit-stat-icon {
    width: 36px;
    height: 36px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #1b2422;
    border: 1px solid #303d38;
    border-radius: 8px;
    color: #d4b47c;
    font-size: 14px;
}

.audit-stat-value {
    color: #dfe5e1;
    font-size: 27px;
    font-weight: 700;
    line-height: 1;
}

.audit-stat-note {
    margin-top: 9px;
    color: #78817e;
    font-size: 11px;
}

/* FILTER CARD */

.audit-filter-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 11px;
    padding: 21px;
    margin-bottom: 22px;
}

.audit-filter-title {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 19px;
    color: #dfe5e1;
    font-size: 14px;
    font-weight: 700;
}

.audit-filter-title i {
    color: #c9a46a;
}

.audit-filter-grid {
    display: grid;
    grid-template-columns: 2fr repeat(5, minmax(0, 1fr));
    gap: 13px;
    align-items: end;
}

.audit-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
}

.audit-field label {
    color: #aab4af;
    font-size: 11px;
    font-weight: 600;
}

.audit-field input,
.audit-field select {
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    background: #0b0f10;
    border: 1px solid #293331;
    border-radius: 7px;
    padding: 11px 10px;
    color: #d5dcd8;
    font-family: inherit;
    font-size: 11px;
    outline: none;
}

.audit-field input:focus,
.audit-field select:focus {
    border-color: #c9a46a;
    box-shadow: 0 0 0 3px #c9a46a15;
}

.audit-field input::placeholder {
    color: #66716d;
}

.audit-filter-actions {
    display: flex;
    gap: 9px;
    margin-top: 17px;
}

.audit-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: 7px;
    padding: 10px 17px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    transition: 0.25s;
}

.audit-btn-primary {
    background: #c9a46a;
    border: 1px solid #c9a46a;
    color: #171512;
}

.audit-btn-primary:hover {
    background: #d4b47c;
    border-color: #d4b47c;
}

.audit-btn-secondary {
    background: #1b2422;
    border: 1px solid #303d38;
    color: #c4ceca;
}

.audit-btn-secondary:hover {
    border-color: #c9a46a;
    color: #d4b47c;
}

/* TABLE CARD */

.audit-table-card {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 11px;
    overflow: hidden;
}

.audit-table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    padding: 21px 23px;
    border-bottom: 1px solid #293331;
}

.audit-table-heading {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.audit-table-heading h2 {
    margin: 0;
    color: #dfe5e1;
    font-size: 15px;
    font-weight: 700;
}

.audit-table-heading p {
    margin: 0;
    color: #899391;
    font-size: 11px;
}

.audit-record-count {
    color: #c9a46a;
    font-size: 11px;
    font-weight: 600;
}

.audit-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.audit-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
    text-align: left;
}

.audit-table thead {
    background: #101615;
}

.audit-table th {
    padding: 14px 15px;
    color: #89968f;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.6px;
    white-space: nowrap;
    border-bottom: 1px solid #293331;
}

.audit-table td {
    padding: 16px 15px;
    color: #c4ceca;
    font-size: 11px;
    border-bottom: 1px solid #222c29;
    vertical-align: middle;
}

.audit-table tbody tr {
    transition: 0.2s;
}

.audit-table tbody tr:hover {
    background: #19211f;
}

.audit-table tbody tr:last-child td {
    border-bottom: none;
}

/* USER */

.audit-user {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 140px;
}

.audit-avatar {
    width: 33px;
    height: 33px;
    flex-shrink: 0;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #1b2422;
    border: 1px solid #303d38;
    border-radius: 50%;
    color: #d4b47c;
    font-size: 12px;
    font-weight: 700;
}

.audit-user-name {
    color: #dfe5e1;
    font-size: 11px;
    font-weight: 700;
}

.audit-user-role {
    margin-top: 4px;
    color: #899391;
    font-size: 10px;
    text-transform: capitalize;
}

/* BADGES */

.audit-badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    border-radius: 5px;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.3px;
    white-space: nowrap;
}

.audit-badge.success {
    background: #1b4935;
    color: #75d6a6;
    border: 1px solid #285d43;
}

.audit-badge.danger {
    background: #492626;
    color: #e89a9a;
    border: 1px solid #663434;
}

.audit-badge.warning {
    background: #493c25;
    color: #d9ba79;
    border: 1px solid #665333;
}

.audit-badge.neutral {
    background: #202a27;
    color: #aebbb4;
    border: 1px solid #34413c;
}

/* DESCRIPTION */

.audit-description {
    max-width: 260px;
    min-width: 170px;
    line-height: 1.6;
    color: #b5c0ba;
    overflow-wrap: anywhere;
}

/* IP */

.audit-ip {
    color: #d4b47c;
    font-family: monospace;
    font-size: 11px;
    white-space: nowrap;
}

.audit-device {
    color: #aab4af;
    font-size: 10px;
    white-space: nowrap;
}

.audit-time {
    color: #c4ceca;
    font-size: 11px;
    white-space: nowrap;
}

.audit-time small {
    display: block;
    margin-top: 5px;
    color: #78817e;
    font-size: 10px;
}

/* EMPTY STATE */

.audit-empty {
    padding: 55px 20px;
    text-align: center;
}

.audit-empty i {
    margin-bottom: 14px;
    color: #68756e;
    font-size: 30px;
}

.audit-empty h3 {
    margin: 0 0 7px;
    color: #d5dcd8;
    font-size: 15px;
}

.audit-empty p {
    margin: 0;
    color: #899391;
    font-size: 12px;
}

/* FOOTNOTE */

.audit-footer-note {
    padding: 15px 20px;
    border-top: 1px solid #293331;
    color: #78817e;
    font-size: 10px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media (max-width: 1200px) {
    .audit-filter-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
    .audit-page {
        padding: 24px 20px;
    }

    .audit-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .audit-page {
        padding: 20px 14px;
    }

    .audit-heading h1 {
        font-size: 23px;
    }

    .audit-stats {
        gap: 10px;
    }

    .audit-stat {
        padding: 15px;
    }

    .audit-stat-value {
        font-size: 23px;
    }

    .audit-filter-grid {
        grid-template-columns: 1fr;
    }

    .audit-filter-card {
        padding: 16px;
    }

    .audit-table-header {
        padding: 17px;
    }
}
</style>

<main class="audit-page">

    <!-- PAGE HEADING -->

    <div class="audit-heading">

        <div>
            <h1>Audit Logs</h1>

            <p>
                Track user activities, actions, IP addresses and timestamps.
            </p>
        </div>

        <div class="audit-date">
            <i class="far fa-calendar-alt"></i>
            <?= date("l, d F Y") ?>
        </div>

    </div>

    <!-- STATISTICS -->

    <div class="audit-stats">

        <div class="audit-stat">

            <div class="audit-stat-top">
                <span class="audit-stat-label">Total Activities</span>

                <div class="audit-stat-icon">
                    <i class="fas fa-list-check"></i>
                </div>
            </div>

            <div class="audit-stat-value">
                <?= number_format($totalLogs) ?>
            </div>

            <div class="audit-stat-note">
                All recorded activities
            </div>

        </div>

        <div class="audit-stat">

            <div class="audit-stat-top">
                <span class="audit-stat-label">Today's Activities</span>

                <div class="audit-stat-icon">
                    <i class="fas fa-calendar-day"></i>
                </div>
            </div>

            <div class="audit-stat-value">
                <?= number_format($todayLogs) ?>
            </div>

            <div class="audit-stat-note">
                Activities recorded today
            </div>

        </div>

        <div class="audit-stat">

            <div class="audit-stat-top">
                <span class="audit-stat-label">Owner Activities</span>

                <div class="audit-stat-icon">
                    <i class="fas fa-user-shield"></i>
                </div>
            </div>

            <div class="audit-stat-value">
                <?= number_format($ownerLogs) ?>
            </div>

            <div class="audit-stat-note">
                Actions performed by owner
            </div>

        </div>

        <div class="audit-stat">

            <div class="audit-stat-top">
                <span class="audit-stat-label">Staff Activities</span>

                <div class="audit-stat-icon">
                    <i class="fas fa-users"></i>
                </div>
            </div>

            <div class="audit-stat-value">
                <?= number_format($staffLogs) ?>
            </div>

            <div class="audit-stat-note">
                Actions performed by staff
            </div>

        </div>

    </div>

    <!-- FILTERS -->

    <div class="audit-filter-card">

        <div class="audit-filter-title">
            <i class="fas fa-filter"></i>
            Filter Activity Records
        </div>

        <form method="GET">

            <div class="audit-filter-grid">

                <div class="audit-field">

                    <label>Search Activity</label>

                    <input
                        type="text"
                        name="search"
                        placeholder="Search name, description, IP..."
                        value="<?= auditEscape($search) ?>"
                    >

                </div>

                <div class="audit-field">

                    <label>User</label>

                    <select name="user">

                        <option value="">All Users</option>

                        <?php foreach ($auditUsers as $user): ?>

                            <option
                                value="<?= (int)$user["user_id"] ?>"
                                <?= $userFilter == $user["user_id"] ? "selected" : "" ?>
                            >
                                <?= auditEscape($user["user_name"]) ?>
                                (<?= auditEscape($user["user_role"]) ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="audit-field">

                    <label>Action</label>

                    <select name="action">

                        <option value="">All Actions</option>

                        <?php foreach ($auditActions as $action): ?>

                            <option
                                value="<?= auditEscape($action) ?>"
                                <?= $actionFilter === $action ? "selected" : "" ?>
                            >
                                <?= auditEscape($action) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="audit-field">

                    <label>Module</label>

                    <select name="module">

                        <option value="">All Modules</option>

                        <?php foreach ($auditModules as $module): ?>

                            <option
                                value="<?= auditEscape($module) ?>"
                                <?= $moduleFilter === $module ? "selected" : "" ?>
                            >
                                <?= auditEscape($module) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="audit-field">

                    <label>From Date</label>

                    <input
                        type="date"
                        name="from_date"
                        value="<?= auditEscape($fromDate) ?>"
                    >

                </div>

                <div class="audit-field">

                    <label>To Date</label>

                    <input
                        type="date"
                        name="to_date"
                        value="<?= auditEscape($toDate) ?>"
                    >

                </div>

            </div>

            <div class="audit-filter-actions">

                <button type="submit" class="audit-btn audit-btn-primary">
                    <i class="fas fa-search"></i>
                    Apply Filters
                </button>

                <a
                    href="audit_logs.php"
                    class="audit-btn audit-btn-secondary"
                >
                    <i class="fas fa-rotate-left"></i>
                    Reset Filters
                </a>

            </div>

        </form>

    </div>

    <!-- AUDIT TABLE -->

    <div class="audit-table-card">

        <div class="audit-table-header">

            <div class="audit-table-heading">

                <h2>
                    <i class="fas fa-clock-rotate-left" style="color:#c9a46a;"></i>
                    Activity History
                </h2>

                <p>
                    User-wise record of system activities.
                </p>

            </div>

            <div class="audit-record-count">
                <?= number_format($filteredLogs) ?> RECORDS FOUND
            </div>

        </div>

        <?php if (empty($auditLogs)): ?>

            <div class="audit-empty">

                <i class="fas fa-folder-open"></i>

                <h3>No Activity Records Found</h3>

                <p>
                    No audit records match the selected filters.
                </p>

            </div>

        <?php else: ?>

            <div class="audit-table-wrap">

                <table class="audit-table">

                    <thead>

                        <tr>
                            <th>USER</th>
                            <th>ACTION</th>
                            <th>MODULE</th>
                            <th>DESCRIPTION</th>
                            <th>IP ADDRESS</th>
                            <th>DEVICE / BROWSER</th>
                            <th>DATE & TIME</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($auditLogs as $log): ?>

                            <?php
                                $userName = $log["user_name"] ?: "System";
                                $initial = strtoupper(substr($userName, 0, 1));
                                $actionClass = auditActionColor($log["action"]);
                            ?>

                            <tr>

                                <!-- USER -->

                                <td>

                                    <div class="audit-user">

                                        <div class="audit-avatar">
                                            <?= auditEscape($initial) ?>
                                        </div>

                                        <div>

                                            <div class="audit-user-name">
                                                <?= auditEscape($userName) ?>
                                            </div>

                                            <div class="audit-user-role">
                                                <?= auditEscape($log["user_role"]) ?>
                                                <?php if (!empty($log["user_id"])): ?>
                                                    #<?= (int)$log["user_id"] ?>
                                                <?php endif; ?>
                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <!-- ACTION -->

                                <td>

                                    <span class="audit-badge <?= auditEscape($actionClass) ?>">
                                        <?= auditEscape($log["action"]) ?>
                                    </span>

                                </td>

                                <!-- MODULE -->

                                <td>
                                    <?= auditEscape($log["module"]) ?>
                                </td>

                                <!-- DESCRIPTION -->

                                <td>

                                    <div class="audit-description">
                                        <?= auditEscape($log["description"] ?: "No description available.") ?>
                                    </div>

                                </td>

                                <!-- IP ADDRESS -->

                                <td>

                                    <span class="audit-ip">
                                        <?= auditEscape($log["ip_address"] ?: "Not Captured") ?>
                                    </span>

                                </td>

                                <!-- DEVICE -->

                                <td>

                                    <div
                                        class="audit-device"
                                        title="<?= auditEscape($log["user_agent"]) ?>"
                                    >
                                        <?= auditEscape(auditDeviceLabel($log["user_agent"])) ?>
                                    </div>

                                </td>

                                <!-- DATE & TIME -->

                                <td>

                                    <div class="audit-time">

                                        <?= date(
                                            "d M Y",
                                            strtotime($log["created_at"])
                                        ) ?>

                                        <small>
                                            <?= date(
                                                "h:i:s A",
                                                strtotime($log["created_at"])
                                            ) ?>
                                        </small>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

        <div class="audit-footer-note">

            <i class="fas fa-shield-halved"></i>

            Showing the latest 500 matching records. Older records remain
            stored in the database.

        </div>

    </div>

</main>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>
</body>
</html>
