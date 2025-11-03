<?php
// Fetch all events that have attendance records
$events_with_attendance = $pdo->prepare("
    SELECT DISTINCT e.* 
    FROM events e 
    INNER JOIN attendance a ON e.id = a.event_id 
    WHERE a.status = 'present'
    ORDER BY e.event_date DESC, e.event_time DESC
");
$events_with_attendance->execute();
$events = $events_with_attendance->fetchAll();

// Get selected event or default to latest event
$selected_event_id = $_GET['event'] ?? ($events[0]['id'] ?? null);
$selected_date = $_GET['date'] ?? '';

// Fetch present participants for selected event
$present_participants = [];
$attendance_dates = [];

if ($selected_event_id) {
    // Get all unique dates when attendance was marked for this event
    $dates_stmt = $pdo->prepare("
        SELECT DISTINCT date 
        FROM attendance 
        WHERE event_id = ? AND status = 'present'
        ORDER BY date DESC
    ");
    $dates_stmt->execute([$selected_event_id]);
    $attendance_dates = $dates_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // If specific date is selected, filter by date
    $date_condition = "";
    $date_params = [$selected_event_id];
    
    if (!empty($selected_date)) {
        $date_condition = " AND a.date = ?";
        $date_params[] = $selected_date;
    }
    
    // Fetch present participants with details
    $present_stmt = $pdo->prepare("
        SELECT 
            u.id,
            u.full_name,
            u.email,
            u.phone,
            u.ticket_number,
            u.participants_count,
            u.children_count,
            u.gender,
            u.address,
            a.date as attendance_date,
            a.marked_at,
            e.event_name,
            e.event_date,
            e.event_time
        FROM attendance a
        INNER JOIN users u ON a.registration_id = u.id
        INNER JOIN events e ON a.event_id = e.id
        WHERE a.event_id = ? AND a.status = 'present'
        {$date_condition}
        ORDER BY a.date DESC, u.full_name ASC
    ");
    $present_stmt->execute($date_params);
    $present_participants = $present_stmt->fetchAll();
    
    // Get statistics
    $stats_stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT a.registration_id) as total_present,
            COUNT(DISTINCT a.date) as total_days,
            MIN(a.date) as first_attendance,
            MAX(a.date) as last_attendance
        FROM attendance a
        WHERE a.event_id = ? AND a.status = 'present'
    ");
    $stats_stmt->execute([$selected_event_id]);
    $event_stats = $stats_stmt->fetch();
}
?>

<h2>Present Participants</h2>

<!-- Event Selection and Date Filter -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
    <div class="form-group">
        <label><strong>Select Event:</strong></label>
        <select id="event_select" onchange="changeEvent(this.value)" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
            <option value="">-- Select Event --</option>
            <?php foreach ($events as $event): ?>
                <option value="<?php echo $event['id']; ?>" 
                    <?php echo $selected_event_id == $event['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($event['event_name'] . ' - ' . date('M j, Y', strtotime($event['event_date']))); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <?php if ($selected_event_id && !empty($attendance_dates)): ?>
    <div class="form-group">
        <label><strong>Filter by Date:</strong></label>
        <select id="date_select" onchange="changeDate(this.value)" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
            <option value="">All Dates</option>
            <?php foreach ($attendance_dates as $date): ?>
                <option value="<?php echo $date; ?>" 
                    <?php echo $selected_date == $date ? 'selected' : ''; ?>>
                    <?php echo date('M j, Y', strtotime($date)); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
</div>

<?php if ($selected_event_id && !empty($events)): ?>
    <?php 
    $selected_event = null;
    foreach ($events as $event) {
        if ($event['id'] == $selected_event_id) {
            $selected_event = $event;
            break;
        }
    }
    ?>

    <!-- Event Information -->
    <div style="background: #e8f4fd; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #28a745;">
        <h3 style="margin: 0 0 10px 0; color: #155724;"><?php echo htmlspecialchars($selected_event['event_name']); ?></h3>
        <p style="margin: 5px 0;">
            <strong>Event Date:</strong> <?php echo date('F j, Y', strtotime($selected_event['event_date'])); ?> | 
            <strong>Time:</strong> <?php echo date('g:i A', strtotime($selected_event['event_time'])); ?>
        </p>
    </div>

    <!-- Statistics -->
    <?php if (!empty($event_stats)): ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px;">
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid #28a745;">
            <div style="font-size: 24px; font-weight: bold; color: #28a745;"><?php echo $event_stats['total_present']; ?></div>
            <div style="font-size: 14px; color: #666;">Total Present</div>
        </div>
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid #007bff;">
            <div style="font-size: 24px; font-weight: bold; color: #007bff;"><?php echo $event_stats['total_days']; ?></div>
            <div style="font-size: 14px; color: #666;">Attendance Days</div>
        </div>
        <?php if ($event_stats['first_attendance']): ?>
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid #ffc107;">
            <div style="font-size: 20px; font-weight: bold; color: #ffc107;"><?php echo date('M j, Y', strtotime($event_stats['first_attendance'])); ?></div>
            <div style="font-size: 14px; color: #666;">First Attendance</div>
        </div>
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid #dc3545;">
            <div style="font-size: 20px; font-weight: bold; color: #dc3545;"><?php echo date('M j, Y', strtotime($event_stats['last_attendance'])); ?></div>
            <div style="font-size: 14px; color: #666;">Last Attendance</div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Present Participants List -->
    <?php if ($present_participants): ?>
        <div style="overflow-x: auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Contact Info</th>
                        <th>Ticket Number</th>
                        <th>Group Size</th>
                        <th>Attendance Date</th>
                        <th>Marked At</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($present_participants as $participant): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($participant['full_name']); ?></strong>
                            <br>
                            <small style="color: #666; text-transform: capitalize;"><?php echo $participant['gender']; ?></small>
                        </td>
                        <td>
                            <div><?php echo htmlspecialchars($participant['email']); ?></div>
                            <div><?php echo htmlspecialchars($participant['phone']); ?></div>
                        </td>
                        <td>
                            <code style="background: #28a745; color: white; padding: 4px 8px; border-radius: 3px; font-family: monospace; font-weight: bold;">
                                <?php echo $participant['ticket_number']; ?>
                            </code>
                        </td>
                        <td style="text-align: center;">
                            <div><strong><?php echo $participant['participants_count']; ?></strong> Participants</div>
                            <div><strong><?php echo $participant['children_count']; ?></strong> Children</div>
                        </td>
                        <td style="text-align: center;">
                            <strong style="color: #28a745;"><?php echo date('M j, Y', strtotime($participant['attendance_date'])); ?></strong>
                            <br>
                            <small><?php echo date('D', strtotime($participant['attendance_date'])); ?></small>
                        </td>
                        <td>
                            <?php echo date('M j, g:i A', strtotime($participant['marked_at'])); ?>
                        </td>
                        <td>
                            <button type="button" class="btn btn-sm btn-info" 
                                    onclick="showParticipantDetails(<?php echo htmlspecialchars(json_encode($participant)); ?>)">
                                View Details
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
                <?php if (!empty($selected_date)): ?>
                    No present participants found for the selected date.
                <?php else: ?>
                    No present participants found for this event.
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

<?php elseif (empty($events)): ?>
    <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 5px;">
        <p style="font-size: 16px; color: #666;">
            No attendance records found. Mark some participants as present in the "Take Attendance" tab first.
        </p>
    </div>
<?php endif; ?>

<!-- Participant Details Modal -->
<!-- <div id="detailsModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3>Participant Details</h3>
            <span class="close" onclick="closeDetailsModal()">&times;</span>
        </div>
        <div class="modal-body">
            <div id="participantDetails"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeDetailsModal()">Close</button>
        </div>
    </div>
</div> -->

<script>
function changeEvent(eventId) {
    if (eventId) {
        window.location.href = '?tab=present_participants&event=' + eventId;
    }
}

function changeDate(date) {
    const url = new URL(window.location.href);
    if (date) {
        url.searchParams.set('date', date);
    } else {
        url.searchParams.delete('date');
    }
    window.location.href = url.toString();
}

function showParticipantDetails(participant) {
    const detailsHtml = `
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
            <div>
                <h4 style="margin-bottom: 10px; color: #333;">Personal Information</h4>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 5px;">
                    <p><strong>Name:</strong> ${participant.full_name}</p>
                    <p><strong>Gender:</strong> ${participant.gender}</p>
                    <p><strong>Email:</strong> ${participant.email}</p>
                    <p><strong>Phone:</strong> ${participant.phone}</p>
                </div>
            </div>
            <div>
                <h4 style="margin-bottom: 10px; color: #333;">Event & Attendance</h4>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 5px;">
                    <p><strong>Event:</strong> ${participant.event_name}</p>
                    <p><strong>Event Date:</strong> ${new Date(participant.event_date).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}</p>
                    <p><strong>Attendance Date:</strong> <span style="color: #28a745; font-weight: bold;">${new Date(participant.attendance_date).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}</span></p>
                    <p><strong>Marked At:</strong> ${new Date(participant.marked_at).toLocaleString('en-US')}</p>
                </div>
            </div>
            <div>
                <h4 style="margin-bottom: 10px; color: #333;">Group Details</h4>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 5px;">
                    <p><strong>Ticket Number:</strong> <code style="background: #28a745; color: white; padding: 2px 6px; border-radius: 3px;">${participant.ticket_number}</code></p>
                    <p><strong>Participants:</strong> ${participant.participants_count} persons</p>
                    <p><strong>Children:</strong> ${participant.children_count} children</p>
                    <p><strong>Total Group:</strong> <strong>${parseInt(participant.participants_count) + parseInt(participant.children_count)}</strong> people</p>
                </div>
            </div>
            <div>
                <h4 style="margin-bottom: 10px; color: #333;">Address</h4>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 5px; height: 100%;">
                    <p style="margin: 0;">${participant.address}</p>
                </div>
            </div>
        </div>
    `;
    
    document.getElementById('participantDetails').innerHTML = detailsHtml;
    document.getElementById('detailsModal').style.display = 'block';
}

function closeDetailsModal() {
    document.getElementById('detailsModal').style.display = 'none';
}

function exportPresentParticipants() {
    const eventId = <?php echo $selected_event_id ?: 'null'; ?>;
    const date = '<?php echo $selected_date; ?>';
    alert('Export functionality for present participants of event ' + eventId + (date ? ' on ' + date : '') + ' would be implemented here.');
    // window.location.href = 'export_present.php?event=' + eventId + (date ? '&date=' + date : '');
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('detailsModal');
    if (event.target == modal) {
        closeDetailsModal();
    }
}
</script>

<style>
.btn-info {
    background: #17a2b8;
    color: white;
}

.btn-info:hover {
    background: #138496;
}

.data-table th {
    background: #28a745;
    color: white;
}

.data-table tr:hover {
    background: #f8f9fa;
}
</style>