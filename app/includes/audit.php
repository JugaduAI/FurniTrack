<?php

/**
 * FURNITRACK AUDIT LOGGER
 * Records user activity, IP address and device information.
 */

function logAudit($action, $module, $description = "")
{
    global $conn;

    try {

        // Start session if not already started
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // ---------------------------------
        // USER INFORMATION
        // ---------------------------------

        $userId = $_SESSION["user_id"] ?? null;
        $userName = $_SESSION["name"] ?? "System";
        $userRole = $_SESSION["role"] ?? "system";

        // ---------------------------------
        // IP ADDRESS
        // ---------------------------------

        $ipAddress = $_SERVER["REMOTE_ADDR"] ?? null;

        // Convert localhost IPv6 to IPv4
        if ($ipAddress === "::1") {
            $ipAddress = "127.0.0.1";
        }

        // ---------------------------------
        // DEVICE INFORMATION
        // ---------------------------------

        $userAgent = $_SERVER["HTTP_USER_AGENT"] ?? null;

        // ---------------------------------
        // VALIDATE DATABASE CONNECTION
        // ---------------------------------

        if (!isset($conn) || !$conn instanceof PDO) {
            throw new Exception("Database connection is unavailable.");
        }

        // ---------------------------------
        // INSERT AUDIT RECORD
        // ---------------------------------

        $stmt = $conn->prepare("
            INSERT INTO audit_logs (
                user_id,
                user_name,
                user_role,
                action,
                module,
                description,
                ip_address,
                user_agent
            )
            VALUES (
                :user_id,
                :user_name,
                :user_role,
                :action,
                :module,
                :description,
                :ip_address,
                :user_agent
            )
        ");

        $stmt->execute([

            ":user_id" => $userId,

            ":user_name" => $userName,

            ":user_role" => $userRole,

            ":action" => $action,

            ":module" => $module,

            ":description" => $description,

            ":ip_address" => $ipAddress,

            ":user_agent" => $userAgent

        ]);

        return true;

    } catch (Throwable $e) {

        error_log(
            "FurniTrack Audit Error: " . $e->getMessage()
        );

        return false;
    }
}
