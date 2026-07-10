<?php
// Start session and check if user is authenticated
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit();
}

require_once __DIR__ . '/config/conn.php';

$success_message = '';
$error_message = '';
$user_data = [
    'user_id' => '',
    'username' => '',
    'email' => '',
    'user_type' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $user_type = trim($_POST['user_type'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($user_id <= 0) {
        $error_message = 'No user selected for update.';
    } elseif ($username === '') {
        $error_message = 'Username is required.';
    } else {
        $check_sql = "SELECT user_id FROM users WHERE username = ? AND user_id != ? LIMIT 1";
        $stmt = $conn->prepare($check_sql);
        if ($stmt) {
            $stmt->bind_param('si', $username, $user_id);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $error_message = 'Username already exists for another user.';
            }
            $stmt->close();
        }
    }

    if ($error_message === '') {
        if ($password !== '') {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $update_sql = 'UPDATE users SET username = ?, email = ?, user_type = ?, password = ? WHERE user_id = ?';
            $stmt = $conn->prepare($update_sql);
            if ($stmt) {
                $stmt->bind_param('ssssi', $username, $email, $user_type, $hashed_password, $user_id);
                if ($stmt->execute()) {
                    $success_message = 'Profile updated successfully.';
                } else {
                    $error_message = 'Unable to update profile: ' + $stmt->error;
                }
                $stmt->close();
            }
        } else {
            $update_sql = 'UPDATE users SET username = ?, email = ?, user_type = ? WHERE user_id = ?';
            $stmt = $conn->prepare($update_sql);
            if ($stmt) {
                $stmt->bind_param('sssi', $username, $email, $user_type, $user_id);
                if ($stmt->execute()) {
                    $success_message = 'Profile updated successfully.';
                } else {
                    $error_message = 'Unable to update profile: ' + $stmt->error;
                }
                $stmt->close();
            }
        }
    }

    if ($user_id > 0) {
        $stmt = $conn->prepare('SELECT user_id, username, email, user_type FROM users WHERE user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $user_data = $result->fetch_assoc();
            }
            $stmt->close();
        }
    }
} else {
    $user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

    if ($user_id > 0) {
        $stmt = $conn->prepare('SELECT user_id, username, email, user_type FROM users WHERE user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $user_data = $result->fetch_assoc();
            } else {
                $error_message = 'User not found.';
            }
            $stmt->close();
        }
    } else {
        $stmt = $conn->query('SELECT user_id, username, email, user_type FROM users ORDER BY user_id ASC LIMIT 1');
        if ($stmt && $stmt->num_rows > 0) {
            $user_data = $stmt->fetch_assoc();
        } else {
            $error_message = 'No user data available.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
    <title>PHILIP - Profile</title>
    <link rel="stylesheet" href="assets/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/Navbar-Centered-Links-icons.css">
</head>

<body style="padding-top: 80px;">
    <?php include 'nav.php'; ?>

    <section style="padding-bottom: 100px;">
        <div class="container">
            <div class="row mb-5" style="height: 130px;">
                <div class="col d-lg-flex justify-content-lg-center align-items-lg-center" style="margin-top: 100px;">
                    <h1 style="text-align: center;">User Details</h1>
                </div>
            </div>
            <div class="row d-flex justify-content-center">
                <div class="col-md-6 col-lg-5 col-xl-4" style="border-right-style: solid;border-right-color: var(--bs-dark);border-left-style: solid;border-left-color: var(--bs-dark);">
                    <div>
                        <form class="p-3 p-xl-4" method="get">
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input class="form-control" type="text" value="<?php echo htmlspecialchars($user_data['username']); ?>" readonly>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input class="form-control" type="email" value="<?php echo htmlspecialchars($user_data['email']); ?>" readonly>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">User Type</label>
                                <input class="form-control" type="text" value="<?php echo htmlspecialchars($user_data['user_type']); ?>" readonly>
                            </div>
                            <input type="hidden" name="id" value="<?php echo htmlspecialchars($user_data['user_id']); ?>">
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <section class="py-4 py-xl-5" style="background: var(--bs-gray-400);">
        <div class="container">
            <div class="row mb-5" style="height: 130px;"></div>
            <h1 style="text-align: center;">Modify Details</h1>
            <div class="row d-flex justify-content-center" style="margin-top: 100px;padding-bottom: 200px;">
                <div class="col-md-6 col-lg-5 col-xl-4" style="border-right-style: solid;border-right-color: var(--bs-dark);border-left-style: solid;border-left-color: var(--bs-dark);">
                    <div>
                        <?php if ($success_message): ?>
                            <div class="alert alert-success" role="alert"><?php echo htmlspecialchars($success_message); ?></div>
                        <?php endif; ?>
                        <?php if ($error_message): ?>
                            <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error_message); ?></div>
                        <?php endif; ?>
                        <form class="p-3 p-xl-4" method="post">
                            <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($user_data['user_id']); ?>">
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input class="form-control" type="text" name="username" value="<?php echo htmlspecialchars($user_data['username']); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input class="form-control" type="email" name="email" value="<?php echo htmlspecialchars($user_data['email']); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">User Type</label>
                                <input class="form-control" type="text" name="user_type" value="<?php echo htmlspecialchars($user_data['user_type']); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">New Password</label>
                                <input class="form-control" type="password" name="password" placeholder="Leave blank to keep current password">
                            </div>
                            <div><button class="btn btn-primary d-block w-100" type="submit" style="background: var(--bs-green);border-left-style: none;">SAVE CHANGES</button></div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <script src="assets/bootstrap/js/bootstrap.min.js"></script>
    <script src="assets/js/bs-init.js"></script>
</body>

</html>
