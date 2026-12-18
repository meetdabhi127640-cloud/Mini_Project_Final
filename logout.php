<?php
/**
 * ============================================
 * logout.php - Logout Script
 * ============================================
 * Purpose: Destroy user session and redirect to login.
 * 
 * Steps:
 * 1. Start the session (to access it)
 * 2. Unset ALL session variables (clear data)
 * 3. Destroy the session completely
 * 4. Delete session cookie for extra security
 * 5. Redirect to login page with goodbye message
 * ============================================
 */

// Step 1: Start session
session_start();

// Step 2: Unset all session variables
$_SESSION = array(); // Clear all data in session

// Step 3: Destroy the session
session_destroy();

// Step 4: Delete session cookie (extra security)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Step 5: Start new session to hold flash message, then redirect
session_start();
$_SESSION['flash_message'] = "You have been logged out successfully.";
header("Location: login.php");
exit();
?>
