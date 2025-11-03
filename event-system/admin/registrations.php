<?php
// Handle approval/rejection
if (isset($_GET['action']) && isset($_GET['id'])) {
    $user_id = $_GET['id'];
    $action = $_GET['action'];
    
    if ($action === 'approve') {
        $ticket_number = 'TKT-' . strtoupper(uniqid());
        $stmt = $pdo->prepare("UPDATE users SET status = 'approved', ticket_number = ? WHERE id = ?");
        $stmt->execute([$ticket_number, $user_id]);
    } elseif ($action === 'reject') {
        $stmt = $pdo->prepare("UPDATE users SET status = 'pending', ticket_number = NULL WHERE id = ?");
        $stmt->execute([$user_id]);
    }
    
    header('Location: ?tab=registrations' . (isset($_GET['event']) ? '&event=' . $_GET['event'] : ''));
    exit();
}

// Fetch all events for filter dropdown (ordered by event_date ascending)
$events = $pdo->query("SELECT id, event_name, event_date FROM events ORDER BY event_date ASC")->fetchAll();

// Determine selected event (default: nearest upcoming)
if (isset($_GET['event'])) {
    $selected_event = $_GET['event'];
} else {
    // Find nearest upcoming or ongoing event
    $today = date('Y-m-d');
    $nearest_event_id = 'all';
    $nearest_diff = PHP_INT_MAX;

    foreach ($events as $event) {
        $event_date = $event['event_date'];
        if ($event_date >= $today) {
            $diff = strtotime($event_date) - strtotime($today);
            if ($diff < $nearest_diff) {
                $nearest_diff = $diff;
                $nearest_event_id = $event['id'];
            }
        }
    }

    $selected_event = $nearest_event_id;
}

// Build query based on event filter
$query = "
    SELECT u.*, e.event_name, e.event_date, e.event_time, e.end_time
    FROM users u
    LEFT JOIN events e ON u.event_id = e.id
";

$params = [];

if ($selected_event !== 'all') {
    $query .= " WHERE u.event_id = ?";
    $params[] = $selected_event;
}

$query .= " ORDER BY e.event_name, u.created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$registrations = $stmt->fetchAll();

// Count registrations by status for the selected event
if ($selected_event !== 'all') {
    $status_count_query = "SELECT status, COUNT(*) as count FROM users WHERE event_id = ? GROUP BY status";
    $status_stmt = $pdo->prepare($status_count_query);
    $status_stmt->execute([$selected_event]);
} else {
    $status_count_query = "SELECT status, COUNT(*) as count FROM users GROUP BY status";
    $status_stmt = $pdo->query($status_count_query);
}
$status_counts = $status_stmt->fetchAll();

// Calculate totals
$total_registrations = 0;
$approved_count = 0;
$pending_count = 0;

foreach ($status_counts as $status) {
    $total_registrations += $status['count'];
    if ($status['status'] === 'approved') {
        $approved_count = $status['count'];
    } elseif ($status['status'] === 'pending') {
        $pending_count = $status['count'];
    }
}
?>

<h2>User Registrations</h2>

<!-- Event Filter and Statistics -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
    <!-- Event Filter -->
    <div>
        <label for="event_filter" style="font-weight: bold; margin-right: 10px;">Filter by Event:</label>
        <select id="event_filter" onchange="filterByEvent(this.value)" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
            <option value="all" <?php echo $selected_event === 'all' ? 'selected' : ''; ?>>All Events</option>
            <?php foreach ($events as $event): ?>
                <option value="<?php echo $event['id']; ?>" <?php echo $selected_event == $event['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($event['event_name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <!-- Statistics -->
    <div style="display: flex; gap: 20px; background: #f8f9fa; padding: 10px 15px; border-radius: 5px;">
        <div style="text-align: center;">
            <div style="font-size: 24px; font-weight: bold; color: #007bff;"><?php echo $total_registrations; ?></div>
            <div style="font-size: 12px; color: #666;">Total</div>
        </div>
        <div style="text-align: center;">
            <div style="font-size: 24px; font-weight: bold; color: #28a745;"><?php echo $approved_count; ?></div>
            <div style="font-size: 12px; color: #666;">Approved</div>
        </div>
        <div style="text-align: center;">
            <div style="font-size: 24px; font-weight: bold; color: #ffc107;"><?php echo $pending_count; ?></div>
            <div style="font-size: 12px; color: #666;">Pending</div>
        </div>
    </div>
</div>

<?php if ($registrations): ?>
    <div style="overflow-x: auto;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Event</th>
                    <th>Date & Time</th>
                    <th>Participants</th>
                    <th>Children</th>
                    <th>Status</th>
                    <th>Ticket Number</th>
                    <th>Registered On</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($registrations as $user): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($user['full_name']); ?></strong></td>
                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                    <td><?php echo htmlspecialchars($user['phone']); ?></td>
                    <td>
                        <?php if ($user['event_name']): ?>
                            <strong><?php echo htmlspecialchars($user['event_name']); ?></strong>
                        <?php else: ?>
                            <span style="color: #999;">No Event</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($user['event_date']): ?>
                            <?php echo date('M j, Y', strtotime($user['event_date'])); ?><br>
                            <small><?php echo date('g:i A', strtotime($user['event_time'])); ?></small>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td style="text-align: center;"><?php echo $user['participants_count']; ?></td>
                    <td style="text-align: center;"><?php echo $user['children_count']; ?></td>
                    <td class="status-<?php echo $user['status']; ?>">
                        <?php echo ucfirst($user['status']); ?>
                    </td>
                    <td>
                        <?php if ($user['ticket_number']): ?>
                            <code style="background: #f8f9fa; padding: 2px 6px; border-radius: 3px;"><?php echo $user['ticket_number']; ?></code>
                        <?php else: ?>
                            <span style="color: #999;">Not assigned</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                    <td>
                        <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                            <?php if ($user['status'] !== 'approved'): ?>
                                <a href="?tab=registrations&action=approve&id=<?php echo $user['id']; ?><?php echo $selected_event !== 'all' ? '&event=' . $selected_event : ''; ?>" 
                                   class="btn btn-success btn-sm" 
                                   onclick="return confirm('Approve registration for <?php echo addslashes($user['full_name']); ?>?')">
                                   Approve
                                </a>
                            <?php else: ?>
                                <a href="?tab=registrations&action=reject&id=<?php echo $user['id']; ?><?php echo $selected_event !== 'all' ? '&event=' . $selected_event : ''; ?>" 
                                   class="btn btn-danger btn-sm"
                                   onclick="return confirm('Reject registration for <?php echo addslashes($user['full_name']); ?>?')">
                                   Reject
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>


<?php else: ?>
    <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 5px;">
        <p style="font-size: 18px; color: #666;">No registrations found 
            <?php if ($selected_event !== 'all'): ?>
                for the selected event
            <?php endif; ?>
        </p>
    </div>
<?php endif; ?>

<script>
function filterByEvent(eventId) {
    const url = new URL(window.location.href);
    if (eventId === 'all') {
        url.searchParams.delete('event');
    } else {
        url.searchParams.set('event', eventId);
    }
    window.location.href = url.toString();
}

function exportRegistrations() {
    alert('Export functionality would be implemented here. This could generate an Excel/CSV file of the current filtered registrations.');
    // In a real implementation, this would redirect to an export script
    // window.location.href = 'export.php?event=<?php echo $selected_event; ?>';
}
</script>

<style>
.data-table th {
    background: #2c3e50;
    color: white;
    position: sticky;
    top: 0;
}

.status-pending {
    color: #ffc107;
    font-weight: bold;
}

.status-approved {
    color: #28a745;
    font-weight: bold;
}

.btn-sm {
    padding: 4px 8px;
    font-size: 12px;
    white-space: nowrap;
}
</style>