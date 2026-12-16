<?php
require_once "../config/database.php";
require_once "../includes/auth.php";
require_once "../includes/audit.php";

requireRole("owner");

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $name = trim($_POST["name"] ?? "");

        if ($name === "") {
            $error = "Category name is required.";
        } else {
            try {
                $stmt = $conn->prepare("
                    INSERT INTO categories (name)
                    VALUES (?)
                ");
                $stmt->execute([$name]);

                $categoryId = (int)$conn->lastInsertId();

                // AUDIT LOG
                logAudit(
                    "CREATE",
                    "Categories",
                    "Created category: " . $name . " (ID: " . $categoryId . ")"
                );

                $message = "Category added successfully!";

            } catch (PDOException $e) {
                $error = "Category already exists or could not be added.";
            }
        }
    }
}

if (isset($_GET["delete"])) {

    $id = (int) $_GET["delete"];

    if (!hash_equals($_SESSION["csrf_token"], $_GET["token"] ?? "")) {
        $error = "Invalid delete request.";
    } else {
        try {

            // GET CATEGORY NAME
            $stmt = $conn->prepare("
                SELECT name
                FROM categories
                WHERE id = ?
            ");
            $stmt->execute([$id]);

            $categoryName = $stmt->fetchColumn();

            if ($categoryName === false) {
                $error = "Category not found.";
            } else {

                // CHECK LINKED PRODUCTS
                $stmt = $conn->prepare("
                    SELECT COUNT(*)
                    FROM products
                    WHERE category_id = ?
                ");
                $stmt->execute([$id]);

                if ((int)$stmt->fetchColumn() > 0) {
                    $error = "This category is linked to products and cannot be deleted.";
                } else {

                    // DELETE CATEGORY
                    $stmt = $conn->prepare("
                        DELETE FROM categories
                        WHERE id = ?
                    ");
                    $stmt->execute([$id]);

                    if ($stmt->rowCount() > 0) {

                        // AUDIT LOG
                        logAudit(
                            "DELETE",
                            "Categories",
                            "Deleted category: " . $categoryName . " (ID: " . $id . ")"
                        );

                        $message = "Category deleted successfully.";

                    } else {
                        $error = "Unable to delete this category.";
                    }
                }
            }

        } catch (PDOException $e) {
            $error = "Unable to delete this category.";
        }
    }
}

$categories = $conn->query("
    SELECT c.id, c.name, COUNT(p.id) AS product_count
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    GROUP BY c.id, c.name
    ORDER BY c.name
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Category Management";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title> ELEV-IQ FurniTrack| Categories</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="includes/layout.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --bg: #0b0f10;
            --panel: #131a1a;
            --gold: #c9a46a;
            --gold-light: #e0c18e;
            --text: #f1f3f2;
            --muted: #899391;
            --border: #293331;
        }

        body {
            background: var(--bg);
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            min-height: 100vh;
        }

        .container {
            max-width: 1250px;
            width: 100%;
            margin: auto;
            padding: 38px 30px;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .page-heading h1 {
            font-size: 27px;
            font-weight: 700;
            letter-spacing: -0.5px;
            margin-bottom: 7px;
        }

        .page-heading p {
            color: var(--muted);
            font-size: 13px;
        }

        .page-tag {
            background: #c9a46a15;
            color: var(--gold-light);
            border: 1px solid #c9a46a35;
            border-radius: 20px;
            padding: 9px 15px;
            font-size: 11px;
            font-weight: 600;
        }

        .panel {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 27px;
            margin-bottom: 22px;
            box-shadow: 0 8px 25px #00000012;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 23px;
        }

        .panel-heading h2 {
            font-size: 16px;
            font-weight: 600;
        }

        .panel-heading span {
            font-size: 11px;
            color: var(--muted);
        }

        .form-row {
            display: flex;
            gap: 14px;
            align-items: end;
        }

        .form-group {
            flex: 1;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            color: #c0c7c3;
            margin-bottom: 9px;
            font-weight: 500;
        }

        .form-group input {
            width: 100%;
            height: 47px;
            background: #0b1010;
            border: 1px solid #34403c;
            border-radius: 7px;
            padding: 0 14px;
            color: var(--text);
            font-family: inherit;
            font-size: 13px;
            outline: none;
            transition: 0.25s;
        }

        .form-group input:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px #c9a46a12;
        }

        .form-group input::placeholder {
            color: #626d68;
        }

        .submit-btn {
            height: 47px;
            padding: 0 23px;
            background: var(--gold);
            border: 1px solid var(--gold);
            border-radius: 7px;
            color: #17130d;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.25s;
            white-space: nowrap;
        }

        .submit-btn:hover {
            background: var(--gold-light);
            border-color: var(--gold-light);
            transform: translateY(-1px);
        }

        .message,
        .error {
            padding: 13px 16px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 18px;
        }

        .message {
            background: #163c2c;
            border: 1px solid #286448;
            color: #79d5a7;
        }

        .error {
            background: #462525;
            border: 1px solid #713c3c;
            color: #ff9999;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 550px;
        }

        thead {
            background: #0e1414;
        }

        th {
            text-align: left;
            padding: 15px 16px;
            color: #89968f;
            font-size: 10px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            border-bottom: 1px solid var(--border);
        }

        td {
            padding: 16px;
            color: #e1e6e2;
            font-size: 12px;
            border-bottom: 1px solid #252e2c;
        }

        tbody tr {
            transition: 0.2s;
        }

        tbody tr:hover {
            background: #ffffff05;
        }

        .category-name {
            display: flex;
            align-items: center;
            gap: 11px;
            font-weight: 600;
        }

        .category-icon {
            width: 34px;
            height: 34px;
            background: #c9a46a17;
            border: 1px solid #c9a46a30;
            border-radius: 8px;
            display: grid;
            place-items: center;
            color: var(--gold);
            font-size: 15px;
        }

        .count-badge {
            display: inline-block;
            background: #202b28;
            color: #b7c8be;
            border: 1px solid #34443c;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
        }

        .delete-btn {
            display: inline-block;
            background: #402323;
            color: #ff9999;
            border: 1px solid #713c3c;
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 10px;
            text-decoration: none;
            transition: 0.2s;
        }

        .delete-btn:hover {
            background: #632d2d;
        }

        .in-use {
            color: #899391;
            font-size: 11px;
        }

        .empty-state {
            text-align: center;
            padding: 45px 15px;
            color: var(--muted);
            font-size: 13px;
        }

        .empty-icon {
            font-size: 30px;
            color: var(--gold);
            margin-bottom: 12px;
        }

        @media (max-width: 650px) {
            .container {
                padding: 27px 15px;
            }

            .page-heading {
                align-items: flex-start;
                gap: 15px;
                flex-direction: column;
            }

            .page-heading h1 {
                font-size: 23px;
            }

            .panel {
                padding: 20px 15px;
            }

            .form-row {
                flex-direction: column;
                align-items: stretch;
            }

            .submit-btn {
                width: 100%;
            }

            .panel-heading {
                gap: 10px;
            }

            .page-tag {
                display: none;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/includes/layout.php"; ?>

<main class="container">

    <div class="page-heading">
        <div>
            <h1>Category Management</h1>
            <p>Organize and manage your showroom furniture categories.</p>
        </div>

        <div class="page-tag">
            INVENTORY MANAGEMENT
        </div>
    </div>

    <section class="panel">

        <div class="panel-heading">
            <h2>Add New Category</h2>
            <span>CREATE CATEGORY</span>
        </div>

        <?php if ($message): ?>
            <div class="message">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="form-row">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
            >

            <div class="form-group">
                <label for="name">Category Name</label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    placeholder="e.g. Premium Sofa, Wooden Bed..."
                    maxlength="100"
                    required
                >
            </div>

            <button type="submit" class="submit-btn">
                + Add Category
            </button>

        </form>

    </section>

    <section class="panel">

        <div class="panel-heading">
            <h2>All Categories</h2>
            <span><?= count($categories) ?> CATEGORIES</span>
        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Category Details</th>
                        <th>Products Linked</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($categories): ?>

                        <?php foreach ($categories as $category): ?>

                            <tr>
                                <td>
                                    <div class="category-name">
                                        <div class="category-icon">◇</div>
                                        <?= htmlspecialchars($category["name"]) ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="count-badge">
                                        <?= (int)$category["product_count"] ?> Products
                                    </span>
                                </td>

                                <td>
                                    <?php if ((int)$category["product_count"] === 0): ?>

                                        <a
                                            class="delete-btn"
                                            href="?delete=<?= (int)$category["id"] ?>&token=<?= urlencode($_SESSION["csrf_token"]) ?>"
                                            onclick="return confirm('Are you sure you want to delete this category?')"
                                        >
                                            Delete
                                        </a>

                                    <?php else: ?>

                                        <span class="in-use">
                                            Currently in use
                                        </span>

                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="3">
                                <div class="empty-state">
                                    <div class="empty-icon">◇</div>
                                    No categories found.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>

</body>
</html>
