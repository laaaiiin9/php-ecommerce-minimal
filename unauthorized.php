<?php
require_once 'includes/session.php';
http_response_code(403);
?>
<!DOCTYPE html>
<html>

<head>
    <title>Unauthorized Access</title>
    <link rel="stylesheet" href="../../assets/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>

<body>
    <div class="d-flex flex-column min-vh-100 justify-content-center align-items-center">
        <h1>403</h1>
        <p>You do not have permission to access this page.</p>
        <?php if (isset($_SESSION['user'])): ?>
            <a class="btn-custom text-decoration-none" href="logout.php">Go back to where I belong :<</a>
        <?php else: ?>
            <a href="login.php">Go to Login</a>
        <?php endif; ?>
    </div>

</body>

</html>