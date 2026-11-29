<?php
// ============================================================
// PHP LOGIC FOR TRACKING (Quote vs Shipment)
// ============================================================
require_once 'db.php';
require_once __DIR__ . '/config/mail.php';

$search_query = '';
$result_html = '';
$not_found = false;

// Support both ?ref= and ?tracking_number=
$raw_query = $_GET['ref'] ?? $_GET['tracking_number'] ?? '';
if (!empty(trim($raw_query))) {
    $search_query = strtoupper(trim($raw_query));

    // ============================================================
    // CASE 1: TRACKING A QUOTE (QT-...)
    // ============================================================
    if (strpos($search_query, 'QT-') === 0) {
        $stmt = $conn->prepare("SELECT * FROM quotes WHERE quote_ref = ?");
        $stmt->bind_param("s", $search_query);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $quote = $result->fetch_assoc();

            // Status styling
            $status_color = '#856404'; $status_bg = '#FFF3CD'; // New / Default
            if ($quote['status'] === 'Quoted')   { $status_color = '#084298'; $status_bg = '#CFE2FF'; }
            if ($quote['status'] === 'Accepted') { $status_color = '#0f5132'; $status_bg = '#D1E7DD'; }
            if ($quote['status'] === 'Rejected') { $status_color = '#b00020'; $status_bg = '#FFE0E0'; }

            // Build the Quote Card
            $result_html = "
            <div style='background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); margin-top: 30px;'>
                <div style='display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px;'>
                    <div>
                        <span style='font-size: 12px; text-transform: uppercase; letter-spacing: 1px; color: #888;'>Quotation Reference</span>
                        <h3 style='margin: 5px 0 0 0; font-family: Outfit, sans-serif; font-size: 28px; color: #000;'>{$quote['quote_ref']}</h3>
                    </div>
                    <div style='display: inline-block; padding: 6px 16px; border-radius: 20px; font-weight: bold; font-size: 14px; background: {$status_bg}; color: {$status_color};'>
                        {$quote['status']}
                    </div>
                </div>

                <hr style='border: 0; border-top: 1px solid #eee; margin: 25px 0;'>

                <div style='display: grid; grid-template-columns: 1fr 1fr; gap: 20px;'>
                    <div>
                        <span style='font-size: 12px; text-transform: uppercase; color: #888;'>Customer</span>
                        <p style='margin: 5px 0 0 0; font-weight: 600; font-size: 16px;'>{$quote['customer_name']}</p>
                    </div>
                    <div>
                        <span style='font-size: 12px; text-transform: uppercase; color: #888;'>Route</span>
                        <p style='margin: 5px 0 0 0; font-weight: 600; font-size: 16px;'>{$quote['origin_city']} &rarr; {$quote['destination_city']}</p>
                    </div>
                </div>";

            // Show Price, Note, Delivery only if Quoted or Accepted
            if ($quote['status'] === 'Quoted' || $quote['status'] === 'Accepted') {
                $currency = !empty($quote['currency']) ? $quote['currency'] : '$';
                $price = !empty($quote['quoted_price']) ? $quote['quoted_price'] : 'TBD';
                $delivery = !empty($quote['estimated_delivery']) ? $quote['estimated_delivery'] : 'As specified by the administrator';
                $note = !empty($quote['admin_note']) ? $quote['admin_note'] : 'No additional notes.';

                $result_html .= "
                <div style='background: #f9f9f9; padding: 25px; border-radius: 8px; margin-top: 25px; border-left: 4px solid #FFCC00;'>
                    <div style='display: grid; grid-template-columns: 1fr 1fr; gap: 20px;'>
                        <div>
                            <span style='font-size: 12px; text-transform: uppercase; color: #888;'>Quoted Shipping Price</span>
                            <p style='margin: 5px 0 0 0; font-size: 24px; font-weight: 700; color: #000;'>{$currency}{$price}</p>
                        </div>
                        <div>
                            <span style='font-size: 12px; text-transform: uppercase; color: #888;'>Estimated Delivery</span>
                            <p style='margin: 5px 0 0 0; font-size: 16px; font-weight: 600; color: #000;'>{$delivery}</p>
                        </div>
                    </div>
                    <div style='margin-top: 20px;'>
                        <span style='font-size: 12px; text-transform: uppercase; color: #888;'>Administrator's Note</span>
                        <p style='margin: 5px 0 0 0; font-size: 15px; color: #555; line-height: 1.6;'>{$note}</p>
                    </div>
                </div>";
            }

            // Rejected message
            if ($quote['status'] === 'Rejected') {
                $result_html .= "
                <div style='background: #FFE0E0; padding: 20px; border-radius: 8px; margin-top: 25px; color: #b00020; border-left: 4px solid #b00020;'>
                    <p style='margin: 0; font-weight: 600;'>This quotation request has been declined.</p>
                    <p style='margin: 5px 0 0 0; font-size: 14px;'>Please contact our support team for further assistance.</p>
                </div>";
            }

            // Accepted: Show Consignment Tracking Link
            if ($quote['status'] === 'Accepted' && !empty($quote['consignment_tracking'])) {
                $result_html .= "
                <div style='background: #D1E7DD; padding: 20px; border-radius: 8px; margin-top: 25px; color: #0f5132; border-left: 4px solid #0f5132;'>
                    <p style='margin: 0 0 10px 0; font-weight: bold;'><i class='fa-solid fa-circle-check'></i> Your shipment has been confirmed!</p>
                    <p style='margin: 0;'>Tracking Number: <strong style='font-size: 20px; color: #000;'>{$quote['consignment_tracking']}</strong></p>
                    <a href='track.php?tracking_number={$quote['consignment_tracking']}' style='display: inline-block; margin-top: 15px; background: #000; color: #fff; padding: 10px 25px; text-decoration: none; border-radius: 6px; font-weight: 600;'>
                        Track Shipment Now <i class='fa-solid fa-arrow-right' style='margin-left: 5px;'></i>
                    </a>
                </div>";
            }

            $result_html .= "
                <p style='margin-top: 25px; font-size: 12px; color: #aaa; text-align: center;'>Illustrative quotation, not a real customer record.</p>
            </div>";
        } else {
            $not_found = true;
        }
        $stmt->close();
    } 
    // ============================================================
    // CASE 2: TRACKING A SHIPMENT (TRK-... or TB-...)
    // ============================================================
    else {
        $stmt = $conn->prepare("SELECT * FROM consignments WHERE tracking_number = ?");
        $stmt->bind_param("s", $search_query);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $shipment = $result->fetch_assoc();
            
            // Fetch timeline updates
            $timeline = $conn->prepare("SELECT * FROM consignment_updates WHERE tracking_number = ? ORDER BY update_time DESC");
            $timeline->bind_param("s", $search_query);
            $timeline->execute();
            $updates = $timeline->get_result();

            $result_html = "
            <div style='background: #fff; padding: 30px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); margin-top: 30px;'>
                <div style='display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px;'>
                    <div>
                        <span style='font-size: 12px; text-transform: uppercase; letter-spacing: 1px; color: #888;'>Tracking Number</span>
                        <h3 style='margin: 5px 0 0 0; font-family: Outfit, sans-serif; font-size: 28px; color: #000;'>{$shipment['tracking_number']}</h3>
                    </div>
                    <div style='background: #FFCC00; color: #000; padding: 6px 16px; border-radius: 20px; font-weight: bold; font-size: 14px;'>
                        {$shipment['status']}
                    </div>
                </div>

                <div style='display: grid; grid-template-columns: 1fr 1fr; gap: 15px; background: #f9f9f9; padding: 20px; border-radius: 8px; margin: 25px 0;'>
                    <div><strong>Sender:</strong><br>{$shipment['sender_name']}</div>
                    <div><strong>Receiver:</strong><br>{$shipment['receiver_name']}</div>
                    <div><strong>Origin:</strong><br>{$shipment['origin']}</div>
                    <div><strong>Destination:</strong><br>{$shipment['destination']}</div>
                    <div><strong>Weight:</strong><br>{$shipment['weight']}</div>
                    <div><strong>Est. Delivery:</strong><br>{$shipment['estimated_delivery']}</div>
                </div>
                
                <h4 style='margin-top: 0;'>Shipment Timeline</h4>
                <ul style='list-style: none; padding: 0; margin-top: 15px;'>";

            if ($updates->num_rows > 0) {
                while ($row = $updates->fetch_assoc()) {
                    $date = date('M d, Y - H:i', strtotime($row['update_time']));
                    $result_html .= "
                    <li style='border-left: 3px solid #FFCC00; padding-left: 15px; margin-bottom: 20px; position: relative;'>
                        <div style='font-size: 12px; color: #888; margin-bottom: 5px;'>{$date}</div>
                        <div style='font-weight: bold; color: #000;'>{$row['status_text']}</div>
                        <div style='color: #555;'><i class='fa-solid fa-location-dot' style='color: #FFCC00;'></i> {$row['location']}</div>
                    </li>";
                }
            } else {
                $result_html .= "<li>No updates yet. Please check back later.</li>";
            }

            $result_html .= "</ul></div>";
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
	<title>Track Consignment - Thunderboltcarriers</title>
	<meta name="robots" content="index, follow" />

	<!-- =========================================================
	     1. FONTS
	     ========================================================= -->
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=DM+Sans:100,200,300,400,500,600,700,800,900|Outfit:100,200,300,400,500,600,700,800,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Kumbh+Sans:100,200,300,400,500,600,700,800,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto+Slab:100,300,400,500,700,900&display=swap" />
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">

	<!-- =========================================================
	     2. THEME CSS & PLUGINS
	     ========================================================= -->
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/base-desktop.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/base-mobile.css" media="(max-width:767px)">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/frontend.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/lib/eicons/css/elementor-icons.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/widget-icon-box.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/style.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-12374.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-6589.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/swiper.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/animate.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/magnific-popup.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/wpcargo/assets/css/fontawesome.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/wpcargo/assets/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/cookieadmin/assets/css/consent.css">
	
	<!-- Fluent Forms & Chatway -->
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluent-forms-public.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluentform-public-default.css">
	<link rel="stylesheet" href="https://cdn.chatway.app/assets/css/fonts.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

	<!-- =========================================================
	     3. SITE CSS (Variables, Header, Form, Sidebar, Footer)
	     ========================================================= -->
	<style>
		/* ---------- 3.1 Design tokens ---------- */
		:root{
			--rt-primary-color:#FFCC00;
			--rt-secondary-color:#FFFCEE;
			--rt-body-color:#484848;
			--rt-title-color:#000000;
			--rt-container-width:1320px;
		}
		body{font-family:'DM Sans',sans-serif;font-size:16px;line-height:30px;color:#484848;}
		h1,h2,h3,h4,h5,h6{font-family:'Outfit',sans-serif;font-weight:700;color:#000;}
		
		/* Header fixes */
		.site-header{font-family:'DM Sans',sans-serif;}
		.kariez-navigation ul li a{font-size:16px;line-height:22px;font-weight:600;}

		/* ---------- 3.2 Headroom ---------- */
		.site-header{position:fixed !important;top:0;left:0;width:100%;z-index:999;background:transparent !important;transition:transform .35s ease,background-color .3s ease,box-shadow .3s ease;}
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

		.kariez-breadcrumb-wrapper{padding-top:140px !important;padding-bottom:90px !important;}


		/* ---------- 3.4 Track Form ---------- */
		.wpcargo-track { margin-bottom: 50px; }
		.track_form_table { width: 100%; border-collapse: collapse; }
		.track_form_table th { padding-bottom: 20px; text-align: left; }
		.track_form_table th h4 { font-size: 22px; font-weight: 600; margin: 0; color: #000; }
		.track_form_table td { padding-bottom: 15px; }
		
		.input_track_num {
			width: 100%; padding: 16px 20px; border: 1px solid #ddd; border-radius: 6px;
			font-size: 16px; background: #fff; outline: none; transition: border-color 0.3s;
		}
		.input_track_num:focus { border-color: var(--rt-primary-color); }
		
		.wpcargo-btn-primary {
			background: var(--rt-primary-color); color: #000; border: none;
			padding: 16px 30px; font-size: 16px; font-weight: 700; border-radius: 6px;
			cursor: pointer; transition: background 0.3s, color 0.3s; width: 100%;
			text-transform: uppercase; letter-spacing: 0.5px;
		}
		.wpcargo-btn-primary:hover { background: #000; color: #fff; }
		
		.track_form_table tr:last-child td h4 { font-size: 15px; color: #888; font-weight: 400; margin-top: 10px; }

		/* ---------- 3.5 Sidebar (Categories/Archives) ---------- */
		.kariez-widget-area h2 {
			font-size: 22px; font-weight: 600; margin-bottom: 20px; margin-top: 30px; color: #000;
		}
		.kariez-widget-area ul { list-style: none; padding: 0; margin: 0 0 30px 0; }
		.kariez-widget-area ul li { padding: 12px 0; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; }
		
		.kariez-widget-area ul li a { 
			color: #666; font-size: 15px; text-decoration: none; 
			position: relative; display: inline-block; padding-bottom: 3px;
			transition: color 0.3s ease; flex-grow: 1;
		}
		.kariez-widget-area ul li a::after {
			content: ""; position: absolute; left: 0; bottom: 0; width: 100%; height: 1px;
			background: #000; transform: scaleX(0); transform-origin: left center;
			transition: transform 0.35s ease;
		}
		.kariez-widget-area ul li a:hover { color: #000 !important; }
		.kariez-widget-area ul li a:hover::after { transform: scaleX(1); }
		
		.kariez-widget-area ul li .list-arrow i {
			color: #999; font-size: 12px; transition: color 0.3s;
			margin-left: 10px;
		}
		.kariez-widget-area ul li:hover .list-arrow i { color: #000; }

		/* ---------- 3.6 Responsive Layout ---------- */
		.content-row { display: flex; flex-wrap: wrap; margin: 0 -15px; }
		.col-main { flex: 0 0 66.66%; max-width: 66.66%; padding: 0 15px; }
		.col-side { flex: 0 0 33.33%; max-width: 33.33%; padding: 0 15px; }
		
		@media (max-width: 991px) {
			.col-main, .col-side { flex: 0 0 100%; max-width: 100%; margin-bottom: 40px; }
			.track_form_table, .track_form_table tbody, .track_form_table tr, .track_form_table td { display: block; width: 100%; }
			.track_form_table td { padding: 0 0 15px 0; }
			.wpcargo-btn-primary { margin-top: 10px; }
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

		/* =========================================================
		   4. FOOTER (Dark Theme — Exact Copy)
		   ========================================================= */
		.rt-footer{
			background:#0a0a0a;
			color:#aaa;
			padding:80px 0 0;
		}
		.rt-footer-container{
			max-width:1320px;
			margin:0 auto;
			padding:0 20px;
		}
		.rt-footer-grid{
			display:grid;
			grid-template-columns:1.4fr 1fr 1fr 1.2fr;
			gap:40px;
			padding-bottom:60px;
		}
		.rt-footer h4{
			color:#fff;
			font-size:20px;
			font-weight:600;
			margin:0 0 22px;
			font-family:'Outfit',sans-serif;
		}
		.rt-footer p{
			font-size:15px;
			line-height:1.8;
			color:#aaa;
		}
		.rt-footer ul{
			list-style:none;
			padding:0;
			margin:0;
		}
		.rt-footer ul li{ margin-bottom:12px; }

		.rt-footer a{
			text-decoration:none !important;
			box-shadow:none !important;
		}
		.rt-footer ul li a,
		.rt-footer-contact a,
		.rt-footer-bottom ul a{
			position:relative;
			color:#aaa;
			display:inline-block;
			padding-bottom:3px;
			transition:color .3s ease;
		}
		.rt-footer ul li a{ font-size:15px; }
		.rt-footer ul li a::after,
		.rt-footer-contact a::after,
		.rt-footer-bottom ul a::after{
			content:"";
			position:absolute;
			left:0;
			bottom:0;
			width:100%;
			height:1px;
			background:#FFCC00;
			transform:scaleX(0);
			transform-origin:left center;
			transition:transform .35s ease;
		}
		.rt-footer ul li a:hover,
		.rt-footer ul li a:focus,
		.rt-footer-contact a:hover,
		.rt-footer-contact a:focus,
		.rt-footer-bottom ul a:hover,
		.rt-footer-bottom ul a:focus{
			color:#FFCC00 !important;
		}
		.rt-footer ul li a:hover::after,
		.rt-footer ul li a:focus::after,
		.rt-footer-contact a:hover::after,
		.rt-footer-contact a:focus::after,
		.rt-footer-bottom ul a:hover::after,
		.rt-footer-bottom ul a:focus::after{
			transform:scaleX(1);
		}

		.rt-footer-social{
			display:flex;
			gap:14px;
			margin-top:22px;
		}
		.rt-footer-social a{
			width:40px;
			height:40px;
			border-radius:50%;
			background:#1c1c1c;
			display:flex;
			align-items:center;
			justify-content:center;
			color:#aaa;
			text-decoration:none !important;
			transition:0.3s;
		}
		.rt-footer-social a:hover{
			background:#FFCC00;
			color:#000;
		}
		.rt-footer-contact li{
			display:flex;
			gap:12px;
			align-items:flex-start;
			margin-bottom:18px;
			color:#aaa;
			font-size:15px;
		}
		.rt-footer-contact i{
			color:#FFCC00;
			margin-top:5px;
		}

		.rt-footer-bottom{
			border-top:1px solid #1e1e1e;
			padding:25px 0;
			display:flex;
			flex-wrap:wrap;
			justify-content:space-between;
			gap:15px;
			font-size:14px;
		}
		.rt-footer-bottom ul{
			display:flex;
			gap:24px;
			list-style:none;
			padding:0;
			margin:0;
		}

		@media (max-width: 991px){
			.rt-footer-grid{
				grid-template-columns:repeat(2,1fr);
				gap:34px;
			}
			.rt-footer{ padding-top:60px; }
		}

		@media (max-width: 767px){
			.rt-footer-grid{
				grid-template-columns:1fr;
				gap:30px;
				padding-bottom:40px;
			}
			.rt-footer h4{
				font-size:18px;
				margin-bottom:16px;
			}
			.rt-footer-bottom{
				flex-direction:column;
				text-align:center;
				align-items:center;
			}
			.rt-footer-bottom ul{
				gap:16px;
				flex-wrap:wrap;
				justify-content:center;
			}
			.kariez-breadcrumb-wrapper { padding-top: 110px !important; padding-bottom: 60px !important; }
			.kariez-breadcrumb-wrapper .entry-title { font-size: 30px !important; }
		}
	</style>
</head>

<body class="wp-singular page-template-default page page-id-12903 wp-theme-kariez kariez-header-1 kariez-footer-1 has-trheader tr-header-light has-menu-shadow has-banner has-top-bar layout-right-sidebar has-sticky-header elementor-default elementor-kit-12374">

<!-- preloader -->
<div id="preloader"><img width="200" height="200" src="https://thunderboltcarriers.com/wp-content/uploads/2024/12/preloader.gif" alt=""></div>
<div class="rt-focus"></div>

<div id="page" class="site">

	<!-- ============================== HEADER ============================== -->
	<header id="masthead" class="site-header headroom" role="banner">
		<div class="main-header-section">
			<div class="header-container rt-container">
				<div class="row navigation-menu-wrap align-middle m-0">
					<div class="site-branding">
						<span class="site-title"><a href="index.html" rel="home" aria-label="site logo">Thunderboltcarriers</a></span>
					</div>
					<nav class="kariez-navigation pl-15 pr-15 justify-content-center" role="navigation">
						<div class="menu-main-menu-container">
							<ul class="kariez-navbar">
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
								<li class="menu-item"><a href="about.php">About Us</a></li>
								<li class="menu-item current-menu-item"><a href="track.php">Track Consignment</a></li>
								<li class="menu-item"><a href="contact.php">Contact</a></li>
							</ul>
						</div>
					</nav>
					<div class="menu-icon-wrapper ml-auto">
						<ul class="menu-icon-action">
							<li style="display:flex; align-items:center;">
								<div id="google_translate_element"></div>
							</li>
							<li class="ham-burger mobile-hamburg">
								<button type="button" class="menu-bar trigger-off-canvas" aria-label="hamburger menu">
									<i class="fa-solid fa-bars"></i>
								</button>
							</li>
							<li class="rt-phone-2">
								<a class="phone-box" href="tel:+16788563229" aria-label="phone number">
									<div class="phone-icon"><i class="fa-solid fa-phone"></i></div>
									<div class="content">
										<span class="phone-label">Have Any Questions?</span>
										<span class="phone-number">+1 (442) 888-6223</span>
									</div>
								</a>
							</li>
						</ul>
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
					<li class="menu-item"><a href="about.html">About Us</a></li>
					<li class="menu-item current-menu-item"><a href="track.php">Track Consignment</a></li>
					<li class="menu-item"><a href="contact.html">Contact</a></li>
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
				<h1 class="entry-title">Track Consignment</h1>
				<div class="breadcrumb-area">
					<div class="entry-breadcrumb">
						<span><a href="index.html" class="home"><span>Thunderboltcarriers</span></a></span>
						<span class="dvdr"></span>
						<span><span class="post post-page current-item">Track Consignment</span></span>
					</div>
				</div>
			</div>
		</div>

		<!-- ============================== MAIN CONTENT ============================== -->
		<div id="primary" class="content-area" style="padding: 80px 0;">
			<div class="container">
				<div class="content-row">
					
					<!-- Left Column: Tracking Form -->
					<div class="col-main">
						<main id="main" class="site-main" role="main">
							<article id="post-12903" class="post-12903 page type-page status-publish hentry">
								<div class="entry-content">
									<div class="wpcargo-track wpcargo">
										<form method="GET" action="track.php">
											<table id="wpcargo-track-table" class="track_form_table">
												<tr class="track_form_tr">
													<th class="track_form_th" colspan="2"><h4>Enter the Consignment No.</h4></th>
												</tr>
												<tr class="track_form_tr">
													<td class="track_form_td">
                                                        <input class="input_track_num" type="text" name="tracking_number" value="<?= htmlspecialchars($search_query) ?>" autocomplete="off" placeholder="Enter Tracking Number (e.g. TRK-123 or QT-2026-XXXX)" required>
                                                    </td>
													<td class="track_form_td submit-track">
                                                        <input id="submit_wpcargo" class="wpcargo-btn wpcargo-btn-primary" type="submit" value="TRACK RESULT">
                                                    </td>
												</tr>
												<tr class="track_form_tr">
													<td class="track_form_td" colspan="2"><h4>Ex: TRK-8921-A</h4></td>
												</tr>
											</table>
										</form>

                                        <!-- RESULTS OUTPUT HERE -->
                                        <?php if ($not_found): ?>
                                            <div style="background: #ffe0e0; color: #b00020; padding: 20px; border-radius: 8px; border-left: 4px solid #b00020; margin-top: 30px; text-align: center;">
                                                <i class="fa-solid fa-circle-exclamation" style="font-size: 24px; margin-bottom: 10px;"></i>
                                                <h3 style="margin: 0; font-size: 20px;">Not Found</h3>
                                                <p style="margin: 5px 0 0 0;">We could not find any record for "<strong><?= htmlspecialchars($search_query) ?></strong>". Please check the number and try again.</p>
                                            </div>
                                        <?php endif; ?>

                                        <?= $result_html ?>
									</div>
								</div>
							</article>
						</main>
					</div>

					<!-- Right Column: Sidebar -->
					<div class="col-side">
						<aside id="sidebar" class="kariez-widget-area sidebar-sticky" role="complementary">
							<section id="block-5" class="widget rt-single-sidebar widget_block">
								<div class="wp-block-group">
									<h2 class="wp-block-heading">Archives</h2>
									<ul class="wp-block-archives-list">
										<li><a href="#">January 2025</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
										<li><a href="#">December 2024</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
										<li><a href="#">October 2024</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
									</ul>
								</div>
							</section>
							<section id="block-6" class="widget rt-single-sidebar widget_block">
								<div class="wp-block-group">
									<h2 class="wp-block-heading">Categories</h2>
									<ul class="wp-block-categories-list">
										<li class="cat-item"><a href="#">Airways</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
										<li class="cat-item"><a href="#">Cargo</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
										<li class="cat-item"><a href="#">Check</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
										<li class="cat-item"><a href="#">Commercial</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
										<li class="cat-item"><a href="#">Packaging</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
										<li class="cat-item"><a href="#">Track</a> <span class="list-arrow"><i class="fa-solid fa-arrow-right"></i></span></li>
									</ul>
								</div>
							</section>
						</aside>
					</div>
				</div>
			</div>
		</div>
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
						<li><a href="contact.html">Contact Us</a></li>
						<li><a href="disclaimer.html">Disclaimer</a></li>
						<li><a href="job-application.html">Careers</a></li>
						<li><a href="privacy-policy.html">Privacy Policy</a></li>
						<li><a href="contact.html">Location</a></li>
					</ul>
				</div>
				<div>
					<h4>Company Service</h4>
					<ul>
						<li><a href="service.html">What We Do</a></li>
						<li><a href="request-freight.html">Request a Freight</a></li>
						<li><a href="track.php">Track &amp; Trace</a></li>
						<li><a href="air-freight.html">Air Freight</a></li>
						<li><a href="rail-freight.html">Rail Freight</a></li>
						<li><a href="maritime-transport.html">Maritime Transport</a></li>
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

	function boot(){
		initHeadroom();
		initOffcanvas();
		initBackToTop();
	}
	if (document.readyState === 'loading'){ document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
</script>


</body>
</html>