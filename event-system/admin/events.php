<?php
// Handle event creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_event'])) {
    $event_name = $_POST['event_name'];
    $event_date = $_POST['event_date'];
    $event_time_hour = $_POST['event_time_hour'];
    $event_time_minute = $_POST['event_time_minute'];
    $event_time_period = $_POST['event_time_period'];
    $end_time_hour = $_POST['end_time_hour'];
    $end_time_minute = $_POST['end_time_minute'];
    $end_time_period = $_POST['end_time_period'];

    // Store form data to repopulate on error
    $form_data = [
        'event_name' => $event_name,
        'event_date' => $event_date,
        'event_time_hour' => $event_time_hour,
        'event_time_minute' => $event_time_minute,
        'event_time_period' => $event_time_period,
        'end_time_hour' => $end_time_hour,
        'end_time_minute' => $end_time_minute,
        'end_time_period' => $end_time_period
    ];

    // Convert 12-hour format to 24-hour format for database storage with proper 12AM/12PM handling
    $event_time_24h = date('H:i:s', strtotime("$event_time_hour:$event_time_minute $event_time_period"));
    $end_time_24h = date('H:i:s', strtotime("$end_time_hour:$end_time_minute $end_time_period"));

    $has_error = false;

    // Check if event date is not before today
    $current_date = date('Y-m-d');
    if ($event_date < $current_date) {
        echo "<div class='error-message'>Cannot create event. Event date cannot be in the past. Please select a date from today onwards.</div>";
        $has_error = true;
    } 
    // Check if end time is after start time
    elseif ($end_time_24h <= $event_time_24h) {
        echo "<div class='error-message'>Cannot create event. End time must be after start time.</div>";
        $has_error = true;
    }
    else {
        // Calculate buffer times without crossing day boundaries
        $buffer_before = date('H:i:s', strtotime("$event_time_24h -15 minutes"));
        $buffer_after = date('H:i:s', strtotime("$end_time_24h +15 minutes"));
        
        // Ensure buffers don't cross midnight
        if ($buffer_before > $event_time_24h) {
            // If subtracting 15 minutes makes it go to previous day, set to 00:00:00
            $buffer_before = '00:00:00';
        }
        
        if ($buffer_after < $end_time_24h) {
            // If adding 15 minutes makes it go to next day, set to 23:59:59
            $buffer_after = '23:59:59';
        }
        
        // Overlap check with 15-minute buffer
        $check_overlap = $pdo->prepare("
            SELECT * FROM events 
            WHERE event_date = ? 
            AND (
                -- New event starts during or right after existing event (with buffer)
                (event_time <= ? AND end_time >= ?) OR
                -- New event ends during or right before existing event (with buffer)
                (event_time <= ? AND end_time >= ?)
            )
        ");
        
        $check_overlap->execute([
            $event_date, 
            $buffer_after, $buffer_before,   // Check if new event overlaps with existing events
            $end_time_24h, $event_time_24h   // Check if existing events overlap with new event
        ]);
        
        $overlapping_events = $check_overlap->fetchAll();
        
        if (count($overlapping_events) > 0) {
            echo "<div class='error-message'>Cannot create event. There is already an event scheduled during this time (including 15-minute buffer). Please choose a different time slot.</div>";
            $has_error = true;
        } else {
            $stmt = $pdo->prepare("INSERT INTO events (event_name, event_date, event_time, end_time) VALUES (?, ?, ?, ?)");
            if ($stmt->execute([$event_name, $event_date, $event_time_24h, $end_time_24h])) {
                echo "<div class='success-message'>Event created successfully!</div>";

                // Redirect to prevent form resubmission
                header('Location: ' . $_SERVER['PHP_SELF'] . '?tab=events');
                exit();    
            }
        }
    }
    
    // Store form data for repopulation if there was an error
    if ($has_error) {
        $preserved_form_data = $form_data;
    }
}

// Handle event deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_event'])) {
    $event_id = $_POST['event_id'];

    try {
        // Start transaction
        $pdo->beginTransaction();

        // First, check if there are any users registered for this event
        $check_users = $pdo->prepare("SELECT COUNT(*) as user_count FROM users WHERE event_id = ?");
        $check_users->execute([$event_id]);
        $user_count = $check_users->fetch()['user_count'];

        if ($user_count > 0) {
            echo "<div class='error-message'>Cannot delete event. There are $user_count participants registered for this event. Please reassign or remove participants first.</div>";
        } else {
            // Delete attendance records for this event (if any)
            $delete_attendance = $pdo->prepare("DELETE FROM attendance WHERE event_id = ?");
            $delete_attendance->execute([$event_id]);

            // Delete the event
            $delete_event = $pdo->prepare("DELETE FROM events WHERE id = ?");
            $delete_event->execute([$event_id]);

            $pdo->commit();
            echo "<div class='success-message'>Event deleted successfully!</div>";
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        echo "<div class='error-message'>Error deleting event: " . $e->getMessage() . "</div>";
    }
}

// Fetch all events
$events = $pdo->query("SELECT * FROM events ORDER BY event_date DESC, event_time DESC")->fetchAll();
?>

<h2>Manage Events</h2>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
    <!-- Event Creation Form -->
    <div>
        <h3>Create New Event</h3>
        <form method="POST" class="event-form">
            <div class="form-group">
                <label>Event Name:</label>
                <input type="text" name="event_name" value="<?php echo isset($preserved_form_data) ? htmlspecialchars($preserved_form_data['event_name']) : ''; ?>" required>
            </div>

            <div class="form-group">
                <label>Event Date:</label>
                <input type="date" name="event_date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo isset($preserved_form_data) ? htmlspecialchars($preserved_form_data['event_date']) : ''; ?>" required>
            </div>

            <div class="form-group">
                <label>Start Time:</label>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <select name="event_time_hour" required style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <option value="">Hour</option>
                        <?php for ($i = 1; $i <= 12; $i++): 
                            $hour_value = sprintf('%02d', $i);
                            $selected = (isset($preserved_form_data) && $preserved_form_data['event_time_hour'] == $hour_value) ? 'selected' : '';
                        ?>
                            <option value="<?php echo $hour_value; ?>" <?php echo $selected; ?>><?php echo $i; ?></option>
                        <?php endfor; ?>
                    </select>
                    <span>:</span>
                    <select name="event_time_minute" required style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <option value="">Minute</option>
                        <?php for ($i = 0; $i < 60; $i += 1): 
                            $minute_value = sprintf('%02d', $i);
                            $selected = (isset($preserved_form_data) && $preserved_form_data['event_time_minute'] == $minute_value) ? 'selected' : '';
                        ?>
                            <option value="<?php echo $minute_value; ?>" <?php echo $selected; ?>><?php echo sprintf('%02d', $i); ?></option>
                        <?php endfor; ?>
                    </select>
                    <select name="event_time_period" required style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <option value="">AM/PM</option>
                        <option value="AM" <?php echo (isset($preserved_form_data) && $preserved_form_data['event_time_period'] == 'AM') ? 'selected' : ''; ?>>AM</option>
                        <option value="PM" <?php echo (isset($preserved_form_data) && $preserved_form_data['event_time_period'] == 'PM') ? 'selected' : ''; ?>>PM</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>End Time:</label>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <select name="end_time_hour" required style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <option value="">Hour</option>
                        <?php for ($i = 1; $i <= 12; $i++): 
                            $hour_value = sprintf('%02d', $i);
                            $selected = (isset($preserved_form_data) && $preserved_form_data['end_time_hour'] == $hour_value) ? 'selected' : '';
                        ?>
                            <option value="<?php echo $hour_value; ?>" <?php echo $selected; ?>><?php echo $i; ?></option>
                        <?php endfor; ?>
                    </select>
                    <span>:</span>
                    <select name="end_time_minute" required style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <option value="">Minute</option>
                        <?php for ($i = 0; $i < 60; $i += 1): 
                            $minute_value = sprintf('%02d', $i);
                            $selected = (isset($preserved_form_data) && $preserved_form_data['end_time_minute'] == $minute_value) ? 'selected' : '';
                        ?>
                            <option value="<?php echo $minute_value; ?>" <?php echo $selected; ?>><?php echo sprintf('%02d', $i); ?></option>
                        <?php endfor; ?>
                    </select>
                    <select name="end_time_period" required style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <option value="">AM/PM</option>
                        <option value="AM" <?php echo (isset($preserved_form_data) && $preserved_form_data['end_time_period'] == 'AM') ? 'selected' : ''; ?>>AM</option>
                        <option value="PM" <?php echo (isset($preserved_form_data) && $preserved_form_data['end_time_period'] == 'PM') ? 'selected' : ''; ?>>PM</option>
                    </select>
                </div>
            </div>

            <button type="submit" name="create_event" class="btn btn-primary">Create Event</button>
        </form>
    </div>

    <!-- Events List -->
    <div>
        <h3>Existing Events</h3>
        <?php if ($events): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Event Name</th>
                        <th>Date</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $event):
                        // Check if event has registered users
                        $check_users = $pdo->prepare("SELECT COUNT(*) as user_count FROM users WHERE event_id = ?");
                        $check_users->execute([$event['id']]);
                        $user_count = $check_users->fetch()['user_count'];

                        $can_delete = $user_count === 0;
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($event['event_name']); ?></td>
                            <td><?php echo date('M j, Y', strtotime($event['event_date'])); ?></td>
                            <td><?php echo date('g:i A', strtotime($event['event_time'])); ?></td>
                            <td><?php echo date('g:i A', strtotime($event['end_time'])); ?></td>
                            <td>
                                <?php if ($user_count > 0): ?>
                                    <span style="color: #dc3545; font-weight: bold;">
                                        ⚠️ <?php echo $user_count; ?> participant(s)
                                    </span>
                                <?php else: ?>
                                    <span style="color: #28a745; font-weight: bold;">✅ No participants</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($can_delete): ?>
                                    <form method="POST" style="display: inline;" onsubmit="return confirmDelete()">
                                        <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                        <button type="submit" name="delete_event" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                <?php else: ?>
                                    <button class="btn btn-danger btn-sm" disabled title="Cannot delete - event has participants">Delete</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No events created yet.</p>
        <?php endif; ?>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Confirm Delete</h3>
            <span class="close" onclick="closeDeleteModal()">&times;</span>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete this event? This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">Cancel</button>
            <button type="button" class="btn btn-danger" onclick="confirmDeleteAction()">Delete Event</button>
        </div>
    </div>
</div>

<script>
    let deleteForm = null;

    function confirmDelete() {
        return confirm('Are you sure you want to delete this event? This action cannot be undone.');
    }

    // Alternative method with modal (uncomment if you prefer modal instead of confirm dialog)
    /*
    function showDeleteModal(form) {
        deleteForm = form;
        document.getElementById('deleteModal').style.display = 'block';
        return false;
    }

    function closeDeleteModal() {
        document.getElementById('deleteModal').style.display = 'none';
        deleteForm = null;
    }

    function confirmDeleteAction() {
        if (deleteForm) {
            deleteForm.submit();
        }
        closeDeleteModal();
    }

    // Close modal when clicking outside
    window.onclick = function(event) {
        const modal = document.getElementById('deleteModal');
        if (event.target == modal) {
            closeDeleteModal();
        }
    }
    */
</script>

<style>
    .success-message {
        background: #d4edda;
        color: #155724;
        padding: 10px;
        border-radius: 4px;
        margin-bottom: 20px;
        border: 1px solid #c3e6cb;
    }

    .error-message {
        background: #f8d7da;
        color: #721c24;
        padding: 10px;
        border-radius: 4px;
        margin-bottom: 20px;
        border: 1px solid #f5c6cb;
    }

    .data-table {
        width: 100%;
        border-collapse: collapse;
        margin: 20px 0;
    }

    .data-table th,
    .data-table td {
        padding: 12px 15px;
        text-align: left;
        border-bottom: 1px solid #ddd;
    }

    .data-table th {
        background: #2c3e50;
        color: white;
        font-weight: bold;
    }

    .data-table tr:hover {
        background-color: #f5f5f5;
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
        font-size: 14px;
    }

    .btn-primary {
        background: #007bff;
        color: white;
    }

    .btn-primary:hover {
        background: #0056b3;
    }

    .btn-danger {
        background: #dc3545;
        color: white;
    }

    .btn-danger:hover {
        background: #c82333;
    }

    .btn-danger:disabled {
        background: #6c757d;
        cursor: not-allowed;
    }

    .btn-sm {
        padding: 5px 10px;
        font-size: 12px;
    }

    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        display: block;
        margin-bottom: 5px;
        font-weight: bold;
    }

    .form-group input {
        width: 100%;
        padding: 8px;
        border: 1px solid #ddd;
        border-radius: 4px;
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
        background-color: rgba(0, 0, 0, 0.5);
    }

    .modal-content {
        background-color: #fefefe;
        margin: 15% auto;
        padding: 0;
        border-radius: 8px;
        width: 90%;
        max-width: 500px;
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
    }

    .modal-header {
        background: #dc3545;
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

    .btn-secondary {
        background: #6c757d;
        color: white;
    }

    .btn-secondary:hover {
        background: #545b62;
    }
</style>