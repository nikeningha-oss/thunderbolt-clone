<?php
session_start();
require_once 'db.php';

// ---------- Protect the page ----------
if (!isset($_SESSION['admin']) || $_SESSION['admin'] !== true) {
    header('Location: index.html');
    exit;
}

// ---------- Logout ----------
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.html');
    exit;
}

// ---------- CSRF token ----------
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];

function flash($type, $text, $tab) {
    $_SESSION['flash'] = ['type' => $type, 'text' => $text, 'tab' => $tab];
    header('Location: dashboard.php');
    exit;
}

// ---------- Handle forms ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        flash('error', 'Session expired. Please try again.', 'create');
    }

    // Create consignment
    if (isset($_POST['create'])) {
        $tracking = strtoupper(trim($_POST['tracking_number']));
        $sender   = trim($_POST['sender_name']);
        $receiver = trim($_POST['receiver_name']);
        $origin   = trim($_POST['origin']);
        $dest     = trim($_POST['destination']);
        $weight   = trim($_POST['weight']);
        $eta      = trim($_POST['eta']) ?: null;

        if (!$tracking || !$sender || !$receiver) {
            flash('error', 'Tracking number, sender and receiver are required.', 'create');
        }

        $stmt = $conn->prepare("INSERT INTO consignments (tracking_number, sender_name, receiver_name, origin, destination, weight, estimated_delivery) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $tracking, $sender, $receiver, $origin, $dest, $weight, $eta);
        if ($stmt->execute()) {
            flash('success', "Consignment $tracking created.", 'create');
        }
        $msg = ($conn->errno === 1062) ? "Tracking number $tracking already exists." : 'Could not save the consignment.';
        flash('error', $msg, 'create');
    }

    // Add status update
    if (isset($_POST['add_update'])) {
        $tracking   = strtoupper(trim($_POST['update_tracking']));
        $new_status = trim($_POST['new_status']);
        $new_loc    = trim($_POST['new_location']);
        $new_text   = trim($_POST['new_text']);
        $allowed    = ['Pending', 'In Transit', 'Out for Delivery', 'Delivered'];

        if (!$tracking || !$new_text || !in_array($new_status, $allowed, true)) {
            flash('error', 'Choose a consignment and describe the update.', 'update');
        }

        $check = $conn->prepare("SELECT id FROM consignments WHERE tracking_number = ?");
        $check->bind_param("s", $tracking);
        $check->execute();
        $check->store_result();
        if ($check->num_rows === 0) {
            flash('error', 'Tracking number not found.', 'update');
        }
        $check->close();

        $up1 = $conn->prepare("UPDATE consignments SET status = ? WHERE tracking_number = ?");
        $up1->bind_param("ss", $new_status, $tracking);
        $up1->execute();
        $up1->close();

        $up2 = $conn->prepare("INSERT INTO consignment_updates (tracking_number, status_text, location) VALUES (?, ?, ?)");
        $up2->bind_param("sss", $tracking, $new_text, $new_loc);
        $up2->execute();
        $up2->close();

        flash('success', "$tracking is now $new_status.", 'update');
    }
}

// ---------- Flash message ----------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$activeTab = $flash['tab'] ?? 'create';

// ---------- Stats + list ----------
$stats = ['total' => 0, 'Pending' => 0, 'In Transit' => 0, 'Out for Delivery' => 0, 'Delivered' => 0];
$res = $conn->query("SELECT status, COUNT(*) AS c FROM consignments GROUP BY status");
while ($row = $res->fetch_assoc()) {
    $stats['total'] += (int)$row['c'];
    if (isset($stats[$row['status']])) $stats[$row['status']] = (int)$row['c'];
}
$active = $stats['In Transit'] + $stats['Out for Delivery'];

$list = $conn->query("SELECT tracking_number, receiver_name, destination, status, estimated_delivery FROM consignments ORDER BY id DESC LIMIT 12");

function badge($s) {
    $map = ['Pending' => 'b-pending', 'In Transit' => 'b-transit', 'Out for Delivery' => 'b-out', 'Delivered' => 'b-done'];
    return $map[$s] ?? 'b-pending';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - Thunderbolt Carriers</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --primary: #FFCC00;
            --cream: #FFFCEE;
            --dark: #0a0a0a;
            --body: #484848;
            --muted: #888888;
            --line: #eeeeee;
            --bg: #f4f6f9;
        }
        * { box-sizing: border-box; }
        body { font-family: 'DM Sans', sans-serif; background: var(--bg); margin: 0; color: var(--body); font-size: 15px; line-height: 1.5; }
        h1, h2, h3 { font-family: 'Outfit', sans-serif; color: #000; margin: 0; }

        /* Preloader */
        #preloader { position: fixed; inset: 0; background: #fff; display: flex; align-items: center; justify-content: center; z-index: 999999; transition: opacity .35s ease, visibility .35s ease; }
        #preloader.loaded { opacity: 0; visibility: hidden; }

        /* Header */
        .topbar { background: var(--dark); border-bottom: 3px solid var(--primary); }
        .topbar-inner { max-width: 1150px; margin: 0 auto; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; }
        .brand { display: flex; align-items: center; gap: 12px; color: #fff; font-family: 'Outfit', sans-serif; font-size: 20px; font-weight: 600; }
        .brand-icon { width: 40px; height: 40px; border-radius: 50%; background: var(--primary); color: #000; display: grid; place-items: center; font-size: 17px; }
        .logout { color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; display: flex; align-items: center; gap: 8px; padding: 9px 16px; border: 1px solid rgba(255,255,255,.25); border-radius: 30px; transition: .3s; }
        .logout:hover { background: var(--primary); border-color: var(--primary); color: #000; }

        .wrap { max-width: 1150px; margin: 0 auto; padding: 30px 20px 60px; }

        /* Stats */
        .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 26px; }
        .stat { background: #fff; border-radius: 14px; padding: 20px 22px; display: flex; align-items: center; gap: 16px; border: 1px solid var(--line); }
        .stat-icon { width: 46px; height: 46px; border-radius: 12px; background: var(--cream); color: #000; display: grid; place-items: center; font-size: 18px; flex-shrink: 0; }
        .stat-icon.dark { background: var(--dark); color: var(--primary); }
        .stat b { display: block; font-family: 'Outfit', sans-serif; font-size: 28px; line-height: 1.1; color: #000; }
        .stat span { font-size: 13px; color: var(--muted); }

        /* Layout */
        .grid { display: grid; grid-template-columns: 400px 1fr; gap: 24px; align-items: start; }
        .panel { background: #fff; border-radius: 14px; border: 1px solid var(--line); overflow: hidden; }
        .panel-head { padding: 20px 24px 0; }
        .panel-head h2 { font-size: 19px; }
        .panel-body { padding: 20px 24px 26px; }

        /* Tabs */
        .tabs { display: flex; gap: 6px; padding: 8px; background: var(--cream); margin: 0; }
        .tab { flex: 1; border: none; background: transparent; padding: 11px 10px; border-radius: 10px; font: 600 14px 'DM Sans', sans-serif; color: var(--body); cursor: pointer; transition: .25s; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .tab.on { background: var(--primary); color: #000; }
        .tab:not(.on):hover { background: rgba(255,204,0,.25); }
        .pane { display: none; }
        .pane.on { display: block; }

        /* Forms */
        label { display: block; font-weight: 600; font-size: 13px; color: #333; margin-bottom: 6px; }
        input, select { width: 100%; padding: 11px 13px; border: 1px solid #ddd; border-radius: 8px; font: 400 14px 'DM Sans', sans-serif; margin-bottom: 15px; background: #fff; color: #222; transition: border-color .2s, box-shadow .2s; }
        input::placeholder { color: var(--muted); }
        input:focus, select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(255,204,0,.25); }
        .row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .btn { width: 100%; padding: 14px; border: 1px solid #000; background: #000; color: #fff; border-radius: 40px; font: 700 15px 'DM Sans', sans-serif; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 10px; transition: .3s; }
        .btn:hover { background: var(--primary); color: #000; border-color: var(--primary); }

        /* Alerts */
        .alert { padding: 12px 16px; border-radius: 10px; margin-bottom: 20px; font-size: 14px; display: flex; gap: 10px; align-items: center; }
        .alert-success { background: #d1e7dd; color: #0f5132; border-left: 4px solid #0f5132; }
        .alert-error { background: #ffe0e0; color: #b00020; border-left: 4px solid #b00020; }

        /* Table */
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 12px; font-weight: 600; color: var(--muted); padding: 12px 24px; border-bottom: 1px solid var(--line); white-space: nowrap; }
        td { padding: 14px 24px; border-bottom: 1px solid var(--line); font-size: 14px; white-space: nowrap; }
        tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: var(--cream); }
        .trk { font-weight: 700; color: #000; }
        .sub { display: block; font-size: 12px; color: var(--muted); }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 30px; font-size: 12px; font-weight: 700; }
        .b-pending { background: #FFF3CD; color: #856404; }
        .b-transit { background: #CFE2FF; color: #084298; }
        .b-out { background: #FFE0B2; color: #B35C00; }
        .b-done { background: #D1E7DD; color: #0F5132; }
        .pick { border: 1px solid #ddd; background: #fff; border-radius: 30px; padding: 6px 14px; font: 600 12px 'DM Sans', sans-serif; cursor: pointer; transition: .25s; }
        .pick:hover { background: var(--primary); border-color: var(--primary); color: #000; }
        .empty { padding: 50px 24px; text-align: center; color: var(--muted); }
        .empty i { font-size: 30px; color: var(--primary); display: block; margin-bottom: 10px; }

        @media (max-width: 1000px) { .grid { grid-template-columns: 1fr; } .stats { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 520px) { .stats { grid-template-columns: 1fr; } .row2 { grid-template-columns: 1fr; } .brand span { font-size: 17px; } }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
    </style>
</head>
<body>

<div id="preloader"><img width="200" height="200" src="https://thunderboltcarriers.com/wp-content/uploads/2024/12/preloader.gif" alt="Loading..."></div>

<header class="topbar">
    <div class="topbar-inner">
        <div class="brand"><div class="brand-icon"><i class="fa-solid fa-bolt"></i></div><span>Thunderbolt Dashboard</span></div>
        <a class="logout" href="index.html?logout=1"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</header>

<main class="wrap">

    <!-- Stats -->
    <section class="stats">
        <div class="stat"><div class="stat-icon dark"><i class="fa-solid fa-boxes-stacked"></i></div><div><b><?= $stats['total'] ?></b><span>Total consignments</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-hourglass-half"></i></div><div><b><?= $stats['Pending'] ?></b><span>Pending</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-truck-fast"></i></div><div><b><?= $active ?></b><span>On the move</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div><div><b><?= $stats['Delivered'] ?></b><span>Delivered</span></div></div>
    </section>

    <div class="grid">

        <!-- Forms -->
        <section class="panel">
            <div class="tabs">
                <button type="button" class="tab <?= $activeTab === 'create' ? 'on' : '' ?>" data-tab="create"><i class="fa-solid fa-plus"></i> New consignment</button>
                <button type="button" class="tab <?= $activeTab === 'update' ? 'on' : '' ?>" data-tab="update"><i class="fa-solid fa-pen"></i> Add update</button>
            </div>

            <div class="panel-body">
                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] ?>">
                        <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                        <?= htmlspecialchars($flash['text']) ?>
                    </div>
                <?php endif; ?>

                <!-- Create -->
                <form method="POST" class="pane <?= $activeTab === 'create' ? 'on' : '' ?>" id="pane-create">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">

                    <label for="tn">Tracking number</label>
                    <input id="tn" type="text" name="tracking_number" required placeholder="TRK-8921-A">

                    <div class="row2">
                        <div><label for="sn">Sender</label><input id="sn" type="text" name="sender_name" required placeholder="John Doe"></div>
                        <div><label for="rn">Receiver</label><input id="rn" type="text" name="receiver_name" required placeholder="Jane Smith"></div>
                    </div>

                    <div class="row2">
                        <div><label for="og">From</label><input id="og" type="text" name="origin" placeholder="Douala, Cameroon"></div>
                        <div><label for="ds">To</label><input id="ds" type="text" name="destination" placeholder="Paris, France"></div>
                    </div>

                    <div class="row2">
                        <div><label for="wt">Weight</label><input id="wt" type="text" name="weight" placeholder="12 kg"></div>
                        <div><label for="et">Estimated delivery</label><input id="et" type="date" name="eta"></div>
                    </div>

                    <button class="btn" type="submit" name="create"><i class="fa-solid fa-floppy-disk"></i> Save consignment</button>
                </form>

                <!-- Update -->
                <form method="POST" class="pane <?= $activeTab === 'update' ? 'on' : '' ?>" id="pane-update">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">

                    <label for="ut">Tracking number</label>
                    <input id="ut" type="text" name="update_tracking" required placeholder="Type or click Update in the list" autocomplete="off">

                    <label for="us">New status</label>
                    <select id="us" name="new_status">
                        <option>Pending</option>
                        <option>In Transit</option>
                        <option>Out for Delivery</option>
                        <option>Delivered</option>
                    </select>

                    <label for="ux">What happened?</label>
                    <input id="ux" type="text" name="new_text" required placeholder="Arrived at sorting facility">

                    <label for="ul">Location</label>
                    <input id="ul" type="text" name="new_location" placeholder="Douala, Cameroon">

                    <button class="btn" type="submit" name="add_update"><i class="fa-solid fa-circle-check"></i> Save update</button>
                </form>
            </div>
        </section>

        <!-- Recent list -->
        <section class="panel">
            <div class="panel-head"><h2>Recent consignments</h2></div>
            <div class="panel-body" style="padding:14px 0 0;">
                <?php if ($stats['total'] === 0): ?>
                    <div class="empty"><i class="fa-solid fa-box-open"></i>No consignments yet. Create your first one on the left.</div>
                <?php else: ?>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Tracking</th><th>Receiver</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php while ($r = $list->fetch_assoc()): ?>
                            <tr>
                                <td class="trk"><?= htmlspecialchars($r['tracking_number']) ?>
                                    <?php if ($r['estimated_delivery']): ?><span class="sub">ETA <?= htmlspecialchars($r['estimated_delivery']) ?></span><?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($r['receiver_name']) ?>
                                    <?php if ($r['destination']): ?><span class="sub"><?= htmlspecialchars($r['destination']) ?></span><?php endif; ?>
                                </td>
                                <td><span class="badge <?= badge($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td><button type="button" class="pick" data-trk="<?= htmlspecialchars($r['tracking_number']) ?>" data-status="<?= htmlspecialchars($r['status']) ?>">Update</button></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </section>

    </div>
</main>

<script>
window.addEventListener('load', function () {
    var p = document.getElementById('preloader');
    if (p) setTimeout(function () { p.classList.add('loaded'); }, 300);
});

(function () {
    var tabs = document.querySelectorAll('.tab');
    function show(name) {
        tabs.forEach(function (t) { t.classList.toggle('on', t.dataset.tab === name); });
        document.getElementById('pane-create').classList.toggle('on', name === 'create');
        document.getElementById('pane-update').classList.toggle('on', name === 'update');
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.tab); }); });

    // "Update" button in the list: jump to the update form with the tracking number filled in
    document.querySelectorAll('.pick').forEach(function (b) {
        b.addEventListener('click', function () {
            show('update');
            document.getElementById('ut').value = b.dataset.trk;
            document.getElementById('us').value = b.dataset.status;
            document.getElementById('ux').focus();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });
})();
</script>

</body>
</html>