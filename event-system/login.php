<?php
session_start();
require_once 'config/database.php';
require_once 'includes/auth.php'; // Add this line

// Redirect if already logged in
redirectIfLoggedIn(); // Use the function instead of manual check

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];
    
    // Check if email exists and get the password from any registration
    $stmt = $pdo->prepare("SELECT email, password FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        loginUser($email); // Use the auth function instead of manual session setting
        header('Location: user-dashboard.php');
        exit();
    } else {
        $error = "Invalid email or password";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Login</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="container">
        <h1>User Login</h1>
        
        <?php if ($error): ?>
            <div class="error">
                <p><?php echo $error; ?></p>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-group">
                <label>Email:</label>
                <input type="email" name="email" required>
            </div>
            
            <div class="form-group">
                <label>Password (123456):</label>
                <input type="password" name="password" required>
            </div>
            
            <button type="submit" class="btn">Login</button>
        </form>
        
        <!-- <p>Don't have an account? <a href="form.php">Register here</a></p>
        <p>Admin? <a href="admin/login.php">Admin Login</a></p> -->
    </div>
</body>
</html>