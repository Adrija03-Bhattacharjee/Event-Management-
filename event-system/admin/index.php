<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$current_tab = $_GET['tab'] ?? 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="../css/admin.css">
</head>

<body>
    <div class="admin-container">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <h3>Admin Panel</h3>
                <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
            </div>
            <ul class="sidebar-menu">
                <!-- <li><a href="?tab=dashboard" class="<?php echo $current_tab == 'dashboard' ? 'active' : ''; ?>">
                    📊 <span class="menu-text">Dashboard</span>
                </a></li> -->
                <li><a href="?tab=events" class="<?php echo $current_tab == 'events' ? 'active' : ''; ?>">
                        📅 <span class="menu-text">Manage Events</span>
                    </a></li>
                <li><a href="?tab=registrations" class="<?php echo $current_tab == 'registrations' ? 'active' : ''; ?>">
                        👥 <span class="menu-text">Registrations</span>
                    </a></li>
                <li><a href="?tab=attendance" class="<?php echo $current_tab == 'attendance' ? 'active' : ''; ?>">
                        ✅ <span class="menu-text">Attendance</span>
                    </a></li>

                <li><a href="?tab=present_participants" class="<?php echo $current_tab == 'present_participants' ? 'active' : ''; ?>">
                        📋 <span class="menu-text">Present Participants</span>
                    </a></li>


                <!-- <li><a href="?tab=view-attendance-content.php" class="<?php echo $current_tab == 'view-attendance-content.php' ? 'active' : ''; ?>">
                        ✅ <span class="menu-text">View Attendance</span>
                    </a></li>
                <li><a href="logout.php">
                        🚪 <span class="menu-text">Logout</span>
                    </a></li> -->
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="content-header">
                <h1>Admin Dashboard</h1>
                <p>Welcome, <?php echo $_SESSION['admin_username']; ?></p>
            </div>

            <div class="content-body">
                <?php
                switch ($current_tab) {
                    // case 'dashboard':
                    //     include 'dashboard.php';
                    //     break;
                    case 'events':
                        include 'events.php';
                        break;
                    case 'registrations':
                        include 'registrations.php';
                        break;
                    case 'attendance':
                        include 'attendance.php';
                        break;
                    case 'view-attendance-content':
                        include 'view-attendance-content.php';
                        break;

                    case 'present_participants':
                        include 'present-participants-content.php';
                        break;



                        // default:
                        //     include 'dashboard.php';
                }
                ?>
            </div>
        </div>
    </div>

    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('collapsed');
        }
    </script>
</body>

</html>