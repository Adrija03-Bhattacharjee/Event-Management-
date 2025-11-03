<?php
session_start();
require_once 'config/database.php';
require_once 'includes/auth.php'; // Add this line



if (!isset($_SESSION['user_email'])) {
    header('Location: login.php');
    exit();
}

$user_email = $_SESSION['user_email'];

// Fetch all registrations for this email
$registrations_stmt = $pdo->prepare("
    SELECT 
        u.*,
        e.event_name,
        e.event_date,
        e.event_time,
        e.end_time,
        e.status as event_status
    FROM users u
    LEFT JOIN events e ON u.event_id = e.id
    WHERE u.email = ?
    ORDER BY e.event_date DESC, u.created_at DESC
");
$registrations_stmt->execute([$user_email]);
$registrations = $registrations_stmt->fetchAll();

// Get user basic info from first registration
$user_info = $registrations[0] ?? null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Registrations</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .registrations-container {
            margin-top: 20px;
        }
        .registration-card {
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .registration-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        .event-name {
            font-size: 18px;
            font-weight: bold;
            color: #2c3e50;
            margin: 0;
        }
        .event-date {
            color: #7f8c8d;
            font-size: 14px;
        }
        .registration-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        .detail-item {
            margin-bottom: 8px;
        }
        .detail-label {
            font-weight: bold;
            color: #555;
            display: block;
            margin-bottom: 2px;
        }
        .detail-value {
            color: #333;
        }
        .ticket-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 6px;
            margin-top: 10px;
        }
        .ticket-number {
            font-family: monospace;
            font-size: 16px;
            font-weight: bold;
            color: #28a745;
            background: white;
            padding: 8px 12px;
            border-radius: 4px;
            border: 1px solid #28a745;
        }
        .status-pending {
            color: #ffc107;
            font-weight: bold;
        }
        .status-approved {
            color: #28a745;
            font-weight: bold;
        }
        .no-registrations {
            text-align: center;
            padding: 40px;
            background: #f8f9fa;
            border-radius: 8px;
            color: #666;
        }
        .user-welcome {
            background: #e8f4fd;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #007bff;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="user-welcome">
            <h1>Welcome, <?php echo htmlspecialchars($user_info['full_name'] ?? 'User'); ?>!</h1>
            <p>Email: <?php echo htmlspecialchars($user_email); ?></p>
        </div>

        <h2>My Event Registrations</h2>
        
        <?php if ($registrations): ?>
            <div class="registrations-container">
                <?php foreach ($registrations as $registration): ?>
                <div class="registration-card">
                    <div class="registration-header">
                        <div>
                            <h3 class="event-name"><?php echo htmlspecialchars($registration['event_name'] ?? 'No Event Name'); ?></h3>
                            <div class="event-date">
                                <?php if ($registration['event_date']): ?>
                                    <?php echo date('F j, Y', strtotime($registration['event_date'])); ?> 
                                    at <?php echo date('g:i A', strtotime($registration['event_time'])); ?>
                                    to <?php echo date('g:i A', strtotime($registration['end_time'])); ?>
                                <?php else: ?>
                                    Event date not specified
                                <?php endif; ?>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <span class="status-<?php echo $registration['status']; ?>">
                                <?php echo ucfirst($registration['status']); ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="registration-details">
                        <div class="detail-item">
                            <span class="detail-label">Full Name:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($registration['full_name']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Phone:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($registration['phone']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Participants:</span>
                            <span class="detail-value"><?php echo $registration['participants_count']; ?> adults</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Children:</span>
                            <span class="detail-value"><?php echo $registration['children_count']; ?> children</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Registration Date:</span>
                            <span class="detail-value"><?php echo date('M j, Y g:i A', strtotime($registration['created_at'])); ?></span>
                        </div>
                    </div>
                    
                    <div class="ticket-section">
                        <div class="detail-label">Ticket Status:</div>
                        <?php if ($registration['status'] === 'approved' && !empty($registration['ticket_number'])): ?>
                            <div>
                                <span class="detail-label">Ticket Number:</span>
                                <span class="ticket-number"><?php echo $registration['ticket_number']; ?></span>
                            </div>
                            <small style="color: #28a745;">✅ Your ticket has been approved. Please keep this ticket number for entry.</small>
                        <?php else: ?>
                            <div style="color: #ffc107;">
                                ⏳ Waiting for admin approval. Your ticket number will be generated once approved.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="no-registrations">
                <h3>No Registrations Found</h3>
                <p>You haven't registered for any events yet.</p>
                <a href="form.php" class="btn">Register for an Event</a>
            </div>
        <?php endif; ?>
        
        <div style="text-align: center; margin-top: 30px;">
            <!-- <a href="form.php" class="btn">Register for Another Event</a> -->
            <a href="logout.php" class="btn" style="background: #dc3545;">Logout</a>
        </div>
    </div>
</body>
</html>