<?php
session_start();
require_once 'db.php';
require_once __DIR__ . '/config/mail.php';

const SHIPMENT_CONFIRMED_TEXT = 'Shipment confirmed';

// ---------- Logout ----------
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// ---------- Protect the page ----------
if (!isset($_SESSION['admin']) || $_SESSION['admin'] !== true) {
    header('Location: login.php');
    exit;
}

// ---------- CSRF token ----------
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf'];

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function flash($type, $text, $tab = 'quotes', $q = 0) {
    $_SESSION['flash'] = ['type' => $type, 'text' => $text];
    header('Location: admin.php?tab=' . $tab . ($q ? '&q=' . (int)$q : ''));
    exit;
}

// Next automatic tracking number: TB-2026-0001, TB-2026-0002 ...
function next_tracking($conn) {
    $prefix = 'TB-' . date('Y') . '-';
    $like   = $prefix . '%';
    $stmt = $conn->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(tracking_number, '-', -1) AS UNSIGNED)) FROM consignments WHERE tracking_number LIKE ?");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $stmt->bind_result($max);
    $stmt->fetch();
    $stmt->close();
    return $prefix . str_pad((string)((int)$max + 1), 4, '0', STR_PAD_LEFT);
}

// ---------- Handle forms ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    $qid = (int)($_POST['quote_id'] ?? 0);
    $isQuoteAct = in_array($act, ['send_quote', 'accept_quote', 'reject_quote', 'confirm_shipment'], true);
    $backTab = $isQuoteAct ? 'quotes' : 'ships';

    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        flash('error', 'Session expired. Please try again.', $backTab, $qid);
    }

    try {
        // ===== Quotes =====
        if ($isQuoteAct) {
            $stmt = $conn->prepare("SELECT * FROM quotes WHERE id = ?");
            $stmt->bind_param("i", $qid);
            $stmt->execute();
            $quote = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$quote) flash('error', 'Quote not found.', 'quotes');
            if ($quote['consignment_tracking']) flash('error', 'This quote already became a shipment and is locked.', 'quotes', $qid);

            if ($act === 'send_quote') {

    $price = trim($_POST['quoted_price'] ?? '');
    $note  = trim($_POST['admin_note'] ?? '');

    if ($price === '') {
        flash('error', 'Enter the price you are quoting.', 'quotes', $qid);
    }

    // Save quotation response.
    $st = $conn->prepare("
        UPDATE quotes
        SET quoted_price = ?, admin_note = ?, status = 'Quoted'
        WHERE id = ?
    ");

    $st->bind_param("ssi", $price, $note, $qid);
    $st->execute();
    $st->close();

    // Send quotation email to customer.
    try {
        sendQuoteResponseEmail($quote, $price, $note);
    } catch (Throwable $e) {
        error_log("Quote response email error: " . $e->getMessage());
    }

    flash(
        'success',
        "Quote {$quote['quote_ref']} saved as Quoted ($price).",
        'quotes',
        $qid
    );
}

            if ($act === 'accept_quote') {
                if (!$quote['quoted_price']) flash('error', 'Set a price before marking the quote as accepted.', 'quotes', $qid);
                $st = $conn->prepare("UPDATE quotes SET status = 'Accepted' WHERE id = ?");
                $st->bind_param("i", $qid);
                $st->execute();
                flash('success', "Quote {$quote['quote_ref']} accepted. You can now confirm the shipment.", 'quotes', $qid);
            }

            if ($act === 'reject_quote') {
                $st = $conn->prepare("UPDATE quotes SET status = 'Rejected' WHERE id = ?");
                $st->bind_param("i", $qid);
                $st->execute();
                flash('success', "Quote {$quote['quote_ref']} closed.", 'quotes', $qid);
            }

            if ($act === 'confirm_shipment') {
                if ($quote['status'] !== 'Accepted') flash('error', 'Only an accepted quote can become a shipment.', 'quotes', $qid);
                $receiver = trim($_POST['receiver_name'] ?? '');
                $eta      = trim($_POST['eta'] ?? '') ?: null;
                $custom   = strtoupper(trim($_POST['tracking'] ?? ''));
                if ($receiver === '') flash('error', 'Enter the receiver name.', 'quotes', $qid);

                $conn->begin_transaction();
                $tracking = '';
                for ($i = 0; $i < 5; $i++) {
                    $tracking = $custom !== '' ? $custom : next_tracking($conn);
                    try {
                        $ins = $conn->prepare("INSERT INTO consignments (tracking_number, sender_name, receiver_name, origin, destination, weight, estimated_delivery) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $ins->bind_param("sssssss", $tracking, $quote['customer_name'], $receiver, $quote['origin_city'], $quote['destination_city'], $quote['weight'], $eta);
                        $ins->execute();
                        break;
                    } catch (mysqli_sql_exception $ex) {
                        if ($ex->getCode() !== 1062) throw $ex;
                        if ($custom !== '') { $conn->rollback(); flash('error', "Tracking number $custom already exists.", 'quotes', $qid); }
                        $tracking = '';
                    }
                }
                if ($tracking === '') { $conn->rollback(); flash('error', 'Could not generate a tracking number. Try again.', 'quotes', $qid); }

                $text = SHIPMENT_CONFIRMED_TEXT;
                $up = $conn->prepare("INSERT INTO consignment_updates (tracking_number, status_text, location) VALUES (?, ?, ?)");
                $up->bind_param("sss", $tracking, $text, $quote['origin_city']);
                $up->execute();

                $lk = $conn->prepare("UPDATE quotes SET consignment_tracking = ? WHERE id = ?");
                $lk->bind_param("si", $tracking, $qid);
                $lk->execute();
                $conn->commit();
                flash('success', "Shipment confirmed. Tracking number: $tracking", 'quotes', $qid);
            }
        }

        // ===== Status update =====
        if ($act === 'add_update') {
            $tracking   = strtoupper(trim($_POST['update_tracking'] ?? ''));
            $new_status = trim($_POST['new_status'] ?? '');
            $new_loc    = trim($_POST['new_location'] ?? '');
            $new_text   = trim($_POST['new_text'] ?? '');
            $allowed    = ['Pending', 'In Transit', 'Out for Delivery', 'Delivered'];
            if ($tracking === '' || $new_text === '' || !in_array($new_status, $allowed, true)) {
                flash('error', 'Choose a consignment and describe the update.', 'ships');
            }
            $check = $conn->prepare("SELECT id FROM consignments WHERE tracking_number = ?");
            $check->bind_param("s", $tracking);
            $check->execute();
            $check->store_result();
            if ($check->num_rows === 0) flash('error', 'Tracking number not found.', 'ships');
            $check->close();

            $up1 = $conn->prepare("UPDATE consignments SET status = ? WHERE tracking_number = ?");
            $up1->bind_param("ss", $new_status, $tracking);
            $up1->execute();
            $up2 = $conn->prepare("INSERT INTO consignment_updates (tracking_number, status_text, location) VALUES (?, ?, ?)");
            $up2->bind_param("sss", $tracking, $new_text, $new_loc);
            $up2->execute();
            flash('success', "$tracking is now $new_status.", 'ships');
        }
    } catch (Throwable $t) {
        try { $conn->rollback(); } catch (Throwable $ignore) {}
        flash('error', 'Something went wrong. Nothing was changed.', $backTab, $qid);
    }
}

// ---------- Flash + current view ----------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$tab = in_array($_GET['tab'] ?? '', ['quotes', 'ships'], true) ? $_GET['tab'] : 'quotes';
$qSel = (int)($_GET['q'] ?? 0);
$filter = $_GET['status'] ?? '';
$quoteStatuses = ['New', 'Quoted', 'Accepted', 'Rejected'];
if (!in_array($filter, $quoteStatuses, true)) $filter = '';

// ---------- Shipment stats ----------
$stats = ['total' => 0, 'Pending' => 0, 'In Transit' => 0, 'Out for Delivery' => 0, 'Delivered' => 0];
$res = $conn->query("SELECT status, COUNT(*) AS c FROM consignments GROUP BY status");
while ($row = $res->fetch_assoc()) {
    $stats['total'] += (int)$row['c'];
    if (isset($stats[$row['status']])) $stats[$row['status']] = (int)$row['c'];
}
$active = $stats['In Transit'] + $stats['Out for Delivery'];
$list = $conn->query("SELECT tracking_number, receiver_name, destination, status, estimated_delivery FROM consignments ORDER BY id DESC LIMIT 12");

// ---------- Quote stats + data ----------
$quotesOk = true;
$qStats = ['New' => 0, 'Quoted' => 0, 'Accepted' => 0, 'Rejected' => 0];
$quotes = null; $quote = null;
try {
    $res = $conn->query("SELECT status, COUNT(*) AS c FROM quotes GROUP BY status");
    while ($row = $res->fetch_assoc()) { if (isset($qStats[$row['status']])) $qStats[$row['status']] = (int)$row['c']; }

    if ($qSel) {
        $st = $conn->prepare("SELECT * FROM quotes WHERE id = ?");
        $st->bind_param("i", $qSel);
        $st->execute();
        $quote = $st->get_result()->fetch_assoc();
        $st->close();
    }
    if ($filter !== '') {
        $st = $conn->prepare("SELECT * FROM quotes WHERE status = ? ORDER BY id DESC LIMIT 50");
        $st->bind_param("s", $filter);
        $st->execute();
        $quotes = $st->get_result();
    } else {
        $quotes = $conn->query("SELECT * FROM quotes ORDER BY FIELD(status,'New','Quoted','Accepted','Rejected'), id DESC LIMIT 50");
    }
} catch (Throwable $t) {
    $quotesOk = false;
}

function badge($s) {
    $map = ['Pending' => 'b-pending', 'In Transit' => 'b-transit', 'Out for Delivery' => 'b-out', 'Delivered' => 'b-done',
            'New' => 'b-pending', 'Quoted' => 'b-transit', 'Accepted' => 'b-done', 'Rejected' => 'b-rejected'];
    return $map[$s] ?? 'b-pending';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin - Thunderbolt Carriers</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root { --primary:#FFCC00; --cream:#FFFCEE; --dark:#0a0a0a; --body:#484848; --muted:#888888; --line:#eeeeee; --bg:#f4f6f9; }
        * { box-sizing: border-box; }
        body { font-family:'DM Sans',sans-serif; background:var(--bg); margin:0; color:var(--body); font-size:15px; line-height:1.5; }
        h1,h2,h3 { font-family:'Outfit',sans-serif; color:#000; margin:0; }
        a { color:inherit; }

        #preloader { position:fixed; inset:0; background:#fff; display:flex; align-items:center; justify-content:center; z-index:999999; transition:opacity .35s ease, visibility .35s ease; }
        #preloader.loaded { opacity:0; visibility:hidden; }

        .topbar { background:var(--dark); border-bottom:3px solid var(--primary); }
        .topbar-inner { max-width:1150px; margin:0 auto; padding:16px 20px; display:flex; align-items:center; justify-content:space-between; }
        .brand { display:flex; align-items:center; gap:12px; color:#fff; font-family:'Outfit',sans-serif; font-size:20px; font-weight:600; }
        .brand-icon { width:40px; height:40px; border-radius:50%; background:var(--primary); color:#000; display:grid; place-items:center; font-size:17px; }
        .logout { color:#fff; text-decoration:none; font-weight:600; font-size:14px; display:flex; align-items:center; gap:8px; padding:9px 16px; border:1px solid rgba(255,255,255,.25); border-radius:30px; transition:.3s; }
        .logout:hover { background:var(--primary); border-color:var(--primary); color:#000; }

        .wrap { max-width:1150px; margin:0 auto; padding:30px 20px 60px; }

        .stats { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:26px; }
        .stat { background:#fff; border-radius:14px; padding:20px 22px; display:flex; align-items:center; gap:16px; border:1px solid var(--line); }
        .stat-icon { width:46px; height:46px; border-radius:12px; background:var(--cream); color:#000; display:grid; place-items:center; font-size:18px; flex-shrink:0; }
        .stat-icon.dark { background:var(--dark); color:var(--primary); }
        .stat b { display:block; font-family:'Outfit',sans-serif; font-size:28px; line-height:1.1; color:#000; }
        .stat span { font-size:13px; color:var(--muted); }

        .main-tabs { display:flex; gap:8px; margin-bottom:22px; }
        .main-tabs .tab { flex:0 0 auto; padding:12px 22px; background:#fff; border:1px solid var(--line); }
        .main-tabs .tab.on { background:var(--primary); border-color:var(--primary); }
        .count { background:#000; color:var(--primary); border-radius:30px; font-size:12px; padding:1px 9px; margin-left:4px; }

        .grid { display:grid; grid-template-columns:400px 1fr; gap:24px; align-items:start; }
        .panel { background:#fff; border-radius:14px; border:1px solid var(--line); overflow:hidden; margin-bottom:24px; }
        .panel-head { padding:20px 24px 0; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .panel-head h2 { font-size:19px; }
        .panel-body { padding:20px 24px 26px; }

        .tabs { display:flex; gap:6px; padding:8px; background:var(--cream); }
        .tab { flex:1; border:none; background:transparent; padding:11px 10px; border-radius:10px; font:600 14px 'DM Sans',sans-serif; color:var(--body); cursor:pointer; transition:.25s; display:flex; align-items:center; justify-content:center; gap:8px; }
        .tab.on { background:var(--primary); color:#000; }
        .tab:not(.on):hover { background:rgba(255,204,0,.25); }
        .pane { display:none; }
        .pane.on { display:block; }

        label { display:block; font-weight:600; font-size:13px; color:#333; margin-bottom:6px; }
        input, select, textarea { width:100%; padding:11px 13px; border:1px solid #ddd; border-radius:8px; font:400 14px 'DM Sans',sans-serif; margin-bottom:15px; background:#fff; color:#222; transition:border-color .2s, box-shadow .2s; }
        input::placeholder, textarea::placeholder { color:var(--muted); }
        input:focus, select:focus, textarea:focus { outline:none; border-color:var(--primary); box-shadow:0 0 0 3px rgba(255,204,0,.25); }
        textarea { resize:vertical; min-height:70px; }
        .row2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
        .btn { width:100%; padding:14px; border:1px solid #000; background:#000; color:#fff; border-radius:40px; font:700 15px 'DM Sans',sans-serif; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:10px; transition:.3s; text-decoration:none; }
        .btn:hover { background:var(--primary); color:#000; border-color:var(--primary); }
        .btn.light { background:#fff; color:#000; border-color:#ddd; }
        .btn.light:hover { background:var(--primary); border-color:var(--primary); }
        .btn.danger { background:#fff; color:#b00020; border-color:#f0b4bd; }
        .btn.danger:hover { background:#b00020; color:#fff; border-color:#b00020; }
        .btn-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }

        .alert { padding:12px 16px; border-radius:10px; margin-bottom:20px; font-size:14px; display:flex; gap:10px; align-items:center; }
        .alert-success { background:#d1e7dd; color:#0f5132; border-left:4px solid #0f5132; }
        .alert-error { background:#ffe0e0; color:#b00020; border-left:4px solid #b00020; }

        .table-scroll { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; }
        th { text-align:left; font-size:12px; font-weight:600; color:var(--muted); padding:12px 24px; border-bottom:1px solid var(--line); white-space:nowrap; }
        td { padding:14px 24px; border-bottom:1px solid var(--line); font-size:14px; white-space:nowrap; }
        tr:last-child td { border-bottom:none; }
        tbody tr:hover { background:var(--cream); }
        .trk { font-weight:700; color:#000; }
        .sub { display:block; font-size:12px; color:var(--muted); }
        .badge { display:inline-block; padding:4px 12px; border-radius:30px; font-size:12px; font-weight:700; }
        .b-pending { background:#FFF3CD; color:#856404; }
        .b-transit { background:#CFE2FF; color:#084298; }
        .b-out { background:#FFE0B2; color:#B35C00; }
        .b-done { background:#D1E7DD; color:#0F5132; }
        .b-rejected { background:#FFE0E0; color:#B00020; }
        .pick { border:1px solid #ddd; background:#fff; border-radius:30px; padding:6px 14px; font:600 12px 'DM Sans',sans-serif; cursor:pointer; transition:.25s; text-decoration:none; color:#000; display:inline-block; }
        .pick:hover { background:var(--primary); border-color:var(--primary); }
        .empty { padding:50px 24px; text-align:center; color:var(--muted); }
        .empty i { font-size:30px; color:var(--primary); display:block; margin-bottom:10px; }

        .filter { width:auto; margin:0; padding:8px 12px; }
        .detail { display:grid; grid-template-columns:repeat(3,1fr); gap:18px; margin-bottom:24px; }
        .detail span { display:block; font-size:12px; color:var(--muted); }
        .detail b { display:block; font-weight:600; color:#000; word-break:break-word; }
        .detail a { color:#000; }
        .box { border:1px solid var(--line); border-radius:12px; padding:18px 20px; background:var(--cream); margin-bottom:16px; }
        .box h3 { font-size:16px; margin-bottom:14px; }
        .ok-box { background:#D1E7DD; color:#0f5132; border-color:#b8dcc8; }
        .ok-box a { font-weight:700; }
        .back { font-size:14px; font-weight:600; text-decoration:none; color:var(--body); background:none; border:none; cursor:pointer; padding:0; }
        .back:hover { color:#000; }

        @media (max-width:1000px) { .grid { grid-template-columns:1fr; } .stats { grid-template-columns:repeat(2,1fr); } .detail { grid-template-columns:1fr 1fr; } }
        @media (max-width:520px) { .stats { grid-template-columns:1fr; } .row2, .btn-row, .detail { grid-template-columns:1fr; } .brand span { font-size:17px; } }
        @media (prefers-reduced-motion: reduce) { * { transition:none !important; } }
    </style>
</head>
<body>

<div id="preloader"><img width="200" height="200" src="https://thunderboltcarriers.com/wp-content/uploads/2024/12/preloader.gif" alt="Loading..."></div>

<header class="topbar">
    <div class="topbar-inner">
        <div class="brand"><div class="brand-icon"><i class="fa-solid fa-bolt"></i></div><span>Thunderbolt Admin</span></div>
        <a class="logout" href="admin.php?logout=1"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
</header>

<main class="wrap">

    <section class="stats">
        <div class="stat"><div class="stat-icon dark"><i class="fa-solid fa-inbox"></i></div><div><b><?= $qStats['New'] ?></b><span>New quote requests</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div><div><b><?= $qStats['Quoted'] ?></b><span>Waiting for customer</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-truck-fast"></i></div><div><b><?= $active ?></b><span>Shipments on the move</span></div></div>
        <div class="stat"><div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div><div><b><?= $stats['Delivered'] ?></b><span>Delivered</span></div></div>
    </section>

    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
            <?= e($flash['text']) ?>
        </div>
    <?php endif; ?>

    <div class="main-tabs">
        <button type="button" class="tab <?= $tab === 'quotes' ? 'on' : '' ?>" data-group="main" data-tab="quotes"><i class="fa-solid fa-file-invoice-dollar"></i> Quotes <?php if ($qStats['New']): ?><span class="count"><?= $qStats['New'] ?></span><?php endif; ?></button>
        <button type="button" class="tab <?= $tab === 'ships' ? 'on' : '' ?>" data-group="main" data-tab="ships"><i class="fa-solid fa-boxes-stacked"></i> Shipments</button>
    </div>

    <!-- ===================== QUOTES ===================== -->
    <div class="pane <?= $tab === 'quotes' ? 'on' : '' ?>" data-group="main" data-pane="quotes">

    <?php if (!$quotesOk): ?>
        <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> The <b>quotes</b> table is missing. Run the quotes SQL in phpMyAdmin first.</div>

    <?php elseif ($qSel && $quote): ?>
        <?php $locked = (bool)$quote['consignment_tracking']; $qs = $quote['status']; ?>
        <section class="panel">
            <div class="panel-head">
                <h2><?= e($quote['quote_ref']) ?> <span class="badge <?= badge($qs) ?>" style="margin-left:8px;"><?= e($qs) ?></span></h2>
                <button type="button" class="back" onclick="history.back()"><i class="fa-solid fa-arrow-left"></i> Back</button>
            </div>
            <div class="panel-body">

                <div class="detail">
                    <div><span>Customer</span><b><?= e($quote['customer_name']) ?></b></div>
                    <div><span>Email</span><b><a href="mailto:<?= e($quote['email']) ?>"><?= e($quote['email']) ?></a></b></div>
                    <div><span>Phone</span><b><a href="tel:<?= e($quote['phone']) ?>"><?= e($quote['phone'] ?: '—') ?></a></b></div>
                    <div><span>Freight type</span><b><?= e($quote['freight_type'] ?: '—') ?></b></div>
                    <div><span>From</span><b><?= e($quote['origin_city'] ?: '—') ?></b></div>
                    <div><span>To</span><b><?= e($quote['destination_city'] ?: '—') ?></b></div>
                    <div><span>Incoterm</span><b><?= e($quote['incoterm'] ?: '—') ?></b></div>
                    <div><span>Height / Weight</span><b><?= e($quote['height'] ?: '—') ?> / <?= e($quote['weight'] ?: '—') ?></b></div>
                    <div><span>Extras</span><b><?= e($quote['options'] ?: '—') ?></b></div>
                    <div><span>Requested on</span><b><?= e(date('d/m/Y H:i', strtotime($quote['created_at']))) ?></b></div>
                    <div><span>Quoted price</span><b><?= e($quote['quoted_price'] ?: '—') ?></b></div>
                    <div><span>Note to customer</span><b><?= e($quote['admin_note'] ?: '—') ?></b></div>
                </div>

                <?php if ($locked): ?>
                    <div class="box ok-box">
                        <b><i class="fa-solid fa-circle-check"></i> Shipment confirmed.</b><br>
                        Tracking number: <b><?= e($quote['consignment_tracking']) ?></b>
                        &middot; the customer sees it by entering <b><?= e($quote['quote_ref']) ?></b> on the Track page.
                    </div>

                <?php else: ?>

                    <?php if ($qs !== 'Accepted'): ?>
                    <div class="box">
                        <h3>1. Set the price</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="act" value="send_quote">
                            <input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                            <div class="row2">
                                <div><label for="qp">Price (with currency)</label><input id="qp" type="text" name="quoted_price" required placeholder="450 USD" value="<?= e($quote['quoted_price']) ?>"></div>
                                <div><label for="qn">Note to customer (shown on the tracking page)</label><input id="qn" type="text" name="admin_note" placeholder="Price valid for 7 days" value="<?= e($quote['admin_note']) ?>"></div>
                            </div>
                            <button class="btn" type="submit"><i class="fa-solid fa-paper-plane"></i> Save as "Quoted"</button>
                        </form>
                    </div>
                    <?php endif; ?>

                    <?php if ($qs === 'Quoted'): ?>
                    <div class="box">
                        <h3>2. Customer's answer</h3>
                        <div class="btn-row">
                            <form method="POST">
                                <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="accept_quote"><input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                                <button class="btn" type="submit"><i class="fa-solid fa-check"></i> Customer accepted</button>
                            </form>
                            <form method="POST" onsubmit="return confirm('Close this quote request?');">
                                <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="reject_quote"><input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                                <button class="btn danger" type="submit"><i class="fa-solid fa-xmark"></i> Declined / close</button>
                            </form>
                        </div>
                    </div>
                    <?php elseif ($qs === 'New'): ?>
                    <form method="POST" onsubmit="return confirm('Close this quote request without quoting?');">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="act" value="reject_quote"><input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                        <button class="btn danger" type="submit"><i class="fa-solid fa-xmark"></i> Close without quoting</button>
                    </form>
                    <?php endif; ?>

                    <?php if ($qs === 'Accepted'): ?>
                    <div class="box">
                        <h3>3. Confirm the shipment</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="act" value="confirm_shipment">
                            <input type="hidden" name="quote_id" value="<?= (int)$quote['id'] ?>">
                            <div class="row2">
                                <div><label for="cr">Receiver name</label><input id="cr" type="text" name="receiver_name" required placeholder="Jane Smith"></div>
                                <div><label for="ce">Estimated delivery</label><input id="ce" type="date" name="eta"></div>
                            </div>
                            <label for="ct">Tracking number (leave empty for automatic)</label>
                            <input id="ct" type="text" name="tracking" placeholder="Automatic: TB-<?= date('Y') ?>-0001">
                            <button class="btn" type="submit"><i class="fa-solid fa-truck-fast"></i> Confirm shipment &amp; create tracking</button>
                        </form>
                    </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>
        </section>

    <?php else: ?>
        <section class="panel">
            <div class="panel-head">
                <h2>Quote requests</h2>
                <form method="GET" style="margin:0;">
                    <input type="hidden" name="tab" value="quotes">
                    <select class="filter" name="status" onchange="this.form.submit()">
                        <option value="">All statuses</option>
                        <?php foreach ($quoteStatuses as $s): ?><option value="<?= $s ?>" <?= $filter === $s ? 'selected' : '' ?>><?= $s ?> (<?= $qStats[$s] ?>)</option><?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="panel-body" style="padding:14px 0 0;">
                <?php if (!$quotes || $quotes->num_rows === 0): ?>
                    <div class="empty"><i class="fa-solid fa-inbox"></i>No quote requests<?= $filter ? ' with this status' : ' yet' ?>.</div>
                <?php else: ?>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Reference</th><th>Customer</th><th>Route</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php while ($r = $quotes->fetch_assoc()): ?>
                            <tr>
                                <td class="trk"><?= e($r['quote_ref']) ?><span class="sub"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></span></td>
                                <td><?= e($r['customer_name']) ?><span class="sub"><?= e($r['phone'] ?: $r['email']) ?></span></td>
                                <td><?= e($r['origin_city']) ?> → <?= e($r['destination_city']) ?><span class="sub"><?= e($r['freight_type']) ?></span></td>
                                <td><span class="badge <?= badge($r['status']) ?>"><?= e($r['status']) ?></span></td>
                                <td><a class="pick" href="admin.php?tab=quotes&q=<?= (int)$r['id'] ?><?= $filter ? '&status=' . e($filter) : '' ?>">Open</a></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    </div>

    <!-- ===================== SHIPMENTS ===================== -->
    <div class="pane <?= $tab === 'ships' ? 'on' : '' ?>" data-group="main" data-pane="ships">
    <div class="grid">

        <section class="panel">
            <div class="tabs">
                <button type="button" class="tab on" data-group="ship" data-tab="update"><i class="fa-solid fa-pen"></i> Add update</button>
            </div>
            <div class="panel-body">

                <form method="POST" class="pane on" data-group="ship" data-pane="update">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="act" value="add_update">

                    <label for="ut">Tracking number</label>
                    <input id="ut" type="text" name="update_tracking" required placeholder="Type or click Update in the list" autocomplete="off">

                    <label for="us">New status</label>
                    <select id="us" name="new_status">
                        <option>Pending</option><option>In Transit</option><option>Out for Delivery</option><option>Delivered</option>
                    </select>

                    <label for="ux">What happened?</label>
                    <input id="ux" type="text" name="new_text" required placeholder="Arrived at sorting facility">

                    <label for="ul">Location</label>
                    <input id="ul" type="text" name="new_location" placeholder="Douala, Cameroon">

                    <button class="btn" type="submit"><i class="fa-solid fa-circle-check"></i> Save update</button>
                </form>

            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Recent shipments</h2></div>
            <div class="panel-body" style="padding:14px 0 0;">
                <?php if ($stats['total'] === 0): ?>
                    <div class="empty"><i class="fa-solid fa-box-open"></i>No shipments yet. They appear here when you confirm a quote.</div>
                <?php else: ?>
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Tracking</th><th>Receiver</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php while ($r = $list->fetch_assoc()): ?>
                            <tr>
                                <td class="trk"><?= e($r['tracking_number']) ?>
                                    <?php if ($r['estimated_delivery']): ?><span class="sub">ETA <?= e($r['estimated_delivery']) ?></span><?php endif; ?>
                                </td>
                                <td><?= e($r['receiver_name']) ?>
                                    <?php if ($r['destination']): ?><span class="sub"><?= e($r['destination']) ?></span><?php endif; ?>
                                </td>
                                <td><span class="badge <?= badge($r['status']) ?>"><?= e($r['status']) ?></span></td>
                                <td><button type="button" class="pick" data-trk="<?= e($r['tracking_number']) ?>" data-status="<?= e($r['status']) ?>">Update</button></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </section>

    </div>
    </div>

</main>

<script>
window.addEventListener('load', function () {
    var p = document.getElementById('preloader');
    if (p) setTimeout(function () { p.classList.add('loaded'); }, 300);
});

(function () {
    function show(group, name) {
        document.querySelectorAll('.tab[data-group="' + group + '"]').forEach(function (t) { t.classList.toggle('on', t.dataset.tab === name); });
        document.querySelectorAll('.pane[data-group="' + group + '"]').forEach(function (p) { p.classList.toggle('on', p.dataset.pane === name); });
    }
    document.querySelectorAll('.tab[data-group]').forEach(function (t) {
        t.addEventListener('click', function () { show(t.dataset.group, t.dataset.tab); });
    });

    // "Update" button in the shipments list: fill the update form
    document.querySelectorAll('.pick[data-trk]').forEach(function (b) {
        b.addEventListener('click', function () {
            show('ship', 'update');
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