<?php

require_once 'includes/session.php';

$errors = $_SESSION['errors'] ?? [];
unset($_SESSION['errors']);
$success = $_SESSION['success'] ?? '';
unset($_SESSION['success']);

require_once 'config/database.php';
require_once 'helpers/Validator.php';

$title = "Register";
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$validator = new Validator($pdo);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $validator->required('first_name', $_POST['first_name']);
    $validator->required('last_name', $_POST['last_name']);
    $validator->required('email', $_POST['email']);
    $validator->email('email', $_POST['email']);
    $validator->unique('email', $_POST['email'], 'users');
    $validator->required('password', $_POST['password']);
    $validator->min('password', $_POST['password'], 5);
    $validator->same('password_confirmation', $_POST['password_confirmation'], $_POST['password'], "Password does not match.");

    if (!$validator->passes()) {
        $errors = $validator->errors();

        $_SESSION['errors'] = $errors;

        header("Location: register.php");
        exit;
    }

    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        INSERT INTO users (first_name, last_name, email, password)
        VALUES (?, ?, ?, ?);
    ");

    $stmt->execute([
        trim($_POST['first_name']),
        trim($_POST['last_name']),
        trim($_POST['email']),
        $password
    ]);
    
    $success = "Account created successfully.";
    $_SESSION['success'] = $success;
    header("Location: register.php");
    exit;

}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? "" ?> - Retail Management System</title>
    <link rel="stylesheet" href="../../assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>

<body>

    <main class="min-vh-100 d-flex justify-content-center align-items-center">
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-center align-items-center p-3 gap-3">
                    <svg class="logo-icon" fill="#c32828" viewBox="0 0 50 50" xmlns="http://www.w3.org/2000/svg"
                        xmlns:xlink="http://www.w3.org/1999/xlink" stroke="#c32828">
                        <g id="SVGRepo_bgCarrier" stroke-width="0"></g>
                        <g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g>
                        <g id="SVGRepo_iconCarrier">
                            <path
                                d="M7.0078125 3.9980469C5.3633536 3.9980469 4.0078125 5.3524737 4.0078125 6.9980469L4.0078125 40.001953C4.0078125 41.646923 5.3628427 43.001953 7.0078125 43.001953L8 43.001953L8 45 A 1.0001 1.0001 0 0 0 9 46L13 46 A 1.0001 1.0001 0 0 0 14 45L14 43.001953L22 43C22 44.64497 23.35503 46 25 46L43 46C44.64497 46 46 44.64497 46 43L46 23C46 21.35503 44.64497 20 43 20L33 20L33 7C33 5.3549372 31.645063 4 30 4L7.0078125 3.9980469 z M 7.0078125 5.9980469L30 6C30.562937 6 31 6.4370628 31 7L31 15L6.0078125 15L6.0078125 6.9980469C6.0078125 6.43362 6.4442714 5.9980469 7.0078125 5.9980469 z M 9.984375 7.9863281 A 1.0001 1.0001 0 0 0 9 9L9 12 A 1.0001 1.0001 0 1 0 11 12L11 9 A 1.0001 1.0001 0 0 0 9.984375 7.9863281 z M 6.0078125 17L31 17L31 20L25 20C23.35503 20 22 21.35503 22 23L22 41L13.070312 41.001953 A 1.0001 1.0001 0 0 0 13.042969 41.001953 A 1.0001 1.0001 0 0 0 13 41L9 41 A 1.0001 1.0001 0 0 0 8.9707031 41.001953L7.0078125 41.001953C6.4427823 41.001953 6.0078125 40.566983 6.0078125 40.001953L6.0078125 17 z M 9.984375 18.986328 A 1.0001 1.0001 0 0 0 9 20L9 24 A 1.0001 1.0001 0 1 0 11 24L11 20 A 1.0001 1.0001 0 0 0 9.984375 18.986328 z M 25 22L43 22C43.56503 22 44 22.43497 44 23L44 43C44 43.56503 43.56503 44 43 44L25 44C24.43497 44 24 43.56503 24 43L24 23C24 22.43497 24.43497 22 25 22 z M 37 24 A 1 1 0 0 0 37 26 A 1 1 0 0 0 37 24 z M 41 24 A 1 1 0 0 0 41 26 A 1 1 0 0 0 41 24 z M 34 28C32.083334 28 30.518559 28.754756 29.501953 29.898438C28.485347 31.042119 28 32.527778 28 34C28 35.472222 28.485347 36.957881 29.501953 38.101562C30.518559 39.245244 32.083334 40 34 40C35.916666 40 37.481441 39.245244 38.498047 38.101562C39.514653 36.957881 40 35.472222 40 34C40 32.527778 39.514653 31.042119 38.498047 29.898438C37.481441 28.754756 35.916666 28 34 28 z M 34 30C35.416666 30 36.351893 30.495244 37.001953 31.226562C37.652013 31.957881 38 32.972222 38 34C38 35.027778 37.652013 36.042119 37.001953 36.773438C36.351893 37.504756 35.416666 38 34 38C32.583334 38 31.648107 37.504756 30.998047 36.773438C30.347987 36.042119 30 35.027778 30 34C30 32.972222 30.347987 31.957881 30.998047 31.226562C31.648107 30.495244 32.583334 30 34 30 z M 10 43.001953L12 43.001953L12 44L10 44L10 43.001953 z">
                            </path>
                        </g>
                    </svg>
                    <h2 class="logo-text">ETLC Home FurniCorp</h2>
                </div>

                <div class="mb-5">
                    <h4 class="text-center">Create an Account</h4>
                    <p class="text-center text-muted">Register to continue to your account</p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success">
                        <ul class="mb-0">
                            <li><?= $success ?></li>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="register.php">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="d-flex gap-2">
                        <div class="mb-3">
                            <label for="first_name" class="form-label fw-bold">First Name</label>
                            <input name="first_name" type="text" class="form-control" id="first_name">
                        </div>
                        <div class="mb-3">
                            <label for="last_name" class="form-label fw-bold">Last Name</label>
                            <input name="last_name" type="text" class="form-control" id="last_name">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label fw-bold">Email Address</label>
                        <input name="email" type="email" class="form-control" id="email">
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label fw-bold">Password</label>
                        <input name="password" type="password" class="form-control" id="password">
                    </div>
                    <div class="mb-3">
                        <label for="password_confirmation" class="form-label fw-bold">Confirm Password</label>
                        <input name="password_confirmation" type="password" class="form-control"
                            id="password_confirmation">
                    </div>

                    <div class="d-flex mb-3 justify-content-end">
                        <a class="text-decoration-none link-text" href="">Forgot your password?</a>
                    </div>

                    <div class="d-flex flex-column gap-4">
                        <button type="submit" class="btn-custom w-100">Register</button>
                        <p class="text-center">Already have an Account? <a class="link-text" href="login.php">Sign
                                In</a></p>
                    </div>
                </form>
            </div>
        </div>

    </main>

    <footer>

    </footer>

    <script src="../../assets/js/bootstrap.min.js"></script>
</body>

</html>