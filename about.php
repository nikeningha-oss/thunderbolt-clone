<?php
require_once 'db.php';
require_once __DIR__ . '/config/mail.php';

/* ---------- Helpers ---------- */
function esc($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function quote_status_colors($s){
    switch ($s) {
        case 'Quoted':   return ['#084298', '#CFE2FF'];
        case 'Accepted': return ['#0f5132', '#D1E7DD'];
        case 'Rejected': return ['#b00020', '#FFE0E0'];
        default:         return ['#856404', '#FFF3CD'];
    }
}

$quote_success = '';
$quote_error   = '';
$search_query  = '';
$track_result  = '';
$not_found     = false;

/* ---------- Success message after redirect (no reference shown) ---------- */
if (isset($_GET['quoted']) && preg_match('/^QT-\d{4}-\d{4}$/', $_GET['quoted'])) {
    $quote_success = "Thank you for your message. We will get in touch with you shortly.";
}

/* ---------- Handle Quote Form ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_quote'])) {
    if (!empty($_POST['website_trap'])) die("Bot detected.");

    $name     = trim($_POST['customer_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $freight  = trim($_POST['freight_type'] ?? '');
    $origin   = trim($_POST['origin_city'] ?? '');
    $dest     = trim($_POST['destination_city'] ?? '');
    $incoterm = trim($_POST['incoterm'] ?? '');
    $height   = trim($_POST['height'] ?? '');
    $weight   = trim($_POST['weight'] ?? '');

    $options_arr = [];
    if (isset($_POST['opt_fragile']))   $options_arr[] = 'Fragile';
    if (isset($_POST['opt_express']))   $options_arr[] = 'Express Delivery';
    if (isset($_POST['opt_insurance'])) $options_arr[] = 'Insurance';
    if (isset($_POST['opt_packaging'])) $options_arr[] = 'Packaging';
    $options = implode(', ', $options_arr);

    if ($name === '' || $email === '' || $origin === '' || $dest === '') {
        $quote_error = "Please fill in all required fields (Name, Email, Origin, Destination).";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $quote_error = "Please enter a valid email address.";
    } else {
        $saved = false;
        $quote_ref = '';
        for ($i = 0; $i < 5 && !$saved; $i++) {
            $quote_ref = "QT-" . date('Y') . "-" . random_int(1000, 9999);
            try {
                $stmt = $conn->prepare("INSERT INTO quotes (quote_ref, customer_name, email, phone, freight_type, origin_city, destination_city, incoterm, height, weight, options, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'New')");
                $stmt->bind_param("sssssssssss", $quote_ref, $name, $email, $phone, $freight, $origin, $dest, $incoterm, $height, $weight, $options);
                $saved = $stmt->execute();
                $stmt->close();
            } catch (mysqli_sql_exception $ex) {
                if ((int)$ex->getCode() !== 1062) break;
            }
        }
        
if ($saved) {

    // Prepare quotation information for the email helper.
    $quoteData = [
        'name'        => $name,
        'email'       => $email,
        'reference'   => $quote_ref,
        'freight'     => $freight,
        'origin'      => $origin,
        'destination' => $dest
    ];

    // Send notification and confirmation emails.
    try {
        sendQuoteEmails($quoteData);
    } catch (Throwable $e) {
        error_log("Quote email error: " . $e->getMessage());
    }

    // Redirect after successful quotation submission.
    header("Location: about.php?quoted=" . urlencode($quote_ref) . "#quote-section");
    exit;

} else {
    $quote_error = "Something went wrong. Please try again later.";
}

    }
}

/* ---------- Handle Tracking (from About page Track & Trace tab) ---------- */
if (isset($_GET['tracking_number']) && trim($_GET['tracking_number']) !== '') {
    $search_query = strtoupper(trim($_GET['tracking_number']));

    if (strpos($search_query, 'QT-') === 0) {
        /* ----- Quote lookup ----- */
        $stmt = $conn->prepare("SELECT * FROM quotes WHERE quote_ref = ?");
        $stmt->bind_param("s", $search_query);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $quote = $result->fetch_assoc();
            list($status_color, $status_bg) = quote_status_colors($quote['status']);

            $track_result = "
            <div style='background:#fff;padding:30px;border-radius:12px;box-shadow:0 5px 20px rgba(0,0,0,0.05);margin-top:30px;'>
                <div style='display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;'>
                    <div>
                        <span style='font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#888;'>Quotation Reference</span>
                        <h3 style='margin:5px 0 0 0;font-family:Outfit,sans-serif;font-size:28px;color:#000;'>" . esc($quote['quote_ref']) . "</h3>
                    </div>
                    <div style='display:inline-block;padding:6px 16px;border-radius:20px;font-weight:bold;font-size:14px;background:" . $status_bg . ";color:" . $status_color . ";'>
                        " . esc($quote['status']) . "
                    </div>
                </div>
                <hr style='border:0;border-top:1px solid #eee;margin:25px 0;'>
                <div style='display:grid;grid-template-columns:1fr 1fr;gap:20px;'>
                    <div>
                        <span style='font-size:12px;text-transform:uppercase;color:#888;'>Customer</span>
                        <p style='margin:5px 0 0 0;font-weight:600;font-size:16px;'>" . esc($quote['customer_name']) . "</p>
                    </div>
                    <div>
                        <span style='font-size:12px;text-transform:uppercase;color:#888;'>Route</span>
                        <p style='margin:5px 0 0 0;font-weight:600;font-size:16px;'>" . esc($quote['origin_city']) . " &rarr; " . esc($quote['destination_city']) . "</p>
                    </div>
                </div>";

            if ($quote['status'] === 'Quoted' || $quote['status'] === 'Accepted') {
                $currency = !empty($quote['currency']) ? $quote['currency'] : '$';
                $price    = !empty($quote['quoted_price']) ? $quote['quoted_price'] : 'TBD';
                $delivery = !empty($quote['estimated_delivery']) ? $quote['estimated_delivery'] : 'As specified by the administrator';
                $note     = !empty($quote['admin_note']) ? $quote['admin_note'] : 'No additional notes.';

                $track_result .= "
                <div style='background:#f9f9f9;padding:25px;border-radius:8px;margin-top:25px;border-left:4px solid #FFCC00;'>
                    <div style='display:grid;grid-template-columns:1fr 1fr;gap:20px;'>
                        <div>
                            <span style='font-size:12px;text-transform:uppercase;color:#888;'>Quoted Shipping Price</span>
                            <p style='margin:5px 0 0 0;font-size:24px;font-weight:700;color:#000;'>" . esc($currency) . esc($price) . "</p>
                        </div>
                        <div>
                            <span style='font-size:12px;text-transform:uppercase;color:#888;'>Estimated Delivery</span>
                            <p style='margin:5px 0 0 0;font-size:16px;font-weight:600;color:#000;'>" . esc($delivery) . "</p>
                        </div>
                    </div>
                    <div style='margin-top:20px;'>
                        <span style='font-size:12px;text-transform:uppercase;color:#888;'>Administrator's Note</span>
                        <p style='margin:5px 0 0 0;font-size:15px;color:#555;line-height:1.6;'>" . esc($note) . "</p>
                    </div>
                </div>";
            }

            if ($quote['status'] === 'Rejected') {
                $track_result .= "
                <div style='background:#FFE0E0;padding:20px;border-radius:8px;margin-top:25px;color:#b00020;border-left:4px solid #b00020;'>
                    <p style='margin:0;font-weight:600;'>This quotation request has been declined.</p>
                    <p style='margin:5px 0 0 0;font-size:14px;'>Please contact our support team for further assistance.</p>
                </div>";
            }

            if ($quote['status'] === 'Accepted' && !empty($quote['consignment_tracking'])) {
                $track_result .= "
                <div style='background:#D1E7DD;padding:20px;border-radius:8px;margin-top:25px;color:#0f5132;border-left:4px solid #0f5132;'>
                    <p style='margin:0 0 10px 0;font-weight:bold;'><i class='fa-solid fa-circle-check'></i> Your shipment has been confirmed!</p>
                    <p style='margin:0;'>Tracking Number: <strong style='font-size:20px;color:#000;'>" . esc($quote['consignment_tracking']) . "</strong></p>
                    <a href='track.php?ref=" . urlencode($quote['quote_ref']) . "' style='display:inline-block;margin-top:15px;background:#000;color:#fff;padding:10px 25px;text-decoration:none;border-radius:6px;font-weight:600;'>
                        Track Shipment Now <i class='fa-solid fa-arrow-right' style='margin-left:5px;'></i>
                    </a>
                </div>";
            }

            $track_result .= "</div>";
        } else {
            $not_found = true;
        }
        $stmt->close();
    } else {
        /* ----- Shipment lookup ----- */
        $stmt = $conn->prepare("SELECT * FROM consignments WHERE tracking_number = ?");
        $stmt->bind_param("s", $search_query);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $shipment = $result->fetch_assoc();

            $timeline = $conn->prepare("SELECT * FROM consignment_updates WHERE tracking_number = ? ORDER BY update_time DESC");
            $timeline->bind_param("s", $search_query);
            $timeline->execute();
            $updates = $timeline->get_result();

            $track_result = "
            <div style='background:#fff;padding:30px;border-radius:12px;box-shadow:0 5px 20px rgba(0,0,0,0.05);margin-top:30px;'>
                <div style='display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;'>
                    <div>
                        <span style='font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#888;'>Tracking Number</span>
                        <h3 style='margin:5px 0 0 0;font-family:Outfit,sans-serif;font-size:28px;color:#000;'>" . esc($shipment['tracking_number']) . "</h3>
                    </div>
                    <div style='background:#FFCC00;color:#000;padding:6px 16px;border-radius:20px;font-weight:bold;font-size:14px;'>
                        " . esc($shipment['status']) . "
                    </div>
                </div>
                <div style='display:grid;grid-template-columns:1fr 1fr;gap:15px;background:#f9f9f9;padding:20px;border-radius:8px;margin:25px 0;'>
                    <div><strong>Sender:</strong><br>" . esc($shipment['sender_name']) . "</div>
                    <div><strong>Receiver:</strong><br>" . esc($shipment['receiver_name']) . "</div>
                    <div><strong>Origin:</strong><br>" . esc($shipment['origin']) . "</div>
                    <div><strong>Destination:</strong><br>" . esc($shipment['destination']) . "</div>
                    <div><strong>Weight:</strong><br>" . esc($shipment['weight']) . "</div>
                    <div><strong>Est. Delivery:</strong><br>" . esc($shipment['estimated_delivery']) . "</div>
                </div>
                <h4 style='margin-top:0;'>Shipment Timeline</h4>
                <ul style='list-style:none;padding:0;margin-top:15px;'>";

            if ($updates->num_rows > 0) {
                while ($row = $updates->fetch_assoc()) {
                    $date = date('M d, Y - H:i', strtotime($row['update_time']));
                    $track_result .= "
                    <li style='border-left:3px solid #FFCC00;padding-left:15px;margin-bottom:20px;position:relative;'>
                        <div style='font-size:12px;color:#888;margin-bottom:5px;'>" . $date . "</div>
                        <div style='font-weight:bold;color:#000;'>" . esc($row['status_text']) . "</div>
                        <div style='color:#555;'><i class='fa-solid fa-location-dot' style='color:#FFCC00;'></i> " . esc($row['location']) . "</div>
                    </li>";
                }
            } else {
                $track_result .= "<li>No updates yet. Please check back later.</li>";
            }

            $track_result .= "</ul></div>";
        } else {
            $not_found = true;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en-US">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>About Us - Thunderboltcarriers</title>
	<meta name="robots" content="index, follow" />

	<!-- FONTS -->
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=DM+Sans:100,200,300,400,500,600,700,800,900|Outfit:100,200,300,400,500,600,700,800,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Kumbh+Sans:100,200,300,400,500,600,700,800,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto+Slab:100,300,400,500,700,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">

	<!-- THEME CSS -->
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/base-desktop.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/base-mobile.css" media="(max-width:767px)">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/frontend.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/lib/eicons/css/elementor-icons.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/widget-icon-box.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/widget-nested-tabs.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/style.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-12374.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-3801.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-6589.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/swiper.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/animate.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/magnific-popup.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/wpcargo/assets/css/fontawesome.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/wpcargo/assets/css/bootstrap.min.css">

	<!-- FLUENT FORMS -->
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluent-forms-public.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluentform-public-default.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluent-forms-elementor-widget.css">

	<!-- COOKIE & AI WIDGETS -->
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/cookieadmin/assets/css/consent.css">
	<link rel="stylesheet" href="https://cdn.chatway.app/assets/css/fonts.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

	<!-- =========================================================
	     SITE CSS
	     ========================================================= -->
	<style>
		/* ---------- 1. Design Tokens ---------- */
		:root{
			--rt-primary-color:#FFCC00;
			--rt-secondary-color:#FFFCEE;
			--rt-tertiary-color:#ffb000;
			--rt-body-bg-color:#ffffff;
			--rt-body-color:#484848;
			--rt-border-color:#B0B0B0;
			--rt-title-color:#000000;
			--rt-button-color:#ffffff;
			--rt-button-text-color:#000000;
			--rt-meta-color:#FFCC00;
			--rt-meta-light:#b2c2c0;
			--rt-gray10:#f1f1f1;
			--rt-gray20:#edf5f4;
			--rt-body-rgb:72,72,72;
			--rt-title-rgb:0,0,0;
			--rt-primary-rgb:255,204,0;
			--rt-secondary-rgb:255,252,238;
			--rt-tertiary-rgb:255,176,0;
			--rt-container-width:1320px;
			--rt-body-font:'DM Sans',sans-serif;
			--rt-heading-font:'Outfit',sans-serif;
			--rt-menu-font:'DM Sans',sans-serif;
		}
		body{font-family:'DM Sans',sans-serif;font-size:16px;line-height:30px;font-weight:normal;color:#484848;}
		.site-header{font-family:'DM Sans',sans-serif;}
		.kariez-navigation ul li a{font-size:16px;line-height:22px;font-weight:600;}
		.h1,.h2,.h3,.h4,.h5,.h6,h1,h2,h3,h4,h5,h6{font-family:'Outfit',sans-serif;font-weight:700;}
		h1,.h1,h2,.h2,h3,.h3,h4,.h4,h5,.h5,h6,.h6{font-family:'Outfit',sans-serif;font-weight:100;}
		.site-branding .rt-mobile-logo{max-width:180px;max-height:40px;object-fit:contain;}
		body .main-header-section{border-bottom:none;}
		body .kariez-breadcrumb-wrapper{border-bottom:none;}


		/* ============================================================
		   BUTTON-4 FIX (Get In Touch / See Details)
		   ============================================================ */
		html body a.btn.button-4,
		html body a.btn.button-4:hover,
		html body a.btn.button-4:focus,
		html body a.btn.button-4:active {
			display: inline-flex !important;
			flex-direction: row !important;
			flex-wrap: nowrap !important;
			align-items: center !important;
			justify-content: space-between !important;
			gap: 20px !important;
			box-sizing: border-box !important;
			height: 56px !important;
			min-height: 56px !important;
			width: auto !important;
			max-width: max-content !important;
			padding: 4px 4px 4px 28px !important;
			margin: 0 !important;
			background: #ffffff !important;
			background-image: none !important;
			color: #000000 !important;
			border: 1px solid #222222 !important;
			border-radius: 50px !important;
			box-shadow: none !important;
			text-decoration: none !important;
			white-space: nowrap !important;
			overflow: hidden !important;
			position: relative !important;
			transform: none !important;
		}

		/* Turn off the theme's sliding fill effect */
		html body a.btn.button-4::before,
		html body a.btn.button-4::after {
			display: none !important;
			content: none !important;
		}

		html body a.btn.button-4 .button-text {
			display: flex !important;
			align-items: center !important;
			position: static !important;
			float: none !important;
			width: auto !important;
			margin: 0 !important;
			padding: 0 !important;
			transform: none !important;
			color: inherit !important;
			font-size: 16px !important;
			font-weight: 600 !important;
			line-height: 1 !important;
		}

		html body a.btn.button-4 .btn-round-shape,
		html body a.btn.button-4:hover .btn-round-shape,
		html body a.btn.button-4:focus .btn-round-shape {
			display: flex !important;
			align-items: center !important;
			justify-content: center !important;
			position: static !important;
			float: none !important;
			top: auto !important;
			right: auto !important;
			bottom: auto !important;
			left: auto !important;
			transform: none !important;
			flex-shrink: 0 !important;
			box-sizing: border-box !important;
			width: 46px !important;
			height: 46px !important;
			min-width: 46px !important;
			min-height: 46px !important;
			margin: 0 !important;
			padding: 0 !important;
			border-radius: 50% !important;
			background: #FFC107 !important;
			color: #000000 !important;
		}

		/* Arrow icon: centered, no theme offsets */
		html body a.btn.button-4 .btn-round-shape i {
			display: flex !important;
			align-items: center !important;
			justify-content: center !important;
			position: static !important;
			transform: none !important;
			width: auto !important;
			height: auto !important;
			margin: 0 !important;
			padding: 0 !important;
			font-size: 18px !important;
			line-height: 1 !important;
			color: #000000 !important;
		}

		html body a.btn.button-4 .btn-round-shape i::before,
		html body a.btn.button-4 .btn-round-shape i::after {
			position: static !important;
			transform: none !important;
			margin: 0 !important;
			line-height: 1 !important;
		}

		/* Mobile */
		@media (max-width: 767px) {
			html body a.btn.button-4 {
				height: 52px !important;
				min-height: 52px !important;
				padding: 4px 4px 4px 22px !important;
				gap: 15px !important;
			}
			html body a.btn.button-4 .btn-round-shape,
			html body a.btn.button-4:hover .btn-round-shape {
				width: 42px !important;
				height: 42px !important;
				min-width: 42px !important;
				min-height: 42px !important;
			}
			html body a.btn.button-4 .button-text {
				font-size: 15px !important;
			}
		}
		/* Hover */
		body a.btn.button-4:hover {
			background-color: #000000 !important;
			color: #f0ebeb !important;
			border-color: #fcf9f9 !important;
		}
		body a.btn.button-4:hover .btn-round-shape {
			background: #FFCC00 !important;
			color: #000000 !important;
		}

		/* ---------- 3. Headroom (Scroll Header) ---------- */
		.site-header{position:fixed !important;top:0;left:0;width:100%;z-index:999;background:transparent !important;transition:transform .35s ease,background-color .3s ease,box-shadow .3s ease;will-change:transform;}
		.site-header.headroom--pinned{transform:translateY(0);}
		.site-header.headroom--unpinned{transform:translateY(-100%);}
		.site-header.headroom--not-top{background-color:#000000 !important;box-shadow:0 4px 20px rgba(0,0,0,.25);}
		.site-header.headroom--not-top .main-header-section{background-color:#000000 !important;}
		.site-header.headroom--top,.site-header.headroom--top .main-header-section{background-color:transparent !important;box-shadow:none !important;}
		.site-header .site-title a{color:#FFFFFF !important;font-weight:700;font-size:24px;}
		.site-header .kariez-navigation ul li a{color:#FFFFFF !important;}
		.site-header .kariez-navigation ul li a:hover{color:#FFCC00 !important;}
		.site-header .phone-box .content span{color:#FFFFFF !important;}
		.site-header .phone-box .phone-icon{background-color:#FFCC00;color:#000;}
		.site-header .main-header-section{padding-top:20px;padding-bottom:20px;background:transparent;}

		/* Mobile Hamburger Menu */
		.ham-burger .menu-bar {
			background: transparent !important;
			border: none !important;
			padding: 0 !important;
			margin: 0 !important;
			box-shadow: none !important;
			display: flex !important;
			align-items: center !important;
			justify-content: center !important;
			width: 44px !important;
			height: 44px !important;
			cursor: pointer;
		}
		.ham-burger .menu-bar i {
			font-size: 26px !important;
			line-height: 1 !important;
			color: #ffffff !important;
			display: block !important;
		}

		/* Breadcrumb below fixed header */
		.kariez-breadcrumb-wrapper{padding-top:140px !important;padding-bottom:90px !important;}

		/* ============================================================
		   FORM BUTTON FIX (Black pill, yellow hover)
		   ============================================================ */
		form.frm-fluent-form .ff-btn-submit,
		form.frm-fluent-form button[type="submit"].ff-btn-submit,
		.rt-contact-form .ff-btn-submit,
		.rt-contact-form button.ff-btn-submit,
		.ff-btn.ff-btn-submit {
			display: inline-flex !important;
			align-items: center !important;
			justify-content: center !important;
			gap: 10px !important;
			padding: 15px 35px !important;
			background: #000000 !important;
			background-color: #000000 !important;
			color: #ffffff !important;
			border: 1px solid #000000 !important;
			border-radius: 40px !important;
			font-weight: 600 !important;
			font-size: 15px !important;
			font-family: 'DM Sans', sans-serif !important;
			line-height: 1 !important;
			height: auto !important;
			cursor: pointer !important;
			transition: background-color 0.3s ease, color 0.3s ease, border-color 0.3s ease !important;
			box-shadow: none !important;
			text-shadow: none !important;
		}

		form.frm-fluent-form .ff-btn-submit:hover,
		form.frm-fluent-form .ff-btn-submit:focus,
		form.frm-fluent-form button[type="submit"].ff-btn-submit:hover,
		form.frm-fluent-form button[type="submit"].ff-btn-submit:focus,
		.rt-contact-form .ff-btn-submit:hover,
		.rt-contact-form .ff-btn-submit:focus,
		.rt-contact-form button.ff-btn-submit:hover,
		.rt-contact-form button.ff-btn-submit:focus,
		.ff-btn.ff-btn-submit:hover,
		.ff-btn.ff-btn-submit:focus {
			background: #FFCC00 !important;
			background-color: #FFCC00 !important;
			color: #000000 !important;
			border-color: #FFCC00 !important;
		}

		/* Kill the WP inline background override */
		.ff-btn.ff-btn-submit:not(.ff_btn_no_style),
		.rt-contact-form .ff-btn-submit:not(.ff_btn_no_style) {
			background-color: #000000 !important;
			color: #ffffff !important;
		}
		.ff-btn.ff-btn-submit:not(.ff_btn_no_style):hover,
		.rt-contact-form .ff-btn-submit:not(.ff_btn_no_style):hover {
			background-color: #FFCC00 !important;
			color: #000000 !important;
		}

		/* =========================================================
		   OFFCANVAS SIDEBAR — Font Awesome Icon Fixes
		   ========================================================= */
		.offcanvas-info {
			list-style: none;
			padding: 0;
			margin: 0;
		}
		.offcanvas-info li {
			display: flex;
			align-items: flex-start;
			gap: 12px;
			margin-bottom: 15px;
			font-size: 15px;
			line-height: 1.5;
			color: #555;
		}
		.offcanvas-info li i {
			color: var(--rt-primary-color, #FFCC00);
			font-size: 16px;
			margin-top: 4px;
			width: 20px;
			text-align: center;
		}
		.offcanvas-info li a {
			color: #333;
			text-decoration: none;
			transition: color 0.3s;
		}
		.offcanvas-info li a:hover {
			color: var(--rt-primary-color, #FFCC00);
		}

		.offcanvas-social-icon {
			display: flex;
			gap: 12px;
			margin-top: 25px;
		}
		.offcanvas-social-icon a {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			width: 40px;
			height: 40px;
			border-radius: 50%;
			background: transparent;
			border: 1px solid #ccc;
			color: #333;
			text-decoration: none;
			transition: all 0.3s ease;
		}
		.offcanvas-social-icon a:hover {
			background: var(--rt-primary-color, #FFCC00);
			border-color: var(--rt-primary-color, #FFCC00);
			color: #000;
		}
		.offcanvas-social-icon a i {
			font-size: 16px;
			margin: 0;
		}

		/* Tab Icon Fix */
		.e-n-tab-icon i {
			font-size: 20px;
			margin-right: 5px;
		}

		/* ================= FIXED HEADER CSS ================= */

		/* Force Header Overlay */
		header#masthead.site-header {
			position: absolute !important;
			top: 0;
			left: 0;
			width: 100%;
			z-index: 9999;
			background: transparent !important;
			display: flex !important;
			flex-direction: column !important;
		}

		/* 1. TOP BAR */
		header#masthead .top-bar {
			background: rgba(0, 0, 0, 0.7) !important;
			border-bottom: 1px solid rgba(255, 255, 255, 0.1) !important;
			padding: 12px 0 !important;
			width: 100% !important;
		}
		header#masthead .top-bar-inner {
			max-width: 1320px;
			margin: 0 auto;
			padding: 0 20px;
			display: flex !important;
			justify-content: space-between !important;
			align-items: center !important;
		}
		header#masthead .top-bar-info {
			display: flex !important;
			gap: 25px !important;
		}
		header#masthead .top-bar-info span {
			display: flex !important;
			align-items: center !important;
			gap: 8px !important;
			font-size: 13px !important;
			color: #fff !important;
			font-family: 'DM Sans', sans-serif !important;
		}
		header#masthead .top-bar-info i {
			color: #FFCC00 !important;
		}
		header#masthead .top-bar-social {
			display: flex !important;
			gap: 15px !important;
		}
		header#masthead .top-bar-social a {
			color: #fff !important;
			font-size: 14px !important;
			transition: color 0.3s !important;
		}
		header#masthead .top-bar-social a:hover {
			color: #FFCC00 !important;
		}

		/* 2. MAIN NAV SECTION */
		header#masthead .main-header-section {
			background: rgba(0, 0, 0, 0.4) !important;
			padding: 20px 0 !important;
			width: 100% !important;
		}
		header#masthead .header-container {
			max-width: 1320px;
			margin: 0 auto;
			padding: 0 20px;
		}
		header#masthead .navigation-menu-wrap {
			display: flex !important;
			justify-content: space-between !important;
			align-items: center !important;
			flex-direction: row !important;
			margin: 0 !important;
			width: 100% !important;
		}

		/* 3. LOGO (Fixes the underline issue) */
		header#masthead .site-branding a.site-logo {
			color: #ffffff !important;
			font-size: 28px !important;
			font-weight: 700 !important;
			text-decoration: none !important; /* KILLS THE UNDERLINE */
			letter-spacing: 0.5px !important;
			display: block !important;
			font-family: 'Outfit', sans-serif !important;
		}

		/* 4. NAV LINKS */
		header#masthead .kariez-navbar {
			display: flex !important;
			list-style: none !important;
			margin: 0 !important;
			padding: 0 !important;
			gap: 35px !important;
		}
		header#masthead .kariez-navbar li {
			margin: 0 !important;
			padding: 0 !important;
		}
		header#masthead .kariez-navbar a {
			color: #ffffff !important;
			text-decoration: none !important;
			font-size: 16px !important;
			font-weight: 500 !important;
			font-family: 'DM Sans', sans-serif !important;
			transition: color 0.3s !important;
			display: flex !important;
			align-items: center !important;
			gap: 5px !important;
		}
		header#masthead .kariez-navbar a:hover {
			color: #FFCC00 !important;
		}

		/* 5. RIGHT SIDE PHONE & HAMBURGER */
		header#masthead .menu-icon-wrapper {
			display: flex !important;
			align-items: center !important;
			gap: 20px !important;
		}
		header#masthead .phone-box {
			display: flex !important;
			align-items: center !important;
			gap: 12px !important;
			text-decoration: none !important;
		}
		header#masthead .phone-icon {
			width: 45px !important;
			height: 45px !important;
			background-color: #FFCC00 !important;
			color: #000 !important;
			border-radius: 50% !important;
			display: flex !important;
			align-items: center !important;
			justify-content: center !important;
			font-size: 18px !important;
		}
		header#masthead .phone-content {
			display: flex !important;
			flex-direction: column !important;
			text-align: left !important;
		}
		header#masthead .phone-label {
			color: #ddd !important;
			font-size: 12px !important;
			margin-bottom: 2px !important;
			line-height: 1 !important;
		}
		header#masthead .phone-number {
			color: #ffffff !important;
			font-size: 16px !important;
			font-weight: 600 !important;
			line-height: 1.2 !important;
		}

		/* 6. MOBILE RESPONSIVENESS */
		header#masthead .mobile-hamburg {
			display: none !important;
			background: transparent !important;
			border: none !important;
			color: #fff !important;
			font-size: 24px !important;
			cursor: pointer !important;
		}
		@media (max-width: 991px) {
			header#masthead .top-bar-info span:nth-child(2),
			header#masthead .top-bar-info span:nth-child(3) {
				display: none !important; /* Hides long text on mobile */
			}
			header#masthead .kariez-navigation {
				display: none !important; /* Hides nav links on mobile */
			}
			header#masthead .mobile-hamburg {
				display: block !important; /* Shows hamburger */
			}
			header#masthead .phone-content {
				display: none !important; /* Hides phone text, keeps icon */
			}
		}

		
/* ============================================================
   TRACK & TRACE TAB
   Contact form matching the original reference design
   ============================================================ */

.track-panel {
    padding: 65px 50px 32px;
    width: 100%;
    box-sizing: border-box;
}

/* Form layout */
form.track-contact-form {
    width: 100%;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 20px;
}

/* Name and phone row */
form.track-contact-form .track-contact-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
    width: 100%;
}

/* Individual fields */
form.track-contact-form .track-contact-field {
    width: 100%;
    min-width: 0;
}

/* Input fields */
form.track-contact-form input {
    display: block;
    width: 100%;
    height: 50px;
    box-sizing: border-box;
    padding: 12px 15px;
    background: #fff;
    border: 1px solid #d9d9d9;
    border-radius: 5px;
    font-family: 'DM Sans', sans-serif;
    font-size: 15px;
    font-weight: 400;
    line-height: 1.4;
    color: #333;
    box-shadow: none;
    outline: none;
    transition: border-color .3s ease, box-shadow .3s ease;
}

/* Message textarea */
form.track-contact-form textarea {
    display: block;
    width: 100%;
    height: 180px;
    box-sizing: border-box;
    padding: 12px 15px;
    background: #fff;
    border: 1px solid #d9d9d9;
    border-radius: 5px;
    font-family: 'DM Sans', sans-serif;
    font-size: 15px;
    font-weight: 400;
    line-height: 1.5;
    color: #333;
    resize: vertical;
    box-shadow: none;
    outline: none;
    transition: border-color .3s ease, box-shadow .3s ease;
}

/* Placeholders */
form.track-contact-form input::placeholder,
form.track-contact-form textarea::placeholder {
    color: #aaa;
    opacity: 1;
}

/* Focus */
form.track-contact-form input:focus,
form.track-contact-form textarea:focus {
    border-color: #FFCC00;
    box-shadow: 0 0 0 3px rgba(255,204,0,.12);
}

/* Submit button wrapper */
.track-contact-submit {
    width: 100%;
    display: flex;
    align-items: center;
}

/* Submit button */
form.track-contact-form button {
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 4px 4px 4px 30px;
    min-width: 190px;
    height: 60px;
    background: #f7f7f7;
    border: none;
    border-radius: 50px;
    font-family: 'DM Sans', sans-serif;
    font-size: 14px;
    font-weight: 700;
    line-height: 1;
    color: #000;
    cursor: pointer;
    box-shadow: none;
    transition: background-color .3s ease, color .3s ease;
}

/* Yellow circular icon */
form.track-contact-form button .track-submit-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 50px;
    height: 50px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #FFCC00;
    color: #000;
    font-size: 16px;
    transition: background-color .3s ease, color .3s ease;
}

/* Hover */
form.track-contact-form button:hover {
    background: #000;
    color: #fff;
}

form.track-contact-form button:hover .track-submit-icon {
    background: #FFCC00;
    color: #000;
}

/* ============================================================
   RESPONSIVE
   ============================================================ */

@media (max-width: 767px) {

    .track-panel {
        padding: 35px 20px;
    }

    form.track-contact-form .track-contact-row {
        grid-template-columns: 1fr;
        gap: 20px;
    }

    form.track-contact-form textarea {
        height: 160px;
    }
}

		@media (max-width: 767px) {
			.track-panel .track-title { font-size: 21px; }
			.track-card-head .track-ref { font-size: 19px; }
		}

/* ============================================================
   FIX: QUOTE TABS CONTENT LAYOUT
   Show only the selected tab at full container width
   ============================================================ */

.rt-quote-tab-box .e-n-tabs-content {
    display: block !important;
    width: 100% !important;
    max-width: 100% !important;
    position: relative;
}

/* Hide all tab panels by default */
.rt-quote-tab-box .e-n-tabs-content > [role="tabpanel"] {
    display: none !important;
    width: 100% !important;
    max-width: 100% !important;
    flex: 0 0 100% !important;
    box-sizing: border-box;
}

/* Show only the active panel */
.rt-quote-tab-box .e-n-tabs-content > [role="tabpanel"].e-active {
    display: block !important;
    width: 100% !important;
    max-width: 100% !important;
}

/* Prevent inner Elementor containers from shrinking */
.rt-quote-tab-box .e-n-tabs-content > [role="tabpanel"] > .e-con-inner,
.rt-quote-tab-box .e-n-tabs-content > [role="tabpanel"] .track-panel {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

/* Track & Trace spacing */
.rt-quote-tab-box .track-panel {
    padding: 40px;
}

	</style>
</head>

<body class="wp-singular page-template page-template-elementor_header_footer page page-id-3801 wp-theme-kariez kariez-header-1 kariez-footer-1 has-trheader tr-header-light has-menu-shadow has-banner has-top-bar layout-right-sidebar has-sticky-header elementor-default elementor-template-full-width elementor-kit-12374 elementor-page elementor-page-3801">

<!-- preloader -->
<div id="preloader"><img width="200" height="200" src="https://thunderboltcarriers.com/wp-content/uploads/2024/12/preloader.gif" alt=""></div>
<div class="rt-focus"></div>

<div id="page" class="site">

<!-- ============================== HEADER ============================== -->
<header id="masthead" class="site-header" role="banner">

    <!-- TOP BAR (Email, Phone, Location) -->
    <div class="top-bar">
        <div class="top-bar-inner">
            <div class="top-bar-info">
                <span><i class="fa-regular fa-clock"></i> 24/7</span>
                <span><i class="fa-regular fa-envelope"></i> info@thunderboltcarriers.com</span>
                <span><i class="fa-solid fa-location-dot"></i> USA, UK, Canada, Europe, Australia, Asia.</span>
                <span><i class="fa-solid fa-phone"></i> Call Us: +1 (678) 856-3229</span>
            </div>
            <div class="top-bar-social">
                <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                <a href="#" aria-label="Twitter"><i class="fa-brands fa-x-twitter"></i></a>
                <a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
                <a href="#" aria-label="Pinterest"><i class="fa-brands fa-pinterest-p"></i></a>
                <a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
            </div>
        </div>
    </div>

    <!-- MAIN NAVIGATION (Logo, Links, Phone Block) -->
    <div class="main-header-section">
        <div class="header-container">
            <div class="navigation-menu-wrap">

                <!-- LOGO -->
                <div class="site-branding">
                    <a href="index.html" class="site-logo">Thunderboltcarriers</a>
                </div>

                <!-- NAV LINKS -->
                <nav class="kariez-navigation" role="navigation">
                    <ul class="kariez-navbar">
                        <li class="menu-item"><a href="index.html">Home</a></li>
                        <li class="menu-item">
                            <a href="service.html">Services <i class="fa-solid fa-chevron-down" style="font-size:10px;"></i></a>
                        </li>
                        <li class="menu-item"><a href="about.php">About Us</a></li>
                        <li class="menu-item"><a href="track.php">Track Consignment</a></li>
                        <li class="menu-item"><a href="contact.php">Contact</a></li>
                    </ul>
                </nav>

                <!-- RIGHT SIDE PHONE BOX & HAMBURGER -->
                <div class="menu-icon-wrapper">
                    <a class="phone-box" href="tel:+14428886223">
                        <div class="phone-icon"><i class="fa-solid fa-phone"></i></div>
                        <div class="phone-content">
                            <span class="phone-label">Have Any Questions?</span>
                            <span class="phone-number">+1 (442) 888-6223</span>
                        </div>
                    </a>
                    <button type="button" class="menu-bar mobile-hamburg">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                </div>

            </div>
        </div>
    </div>
</header>


	<!-- ============================== OFFCANVAS ============================== -->
	<div class="kariez-offcanvas-drawer">
		<div class="offcanvas-logo">
			<span class="site-title"><a href="index.html" rel="home" aria-label="site logo">Thunderboltcarriers</a></span>
			<a class="trigger-icon trigger-off-canvas" href="#">×</a>
		</div>
		<div class="offcanvas-about offcanvas-address">
			<label>About Us</label>
			<p>At Thunderbolt Carriers, we deliver fast, reliable, and efficient transport and logistics solutions tailored to meet the demands of modern businesses.</p>
		</div>
		<nav class="offcanvas-navigation" role="navigation">
			<div class="menu-main-menu-container">
				<ul id="menu-main-menu-1" class="menu">
					<li class="menu-item menu-item-home"><a href="index.html">Home</a></li>
					<li class="menu-item menu-item-has-children dropdown">
						<a href="service.html" class="dropdown-toggle">Services
							<b class="caret"><svg width="9" height="5" viewBox="0 0 9 5" fill="none"><path d="M0.75 0.625L4.5 4.375L8.25 0.625" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/></svg></b>
						</a>
						<ul class="dropdown-menu depth_0">
							<li class="menu-item"><a href="service.html">All Services</a></li>
							<li class="menu-item"><a href="air-freight.html">Air Freight</a></li>
							<li class="menu-item"><a href="road-transport.html">Road Transport</a></li>
							<li class="menu-item"><a href="ocean-transport.html">Ocean Transport</a></li>
							<li class="menu-item"><a href="railway-transport.html">Railway Transport</a></li>
							<li class="menu-item"><a href="warehousing.html">Warehousing</a></li>
							<li class="menu-item"><a href="distribution.html">Distribution</a></li>
						</ul>
					</li>
					<li class="menu-item current-menu-item"><a href="about.php">About Us</a></li>
					<li class="menu-item"><a href="track.php">Track Consignment</a></li>
					<li class="menu-item"><a href="contact.php">Contact</a></li>
				</ul>
			</div>
		</nav>
		<div class="offcanvas-address">
			<label>Contact Info</label>
			<ul class="offcanvas-info">
				<li><i class="fa-solid fa-location-dot"></i>USA, UK, Canada, Europe, Australia, Asia.</li>
				<li><i class="fa-solid fa-phone"></i><a href="tel:+16788563229">+1 (678) 856-3229</a></li>
				<li><i class="fa-regular fa-envelope"></i><a href="mailto:info@thunderboltcarriers.com">info@thunderboltcarriers.com</a></li>
				<li><i class="fa-regular fa-clock"></i>24/7</li>
			</ul>
			<div class="offcanvas-social-icon">
				<a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
				<a href="#" aria-label="Twitter"><i class="fa-brands fa-x-twitter"></i></a>
				<a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
				<a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
			</div>
		</div>
	</div>
	<div class="kariez-body-overlay"></div>

	<!-- ============================== BREADCRUMB ============================== -->
	<div id="content" class="site-content">
		<div class="kariez-breadcrumb-wrapper has-bg no-color banner-light">
			<span class="banner-image" style="background-image:url(https://thunderboltcarriers.com/wp-content/uploads/2025/02/breadcrumb-1-scaled-1.jpg);background-position:center center;background-repeat:no-repeat;background-size:cover;"></span>
			<div class="container default">
				<h1 class="entry-title">About Us</h1>
				<div class="breadcrumb-area">
					<div class="entry-breadcrumb">
						<span><a href="index.html" class="home"><span>Thunderboltcarriers</span></a></span>
						<span class="dvdr"></span>
						<span><span class="post post-page current-item">About Us</span></span>
					</div>
				</div>
			</div>
		</div>

		<!-- ============================== ELEMENTOR CONTENT ============================== -->
		<div data-elementor-type="wp-page" data-elementor-id="3801" class="elementor elementor-3801">

			<!-- ================= AWARDS TIMELINE ================= -->
			<div class="elementor-element elementor-element-08e7dff e-flex e-con-boxed rt-parallax-bg-no e-con e-parent">
				<div class="e-con-inner">
					<div class="elementor-element elementor-element-b3f8d50 e-flex e-con-boxed rt-parallax-bg-no e-con e-child">
						<div class="e-con-inner">
							<div class="elementor-element elementor-element-015c826 elementor-invisible elementor-widget elementor-widget-rt-working-process">
								<div class="elementor-widget-container">
									<div class="rt-working-process rt-process-layout-1">
										<div class="rt-center-line">
											<div class="rt-step-dot has-animation rt-step-dot-item1"></div>
											<div class="rt-step-dot has-animation rt-step-dot-item2"></div>
											<div class="rt-step-dot has-animation rt-step-dot-item3"></div>
											<div class="rt-step-dot has-animation rt-step-dot-item4"></div>
											<div class="rt-step-dot has-animation rt-step-dot-item5"></div>
										</div>
										<div class="process-wrap">
											<div class="process-item odd center elementor-repeater-item-565767a wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
												<div class="process-content">
													<h3 class="rt-title"><a class="title-link">2016 Awards</a></h3>
													<div class="rt-content">New strategy<br>Visualisation</div>
												</div>
											</div>
											<div class="process-item even center elementor-repeater-item-89679fb wow-off fadeInUp" data-wow-delay="400ms" data-wow-duration="1200ms">
												<div class="process-content">
													<h3 class="rt-title"><a class="title-link">2018 Awards</a></h3>
													<div class="rt-content">Animation quality<br>Mobile excellence</div>
												</div>
											</div>
											<div class="process-item odd center elementor-repeater-item-22bacdf wow-off fadeInUp" data-wow-delay="600ms" data-wow-duration="1200ms">
												<div class="process-content">
													<h3 class="rt-title"><a class="title-link">2020 Awards</a></h3>
													<div class="rt-content">New strategy<br>Visualisation</div>
												</div>
											</div>
											<div class="process-item even center elementor-repeater-item-4125bdd wow-off fadeInUp" data-wow-delay="800ms" data-wow-duration="1200ms">
												<div class="process-content">
													<h3 class="rt-title"><a class="title-link">2021 Awards</a></h3>
													<div class="rt-content">Animation quality<br>Mobile excellence</div>
												</div>
											</div>
											<div class="process-item odd center elementor-repeater-item-0c48f46 wow-off fadeInUp" data-wow-delay="1000ms" data-wow-duration="1200ms">
												<div class="process-content">
													<h3 class="rt-title"><a class="title-link">2022 Awards</a></h3>
													<div class="rt-content">New strategy<br>Visualisation</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ================= ABOUT INTRO ================= -->
			<div class="elementor-element elementor-element-e54fd18 about-box-1 e-flex e-con-boxed rt-parallax-bg-no e-con e-parent">
				<div class="e-con-inner">
					<div class="elementor-element elementor-element-6d05427 e-con-full e-flex rt-parallax-bg-no e-con e-child">
						<div class="elementor-element elementor-element-1291033 e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-66ad8a3 elementor-widget elementor-widget-rt-image">
								<div class="elementor-widget-container">
									<div class="rt-image-layout rt-image-layout-3">
										<div class="rt-image wow-off fadeInLeft" data-wow-delay="200ms" data-wow-duration="1200ms">
											<div class="has-animation img-scale-animation">
												<img fetchpriority="high" decoding="async" width="416" height="540" src="https://thunderboltcarriers.com/wp-content/uploads/2025/02/about.jpg" alt="" srcset="https://thunderboltcarriers.com/wp-content/uploads/2025/02/about.jpg 416w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/about-231x300.jpg 231w" sizes="(max-width: 416px) 100vw, 416px" />
											</div>
										</div>
									</div>
								</div>
							</div>
							<div class="elementor-element elementor-element-737ce20 about-home-1-img elementor-invisible elementor-widget elementor-widget-rt-image">
								<div class="elementor-widget-container">
									<div class="rt-image-layout rt-image-layout-2 right">
										<div class="rt-image wow bounceInUp" data-wow-delay="200ms" data-wow-duration="1200ms" style="position:absolute;z-index:1">
											<span class="rt-img default">
												<img decoding="async" width="832" height="794" src="https://thunderboltcarriers.com/wp-content/uploads/2025/02/about-4.jpg" alt="" srcset="https://thunderboltcarriers.com/wp-content/uploads/2025/02/about-4.jpg 832w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/about-4-300x286.jpg 300w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/about-4-768x733.jpg 768w" sizes="(max-width: 832px) 100vw, 832px" />
											</span>
										</div>
									</div>
								</div>
							</div>
							<div class="elementor-element elementor-element-9a10e91 elementor-hidden-tablet elementor-hidden-mobile elementor-invisible elementor-widget elementor-widget-rt-moving-shape">
								<div class="elementor-widget-container">
									<div class="moving-shape-wrap moving-style1">
										<div class="about-round-box">
											<div class="moving-shape-box">
												<i class="fa-solid fa-truck-fast"></i>
												<div class="about-shape">
													<div class="shape spin">
														<img decoding="async" width="149" height="151" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/exprience.svg" alt="" />
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="elementor-element elementor-element-e395981 e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-2701eeb elementor-invisible elementor-widget elementor-widget-rt-title">
								<div class="elementor-widget-container">
									<div class="section-title-wrapper section-title-wrapper-layout-1">
										<div class="title-inner-wrapper">
											<div class="top-sub-title-wrap wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
												<div class="top-sub-title has-animation default">
													<span class="round-subtitle-shape"></span>
													About Us
												</div>
											</div>
											<div class="wow-off fadeInUp" data-wow-delay="400ms" data-wow-duration="1200ms">
												<h2 class="main-title">Reliable &amp; Express Logistic &amp; Transport Solutions That Saves Your Time!</h2>
											</div>
											<div class="description wow-off fadeInUp" data-wow-delay="600ms" data-wow-duration="1200ms">At Thunderbolt Carriers, we deliver fast, reliable, and efficient transport and logistics solutions tailored to meet the demands of modern businesses.</div>
											<ul class="feature-list list-layout-1 default">
												<li class="wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms"><span class="icon"><i class="fa-solid fa-check"></i></span>Thunderbolt Carriers is a representative logistics company.</li>
												<li class="wow-off fadeInUp" data-wow-delay="400ms" data-wow-duration="1200ms"><span class="icon"><i class="fa-solid fa-check"></i></span>clearance and transportation worldwide.</li>
												<li class="wow-off fadeInUp" data-wow-delay="600ms" data-wow-duration="1200ms"><span class="icon"><i class="fa-solid fa-check"></i></span>Digital Freight ThatSaves Your Time!</li>
											</ul>
										</div>
									</div>
								</div>
							</div>
							<div class="elementor-element elementor-element-5074d72 elementor-invisible elementor-widget elementor-widget-rt-button">
								<div class="elementor-widget-container">
									<div class="rt-button wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
										<a class="btn button-3" href="contact.php" aria-label="button link">
											<span class="button-text">get in touch</span>
											<span class="btn-round-shape"><i class="fa-solid fa-arrow-right"></i></span>
										</a>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ================= PROGRESS BARS ================= -->
			<div class="elementor-element elementor-element-4b88fa9 e-flex e-con-boxed rt-parallax-bg-no e-con e-parent">
				<div class="e-con-inner">
					<div class="elementor-element elementor-element-57ca825 e-con-full e-flex rt-parallax-bg-no e-con e-child">
						<div class="elementor-element elementor-element-beff9e2 e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-ebd7979 elementor-invisible elementor-widget elementor-widget-rt-title">
								<div class="elementor-widget-container">
									<div class="section-title-wrapper section-title-wrapper-layout-1">
										<div class="title-inner-wrapper">
											<div class="wow-off fadeInUp" data-wow-delay="400ms" data-wow-duration="1200ms">
												<h2 class="main-title">Optimising logistics chain from A to Z to increase your business competitive ness</h2>
											</div>
											<div class="description wow-off fadeInUp" data-wow-delay="600ms" data-wow-duration="1200ms">With a commitment to safety, punctuality, and exceptional customer service, we ensure every shipment reaches its destination on time and in perfect condition.</div>
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="elementor-element elementor-element-b7545db e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-a53f355 elementor-invisible elementor-widget elementor-widget-rt-progress-bar">
								<div class="elementor-widget-container">
									<div class="rt-progress-bar progress-appear">
										<div class="single-skill-wrapper wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
											<div class="single-skill is-percentage">
												<div class="title-bar"><h3 class="title">Air Freight</h3></div>
												<div class="skill-bar"><div class="skill-per" data-per="92"></div></div>
											</div>
										</div>
									</div>
								</div>
							</div>
							<div class="elementor-element elementor-element-8824168 elementor-invisible elementor-widget elementor-widget-rt-progress-bar">
								<div class="elementor-widget-container">
									<div class="rt-progress-bar progress-appear">
										<div class="single-skill-wrapper wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
											<div class="single-skill is-percentage">
												<div class="title-bar"><h3 class="title">Ocean Freight</h3></div>
												<div class="skill-bar"><div class="skill-per" data-per="96"></div></div>
											</div>
										</div>
									</div>
								</div>
							</div>
							<div class="elementor-element elementor-element-40e2ef5 elementor-invisible elementor-widget elementor-widget-rt-progress-bar">
								<div class="elementor-widget-container">
									<div class="rt-progress-bar progress-appear">
										<div class="single-skill-wrapper wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
											<div class="single-skill is-percentage">
												<div class="title-bar"><h3 class="title">Railway Freight</h3></div>
												<div class="skill-bar"><div class="skill-per" data-per="94"></div></div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ================= 4-IMAGE STRIP ================= -->
			<div class="elementor-element elementor-element-140fe1b e-con-full e-flex rt-parallax-bg-no e-con e-parent">
				<div class="elementor-element elementor-element-1134c77 e-con-full e-flex rt-parallax-bg-no e-con e-child">
					<div class="elementor-element elementor-element-045aeac elementor-widget elementor-widget-rt-image">
						<div class="elementor-widget-container">
							<div class="rt-image-layout rt-image-layout-1">
								<div class="rt-image wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
									<img loading="lazy" decoding="async" width="960" height="1200" src="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-33.jpg" alt="" srcset="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-33.jpg 960w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-33-240x300.jpg 240w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-33-819x1024.jpg 819w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-33-768x960.jpg 768w" sizes="(max-width: 960px) 100vw, 960px" />
								</div>
							</div>
						</div>
					</div>
					<div class="elementor-element elementor-element-bad858a elementor-widget elementor-widget-rt-image">
						<div class="elementor-widget-container">
							<div class="rt-image-layout rt-image-layout-1">
								<div class="rt-image wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
									<img loading="lazy" decoding="async" width="960" height="1200" src="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-34.jpg" alt="" srcset="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-34.jpg 960w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-34-240x300.jpg 240w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-34-819x1024.jpg 819w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-34-768x960.jpg 768w" sizes="(max-width: 960px) 100vw, 960px" />
								</div>
							</div>
						</div>
					</div>
					<div class="elementor-element elementor-element-3a51b47 elementor-widget elementor-widget-rt-image">
						<div class="elementor-widget-container">
							<div class="rt-image-layout rt-image-layout-1">
								<div class="rt-image wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
									<img loading="lazy" decoding="async" width="960" height="1200" src="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-35.jpg" alt="" srcset="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-35.jpg 960w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-35-240x300.jpg 240w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-35-819x1024.jpg 819w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-35-768x960.jpg 768w" sizes="(max-width: 960px) 100vw, 960px" />
								</div>
							</div>
						</div>
					</div>
					<div class="elementor-element elementor-element-46e06f5 elementor-widget elementor-widget-rt-image">
						<div class="elementor-widget-container">
							<div class="rt-image-layout rt-image-layout-1">
								<div class="rt-image wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
									<img loading="lazy" decoding="async" width="960" height="1200" src="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-36.jpg" alt="" srcset="https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-36.jpg 960w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-36-240x300.jpg 240w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-36-819x1024.jpg 819w, https://thunderboltcarriers.com/wp-content/uploads/2025/02/project-36-768x960.jpg 768w" sizes="(max-width: 960px) 100vw, 960px" />
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

<!-- ================= QUOTE IMAGE + TABBED FORMS ================= -->
<div id="quote-section" class="elementor-element elementor-element-e631c94 e-flex e-con-boxed rt-parallax-bg-no e-con e-child">
    <div class="e-con-inner">
        <div class="elementor-element elementor-element-da37de5 e-con-full e-flex rt-parallax-bg-no e-con e-child">
            <div class="elementor-element elementor-element-5a3368c elementor-widget elementor-widget-rt-image">
                <div class="elementor-widget-container">
                    <div class="rt-image-layout rt-image-layout-3">
                        <div class="rt-image wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
                            <div class="has-animation img-scale-animation">
                                <img loading="lazy" decoding="async" width="832" height="1158" src="https://thunderboltcarriers.com/wp-content/uploads/2025/02/quote-img.jpg" alt="" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="elementor-element elementor-element-d59440a e-con-full e-flex rt-parallax-bg-no e-con e-child">
            <div class="elementor-element elementor-element-9027103 e-con-full e-flex rt-parallax-bg-no e-con e-child">
                <div class="elementor-element elementor-element-8f88c39 rt-quote-tab-box e-n-tabs-mobile elementor-widget elementor-widget-n-tabs">
                    <div class="e-n-tabs" data-widget-number="150506553">
                        <div class="e-n-tabs-heading" role="tablist">
                            <button id="e-n-tab-title-1505065531" class="e-n-tab-title" aria-selected="true" data-tab-index="1" role="tab" tabindex="0" aria-controls="e-n-tab-content-1505065531">
                                <span class="e-n-tab-icon"><i class="fa-solid fa-file-invoice-dollar"></i></span>
                                <span class="e-n-tab-title-text">Request A Quote</span>
                            </button>
                            <button id="e-n-tab-title-1505065532" class="e-n-tab-title" aria-selected="false" data-tab-index="2" role="tab" tabindex="-1" aria-controls="e-n-tab-content-1505065532">
                                <span class="e-n-tab-icon"><i class="fa-solid fa-truck-fast"></i></span>
                                <span class="e-n-tab-title-text">Track &amp; Trace</span>
                            </button>
                        </div>
                        <div class="e-n-tabs-content">

                            <!-- =====================================================
                                 TAB 1: REQUEST A QUOTE (Success message updated)
                                 ===================================================== -->
                            <div id="e-n-tab-content-1505065531" role="tabpanel" aria-labelledby="e-n-tab-title-1505065531" data-tab-index="1" class="e-active elementor-element elementor-element-c79addb e-con-full e-flex rt-parallax-bg-no e-con e-child">
                                <div class="elementor-element elementor-element-08c7168 e-flex e-con-boxed rt-parallax-bg-no e-con e-child">
                                    <div class="e-con-inner">
                                        <div class="elementor-element elementor-element-f400447 quote-form-1 fluentform-widget-submit-button-custom elementor-widget elementor-widget-fluent-form-widget">
                                            <div class="elementor-widget-container">
                                                <div class="fluentform-widget-wrapper hide-fluent-form-labels fluentform-widget-align-default">

                                                    <?php if ($quote_success): ?>
                                                        <div style="background: #d1e7dd; color: #0f5132; padding: 15px; border-radius: 6px; margin-bottom: 20px; border-left: 4px solid #0f5132; font-family: 'DM Sans', sans-serif;"><?= $quote_success ?></div>
                                                    <?php endif; ?>
                                                    <?php if ($quote_error): ?>
                                                        <div style="background: #ffe0e0; color: #b00020; padding: 15px; border-radius: 6px; margin-bottom: 20px; border-left: 4px solid #b00020; font-family: 'DM Sans', sans-serif;"><?= esc($quote_error) ?></div>
                                                    <?php endif; ?>

                                                    <div class="fluentform-widget-heading">
                                                        <h3 class="fluentform-widget-title">Personal Data</h3>
                                                    </div>
                                                    <div class="fluentform ff-default fluentform_wrapper_4 ffs_default_wrap">
                                                        <form method="POST" action="about.php" class="frm-fluent-form">
                                                            <input type="text" name="website_trap" style="display:none !important;" tabindex="-1" autocomplete="off">
                                                            <fieldset style="border:none!important;margin:0!important;padding:0!important;background-color:transparent!important;box-shadow:none!important;outline:none!important;min-inline-size:100%;">

                                                                <div class="ff-t-container ff-column-container ff_columns_total_3">
                                                                    <div class="ff-t-cell ff-t-column-1" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content"><input type="text" name="customer_name" class="ff-el-form-control" placeholder="Name *" required></div></div>
                                                                    </div>
                                                                    <div class="ff-t-cell ff-t-column-2" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content"><input type="email" name="email" class="ff-el-form-control" placeholder="Mail *" required></div></div>
                                                                    </div>
                                                                    <div class="ff-t-cell ff-t-column-3" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content"><input type="text" name="phone" class="ff-el-form-control" placeholder="Phone *"></div></div>
                                                                    </div>
                                                                </div>

                                                                <div class="ff-el-group ff-custom_html" tabindex="-1"><p>Shipment Data</p></div>

                                                                <div class="ff-t-container ff-column-container ff_columns_total_3">
                                                                    <div class="ff-t-cell ff-t-column-1" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content">
                                                                            <select name="freight_type" class="ff-el-form-control">
                                                                                <option value="">Freight Type</option>
                                                                                <option value="Air Type">Air Type</option>
                                                                                <option value="Sea Type">Sea Type</option>
                                                                                <option value="Road Type">Road Type</option>
                                                                            </select>
                                                                        </div></div>
                                                                    </div>
                                                                    <div class="ff-t-cell ff-t-column-2" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content"><input type="text" name="origin_city" class="ff-el-form-control" placeholder="City of Departure *" required></div></div>
                                                                    </div>
                                                                    <div class="ff-t-cell ff-t-column-3" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content"><input type="text" name="destination_city" class="ff-el-form-control" placeholder="Delivery City *" required></div></div>
                                                                    </div>
                                                                </div>

                                                                <div class="ff-t-container ff-column-container ff_columns_total_3">
                                                                    <div class="ff-t-cell ff-t-column-1" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content">
                                                                            <select name="incoterm" class="ff-el-form-control">
                                                                                <option value="">Incoterms</option>
                                                                                <option value="EXW">EXW</option>
                                                                                <option value="Cip">Cip</option>
                                                                                <option value="DDP">DDP</option>
                                                                            </select>
                                                                        </div></div>
                                                                    </div>
                                                                    <div class="ff-t-cell ff-t-column-2" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content"><input type="text" name="height" class="ff-el-form-control" placeholder="Height"></div></div>
                                                                    </div>
                                                                    <div class="ff-t-cell ff-t-column-3" style="flex-basis:33.33%;">
                                                                        <div class="ff-el-group"><div class="ff-el-input--content"><input type="text" name="weight" class="ff-el-form-control" placeholder="Weight"></div></div>
                                                                    </div>
                                                                </div>

                                                                <div class="ff-el-group">
                                                                    <div class="ff-el-input--content">
                                                                        <div class="ff-el-form-check"><label class="ff-el-form-check-label"><input type="checkbox" name="opt_fragile" value="Fragile"> <span>Fragile</span></label></div>
                                                                        <div class="ff-el-form-check"><label class="ff-el-form-check-label"><input type="checkbox" name="opt_express" value="Express Delivery"> <span>Express Delivery</span></label></div>
                                                                        <div class="ff-el-form-check"><label class="ff-el-form-check-label"><input type="checkbox" name="opt_insurance" value="Insurance"> <span>Insurance</span></label></div>
                                                                        <div class="ff-el-form-check"><label class="ff-el-form-check-label"><input type="checkbox" name="opt_packaging" value="Packaging"> <span>Packaging</span></label></div>
                                                                    </div>
                                                                </div>

                                                                <div class="ff-el-group ff-text-left ff_submit_btn_wrapper">
                                                                    <button type="submit" name="request_quote" class="ff-btn ff-btn-submit ff-btn-md ff_btn_style" aria-label="Request A Quote">Request A Quote <i class="fa-solid fa-paper-plane"></i></button>
                                                                </div>

                                                            </fieldset>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <?php
                            // ============================================================
                            // TAB 2: TRACK & TRACE FORM LOGIC
                            // ============================================================
                            $track_success = "";
                            $track_error = "";
                            $track_name = $track_phone = $track_email = $track_message = '';

                            if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["track_contact_submit"])) {

                                $track_name = trim($_POST["name"] ?? "");
                                $track_phone = trim($_POST["phone"] ?? "");
                                $track_email = trim($_POST["email"] ?? "");
                                $track_message = trim($_POST["message"] ?? "");

                                // Basic validation
                                if (empty($track_name) || empty($track_phone) || empty($track_email) || empty($track_message)) {
                                    $track_error = "Please complete all fields.";
                                } elseif (!filter_var($track_email, FILTER_VALIDATE_EMAIL)) {
                                    $track_error = "Please enter a valid email address.";
                                } else {
                                    // Check if the customer pasted a tracking number into the message box
                                    $search_term = strtoupper($track_message);
                                    
                                    // If it looks like a tracking number (starts with QT-, TRK-, TB-)
                                    if (preg_match('/^(QT-|TRK-|TB-)/', $search_term)) {
                                        // Redirect to itself with the tracking parameter to load the result
                                        header("Location: about.php?tracking_number=" . urlencode($search_term) . "#quote-section");
                                        exit;
                                    } else {
                                        // Normal contact message
                                        $track_success = "Your message has been received.";
                                    }
                                }
                            }
                            ?>

                            <!-- =====================================================
                                 TAB 2: TRACK & TRACE (Exact 4-field form preserved)
                                 ===================================================== -->
                            <div id="e-n-tab-content-1505065532"
                                 role="tabpanel"
                                 aria-labelledby="e-n-tab-title-1505065532"
                                 data-tab-index="2"
                                 class="elementor-element elementor-element-e4fe8a3 e-con-full e-flex rt-parallax-bg-no e-con e-child">

                                <div class="track-panel">

                                    <?php if (!empty($track_success)): ?>
                                        <div class="track-success">
                                            <?= htmlspecialchars($track_success, ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($track_error)): ?>
                                        <div class="track-error">
                                            <?= htmlspecialchars($track_error, ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                    <?php endif; ?>

                                    <form method="POST" action="about.php" class="track-contact-form">

                                        <!-- Name and Phone -->
                                        <div class="track-contact-row">
                                            <div class="track-contact-field">
                                                <input type="text" name="name" placeholder="Your name" value="<?= htmlspecialchars($track_name, ENT_QUOTES, 'UTF-8') ?>" required>
                                            </div>
                                            <div class="track-contact-field">
                                                <input type="tel" name="phone" placeholder="Phone number" value="<?= htmlspecialchars($track_phone, ENT_QUOTES, 'UTF-8') ?>" required>
                                            </div>
                                        </div>

                                        <!-- Email -->
                                        <div class="track-contact-field">
                                            <input type="email" name="email" placeholder="Your email" value="<?= htmlspecialchars($track_email, ENT_QUOTES, 'UTF-8') ?>" required>
                                        </div>

                                        <!-- Message -->
                                        <div class="track-contact-field">
                                            <textarea name="message" placeholder="Message (or paste your Tracking Number here)" required><?= htmlspecialchars($track_message, ENT_QUOTES, 'UTF-8') ?></textarea>
                                        </div>

                                        <!-- Submit Button -->
                                        <div class="track-contact-submit">
                                            <button type="submit" name="track_contact_submit">
                                                <span>Submit Form</span>
                                                <span class="track-submit-icon">
                                                    <i class="fa-solid fa-paper-plane"></i>
                                                </span>
                                            </button>
                                        </div>

                                    </form>

                                    <!-- This will display the Quote or Shipment status card if they searched for a number -->
                                    <div style="margin-top: 20px;">
                                        <?= $track_result ?>
                                    </div>

                                    <?php if (isset($_GET['tracking_number']) && !$track_result && !$not_found): ?>
                                        <!-- Fallback in case no result is found -->
                                    <?php elseif ($not_found): ?>
                                        <div class="track-error" style="margin-top: 20px;">
                                            No record found for "<strong><?= esc($search_query) ?></strong>". Please check the number and try again.
                                        </div>
                                    <?php endif; ?>

                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add this JS to auto-open the Track & Trace tab if a tracking search was made -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    // Check if the URL has a tracking number parameter
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('tracking_number')) {
        // Find the Track & Trace tab button and click it
        const trackTabButton = document.getElementById('e-n-tab-title-1505065532');
        if (trackTabButton) {
            trackTabButton.click();
        }
    }
});
</script>

			<!-- ================= COUNTERS ================= -->
			<div class="elementor-element elementor-element-62edbca e-con-full e-flex rt-parallax-bg-no e-con e-parent">
				<div class="elementor-element elementor-element-30cf741 e-flex e-con-boxed rt-parallax-bg-no e-con e-child">
					<div class="e-con-inner">
						<div class="elementor-element elementor-element-d239850 e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-a0cb6e8 elementor-invisible elementor-widget elementor-widget-rt-counter">
								<div class="elementor-widget-container">
									<div class="rt-counter-layout rt-counter-layout-2">
										<div class="rt-counter-box wow fadeIn" data-wow-delay="200ms" data-wow-duration="1200ms">
											<div class="counter-wrap">
												<div class="counter-number">
													<span class="counter" data-num="32" data-rtspeed="5000" data-rtsteps="10" data-hover="32">32</span>
													<span class="counter-unit" data-hover="K+">K+</span>
												</div>
												<p class="counter-label">Clients Worldwide</p>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="elementor-element elementor-element-6b0d403 e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-bb1f4ce elementor-invisible elementor-widget elementor-widget-rt-counter">
								<div class="elementor-widget-container">
									<div class="rt-counter-layout rt-counter-layout-2">
										<div class="rt-counter-box wow fadeIn" data-wow-delay="400ms" data-wow-duration="1200ms">
											<div class="counter-wrap">
												<div class="counter-number">
													<span class="counter" data-num="154" data-rtspeed="5000" data-rtsteps="10" data-hover="154">154</span>
													<span class="counter-unit" data-hover="+">+</span>
												</div>
												<p class="counter-label">Countries covered</p>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="elementor-element elementor-element-7759a54 e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-6c8fd94 elementor-invisible elementor-widget elementor-widget-rt-counter">
								<div class="elementor-widget-container">
									<div class="rt-counter-layout rt-counter-layout-2">
										<div class="rt-counter-box wow fadeIn" data-wow-delay="200ms" data-wow-duration="1200ms">
											<div class="counter-wrap">
												<div class="counter-number">
													<span class="counter" data-num="8845" data-rtspeed="5000" data-rtsteps="10" data-hover="8845">8845</span>
												</div>
												<p class="counter-label">Delivered packages</p>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ================= TEAM ================= -->
			<div class="elementor-element elementor-element-59dca74 e-flex e-con-boxed rt-parallax-bg-no e-con e-parent">
				<div class="e-con-inner">
					<div class="elementor-element elementor-element-5d14e28 e-con-full e-flex rt-parallax-bg-no e-con e-child">
						<div class="elementor-element elementor-element-67f8a2c e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-a6a97f3 e-flex e-con-boxed rt-parallax-bg-no e-con e-child">
								<div class="e-con-inner">
									<div class="elementor-element elementor-element-c8d60a1 elementor-invisible elementor-widget elementor-widget-rt-title">
										<div class="elementor-widget-container">
											<div class="section-title-wrapper section-title-wrapper-layout-1">
												<div class="title-inner-wrapper">
													<div class="top-sub-title-wrap wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
														<div class="top-sub-title has-animation default">
															<span class="round-subtitle-shape"></span>
															our team
														</div>
													</div>
													<div class="wow-off fadeInUp" data-wow-delay="400ms" data-wow-duration="1200ms">
														<h2 class="main-title">Everything you Need we have..</h2>
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="elementor-element elementor-element-065e8c0 e-con-full e-flex rt-parallax-bg-no e-con e-child">
							<div class="elementor-element elementor-element-8e10c45 elementor-invisible elementor-widget elementor-widget-rt-team">
								<div class="elementor-widget-container">
									<div class="rt-team-default rt-team-multi-layout-1 team-grid-layout-1">
										<div class="row g-4">
											<div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-xs-12 wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
												<div class="team-item">
													<div class="team-content-wrap">
														<div class="team-thumbs">
															<div class="post-thumbnail-wrap">
																<figure class="post-thumbnail">
																	<a class="post-thumb-link alignwide" href="#" aria-hidden="true" tabindex="-1"><img loading="lazy" width="850" height="1100" src="https://thunderboltcarriers.com/wp-content/uploads/2024/10/team-1-1.jpg" alt=""></a>
																</figure>
															</div>
														</div>
														<div class="team-content team-hover-effect">
															<div class="team-info">
																<h3 class="team-title"><a href="#">Alex Hales</a></h3>
																<div class="team-designation">Analysist</div>
															</div>
														</div>
													</div>
												</div>
											</div>
											<div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-xs-12 wow-off fadeInUp" data-wow-delay="400ms" data-wow-duration="1200ms">
												<div class="team-item">
													<div class="team-content-wrap">
														<div class="team-thumbs">
															<div class="post-thumbnail-wrap">
																<figure class="post-thumbnail">
																	<a class="post-thumb-link alignwide" href="#" aria-hidden="true" tabindex="-1"><img loading="lazy" width="850" height="1100" src="https://thunderboltcarriers.com/wp-content/uploads/2024/10/team-9-1.jpg" alt=""></a>
																</figure>
															</div>
														</div>
														<div class="team-content team-hover-effect">
															<div class="team-info">
																<h3 class="team-title"><a href="#">Smith Jack</a></h3>
																<div class="team-designation">Support</div>
															</div>
														</div>
													</div>
												</div>
											</div>
											<div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-xs-12 wow-off fadeInUp" data-wow-delay="600ms" data-wow-duration="1200ms">
												<div class="team-item">
													<div class="team-content-wrap">
														<div class="team-thumbs">
															<div class="post-thumbnail-wrap">
																<figure class="post-thumbnail">
																	<a class="post-thumb-link alignwide" href="#" aria-hidden="true" tabindex="-1"><img loading="lazy" width="850" height="1100" src="https://thunderboltcarriers.com/wp-content/uploads/2024/10/team-8-1.jpg" alt=""></a>
																</figure>
															</div>
														</div>
														<div class="team-content team-hover-effect">
															<div class="team-info">
																<h3 class="team-title"><a href="#">Hasem Kaka</a></h3>
																<div class="team-designation">Accounts</div>
															</div>
														</div>
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ================= BRAND LOGOS (Swiper) ================= -->
			<div class="elementor-element elementor-element-1d158d9 e-con-full e-flex rt-parallax-bg-no e-con e-parent">
				<div class="elementor-element elementor-element-a09a695 elementor-invisible elementor-widget elementor-widget-rt-logo-brand">
					<div class="elementor-widget-container">
						<div class="rt-logo-brand">
							<div class="rt-swiper-slider default" data-xld='{"slidesPerView":2,"loop":true,"spaceBetween":24,"slidesPerGroup":1,"centeredSlides":false,"slideToClickedSlide":true,"autoplay":{"delay":5000},"speed":1000,"breakpoints":{"0":{"slidesPerView":1},"320":{"slidesPerView":"1"},"425":{"slidesPerView":"2"},"576":{"slidesPerView":"3"},"768":{"slidesPerView":"3"},"992":{"slidesPerView":"4"},"1200":{"slidesPerView":"5"},"1600":{"slidesPerView":"7"}},"auto":true}'>
								<div class="swiper-wrapper">
									<div class="swiper-slide"><div class="logo-box gray wow-off fadeIn" data-wow-delay="200ms"><a href="#" aria-label="brand logo"><img loading="lazy" width="126" height="50" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/brand-logo-1.svg" alt=""></a></div></div>
									<div class="swiper-slide"><div class="logo-box gray wow-off fadeIn" data-wow-delay="400ms"><a href="#" aria-label="brand logo"><img loading="lazy" width="241" height="48" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/brand-logo-2.svg" alt=""></a></div></div>
									<div class="swiper-slide"><div class="logo-box gray wow-off fadeIn" data-wow-delay="600ms"><a href="#" aria-label="brand logo"><img loading="lazy" width="126" height="50" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/brand-logo-1.svg" alt=""></a></div></div>
									<div class="swiper-slide"><div class="logo-box gray wow-off fadeIn" data-wow-delay="800ms"><a href="#" aria-label="brand logo"><img loading="lazy" width="250" height="50" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/brand-logo-3.svg" alt=""></a></div></div>
									<div class="swiper-slide"><div class="logo-box gray wow-off fadeIn" data-wow-delay="1000ms"><a href="#" aria-label="brand logo"><img loading="lazy" width="120" height="50" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/brand-logo-5.svg" alt=""></a></div></div>
									<div class="swiper-slide"><div class="logo-box gray wow-off fadeIn" data-wow-delay="1200ms"><a href="#" aria-label="brand logo"><img loading="lazy" width="205" height="52" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/brand-logo-4.svg" alt=""></a></div></div>
									<div class="swiper-slide"><div class="logo-box gray wow-off fadeIn" data-wow-delay="1400ms"><a href="#" aria-label="brand logo"><img loading="lazy" width="250" height="50" src="https://thunderboltcarriers.com/wp-content/uploads/2025/01/brand-logo-3.svg" alt=""></a></div></div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ================= CTA ================= -->
			<div class="elementor-element elementor-element-9bd4c8a e-flex e-con-boxed rt-parallax-bg-no e-con e-parent">
				<div class="e-con-inner">
					<div class="elementor-element elementor-element-6c6b361 elementor-invisible elementor-widget elementor-widget-rt-title">
						<div class="elementor-widget-container">
							<div class="section-title-wrapper section-title-wrapper-layout-1">
								<div class="title-inner-wrapper">
									<div class="wow-off fadeInUp" data-wow-delay="400ms" data-wow-duration="1200ms">
										<h2 class="main-title">Have a Project in Mind?</h2>
									</div>
									<div class="description wow-off fadeInUp" data-wow-delay="600ms" data-wow-duration="1200ms"><p>As a app web crawler expert, We will help to organise.</p></div>
								</div>
							</div>
						</div>
					</div>
					<div class="elementor-element elementor-element-3798ed8 elementor-invisible elementor-widget elementor-widget-rt-button">
						<div class="elementor-widget-container">
							<div class="rt-button wow-off fadeInUp" data-wow-delay="200ms" data-wow-duration="1200ms">
								<a class="btn button-4" href="contact.php" aria-label="button link">
									<span class="button-text">Get In Touch</span>
									<span class="btn-round-shape"><i class="fa-solid fa-arrow-right"></i></span>
								</a>
							</div>
						</div>
					</div>
				</div>
			</div>

		</div><!-- .elementor-3801 -->
	</div><!-- #content -->

	<!-- ============================== FOOTER ============================== -->
	<footer class="rt-footer">
		<div class="rt-footer-container">
			<div class="rt-footer-grid">
				<div>
					<a href="index.html" class="rt-logo" style="color:#fff; font-family:'Outfit',sans-serif; font-weight:700;">Thunderboltcarriers</a>
					<p style="margin-top:18px;">At Thunderbolt Carriers, we deliver fast, reliable, and efficient transport and logistics solutions tailored to meet the demands of modern businesses.</p>
					<div class="rt-footer-social">
						<a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
						<a href="#" aria-label="Twitter"><i class="fa-brands fa-x-twitter"></i></a>
						<a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
						<a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
					</div>
				</div>
				<div>
					<h4>Company Links</h4>
					<ul>
						<li><a href="service.html">Services</a></li>
						<li><a href="contact.php">Contact Us</a></li>
						<li><a href="disclaimer.html">Disclaimer</a></li>
						<li><a href="job-application.html">Careers</a></li>
						<li><a href="privacy-policy.html">Privacy Policy</a></li>
						<li><a href="contact.php">Location</a></li>
					</ul>
				</div>
				<div>
					<h4>Company Service</h4>
					<ul>
						<li><a href="service.html">What We Do</a></li>
						<li><a href="contact.php">Request a Freight</a></li>
						<li><a href="track.php">Track &amp; Trace</a></li>
						<li><a href="air-freight.html">Air Freight</a></li>
						<li><a href="railway-transport.html">Rail Freight</a></li>
						<li><a href="ocean-transport.html">Maritime Transport</a></li>
					</ul>
				</div>
				<div>
					<h4>Say Hello!</h4>
					<ul class="rt-footer-contact">
						<li><i class="fa-solid fa-phone"></i><div><strong style="color:#fff;">Support Centre 24/7</strong><br>+1 (442) 888-6223</div></li>
						<li><i class="fa-regular fa-envelope"></i><div><strong style="color:#fff;">Get in touch with us:</strong><br><a href="mailto:info@thunderboltcarriers.com">info@thunderboltcarriers.com</a></div></li>
						<li><i class="fa-solid fa-location-dot"></i><div><strong style="color:#fff;">Address:</strong><br>USA, Canada, UK, Europe, Australia, Asia.</div></li>
					</ul>
				</div>
			</div>
			<div class="rt-footer-bottom">
				<div>© 2026 Thunderbolt Carriers. All Rights Reserved</div>

			</div>
		</div>
	</footer>

	<a href="#" class="kariez-bc-totop" id="bcTop">
		<span class="progress-wrapper"><span class="progress"></span></span>
		<i class="fa-solid fa-arrow-up" style="color: #000; font-size: 18px;"></i>
	</a>

</div><!-- #page -->

<!-- ============================== COOKIE IFRAME ============================== -->
<iframe id="cookieIframe" src="cookie.html" style="position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; border: none; z-index: 999999; display: none;"></iframe>

<!-- ============================== CHAT IFRAME ============================== -->
<iframe id="chatIframe" src="chat.html" style="position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; border: none; z-index: 999998; display: none;"></iframe>

<!-- ============================== COOKIE BUTTON ============================== -->
<div onclick="document.getElementById('cookieIframe').style.display='block';" style="position: fixed; bottom: 20px; left: 20px; z-index: 9999999; width: 50px; height: 50px; background-color: #1863dc; border-radius: 50%; display: flex; justify-content: center; align-items: center; cursor: pointer; border: 2px solid #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.2);">
	<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="24" height="24" fill="#ffffff">
		<path d="M257.5 27.6c-.8-5.4-4.9-9.8-10.3-10.6v0c-22.1-3.1-44.6 .9-64.4 11.4l-74 39.5C89.1 78.4 73.2 94.9 63.4 115L26.7 190.6c-9.8 20.1-13 42.9-9.1 64.9l14.5 82.8c3.9 22.1 14.6 42.3 30.7 57.9l60.3 58.4c16.1 15.6 36.6 25.6 58.7 28.7l83 11.7c22.1 3.1 44.6-.9 64.4-11.4l74-39.5c19.7-10.5 35.6-27 45.4-47.1l36.7-75.6c9.8-20.1 13-42.9 9.1-64.9v0c-.9-5.4-5.3-9.5-10.7-10.3l-51.5-7.2c-22.9-3.2-40-24.1-37.3-47.1l6-51.7c.6-5.5-3.3-10.4-8.8-11.2l-44.1-6.2c-22.9-3.2-40-24.1-37.3-47.1l6-51.7c.6-5.5-3.3-10.4-8.8-11.2l-51.5-7.2c-4.9-.7-9.4-3.9-11.8-8.2zM176 192a32 32 0 1 1 0 64 32 32 0 1 1 0-64zm64 96a32 32 0 1 1 0 64 32 32 0 1 1 0-64zm96-32a32 32 0 1 1 0 64 32 32 0 1 1 0-64zm-32-128a32 32 0 1 1 0 64 32 32 0 1 1 0-64z"/>
	</svg>
</div>

<!-- ============================== CHAT BUTTON ============================== -->
<div onclick="document.getElementById('chatIframe').style.display='block';" style="position: fixed; bottom: 20px; right: 20px; z-index: 9999999; width: 60px; height: 60px; background-color: #0056FF; border-radius: 50%; display: flex; justify-content: center; align-items: center; cursor: pointer; border: 2px solid #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.2);">
	<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="34" height="34" fill="#ffffff" style="margin-top: 2px;">
		<path d="M48 12H16C12.686 12 10 14.686 10 18v24c0 3.314 2.686 6 6 6h18.343l9.829 9.829c.63.63 1.707.184 1.707-.707V48H48c3.314 0 6-2.686 6-6V18c0-3.314-2.686-6-6-6zM38 38H26c-1.1 0-2-.9-2-2s.9-2 2-2h12c1.1 0 2 .9 2 2s-.9 2-2 2z"/>
	</svg>
</div>

<!-- ============================== FLOATING BUTTON MOBILE SIZES ============================== -->
<style>
	@media (max-width: 767px) {
		div[onclick*="cookieIframe"] { width: 42px !important; height: 42px !important; bottom: 15px !important; left: 15px !important; }
		div[onclick*="chatIframe"]   { width: 50px !important; height: 50px !important; bottom: 15px !important; right: 15px !important; }
		div[onclick*="chatIframe"] svg   { width: 26px !important; height: 26px !important; }
		div[onclick*="cookieIframe"] svg { width: 20px !important; height: 20px !important; }
	}
</style>

<!-- ============================== CLOSE LISTENER ============================== -->
<script>
window.addEventListener('message', function(event) {
	if (event.data && event.data.action === 'closeCookieWidget') {
		document.getElementById('cookieIframe').style.display = 'none';
	}
	if (event.data && event.data.action === 'cookiePreferencesSaved') {
		console.log('Preferences saved:', event.data.preferences);
		document.getElementById('cookieIframe').style.display = 'none';
	}
	if (event.data && event.data.action === 'closeChatWidget') {
		document.getElementById('chatIframe').style.display = 'none';
	}
});
</script>

<!-- ============================== FOOTER STYLES (BLACK FOOTER) ============================== -->
<style>
	.rt-footer { background: #0a0a0a !important; color: #aaa !important; padding: 80px 0 0; }
	.rt-footer-container { max-width: 1320px; margin: 0 auto; padding: 0 20px; }
	.rt-footer-grid { display: grid; grid-template-columns: 1.4fr 1fr 1fr 1.2fr; gap: 40px; padding-bottom: 60px; }
	.rt-footer h4 { color: #fff !important; font-size: 20px; font-weight: 600; margin: 0 0 22px; font-family: 'Outfit', sans-serif; }
	.rt-footer p { font-size: 15px; line-height: 1.8; color: #aaa !important; }
	.rt-footer ul { list-style: none; padding: 0; margin: 0; }
	.rt-footer ul li { margin-bottom: 12px; }
	.rt-footer a { text-decoration: none !important; box-shadow: none !important; }

	.rt-footer ul li a, .rt-footer-contact a, .rt-footer-bottom ul a {
		position: relative; color: #aaa !important; display: inline-block; padding-bottom: 3px; transition: color .3s ease; font-size: 15px;
	}
	.rt-footer ul li a::after, .rt-footer-contact a::after, .rt-footer-bottom ul a::after {
		content: ""; position: absolute; left: 0; bottom: 0; width: 100%; height: 1px; background: #FFCC00 !important; transform: scaleX(0); transform-origin: left center; transition: transform .35s ease;
	}
	.rt-footer ul li a:hover, .rt-footer ul li a:focus, .rt-footer-contact a:hover, .rt-footer-contact a:focus, .rt-footer-bottom ul a:hover, .rt-footer-bottom ul a:focus { color: #FFCC00 !important; }

	.rt-footer ul li a:hover::after, .rt-footer ul li a:focus::after, .rt-footer-contact a:hover::after, .rt-footer-contact a:focus::after, .rt-footer-bottom ul a:hover::after, .rt-footer-bottom ul a:focus::after { transform: scaleX(1); }

	.rt-footer-social { display: flex; gap: 14px; margin-top: 22px; }
	.rt-footer-social a { width: 40px; height: 40px; border-radius: 50%; background: #1c1c1c; display: flex; align-items: center; justify-content: center; color: #aaa; text-decoration: none !important; transition: 0.3s; }
	.rt-footer-social a:hover { background: #FFCC00; color: #000; }

	.rt-footer-contact li { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 18px; color: #aaa; font-size: 15px; }
	.rt-footer-contact i { color: #FFCC00 !important; margin-top: 5px; }

	.rt-footer-bottom { border-top: 1px solid #1e1e1e; padding: 25px 0; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 15px; font-size: 14px; color: #aaa; }
	.rt-footer-bottom ul { display: flex; gap: 24px; list-style: none; padding: 0; margin: 0; }

	@media (max-width: 991px) { .rt-footer-grid { grid-template-columns: repeat(2,1fr); gap: 34px; } .rt-footer { padding-top: 60px; } }
	@media (max-width: 767px) {
		.rt-footer-grid { grid-template-columns: 1fr; gap: 30px; padding-bottom: 40px; }
		.rt-footer h4 { font-size: 18px; margin-bottom: 16px; }
		.rt-footer-bottom { flex-direction: column; text-align: center; align-items: center; }
		.rt-footer-bottom ul { gap: 16px; flex-wrap: wrap; justify-content: center; }
		.kariez-breadcrumb-wrapper { padding-top: 110px !important; padding-bottom: 60px !important; }
		.kariez-breadcrumb-wrapper .entry-title { font-size: 30px !important; }
	}
</style>

<!-- ============================== SCRIPTS ============================== -->
<script>var kariezObj={"rtl":"ltr","ajaxURL":"","kariezNonce":""};</script>

<script src="https://thunderboltcarriers.com/wp-includes/js/jquery/jquery.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/waypoints.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/counterup.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/appear.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/parallax-scroll.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/ele-parallax.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/headroom.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/isotope.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/imagesloaded.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/magnific-popup.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/wow.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/swiper.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/scripts.js"></script>

<!-- ============================== INIT SCRIPTS ============================== -->
<script>
(function(){
	function initHeadroom(){
		if (typeof Headroom === 'undefined'){
			if (!initHeadroom.tries) initHeadroom.tries = 0;
			if (initHeadroom.tries++ < 20) return setTimeout(initHeadroom, 150);
			return;
		}
		var headerEl = document.querySelector('.site-header');
		if (!headerEl) return;
		new Headroom(headerEl, {
			offset: 80,
			tolerance: { up: 5, down: 5 },
			classes: { initial:'headroom', pinned:'headroom--pinned', unpinned:'headroom--unpinned', top:'headroom--top', notTop:'headroom--not-top' }
		}).init();
	}

	function initOffcanvas(){
		var drawer = document.querySelector('.kariez-offcanvas-drawer');
		var overlay = document.querySelector('.kariez-body-overlay');
		var triggers = document.querySelectorAll('.trigger-off-canvas');
		triggers.forEach(function(t){
			t.addEventListener('click', function(e){
				e.preventDefault();
				if (drawer) drawer.classList.toggle('active');
				if (overlay) overlay.classList.toggle('active');
			});
		});
	}

	function initBackToTop(){
		var top = document.getElementById('bcTop');
		if (!top) return;
		top.addEventListener('click', function(e){
			e.preventDefault();
			window.scrollTo({top:0, behavior:'smooth'});
		});
	}

	function initProgressBars(){
		var bars = document.querySelectorAll('.rt-progress-bar .skill-per');
		if (!bars.length) return;
		bars.forEach(function(b){ b.style.width = '0%'; b.style.transition = 'width 1.5s ease-in-out'; });
		var observer = new IntersectionObserver(function(entries){
			entries.forEach(function(entry){
				if (entry.isIntersecting){
					var bar = entry.target;
					bar.style.width = (bar.getAttribute('data-per') || 0) + '%';
					observer.unobserve(bar);
				}
			});
		}, { threshold: 0.5 });
		bars.forEach(function(b){ observer.observe(b); });
	}

	function initCustomProgressBars(){
		var bars = document.querySelectorAll('.custom-skill-per');
		if (!bars.length) return;
		var observer = new IntersectionObserver(function(entries){
			entries.forEach(function(entry){
				if (entry.isIntersecting){
					var bar = entry.target;
					bar.style.width = (bar.getAttribute('data-per') || 0) + '%';
					observer.unobserve(bar);
				}
			});
		}, { threshold: 0.5 });
		bars.forEach(function(b){ observer.observe(b); });
	}

	function initCounters(){
		var counters = document.querySelectorAll('.counter[data-num]');
		if (!counters.length) return;
		var observer = new IntersectionObserver(function(entries){
			entries.forEach(function(entry){
				if (!entry.isIntersecting) return;
				var el = entry.target;
				var target = parseInt(el.getAttribute('data-num'), 10) || 0;
				var speed  = parseInt(el.getAttribute('data-rtspeed'), 10) || 2000;
				var start  = 0;
				var startTime = null;
				function step(ts){
					if (!startTime) startTime = ts;
					var progress = Math.min((ts - startTime) / speed, 1);
					el.textContent = Math.floor(progress * (target - start) + start);
					if (progress < 1) requestAnimationFrame(step);
					else el.textContent = target;
				}
				requestAnimationFrame(step);
				observer.unobserve(el);
			});
		}, { threshold: 0.5 });
		counters.forEach(function(c){ observer.observe(c); });
	}

	function initTabs(){
		var tabWrap = document.querySelector('.e-n-tabs');
		if (!tabWrap) return;
		var titles   = tabWrap.querySelectorAll('.e-n-tab-title');
		var contents = tabWrap.querySelectorAll('.e-n-tabs-content > [role="tabpanel"]');
		titles.forEach(function(btn){
			btn.addEventListener('click', function(){
				var idx = this.getAttribute('data-tab-index');
				titles.forEach(function(t){
					var on = t.getAttribute('data-tab-index') === idx;
					t.setAttribute('aria-selected', on ? 'true' : 'false');
					t.classList.toggle('e-active', on);
				});
				contents.forEach(function(c){
					c.classList.toggle('e-active', c.getAttribute('data-tab-index') === idx);
				});
			});
		});
	}

	function initLogoSlider(){
		var el = document.querySelector('.rt-logo-brand .rt-swiper-slider');
		if (!el || typeof Swiper === 'undefined') return;
		var cfg = {};
		try { cfg = JSON.parse(el.getAttribute('data-xld') || '{}'); } catch(e) {}
		new Swiper(el, cfg);
	}

	/* After a tracking search (GET reload), open the Track & Trace tab and scroll to it */
	function openTrackTabIfSearched(){
		<?php if ($search_query !== ''): ?>
		var trackTab = document.querySelector('.e-n-tab-title[data-tab-index="2"]');
		if (trackTab) {
			trackTab.click();
			setTimeout(function(){
				var sec = document.getElementById('quote-section');
				if (sec) sec.scrollIntoView({behavior:'smooth', block:'start'});
			}, 400);
		}
		<?php endif; ?>
	}

	function boot(){
		initHeadroom();
		initOffcanvas();
		initBackToTop();
		initProgressBars();
		initCustomProgressBars();
		initCounters();
		initTabs();
		openTrackTabIfSearched();
		initLogoSlider();
		/* initForms() removed: forms now submit to PHP */
	}
	if (document.readyState === 'loading'){ document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();

<script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>

</body>
</html>