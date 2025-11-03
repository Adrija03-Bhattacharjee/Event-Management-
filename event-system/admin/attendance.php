<?php
// Handle attendance marking via modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_attendance_modal'])) {
    $ticket_number = trim($_POST['ticket_number']);
    $event_id = $_POST['event_id'];
    
    // Verify ticket number exists and belongs to the selected event
    $stmt = $pdo->prepare("
        SELECT u.id, u.full_name, u.event_id 
        FROM users u 
        WHERE u.ticket_number = ? AND u.event_id = ? AND u.status = 'approved'
    ");
    $stmt->execute([$ticket_number, $event_id]);
    $user = $stmt->fetch();
    
    if ($user) {
        // Check if already marked present for today
        $today = date('Y-m-d');
        $check_stmt = $pdo->prepare("
            SELECT id FROM attendance 
            WHERE registration_id = ? AND event_id = ? AND date = ?
        ");
        $check_stmt->execute([$user['id'], $event_id, $today]);
        
        if (!$check_stmt->fetch()) {
            // Mark attendance
            $insert_stmt = $pdo->prepare("
                INSERT INTO attendance (registration_id, event_id, date, status, marked_by) 
                VALUES (?, ?, ?, 'present', ?)
            ");
            $insert_stmt->execute([$user['id'], $event_id, $today, $_SESSION['admin_id']]);
            $attendance_success = "Attendance marked for: " . htmlspecialchars($user['full_name']);
        } else {
            $attendance_error = "Attendance already marked for this participant today";
        }
    } else {
        $attendance_error = "Invalid ticket number or ticket not approved for this event";
    }
    
    // Redirect to avoid form resubmission
    header('Location: ?tab=attendance&event=' . $event_id);
    exit();
}

// Set correct timezone - adjust this to your local timezone
date_default_timezone_set('Asia/Kolkata'); // Change to your timezone

// Get current date and time with correct timezone
$current_date = date('Y-m-d');
$current_time = date('H:i:s');
$current_datetime = date('Y-m-d H:i:s');

// DEBUG: Check what events exist
$all_events = $pdo->query("
    SELECT * FROM events 
    WHERE status = 'active' AND event_date >= '$current_date'
    ORDER BY event_date, event_time
")->fetchAll();

// First, try to find events happening today
$today_events = $pdo->prepare("
    SELECT * FROM events 
    WHERE status = 'active' 
    AND event_date = ? 
    ORDER BY event_time ASC
");
$today_events->execute([$current_date]);
$today_events_list = $today_events->fetchAll();

$event = null;

// If there are events today, find the most relevant one
if ($today_events_list) {
    foreach ($today_events_list as $today_event) {
        $event_time = $today_event['event_time'];
        $event_end_time = !empty($today_event['end_time']) ? $today_event['end_time'] : $event_time;
        
        // Convert to datetime strings for comparison
        $event_start_datetime = $current_date . ' ' . $event_time;
        $event_end_datetime = $current_date . ' ' . $event_end_time;
        
        // If current time is between start and end time, it's ongoing
        if ($current_datetime >= $event_start_datetime && $current_datetime <= $event_end_datetime) {
            // This event is ongoing
            $event = $today_event;
            break;
        }
    }
    
    // If no ongoing event found, check if any event has ended and take the one that ended most recently
    if (!$event) {
        $most_recent_ended = null;
        foreach ($today_events_list as $today_event) {
            $event_end_time = !empty($today_event['end_time']) ? $today_event['end_time'] : $today_event['event_time'];
            $event_end_datetime = $current_date . ' ' . $event_end_time;
            
            // If event has ended and is the most recent one
            if ($current_datetime > $event_end_datetime) {
                if (!$most_recent_ended || $event_end_datetime > $most_recent_ended['end_datetime']) {
                    $most_recent_ended = [
                        'event' => $today_event,
                        'end_datetime' => $event_end_datetime
                    ];
                }
            }
        }
        
        if ($most_recent_ended) {
            $event = $most_recent_ended['event'];
        }
    }
    
    // If still no event (all events today are in future), take the next upcoming event for today
    if (!$event) {
        foreach ($today_events_list as $today_event) {
            $event_start_datetime = $current_date . ' ' . $today_event['event_time'];
            if ($current_datetime < $event_start_datetime) {
                $event = $today_event;
                break;
            }
        }
    }
}

// If no events for today, find the next future event
if (!$event) {
    $future_event = $pdo->prepare("
        SELECT * FROM events 
        WHERE status = 'active' 
        AND event_date > ?
        ORDER BY event_date ASC, event_time ASC
        LIMIT 1
    ");
    $future_event->execute([$current_date]);
    $event = $future_event->fetch();
}

// Get selected event or default to the found event
$selected_event_id = $_GET['event'] ?? ($event['id'] ?? null);

// Search functionality
$search_term = $_GET['search'] ?? '';
$search_condition = '';
$search_params = [];

if ($selected_event_id) {
    $search_condition = " AND u.event_id = ?";
    $search_params[] = $selected_event_id;
}

if (!empty($search_term)) {
    $search_condition .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.ticket_number LIKE ?)";
    $search_params = array_merge($search_params, 
        ["%$search_term%", "%$search_term%", "%$search_term%", "%$search_term%"]);
}

// Fetch participants for selected event
if ($selected_event_id) {
    $participants_query = "
        SELECT u.*, e.event_name, e.event_date, e.event_time, e.end_time,
               a.status as attendance_status, a.date as attendance_date
        FROM users u 
        LEFT JOIN events e ON u.event_id = e.id 
        LEFT JOIN attendance a ON u.id = a.registration_id AND a.date = CURDATE() AND a.event_id = ?
        WHERE u.event_id = ? AND u.status = 'approved'
        ORDER BY u.full_name
    ";
    $participants_stmt = $pdo->prepare($participants_query);
    $participants_stmt->execute([$selected_event_id, $selected_event_id]);
    $participants = $participants_stmt->fetchAll();
} else {
    $participants = [];
}
?>

<h2>Take Attendance</h2>

<!-- DEBUG: Show available events -->


<!-- Event Selection -->
<?php if ($event): ?>
    <!-- Event Information -->
    <div style="background: #e8f4fd; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #007bff;">
        <h3 style="margin: 0 0 10px 0;"><?php echo htmlspecialchars($event['event_name']); ?></h3>
        <p style="margin: 5px 0;">
            <strong>Date:</strong> <?php echo date('F j, Y', strtotime($event['event_date'])); ?> | 
            <strong>Time:</strong> <?php echo date('g:i A', strtotime($event['event_time'])); ?>
            <?php if (!empty($event['end_time']) && $event['end_time'] != $event['event_time']): ?>
                - <?php echo date('g:i A', strtotime($event['end_time'])); ?>
            <?php endif; ?>
            |
            <strong>Status:</strong> 
            <?php 
            $event_date = $event['event_date'];
            $event_time = $event['event_time'];
            $end_time = !empty($event['end_time']) ? $event['end_time'] : $event_time;
            
            $event_start_datetime = $event_date . ' ' . $event_time;
            $event_end_datetime = $event_date . ' ' . $end_time;
            $current_datetime = date('Y-m-d H:i:s');
            
            if ($event_date == $current_date) {
                if ($current_datetime >= $event_start_datetime && $current_datetime <= $event_end_datetime) {
                    echo '<span style="color: #28a745; font-weight: bold;">🔴 Ongoing Now</span>';
                } elseif ($current_datetime < $event_start_datetime) {
                    $time_diff = strtotime($event_start_datetime) - strtotime($current_datetime);
                    $hours_diff = floor($time_diff / (60 * 60));
                    $mins_diff = floor(($time_diff % (60 * 60)) / 60);
                    
                    if ($hours_diff > 0) {
                        echo '<span style="color: #ffc107;">⏰ Starting in ' . $hours_diff . ' hours ' . $mins_diff . ' minutes</span>';
                    } else {
                        echo '<span style="color: #ffc107;">⏰ Starting in ' . $mins_diff . ' minutes</span>';
                    }
                } else {
                    $time_since_end = strtotime($current_datetime) - strtotime($event_end_datetime);
                    $hours_ago = floor($time_since_end / (60 * 60));
                    $mins_ago = floor(($time_since_end % (60 * 60)) / 60);
                    
                    if ($hours_ago > 0) {
                        echo '<span style="color: #dc3545;">❌ Ended ' . $hours_ago . ' hours ago</span>';
                    } else {
                        echo '<span style="color: #dc3545;">❌ Ended ' . $mins_ago . ' minutes ago</span>';
                    }
                }
            } elseif ($event_date > $current_date) {
                $days_diff = round((strtotime($event_start_datetime) - strtotime($current_datetime)) / (60 * 60 * 24));
                echo '<span style="color: #17a2b8;">📅 ' . $days_diff . ' days from now</span>';
            } else {
                echo '<span style="color: #dc3545;">❌ Past Event</span>';
            }
            ?>
        </p>
    </div>

    <!-- Search Section -->
    <div style="margin-bottom: 20px;">
        <form method="GET" style="display: flex; gap: 10px;">
            <input type="hidden" name="tab" value="attendance">
            <input type="hidden" name="event" value="<?php echo $event['id']; ?>">
            <div style="flex: 1;">
                <input type="text" name="search" value="<?php echo htmlspecialchars($search_term); ?>" 
                       placeholder="Search by name, email, phone, or ticket number..."
                       style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
            </div>
            <button type="submit" class="btn btn-primary">🔍 Search</button>
            <?php if (!empty($search_term)): ?>
                <a href="?tab=attendance&event=<?php echo $event['id']; ?>" class="btn btn-danger">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Participants List -->
    <h3>Participants List (<?php echo count($participants); ?> approved participants)</h3>
    
    <?php if ($participants): ?>
        <div style="overflow-x: auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Ticket Number</th>
                        <th>Participants</th>
                        <th>Children</th>
                        <th>Today's Attendance</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($participants as $participant): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($participant['full_name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($participant['email']); ?></td>
                        <td><?php echo htmlspecialchars($participant['phone']); ?></td>
                        <td>
                            <code style="background: #f8f9fa; padding: 4px 8px; border-radius: 3px; font-family: monospace;">
                                <?php echo $participant['ticket_number']; ?>
                            </code>
                        </td>
                        <td style="text-align: center;"><?php echo $participant['participants_count']; ?></td>
                        <td style="text-align: center;"><?php echo $participant['children_count']; ?></td>
                        <td style="text-align: center;">
                            <?php if ($participant['attendance_status'] === 'present'): ?>
                                <span style="color: #28a745; font-weight: bold;">✅ Present</span>
                                <br><small><?php echo date('M j, g:i A', strtotime($participant['attendance_date'])); ?></small>
                            <?php else: ?>
                                <span style="color: #dc3545; font-weight: bold;">❌ Absent</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <button type="button" class="btn btn-sm btn-primary" 
                                    onclick="openAttendanceModal('<?php echo $participant['ticket_number']; ?>', '<?php echo htmlspecialchars($participant['full_name']); ?>')">
                                Mark Present
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 5px;">
            <p style="font-size: 16px; color: #666;">
                <?php if (!empty($search_term)): ?>
                    No participants found matching your search criteria.
                <?php else: ?>
                    No approved participants found for this event.
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>



<!-- The rest of your modal and JavaScript code remains the same -->

<?php else: ?>
    <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 5px;">
        <p style="font-size: 16px; color: #666;">
            No upcoming events available for attendance.
        </p>
        <p style="font-size: 14px; color: #888; margin-top: 10px;">
            All active events have either passed or are in progress.
        </p>
    </div>
<?php endif; ?>

<!-- Attendance Modal -->
<div id="attendanceModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Mark Attendance</h3>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        <div class="modal-body">
            <form id="attendanceForm" method="POST">
                <input type="hidden" name="event_id" value="<?php echo $selected_event_id; ?>">
                <input type="hidden" name="mark_attendance_modal" value="1">
                
                <div class="form-group">
                    <label><strong>Participant:</strong></label>
                    <p id="participantName" style="background: #f8f9fa; padding: 10px; border-radius: 4px; margin: 5px 0;"></p>
                </div>
                
                <div class="form-group">
                    <label for="modal_ticket_number"><strong>Ticket Number:</strong></label>
                    <input type="text" id="modal_ticket_number" name="ticket_number" required 
                           style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-family: monospace; font-size: 16px;"
                           placeholder="Enter ticket number">
                </div>
                
                <div class="form-group">
                    <label><strong>Event:</strong></label>
                    <p style="background: #f8f9fa; padding: 10px; border-radius: 4px; margin: 5px 0;">
                        <?php echo htmlspecialchars($event['event_name'] ?? ''); ?>
                    </p>
                </div>
                
                <div class="form-group">
                    <label><strong>Date:</strong></label>
                    <p style="background: #f8f9fa; padding: 10px; border-radius: 4px; margin: 5px 0;">
                        <?php echo date('F j, Y'); ?>
                    </p>
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="submitAttendance()">✅ Mark Present</button>
        </div>
    </div>
</div>

<script>
function changeEvent(eventId) {
    if (eventId) {
        window.location.href = '?tab=attendance&event=' + eventId;
    }
}

function openAttendanceModal(ticketNumber, participantName) {
    const modal = document.getElementById('attendanceModal');
    const ticketInput = document.getElementById('modal_ticket_number');
    const nameDisplay = document.getElementById('participantName');
    
    // Set values
    ticketInput.value = ticketNumber;
    nameDisplay.textContent = participantName;
    
    // Show modal
    modal.style.display = 'block';
    
    // Focus on ticket input
    ticketInput.focus();
    ticketInput.select();
}

function closeModal() {
    document.getElementById('attendanceModal').style.display = 'none';
}

function submitAttendance() {
    const ticketInput = document.getElementById('modal_ticket_number');
    const ticketNumber = ticketInput.value.trim();
    
    if (!ticketNumber) {
        alert('Please enter a ticket number');
        ticketInput.focus();
        return;
    }
    
    // Submit the form
    document.getElementById('attendanceForm').submit();
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('attendanceModal');
    if (event.target == modal) {
        closeModal();
    }
}

// Handle Enter key in modal
document.getElementById('modal_ticket_number').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        submitAttendance();
    }
});
</script>

<style>
.success {
    background: #d4edda;
    color: #155724;
    padding: 10px;
    border-radius: 4px;
    border: 1px solid #c3e6cb;
}

.error {
    background: #f8d7da;
    color: #721c24;
    padding: 10px;
    border-radius: 4px;
    border: 1px solid #f5c6cb;
}

.data-table th {
    background: #2c3e50;
    color: white;
    position: sticky;
    top: 0;
}

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    text-align: center;
    transition: background-color 0.2s;
}

.btn-primary {
    background: #007bff;
    color: white;
}

.btn-primary:hover {
    background: #0056b3;
}

.btn-secondary {
    background: #6c757d;
    color: white;
}

.btn-secondary:hover {
    background: #545b62;
}

.btn-danger {
    background: #dc3545;
    color: white;
}

.btn-sm {
    padding: 5px 10px;
    font-size: 14px;
}

/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
}

.modal-content {
    background-color: #fefefe;
    margin: 5% auto;
    padding: 0;
    border-radius: 8px;
    width: 90%;
    max-width: 500px;
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
    animation: modalSlideIn 0.3s ease-out;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-50px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-header {
    background: #007bff;
    color: white;
    padding: 15px 20px;
    border-radius: 8px 8px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-header h3 {
    margin: 0;
    font-size: 18px;
}

.close {
    color: white;
    font-size: 24px;
    font-weight: bold;
    cursor: pointer;
    line-height: 1;
}

.close:hover {
    color: #f8f9fa;
}

.modal-body {
    padding: 20px;
}

.modal-footer {
    padding: 15px 20px;
    background: #f8f9fa;
    border-radius: 0 0 8px 8px;
    text-align: right;
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: bold;
    color: #333;
}

.form-group input {
    width: 100%;
    padding: 8px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 14px;
}

.form-group input:focus {
    outline: none;
    border-color: #007bff;
    box-shadow: 0 0 0 2px rgba(0,123,255,0.25);
}
</style>