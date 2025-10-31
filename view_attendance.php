<?php
session_start();
$conn = new mysqli("localhost","root","","company_db");
if($conn->connect_error) die("DB Error: ".$conn->connect_error);

// Only logged-in users
if(!isset($_SESSION['role'])){
    header("Location:index.php");
    exit;
}

// Handle salary update by admin
if(isset($_POST['update_salary'])){
    $uid = $_POST['user_id'];
    $new_salary = $_POST['daily_salary'];
    $stmt = $conn->prepare("UPDATE users SET daily_salary=? WHERE id=?");
    $stmt->bind_param("di",$new_salary,$uid);
    $stmt->execute();
    $stmt->close();
    $msg = "✅ Per-day salary updated successfully!";
}

// Search filter
$search = '';
if(isset($_GET['search'])){
    $search = $_GET['search'];
}

// Current month
$current_month = date('Y-m');

// Build query
if($_SESSION['role'] == 'EMPLOYEE'){
    $user_id = $_SESSION['user_id'];
    $query = "SELECT a.*, u.fullname, u.daily_salary 
              FROM attendance a 
              JOIN users u ON a.user_id=u.id 
              WHERE a.user_id=$user_id 
                AND DATE_FORMAT(a.date,'%Y-%m')='$current_month'
                AND (u.fullname LIKE '%$search%' OR a.date LIKE '%$search%')
              ORDER BY a.date DESC";
} else {
    $query = "SELECT a.*, u.fullname, u.daily_salary 
              FROM attendance a 
              JOIN users u ON a.user_id=u.id 
              WHERE DATE_FORMAT(a.date,'%Y-%m')='$current_month'
                AND (u.fullname LIKE '%$search%' OR a.date LIKE '%$search%')
              ORDER BY CASE WHEN a.status='PRESENT' THEN 0 ELSE 1 END, u.fullname,a.date DESC";
}

$attendances = $conn->query($query) or die("SQL Error: ".$conn->error);

// Calculate monthly salary per user
$monthly_salary = [];
if($attendances && $attendances->num_rows > 0){
    $attendances->data_seek(0);
    while($a = $attendances->fetch_assoc()){
        $uid = $a['user_id'];
        if(!isset($monthly_salary[$uid])) {
            $monthly_salary[$uid] = [
                'fullname'=>$a['fullname'],
                'days_present'=>0,
                'per_day_salary'=> $a['per_day_salary'] > 0 ? $a['per_day_salary'] : $a['daily_salary']
            ];
        }
        if(strtolower($a['status'])=='present'){
            $monthly_salary[$uid]['days_present']++;
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>View Attendance & Salary</title>
<style>
body,html{margin:0;padding:0;font-family:Arial;background:linear-gradient(-45deg,#1abc9c,#3498db,#9b59b6,#e74c3c);background-size:400% 400%;animation:gradientBG 15s ease infinite;color:#fff;}
@keyframes gradientBG{0%{background-position:0% 50%;}50%{background-position:100% 50%;}100%{background-position:0% 50%;}}
.container{width:95%;margin:30px auto;background:rgba(0,0,0,0.7);padding:20px;border-radius:15px;box-shadow:0 0 20px rgba(255,255,255,0.3);animation:fadeIn 1s;}
@keyframes fadeIn{0%{opacity:0;}100%{opacity:1;}}
h2{text-align:center;color:#0ff;text-shadow:0 0 10px #0ff;}
table{width:100%;border-collapse:collapse;margin-top:20px;animation:slideIn 1s;}
@keyframes slideIn{0%{transform:translateY(-20px);opacity:0;}100%{transform:translateY(0);opacity:1;}}
th,td{border:1px solid #0ff;padding:10px;text-align:center;transition:0.3s;}
tr:hover{background:rgba(255,255,255,0.1);}
input[type=text],input[type=number]{width:30%;padding:5px;border-radius:5px;border:none;margin-bottom:10px;}
a.back{display:inline-block;margin-top:15px;padding:8px 15px;background:#0ff;color:#000;border-radius:5px;text-decoration:none;transition:0.3s;}
a.back:hover{background:#fff;}
button.update-btn{padding:5px 10px;background:#0ff;color:#000;border:none;border-radius:5px;cursor:pointer;}
button.update-btn:hover{background:#2ecc71;color:#fff;}
/* Popup modal */
.modal{display:none;position:fixed;z-index:999;left:0;top:0;width:100%;height:100%;overflow:auto;background-color:rgba(0,0,0,0.7);}
.modal-content{background:#222;margin:10% auto;padding:20px;border-radius:10px;width:300px;color:#fff;}
.close{color:#fff;float:right;font-size:28px;font-weight:bold;cursor:pointer;}
</style>
</head>
<body>
<div class="container">
<h2>View Attendance & Salary - <?php echo date('F Y'); ?></h2>

<?php if(isset($msg)) echo "<p style='color:lime;text-align:center;'>$msg</p>"; ?>

<form method="GET" style="text-align:center;">
<input type="text" name="search" placeholder="Search by name or date (YYYY-MM-DD)" value="<?php echo htmlspecialchars($search); ?>">
<button type="submit">Search</button>
</form>

<table>
<tr>
<th>User Name</th>
<th>Date</th>
<th>Status</th>
<?php if($_SESSION['role'] != 'EMPLOYEE') echo "<th>Monthly Salary</th><th>Update Salary</th>"; ?>
</tr>

<?php
if($attendances && $attendances->num_rows > 0){
    $attendances->data_seek(0);
    $displayed_salary = [];
    while($a = $attendances->fetch_assoc()){
        echo "<tr>";
        echo "<td>".$a['fullname']."</td>";
        echo "<td>".$a['date']."</td>";
        echo "<td>".$a['status']."</td>";

        if($_SESSION['role'] != 'EMPLOYEE'){
            $uid = $a['user_id'];
            if(!isset($displayed_salary[$uid])){
                $salary = $monthly_salary[$uid]['days_present'] * $monthly_salary[$uid]['per_day_salary'];
                echo "<td>".$salary."</td>";
                echo "<td><button class='update-btn' onclick='openModal(".$uid.",".$monthly_salary[$uid]['per_day_salary'].")'>Update</button></td>";
                $displayed_salary[$uid] = true;
            } else {
                echo "<td></td><td></td>";
            }
        }

        echo "</tr>";
    }
}else{
    echo "<tr><td colspan='".($_SESSION['role']!='EMPLOYEE'?5:3)."'>No records found</td></tr>";
}
?>
</table>

<a class="back" href="dashboard.php">Back to Dashboard</a>
</div>

<!-- Modal Popup -->
<div id="salaryModal" class="modal">
<div class="modal-content">
<span class="close" onclick="closeModal()">&times;</span>
<h3>Update Per-Day Salary</h3>
<form method="POST">
<input type="hidden" name="user_id" id="modal_user_id">
<label>Daily Salary:</label>
<input type="number" name="daily_salary" id="modal_daily_salary" required min="0" step="0.01">
<button type="submit" name="update_salary">Update</button>
</form>
</div>
</div>

<script>
function openModal(uid,salary){
    document.getElementById('salaryModal').style.display='block';
    document.getElementById('modal_user_id').value = uid;
    document.getElementById('modal_daily_salary').value = salary;
}
function closeModal(){
    document.getElementById('salaryModal').style.display='none';
}
// Close modal on click outside
window.onclick = function(event){
    if(event.target==document.getElementById('salaryModal')){
        closeModal();
    }
}
</script>
</body>
</html>
