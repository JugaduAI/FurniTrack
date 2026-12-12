<?php
require_once "../config/database.php";
require_once "../includes/auth.php";

requireLogin();
requireRole("owner");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$success = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {


    try {
        if (
            empty($_POST["csrf_token"]) ||
            !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
        ) {
            throw new Exception("Invalid security token. Please refresh the page.");
        }

        $settings = [
            "showroom_name" => trim($_POST["showroom_name"] ?? ""),
            "showroom_address" => trim($_POST["showroom_address"] ?? ""),
            "showroom_phone" => trim($_POST["showroom_phone"] ?? ""),
            "showroom_email" => trim($_POST["showroom_email"] ?? ""),
            "bill_footer" => trim($_POST["bill_footer"] ?? ""),
            "bill_prefix" => trim($_POST["bill_prefix"] ?? ""),
            "default_low_stock_limit" => trim($_POST["default_low_stock_limit"] ?? ""),
            "currency_symbol" => trim($_POST["currency_symbol"] ?? ""),
            "gst_enabled" => ($_POST["gst_enabled"] ?? "0") === "1" ? "1" : "0",
            "gst_rate" => trim($_POST["gst_rate"] ?? "18"),
            "gstin" => strtoupper(trim($_POST["gstin"] ?? ""))
        ];

        if ($settings["showroom_name"] === "") {
            throw new Exception("Showroom name is required.");
        }

        if (
            $settings["showroom_email"] !== "" &&
            !filter_var($settings["showroom_email"], FILTER_VALIDATE_EMAIL)
        ) {
            throw new Exception("Enter a valid email address.");
        }

        if (
            !ctype_digit($settings["default_low_stock_limit"]) ||
            (int)$settings["default_low_stock_limit"] < 1
        ) {
            throw new Exception("Low stock limit must be at least 1.");
        }

        if ($settings["bill_prefix"] === "") {
            throw new Exception("Bill prefix is required.");
        }

        if (
            !is_numeric($settings["gst_rate"]) ||
            (float)$settings["gst_rate"] < 0 ||
            (float)$settings["gst_rate"] > 100
        ) {
            throw new Exception("GST rate must be between 0 and 100.");
        }

        if (
            $settings["gst_enabled"] === "1" &&
            (float)$settings["gst_rate"] <= 0
        ) {
            throw new Exception("Enter a valid GST rate before enabling GST.");
        }

        if (
            $settings["gstin"] !== "" &&
            !preg_match(
                '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',
                $settings["gstin"]
            )
        ) {
            throw new Exception("Enter a valid GSTIN number.");
        }

        $stmt = $conn->prepare("
            SELECT setting_value
            FROM settings
            WHERE setting_key = 'showroom_logo'
        ");

        $stmt->execute();

        $settings["showroom_logo"] = $stmt->fetchColumn() ?: "";

        if (
            isset($_FILES["showroom_logo"]) &&
            $_FILES["showroom_logo"]["error"] !== UPLOAD_ERR_NO_FILE
        ) {
            if ($_FILES["showroom_logo"]["error"] !== UPLOAD_ERR_OK) {
                throw new Exception("Logo upload failed.");
            }

            if ($_FILES["showroom_logo"]["size"] > 2 * 1024 * 1024) {
                throw new Exception("Logo size must be under 2 MB.");
            }

            $imageInfo = getimagesize($_FILES["showroom_logo"]["tmp_name"]);

            if (!$imageInfo) {
                throw new Exception("Please upload a valid image.");
            }

            $allowedTypes = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            $mime = $imageInfo["mime"];

            if (!isset($allowedTypes[$mime])) {
                throw new Exception("Only JPG, PNG and WEBP files are allowed.");
            }

            $bytes = file_get_contents($_FILES["showroom_logo"]["tmp_name"]);
            if ($bytes === false) throw new Exception("Failed to read image.");
            $settings["showroom_logo"] = "data:" . $mime . ";base64," . base64_encode($bytes);
        }

        $conn->beginTransaction();

        $stmt = $conn->prepare("
            INSERT INTO settings (setting_key, setting_value)
            VALUES (:setting_key, :setting_value)
            ON CONFLICT (setting_key) DO UPDATE SET
            setting_value = EXCLUDED.setting_value, updated_at = NOW()
        ");

        foreach ($settings as $key => $value) {
            $stmt->execute([
                ":setting_key" => $key,
                ":setting_value" => $value
            ]);
        }

        $conn->commit();

        $success = "Settings updated successfully.";

    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }


        $error = $e->getMessage();
    }
}

$stmt = $conn->query("
    SELECT setting_key, setting_value
    FROM settings
");

$savedSettings = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $savedSettings[$row["setting_key"]] = $row["setting_value"];
}

function furnitrackSettingValue($key, $settings, $default = "")
{
    return htmlspecialchars(
        $settings[$key] ?? $default,
        ENT_QUOTES,
        "UTF-8"
    );
}

$pageTitle = "Settings";

require_once __DIR__ . "/includes/layout.php";
?>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap');

html,
body {
    background: #0b0f10 !important;
    color: #f1f3f2 !important;
    font-family: 'DM Sans', sans-serif !important;
}

body {
    margin: 0;
}

.main-wrapper {
    background: #0b0f10 !important;
    min-height: 100vh;
    color: #f1f3f2;
    font-family: 'DM Sans', sans-serif;
}

.settings-page {
    max-width: 1450px;
    width: 100%;
    margin: 0 auto;
    padding: 30px;
    box-sizing: border-box;
    color: #f1f3f2;
    font-family: 'DM Sans', sans-serif;
}

.settings-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 30px;
}

.settings-heading h1 {
    color: #f1f3f2;
    font-size: 27px;
    font-weight: 700;
    margin: 0 0 7px;
}

.settings-heading p {
    color: #899391;
    font-size: 13px;
    margin: 0;
}

.settings-date {
    color: #c9a46a;
    font-size: 13px;
}

.settings-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #c9a46a;
    color: #111;
    border: 1px solid #c9a46a;
    border-radius: 8px;
    padding: 12px 22px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.3s;
}

.settings-save:hover {
    background: #d4b47c;
    border-color: #d4b47c;
    transform: translateY(-2px);
}

.settings-alert {
    padding: 14px 17px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
}

.settings-success {
    background: #1b4935;
    border: 1px solid #285d43;
    color: #65d5a0;
}

.settings-error {
    background: #4a2424;
    border: 1px solid #663434;
    color: #f18c8c;
}

.settings-section {
    background: #131a1a;
    border: 1px solid #25302e;
    border-radius: 12px;
    margin-bottom: 22px;
    overflow: hidden;
    transition: 0.3s;
}

.settings-section:hover {
    border-color: #c9a46a70;
}

.settings-section-header {
    padding: 22px 23px;
    border-bottom: 1px solid #293331;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.settings-section-heading {
    display: flex;
    align-items: center;
    gap: 14px;
}

.settings-section-icon {
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    background: #1b2422;
    border: 1px solid #303d38;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #d4b47c;
    font-size: 16px;
}

.settings-section-header h2 {
    color: #f1f3f2;
    font-size: 15px;
    font-weight: 700;
    margin: 0 0 5px;
}

.settings-section-header p {
    color: #899391;
    font-size: 11px;
    margin: 0;
}

.settings-section-number {
    color: #c9a46a;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
}

.settings-section-body {
    padding: 24px;
}

.settings-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.settings-field {
    display: flex;
    flex-direction: column;
    gap: 9px;
    min-width: 0;
}

.settings-field.full {
    grid-column: 1 / -1;
}

.settings-field label {
    color: #c4ceca;
    font-size: 12px;
    font-weight: 600;
}

.settings-field input,
.settings-field textarea {
    width: 100%;
    box-sizing: border-box;
    background: #0b0f10;
    border: 1px solid #293331;
    border-radius: 8px;
    padding: 13px 14px;
    color: #f1f3f2;
    font-family: inherit;
    font-size: 13px;
    outline: none;
    transition: 0.25s;
}

.settings-field input:focus,
.settings-field textarea:focus {
    border-color: #c9a46a;
    box-shadow: 0 0 0 3px #c9a46a15;
}

.settings-field input::placeholder,
.settings-field textarea::placeholder {
    color: #66716d;
}

.settings-field textarea {
    min-height: 100px;
    resize: vertical;
}

.settings-field input[type="file"] {
    padding: 9px;
    cursor: pointer;
}

.settings-field input[type="file"]::file-selector-button {
    background: #1b2422;
    color: #d4b47c;
    border: 1px solid #303d38;
    padding: 8px 12px;
    border-radius: 6px;
    margin-right: 12px;
    cursor: pointer;
}

.settings-hint {
    color: #78817e;
    font-size: 11px;
    line-height: 1.6;
}

.settings-logo-area {
    display: flex;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}

.settings-logo-preview {
    width: 115px;
    height: 95px;
    object-fit: contain;
    padding: 9px;
    background: #0b0f10;
    border: 1px solid #293331;
    border-radius: 9px;
}

.settings-logo-empty {
    width: 115px;
    height: 95px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #0b0f10;
    border: 1px dashed #394540;
    border-radius: 9px;
    color: #899391;
    font-size: 11px;
}

.settings-logo-upload {
    flex: 1;
    min-width: 220px;
}

.settings-bottom {
    display: flex;
    justify-content: flex-end;
    padding-bottom: 30px;
}

.gst-toggle-label {
    display: flex !important;
    align-items: center;
    gap: 12px;
    background: #0b0f10;
    padding: 15px;
    border: 1px solid #293331;
    border-radius: 8px;
    cursor: pointer;
}

.gst-toggle-label input {
    width: 18px !important;
    height: 18px;
    accent-color: #c9a46a;
    cursor: pointer;
}

.gst-preview {
    background: #1b2422;
    border: 1px solid #303d38;
    border-radius: 8px;
    padding: 15px;
}

.gst-preview strong {
    color: #d4b47c;
    font-size: 13px;
}

.gst-preview p {
    color: #899391;
    font-size: 12px;
    margin: 8px 0 0;
}

@media (max-width: 900px) {
    .settings-page {
        padding: 24px 20px;
    }
}

@media (max-width: 600px) {
    .settings-page {
        padding: 22px 15px;
    }

    .settings-heading h1 {
        font-size: 23px;
    }

    .settings-grid {
        grid-template-columns: 1fr;
    }

    .settings-field.full {
        grid-column: auto;
    }

    .settings-section-header {
        padding: 17px;
    }

    .settings-section-body {
        padding: 18px;
    }

    .settings-section-number {
        display: none;
    }
}
</style>

<main class="settings-page">

    <div class="settings-heading">

        <div>
            <h1>Settings</h1>
            <p>Manage your showroom business preferences and system configuration.</p>
        </div>

        <div class="settings-date">
            <?= date("l, d F Y") ?>
        </div>

        <button
            type="submit"
            form="settingsForm"
            class="settings-save"
        >
            <i class="fas fa-save"></i>
            Save All Settings
        </button>

    </div>

    <?php if ($success): ?>
        <div class="settings-alert settings-success">
            <i class="fas fa-check-circle"></i>
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="settings-alert settings-error">
            <i class="fas fa-exclamation-circle"></i>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form
        method="POST"
        enctype="multipart/form-data"
        id="settingsForm"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
        >

        <!-- GENERAL SETTINGS -->

        <div class="settings-section">

            <div class="settings-section-header">

                <div class="settings-section-heading">

                    <div class="settings-section-icon">
                        <i class="fas fa-store"></i>
                    </div>

                    <div>
                        <h2>General Settings</h2>
                        <p>Showroom identity and contact information</p>
                    </div>

                </div>

                <span class="settings-section-number">
                    01 / GENERAL
                </span>

            </div>

            <div class="settings-section-body">

                <div class="settings-grid">

                    <div class="settings-field">
                        <label>Showroom Name *</label>

                        <input
                            type="text"
                            name="showroom_name"
                            placeholder="Enter showroom name"
                            required
                            value="<?= furnitrackSettingValue("showroom_name", $savedSettings, "Furniture Showroom") ?>"
                        >
                    </div>

                    <div class="settings-field">
                        <label>Contact Number</label>

                        <input
                            type="text"
                            name="showroom_phone"
                            placeholder="Enter phone number"
                            value="<?= furnitrackSettingValue("showroom_phone", $savedSettings) ?>"
                        >
                    </div>

                    <div class="settings-field">
                        <label>Email Address</label>

                        <input
                            type="email"
                            name="showroom_email"
                            placeholder="Enter email address"
                            value="<?= furnitrackSettingValue("showroom_email", $savedSettings) ?>"
                        >
                    </div>

                    <div class="settings-field full">
                        <label>Showroom Address</label>

                        <textarea
                            name="showroom_address"
                            placeholder="Enter complete showroom address"
                        ><?= furnitrackSettingValue("showroom_address", $savedSettings) ?></textarea>
                    </div>

                    <div class="settings-field full">

                        <label>Showroom Logo</label>

                        <div class="settings-logo-area">

                            <?php if (!empty($savedSettings["showroom_logo"])): ?>

                                <img
                                    src="<?= furnitrackSettingValue("showroom_logo", $savedSettings) ?>"
                                    class="settings-logo-preview"
                                    alt="Showroom Logo"
                                >

                            <?php else: ?>

                                <div class="settings-logo-empty">
                                    No Logo Uploaded
                                </div>

                            <?php endif; ?>

                            <div class="settings-logo-upload">

                                <input
                                    type="file"
                                    name="showroom_logo"
                                    accept=".jpg,.jpeg,.png,.webp"
                                >

                                <p class="settings-hint">
                                    Supported formats: JPG, PNG and WEBP.
                                    Maximum size: 2 MB.
                                </p>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- BILLING SETTINGS -->

        <div class="settings-section">

            <div class="settings-section-header">

                <div class="settings-section-heading">

                    <div class="settings-section-icon">
                        <i class="fas fa-file-invoice"></i>
                    </div>

                    <div>
                        <h2>Billing Settings</h2>
                        <p>Invoice numbering and billing preferences</p>
                    </div>

                </div>

                <span class="settings-section-number">
                    02 / BILLING
                </span>

            </div>

            <div class="settings-section-body">

                <div class="settings-grid">

                    <div class="settings-field">
                        <label>Bill Number Prefix *</label>

                        <input
                            type="text"
                            name="bill_prefix"
                            maxlength="10"
                            required
                            placeholder="Example: FT"
                            value="<?= furnitrackSettingValue("bill_prefix", $savedSettings, "FT") ?>"
                        >

                        <span class="settings-hint">
                            Prefix used to identify showroom bills.
                        </span>
                    </div>

                    <div class="settings-field">
                        <label>Currency Symbol</label>

                        <input
                            type="text"
                            name="currency_symbol"
                            maxlength="10"
                            placeholder="Example: ₹"
                            value="<?= furnitrackSettingValue("currency_symbol", $savedSettings, "₹") ?>"
                        >
                    </div>

                    <div class="settings-field full">
                        <label>Bill Footer Message</label>

                        <textarea
                            name="bill_footer"
                            placeholder="Enter invoice footer message"
                        ><?= furnitrackSettingValue("bill_footer", $savedSettings, "Thank you for shopping with us!") ?></textarea>

                        <span class="settings-hint">
                            Message displayed at the bottom of printed invoices.
                        </span>
                    </div>

                </div>

            </div>

        </div>

        <!-- GST SETTINGS -->

        <div class="settings-section">

            <div class="settings-section-header">

                <div class="settings-section-heading">

                    <div class="settings-section-icon">
                        <i class="fas fa-percent"></i>
                    </div>

                    <div>
                        <h2>GST Settings</h2>
                        <p>Configure GST for all showroom products</p>
                    </div>

                </div>

                <span class="settings-section-number">
                    03 / GST
                </span>

            </div>

            <div class="settings-section-body">

                <div class="settings-grid">

                    <div class="settings-field full">

                        <label>Enable GST</label>

                        <input
                            type="hidden"
                            name="gst_enabled"
                            value="0"
                        >

                        <label class="gst-toggle-label">

                            <input
                                type="checkbox"
                                name="gst_enabled"
                                value="1"
                                <?= ($savedSettings["gst_enabled"] ?? "0") === "1" ? "checked" : "" ?>
                            >

                            <span>Apply GST to all showroom products</span>

                        </label>

                        <span class="settings-hint">
                            When enabled, GST will be added after the selling price.
                            Default status is OFF.
                        </span>

                    </div>

                    <div class="settings-field">

                        <label>Common GST Rate (%) *</label>

                        <input
                            type="number"
                            name="gst_rate"
                            min="0"
                            max="100"
                            step="0.01"
                            placeholder="Example: 18"
                            value="<?= furnitrackSettingValue("gst_rate", $savedSettings, "18") ?>"
                        >

                        <span class="settings-hint">
                            This rate will apply to all products.
                        </span>

                    </div>

                    <div class="settings-field">

                        <label>Showroom GSTIN</label>

                        <input
                            type="text"
                            name="gstin"
                            maxlength="15"
                            placeholder="Enter 15-character GSTIN"
                            value="<?= furnitrackSettingValue("gstin", $savedSettings) ?>"
                            style="text-transform:uppercase;"
                        >

                        <span class="settings-hint">
                            Enter your registered GSTIN.
                        </span>

                    </div>

                    <div class="settings-field full">

                        <div class="gst-preview">

                            <strong>
                                GST Calculation Example
                            </strong>

                            <p>
                                Selling Price: ₹10,000
                                + GST at 18%: ₹1,800
                                = Final Amount: ₹11,800.
                            </p>

                            <p>
                                This is an illustration only. Enter the applicable GST rate for your products.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- INVENTORY SETTINGS -->

        <div class="settings-section">

            <div class="settings-section-header">

                <div class="settings-section-heading">

                    <div class="settings-section-icon">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>

                    <div>
                        <h2>Inventory Settings</h2>
                        <p>Default stock alert preferences</p>
                    </div>

                </div>

                <span class="settings-section-number">
                    04 / INVENTORY
                </span>

            </div>

            <div class="settings-section-body">

                <div class="settings-grid">

                    <div class="settings-field">

                        <label>Default Low Stock Limit</label>

                        <input
                            type="number"
                            name="default_low_stock_limit"
                            min="1"
                            required
                            value="<?= furnitrackSettingValue("default_low_stock_limit", $savedSettings, "5") ?>"
                        >

                        <span class="settings-hint">
                            Default threshold for newly added products.
                        </span>

                    </div>

                </div>

            </div>

        </div>

        <div class="settings-bottom">

            <button
                type="submit"
                class="settings-save"
            >
                <i class="fas fa-save"></i>
                Save All Settings
            </button>

        </div>

    </form>

</main>

<?php require_once __DIR__ . "/includes/footer.php"; ?>

</div>
</body>
</html>
