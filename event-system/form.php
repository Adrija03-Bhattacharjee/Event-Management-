<?php
session_start();
require_once 'config/database.php';
require_once 'includes/validation.php';
require_once 'includes/auth.php';  // Add this line

// Redirect if already logged in
// if (isset($_SESSION['user_email'])) {
//     header('Location: user-dashboard.php');
//     exit();
// }

// Fetch active events
$events = $pdo->query("SELECT * FROM events WHERE status = 'active' AND event_date >= CURDATE() ORDER BY event_date")->fetchAll();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize inputs
    $full_name = sanitizeInput($_POST['full_name']);
    $email = sanitizeInput($_POST['email']);
    $phone = sanitizeInput($_POST['phone']);
    $address = sanitizeInput($_POST['address']);
    $gender = sanitizeInput($_POST['gender']);
    $participants = intval($_POST['participants']);
    $children = intval($_POST['children']);
    $event_id = !empty($_POST['event_id']) ? intval($_POST['event_id']) : null;
    
    // Validation
    if (empty($full_name)) $errors[] = "Full name is required";
    if (!validateEmail($email)) $errors[] = "Valid email is required";
    if (!validatePhone($phone)) $errors[] = "Valid 10-digit phone number is required";
    if (empty($address)) $errors[] = "Address is required";
    if (!in_array($gender, ['male', 'female', 'other'])) $errors[] = "Please select valid gender";
    if (!validateParticipants($participants)) $errors[] = "Participants must be between 0-4";
    if (!validateChildren($children)) $errors[] = "Children must be between 0-2";
    if (empty($event_id)) $errors[] = "Please select an event";
    
    // Check if already registered for same event with same email
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND event_id = ?");
        $stmt->execute([$email, $event_id]);
        if ($stmt->fetch()) {
            $errors[] = "You have already registered for this event with this email address";
        }
    }
    
    // Insert into database
    if (empty($errors)) {
        $password_hash = password_hash('123456', PASSWORD_DEFAULT);
        $ticket_number = 'TKT-' . strtoupper(substr($full_name, 0, 3)) . '-' . rand(1000, 9999);
        
        $stmt = $pdo->prepare("INSERT INTO users (full_name, email, phone, address, gender, participants_count, children_count, event_id, password, ticket_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        if ($stmt->execute([$full_name, $email, $phone, $address, $gender, $participants, $children, $event_id, $password_hash, $ticket_number])) {
            $success = "Registration successful! You can login with your email and phone number to view all your registrations.";
            $_POST = []; // Clear form
        } else {
            $errors[] = "Registration failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Registration</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="container">
        <h1>Event Registration Form</h1>
        
        <?php if (!empty($errors)): ?>
            <div class="error">
                <?php foreach ($errors as $error): ?>
                    <p><?php echo $error; ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success">
                <p><?php echo $success; ?></p>
                <!-- <p><a href="login.php">Login to view your registrations</a></p> -->
            </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <!-- Event Selection -->
            <div class="form-group">
                <label>Select Event: *</label>
                <select name="event_id" required>
                    <option value="">Choose an Event</option>
                    <?php foreach ($events as $event): ?>
                        <option value="<?php echo $event['id']; ?>" 
                            <?php echo ($_POST['event_id'] ?? '') == $event['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($event['event_name'] . ' - ' . date('M j, Y', strtotime($event['event_date'])) . ' at ' . date('g:i A', strtotime($event['event_time']))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($events)): ?>
                    <small style="color: #dc3545;">No events available. Please contact administrator.</small>
                <?php endif; ?>
            </div>
            
            <div class="form-group">
                <label>Full Name: *</label>
                <input type="text" name="full_name" value="<?php echo $_POST['full_name'] ?? ''; ?>" required>
            </div>
            
            <div class="form-group">
                <label>Email: *</label>
                <input type="email" name="email" value="<?php echo $_POST['email'] ?? ''; ?>" required>
            </div>
            
            <div class="form-group">
                <label>Phone: *</label>
                <input type="tel" name="phone" pattern="[0-9]{10}" value="<?php echo $_POST['phone'] ?? ''; ?>" required>
            </div>
            
            <div class="form-group">
                <label>Address: *</label>
                <textarea name="address" required><?php echo $_POST['address'] ?? ''; ?></textarea>
            </div>
            
            <div class="form-group">
                <label>Gender: *</label>
                <select name="gender" required>
                    <option value="">Select Gender</option>
                    <option value="male" <?php echo ($_POST['gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
                    <option value="female" <?php echo ($_POST['gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
                    <option value="other" <?php echo ($_POST['gender'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Number of Participants (1-4): *</label>
                <input type="number" name="participants" min="1" max="4" value="<?php echo $_POST['participants'] ?? 0; ?>" required>
            </div>
            
            <div class="form-group">
                <label>Number of Children (0-2): *</label>
                <input type="number" name="children" min="0" max="2" value="<?php echo $_POST['children'] ?? 0; ?>" required>
            </div>
            
            <button type="submit" class="btn">Register</button>
        </form>
        
        <!-- <p>Already registered? <a href="login.php">Login here to view all your registrations</a></p>
        <p>Admin? <a href="admin/login.php">Admin Login</a></p> -->
    </div>
</body>
</html>