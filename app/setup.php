<?php
// The code is generated in the private schema and consumed in the same transaction as account creation.
if (!$conn->query('SELECT 1 FROM initial_setup WHERE NOT EXISTS (SELECT 1 FROM super_admins)')->fetchColumn()) {
    http_response_code(404);
    exit('Setup has already been completed.');
}
$_SESSION['setup_csrf'] ??= bin2hex(random_bytes(32));
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim((string)($_POST['code'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    if (!hash_equals($_SESSION['setup_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Refresh the page and try again.';
    } elseif (!$name || strlen($name) > 150 || !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/D', $username)) {
        $error = 'Enter your name and a username of 3 to 50 letters, numbers, dots, underscores or hyphens.';
    } elseif (strlen($pass) < 12 || strlen($pass) > 72 || $pass !== ($_POST['confirm'] ?? '')) {
        $error = 'Choose a password of 12 to 72 bytes and enter it twice.';
    } else {
        $conn->beginTransaction();
        $consume = $conn->prepare('DELETE FROM initial_setup WHERE code = ?');
        $consume->execute([$code]);
        if ($consume->rowCount() !== 1) {
            $conn->rollBack();
            $error = 'This activation code is invalid or has already been used.';
        } else {
            $stmt = $conn->prepare('INSERT INTO super_admins (name, username, password) VALUES (?, ?, ?)');
            $stmt->execute([$name, $username, password_hash($pass, PASSWORD_DEFAULT)]);
            $conn->commit();
            unset($_SESSION['setup_csrf']);
            session_regenerate_id(true);
            header('Location: /superadmin_login.php', true, 303);
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Set up FurniTrack</title>
<style>
*{box-sizing:border-box}body{background:#0b0f10;color:#f4f7f6;font:16px/1.5 system-ui,sans-serif;margin:0}
main{max-width:480px;margin:5vh auto;padding:28px}small{color:#69d4ae;letter-spacing:.12em}
h1{font-size:28px;line-height:1.25;margin:10px 0}p{color:#a4b4b0}label{display:block;margin-top:16px}
input,button{display:block;width:100%;font:inherit;border-radius:9px;padding:11px 14px;margin-top:6px}
input{background:#161d1c;border:1px solid #374440;color:inherit}input:focus{outline:2px solid #69d4ae}
button{border:0;background:#69d4ae;color:#062219;font-weight:650;margin-top:24px;cursor:pointer}
[role=alert]{color:#ffaaa7}
</style></head><body><main>
<small>FURNITRACK</small>
<h1>Create the first super admin</h1>
<p>Use the one-time activation code from your database. After signing in, add a showroom owner to access inventory and billing.</p>
<?php if ($error): ?><p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<form method="post">
<input type="hidden" name="csrf_token" value="<?= $_SESSION['setup_csrf'] ?>">
<label>Activation code<input name="code" type="password" required autocomplete="off"></label>
<label>Full name<input name="name" required autocomplete="name" maxlength="150"></label>
<label>Admin username<input name="username" required minlength="3" maxlength="50" autocomplete="username"></label>
<label>Password<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<label>Confirm password<input type="password" name="confirm" required autocomplete="new-password"></label>
<button>Create super admin</button></form></main></body></html>
