
<?php

// Load the email configuration and PHPMailer functions.
require_once __DIR__ . '/config/mail.php';

// Store form feedback.
$success_message = '';
$error_message = '';

// Process contact form submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_submit'])) {

    // Collect and sanitize visitor information.
    $name    = trim($_POST['first_name'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $message = trim($_POST['message'] ?? '');

    // Validate required fields.
    if ($name === '' || $email === '' || $message === '') {

        $error_message = 'Please complete all required fields.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error_message = 'Please enter a valid email address.';

    } elseif (strlen($message) > 5000) {

        $error_message = 'Your message is too long. Please keep it under 5000 characters.';

    } else {

        try {

            // Send the visitor's message to the administrator.
            sendContactMessage([
                'name'    => $name,
                'phone'   => $phone,
                'email'   => $email,
                'message' => $message
            ]);

            $success_message = 'Thank you! Your message has been sent successfully.';

        } catch (Throwable $e) {

            // Record the technical error without exposing it to visitors.
            error_log('Contact form email error: ' . $e->getMessage());

            $error_message = 'Sorry, your message could not be sent. Please try again later.';
        }
    }
}

?>


<!DOCTYPE html>
<html lang="en-US">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Contact - Thunderboltcarriers</title>
	<meta name="description" content="Contact Info! Here is how you can reach easily. info@thunderboltcarriers.com USA, Canada, Europe, UK, Australia, Asia. +1 (442) 888-6223">
	<link rel="icon" href="https://thunderboltcarriers.com/wp-content/uploads/2026/08/cropped-Designer-32x32.png" sizes="32x32">

	<!-- =========================================================
	     1. FONTS
	     ========================================================= -->
	<link rel="stylesheet" href="assets/fonts/fonts.css">
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=DM+Sans:100,200,300,400,500,600,700,800,900|Outfit:100,200,300,400,500,600,700,800,900&display=swap">
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Kumbh+Sans:100,200,300,400,500,600,700,800,900&display=swap">
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900&display=swap">
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">

	<!-- =========================================================
	     2. THEME CSS
	     ========================================================= -->
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/base-desktop.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/base-mobile.css" media="(max-width:767px)">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/frontend.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/lib/eicons/css/elementor-icons.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/widget-icon-box.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/elementor/assets/css/widget-google_maps.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/style.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-12374.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-25.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/uploads/elementor/css/post-6589.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/swiper.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/animate.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/css/magnific-popup.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/wpcargo/assets/css/fontawesome.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/wpcargo/assets/css/bootstrap.min.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluent-forms-public.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluentform-public-default.css">
	<link rel="stylesheet" href="https://thunderboltcarriers.com/wp-content/plugins/fluentform/assets/css/fluent-forms-elementor-widget.css">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

	<!-- =========================================================
	     3. SITE CSS
	     ========================================================= -->
	<style>
		/* ---------- 3.1 Design tokens ---------- */
		:root{
			--rt-primary-color:#FFCC00; --rt-secondary-color:#FFFCEE; --rt-tertiary-color:#ffb000;
			--rt-body-bg-color:#ffffff; --rt-body-color:#484848; --rt-border-color:#B0B0B0;
			--rt-title-color:#000000; --rt-button-color:#ffffff; --rt-button-text-color:#000000;
			--rt-meta-color:#FFCC00; --rt-meta-light:#b2c2c0;
			--rt-gray10:#f1f1f1; --rt-gray20:#edf5f4;
			--rt-body-rgb:72,72,72; --rt-title-rgb:0,0,0;
			--rt-primary-rgb:255,204,0; --rt-secondary-rgb:255,252,238; --rt-tertiary-rgb:255,176,0;
			--rt-container-width:1320px;
			--rt-body-font:'DM Sans',sans-serif; --rt-heading-font:'Outfit',sans-serif; --rt-menu-font:'DM Sans',sans-serif;
		}
		body{font-family:'DM Sans',sans-serif; font-size:16px; line-height:30px; font-weight:normal; color:#484848;}
		.site-header{font-family:'DM Sans',sans-serif;}
		.kariez-navigation ul li a{font-size:16px; line-height:22px; font-weight:600;}
		.h1,.h2,.h3,.h4,.h5,.h6,h1,h2,h3,h4,h5,h6{font-family:'Outfit',sans-serif; font-weight:700;}
		h1,.h1,h2,.h2,h3,.h3,h4,.h4,h5,.h5,h6,.h6{font-family:'Outfit',sans-serif; font-weight:100;}
		.site-branding .rt-mobile-logo{max-width:180px; max-height:40px; object-fit:contain;}
		body .main-header-section{border-bottom:none;}
		body .kariez-breadcrumb-wrapper{border-bottom:none;}


		/* ---------- 3.3 Headroom ---------- */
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

		.kariez-breadcrumb-wrapper{padding-top:140px !important;padding-bottom:90px !important;}

		/* Contact Info panel */
		.rt-contact-info .info-title { font-size: 28px; margin-bottom: 10px; color: #000; font-weight: 100; }
		.rt-contact-info .content-holder > p { margin-bottom: 25px; color: #484848; }
		.rt-contact-info .contact-list { list-style: none; padding: 0; margin: 0; }
		.rt-contact-info .contact-list li { display: flex; align-items: center; gap: 12px; margin-bottom: 15px; font-size: 16px; color: #484848; }
		.rt-contact-info .contact-list li i { color: #FFCC00; font-size: 16px; width: 18px; text-align: center; }
		.rt-contact-info .contact-list li a { color: #484848; text-decoration: none; }
		.rt-contact-info .contact-list li a:hover { color: #FFCC00; }

		/* Contact form panel */
		.rt-contact-form .fluentform-widget-title { font-size: 30px; font-weight: 100; margin-bottom: 10px; }
		.rt-contact-form .fluentform-widget-description { margin-bottom: 25px; color: #484848; }
		.rt-contact-form .ff-el-form-control { width: 100%; padding: 14px 18px; border: 1px solid #ddd; background: #fff; border-radius: 6px; font-size: 15px; font-family: 'DM Sans', sans-serif; margin-bottom: 5px; }
		.rt-contact-form .ff-el-form-control:focus { outline: none; border-color: #FFCC00; }
		.rt-contact-form .ff-el-group { margin-bottom: 18px; }
		.rt-contact-form textarea.ff-el-form-control { resize: vertical; min-height: 130px; }
		.rt-contact-form .ff-t-container { display: flex; gap: 20px; margin-bottom: 0; }
		.rt-contact-form .ff-t-cell { flex: 1; }
		.rt-contact-form .ff-btn-submit { display: inline-flex; align-items: center; gap: 10px; padding: 15px 35px; background: #000; color: #fff; border: 0; border-radius: 40px; font-weight: 600; font-size: 15px; cursor: pointer; transition: 0.3s; }
		.rt-contact-form .ff-btn-submit:hover { background: #FFCC00; color: #000; }
		.rt-contact-form .ff-btn-submit i { font-style: normal; }

		/* Contact layout padding */
		.contact-main { padding: 100px 0 60px; }
		.contact-left-col { padding-right: 40px; }
		@media (max-width: 991px) {
			.contact-main { padding: 60px 0 40px; }
			.contact-left-col { padding-right: 0; margin-bottom: 40px; }
		}

		/* Map */
		.contact-map { padding-bottom: 100px; }
		.contact-map iframe { width: 100%; height: 450px; border: 0; display: block; filter: grayscale(0.3); }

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
	</style>
</head>

<body class="wp-singular page-template page-template-elementor_header_footer page page-id-25 wp-theme-kariez kariez-header-1 kariez-footer-1 has-trheader tr-header-light has-menu-shadow has-banner has-top-bar layout-right-sidebar has-sticky-header elementor-default elementor-template-full-width elementor-kit-12374 elementor-page elementor-page-25">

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
								<li class="menu-item"><a href="about.html">About Us</a></li>
								<li class="menu-item"><a href="track.html">Track Consignment</a></li>
								<li class="menu-item current-menu-item"><a href="contact.html">Contact</a></li>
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
					<li class="menu-item"><a href="about.php">About Us</a></li>
					<li class="menu-item"><a href="track.php">Track Consignment</a></li>
					<li class="menu-item current-menu-item"><a href="contact.php">Contact</a></li>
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
				<h1 class="entry-title">Contact</h1>
				<div class="breadcrumb-area">
					<div class="entry-breadcrumb">
						<span><a href="index.html" class="home"><span>Thunderboltcarriers</span></a></span>
						<span class="dvdr"></span>
						<span><span class="post post-page current-item">Contact</span></span>
					</div>
				</div>
			</div>
		</div>

		<!-- ============================== CONTACT MAIN ============================== -->
		<div class="elementor elementor-25">
			<div class="contact-main">
				<div class="rt-container">
					<div class="row" style="display:flex; align-items:flex-start; flex-wrap:wrap;">

						<!-- LEFT: Contact Info -->
						<div class="col-lg-5 col-12 contact-left-col" style="flex:0 0 41.66%; max-width:41.66%;">
							<div class="rt-contact-info">
								<div class="content-holder">
									<h3 class="info-title">Contact Info!</h3>
									<p>Here is how you can reach easily.</p>
									<ul class="contact-list list-vertical">
										<li class="list"><i aria-hidden="true" class="fa-regular fa-envelope"></i><a href="mailto:info@thunderboltcarriers.com">info@thunderboltcarriers.com</a></li>
										<li class="list"><i aria-hidden="true" class="fa-solid fa-location-dot"></i>USA, Canada, Europe, UK, Australia, Asia.</li>
										<li class="list phone-no"><i aria-hidden="true" class="fa-solid fa-phone"></i><a href="tel:+14428886223">+1 (442) 888-6223</a></li>
									</ul>
								</div>
							</div>
						</div>

						<!-- RIGHT: Contact Form -->
						<div class="col-lg-7 col-12 rt-contact-form" style="flex:0 0 58.33%; max-width:58.33%;">
							<div class="fluentform-widget-wrapper fluentform-widget-align-default">
								<div class="fluentform-widget-heading">
									<h3 class="fluentform-widget-title">Send a Message</h3>
									<p class="fluentform-widget-description">Please fill in the form below and submit, and we shall get to you as soon as posible.</p>
								</div>
								<?php if ($success_message !== ''): ?>
  									  <div class="contact-alert contact-success" role="alert">
       								 <i class="fa-solid fa-circle-check"></i>
     								   <?= htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8') ?>
   										 	</div>
											<?php endif; ?>

											<?php if ($error_message !== ''): ?>
   											 <div class="contact-alert contact-error" role="alert">
     										  <i class="fa-solid fa-circle-exclamation"></i>
    										   <?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?>
    											</div>
												<?php endif; ?>
								
<form class="frm-fluent-form" id="contactForm" method="POST" action="">

    <div class="ff-t-container">
        <div class="ff-t-cell">
            <div class="ff-el-group">
                <input type="text" name="first_name"
                    class="ff-el-form-control"
                    placeholder="Your name"
                    value="<?= htmlspecialchars($_POST['first_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    required>
            </div>
        </div>

        <div class="ff-t-cell">
            <div class="ff-el-group">
                <input type="tel" name="phone"
                    class="ff-el-form-control"
                    placeholder="Phone number"
                    value="<?= htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            </div>
        </div>
    </div>

    <div class="ff-el-group">
        <input type="email" name="email"
            class="ff-el-form-control"
            placeholder="Your email"
            value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            required>
    </div>

    <div class="ff-el-group">
        <textarea name="message"
            class="ff-el-form-control"
            placeholder="Message"
            rows="4"
            required><?= htmlspecialchars($_POST['message'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
    </div>

    <div class="ff-el-group ff-text-left ff_submit_btn_wrapper">
        <button type="submit" name="contact_submit" value="1"
            class="ff-btn-submit" aria-label="Submit Form">
            Submit Form <i class="fa-solid fa-paper-plane"></i>
        </button>
    </div>

</form>

							</div>
						</div>

					</div>
				</div>
			</div>

			<!-- ============================== MAP ============================== -->
			<div class="contact-map">
				<iframe loading="lazy"
					src="https://maps.google.com/maps?q=London%20Eye%2C%20London%2C%20United%20Kingdom&t=m&z=10&output=embed&iwloc=near"
					title="London Eye, London, United Kingdom"
					aria-label="London Eye, London, United Kingdom"></iframe>
			</div>
		</div><!-- .elementor-25 -->
	</div><!-- #content -->

	<!-- ============================== FOOTER ============================== -->
	<footer class="site-footer kariez-footer-builder" role="contentinfo">
		<div class="elementor elementor-6589">
			<div class="elementor-element elementor-element-29998d3 e-con-boxed">
				<div class="e-con-inner">
					<div class="e-con-full e-con-child footer-top-row" style="display:grid; grid-template-columns:1.4fr 1fr 1fr 1.2fr; gap:40px; padding:80px 0 60px; max-width:1320px; margin:0 auto; padding-left:20px; padding-right:20px;">

						<!-- Col 1: Brand -->
						<div>
							<div class="site-branding light"><span class="site-title"><a href="index.html" style="color:#fff; font-family:'Outfit',sans-serif; font-weight:700; font-size:24px;">Thunderboltcarriers</a></span></div>
							<p style="margin:18px 0; color:#aaa; font-size:15px; line-height:1.8;">At Thunderbolt Carriers, we deliver fast, reliable, and efficient transport and logistics solutions tailored to meet the demands of modern businesses.</p>
							<div class="rt-social-item" style="display:flex; gap:10px;">
								<a href="#" aria-label="Facebook" style="width:38px;height:38px;border-radius:50%;background:#1c1c1c;display:inline-flex;align-items:center;justify-content:center;color:#aaa;text-decoration:none;transition:.3s;"><i class="fa-brands fa-facebook-f"></i></a>
								<a href="#" aria-label="Twitter" style="width:38px;height:38px;border-radius:50%;background:#1c1c1c;display:inline-flex;align-items:center;justify-content:center;color:#aaa;text-decoration:none;transition:.3s;"><i class="fa-brands fa-x-twitter"></i></a>
								<a href="#" aria-label="LinkedIn" style="width:38px;height:38px;border-radius:50%;background:#1c1c1c;display:inline-flex;align-items:center;justify-content:center;color:#aaa;text-decoration:none;transition:.3s;"><i class="fa-brands fa-linkedin-in"></i></a>
								<a href="#" aria-label="Instagram" style="width:38px;height:38px;border-radius:50%;background:#1c1c1c;display:inline-flex;align-items:center;justify-content:center;color:#aaa;text-decoration:none;transition:.3s;"><i class="fa-brands fa-instagram"></i></a>
							</div>
						</div>

						<!-- Col 2: Company Links -->
						<div>
							<h2 class="main-title" style="color:#fff; font-size:20px; font-weight:600; margin:0 0 22px; font-family:'Outfit',sans-serif;">Company Links</h2>
							<ul id="menu-footer-menu-1" class="kariez-navbar" style="list-style:none;padding:0;margin:0;">
								<li class="menu-item"><a href="service.html">Services</a></li>
								<li class="menu-item"><a href="contact.html">Contact Us</a></li>
								<li class="menu-item"><a href="disclaimer.html">Disclaimer</a></li>
								<li class="menu-item"><a href="job-application.html">Careers</a></li>
								<li class="menu-item"><a href="privacy-policy.html">Privacy Policy</a></li>
								<li class="menu-item"><a href="contact.html">Location</a></li>
							</ul>
						</div>

						<!-- Col 3: Company Service -->
						<div>
							<h2 class="main-title" style="color:#fff; font-size:20px; font-weight:600; margin:0 0 22px; font-family:'Outfit',sans-serif;">Company Service</h2>
							<ul id="menu-footer-menu-2" class="kariez-navbar" style="list-style:none;padding:0;margin:0;">
								<li class="menu-item"><a href="service.html">What We Do</a></li>
								<li class="menu-item"><a href="contact.html">Request a Freight</a></li>
								<li class="menu-item"><a href="track.html">Track &amp; Trace</a></li>
								<li class="menu-item"><a href="air-freight.html">Air Freight</a></li>
								<li class="menu-item"><a href="railway-transport.html">Rail Freight</a></li>
								<li class="menu-item"><a href="ocean-transport.html">Maritime Transport</a></li>
							</ul>
						</div>

						<!-- Col 4: Say Hello -->
						<div>
							<h2 class="main-title" style="color:#fff; font-size:20px; font-weight:600; margin:0 0 22px; font-family:'Outfit',sans-serif;">Say Hello!</h2>
							
							<!-- Perfect Font Awesome Phone Icon -->
							<div class="rt-support-wrap" style="display:flex; gap:15px; align-items:center; margin-bottom:25px;">
								<a href="#" class="elementor-icon" style="width:50px;height:50px;border-radius:50%;background:#FFCC00;display:inline-flex;align-items:center;justify-content:center;color:#000;text-decoration:none;flex-shrink:0;">
									<i class="fa-solid fa-phone" style="font-size:18px;"></i>
								</a>
								<div>
									<h3 class="elementor-icon-box-title" style="font-size:15px; font-weight:600; margin:0 0 5px; color:#fff; font-family:'DM Sans', sans-serif;">
										<a href="#" style="color:#fff;text-decoration:none;">Support Centre 24/7</a>
									</h3>
									<p class="elementor-icon-box-description" style="color:#fff; font-size:17px; font-weight:700; margin:0; font-family:'Outfit', sans-serif; line-height:1.2;">
										+1 (442) 888-6223
									</p>
								</div>
							</div>
							
							<ul class="contact-list list-vertical" style="list-style:none;padding:0;margin:0;">
								<li class="list" style="margin-bottom:12px; color:#aaa; font-size:15px;"><span style="color:#fff; font-weight:600; display:block; margin-bottom:3px;">Get in touch with us:</span><a href="mailto:info@thunderboltcarriers.com" style="color:#aaa;text-decoration:none;">info@thunderboltcarriers.com</a></li>
								<li class="list" style="color:#aaa; font-size:15px;"><span style="color:#fff; font-weight:600; display:block; margin-bottom:3px;">Address:</span>USA, Canada, UK, Europe, Australia, Asia.</li>
							</ul>
						</div>

					</div>
				</div>
			</div>

			<!-- Copyright -->
			<div class="elementor-element elementor-element-95e87e5" style="border-top:1px solid #1e1e1e; padding:25px 0;">
				<div class="e-con-inner" style="max-width:1320px; margin:0 auto; padding:0 20px; display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:15px;">
					<div class="copyright-text" style="color:#aaa; font-size:14px;">© 2026 Thunderbolt Carriers. All Rights Reserved</div>
					<ul id="menu-copyright-menu" class="kariez-navbar" style="list-style:none;padding:0;margin:0;display:flex;gap:24px;">
						<li class="menu-item"><a href="privacy-policy.html">Privacy</a></li>
						<li class="menu-item"><a href="terms-condition.html">Terms &amp; Conditions</a></li>
						<li class="menu-item"><a href="contact.html">Site map</a></li>
						<li class="menu-item"><a href="contact.html">Contact</a></li>
					</ul>
				</div>
			</div>
		</div>
	</footer>

	<a href="#" class="kariez-bc-totop" id="bcTop">
		<span class="progress-wrapper"><span class="progress"></span></span>
		<i class="fa-solid fa-arrow-up" style="color: #000; font-size: 18px;"></i>
	</a>

</div><!-- #page -->
<!-- ================= COOKIE IFRAME ================= -->
<iframe id="cookieIframe" src="cookie.html" style="position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; border: none; z-index: 999999; display: none;"></iframe>

<!-- ================= CHAT IFRAME ================= -->
<iframe id="chatIframe" src="chat.html" style="position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; border: none; z-index: 999998; display: none;"></iframe>

<!-- ================= COOKIE BUTTON ================= -->
<div onclick="document.getElementById('cookieIframe').style.display='block';" style="position: fixed; bottom: 20px; left: 20px; z-index: 9999999; width: 50px; height: 50px; background-color: #1863dc; border-radius: 50%; display: flex; justify-content: center; align-items: center; cursor: pointer; border: 2px solid #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.2);">
	<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="24" height="24" fill="#ffffff">
		<path d="M257.5 27.6c-.8-5.4-4.9-9.8-10.3-10.6v0c-22.1-3.1-44.6 .9-64.4 11.4l-74 39.5C89.1 78.4 73.2 94.9 63.4 115L26.7 190.6c-9.8 20.1-13 42.9-9.1 64.9l14.5 82.8c3.9 22.1 14.6 42.3 30.7 57.9l60.3 58.4c16.1 15.6 36.6 25.6 58.7 28.7l83 11.7c22.1 3.1 44.6-.9 64.4-11.4l74-39.5c19.7-10.5 35.6-27 45.4-47.1l36.7-75.6c9.8-20.1 13-42.9 9.1-64.9v0c-.9-5.4-5.3-9.5-10.7-10.3l-51.5-7.2c-22.9-3.2-40-24.1-37.3-47.1l6-51.7c.6-5.5-3.3-10.4-8.8-11.2l-44.1-6.2c-22.9-3.2-40-24.1-37.3-47.1l6-51.7c.6-5.5-3.3-10.4-8.8-11.2l-51.5-7.2c-4.9-.7-9.4-3.9-11.8-8.2zM176 192a32 32 0 1 1 0 64 32 32 0 1 1 0-64zm64 96a32 32 0 1 1 0 64 32 32 0 1 1 0-64zm96-32a32 32 0 1 1 0 64 32 32 0 1 1 0-64zm-32-128a32 32 0 1 1 0 64 32 32 0 1 1 0-64z"/>
	</svg>
</div>

<!-- ================= CHAT BUTTON ================= -->
<div onclick="document.getElementById('chatIframe').style.display='block';" style="position: fixed; bottom: 20px; right: 20px; z-index: 9999999; width: 60px; height: 60px; background-color: #0056FF; border-radius: 50%; display: flex; justify-content: center; align-items: center; cursor: pointer; border: 2px solid #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.2);">
	<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="34" height="34" fill="#ffffff" style="margin-top: 2px;">
		<path d="M48 12H16C12.686 12 10 14.686 10 18v24c0 3.314 2.686 6 6 6h18.343l9.829 9.829c.63.63 1.707.184 1.707-.707V48H48c3.314 0 6-2.686 6-6V18c0-3.314-2.686-6-6-6zM38 38H26c-1.1 0-2-.9-2-2s.9-2 2-2h12c1.1 0 2 .9 2 2s-.9 2-2 2z"/>
	</svg>
</div>

<!-- ================= CLOSE LISTENER ================= -->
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

<!-- ================= FLOATING UI MOBILE SIZES ================= -->
<style>
	@media (max-width: 767px) {
		div[onclick*="cookieIframe"] { width: 42px !important; height: 42px !important; bottom: 15px !important; left: 15px !important; }
		div[onclick*="chatIframe"] { width: 50px !important; height: 50px !important; bottom: 15px !important; right: 15px !important; }
		div[onclick*="chatIframe"] svg { width: 26px !important; height: 26px !important; }
		div[onclick*="cookieIframe"] svg { width: 20px !important; height: 20px !important; }
	}
</style>


<!-- ============================== FOOTER & BUTTON STYLES ============================== -->
<style>
	/* 1. Footer Styles */
	.site-footer { background: #000 !important; padding: 0 !important; }
	.elementor-6589 { background: #000 !important; }

	#menu-footer-menu-1 li a,
	#menu-footer-menu-2 li a,
	#menu-copyright-menu li a {
		position: relative !important;
		display: inline-block !important;
		color: #aaa !important;
		text-decoration: none !important;
		padding-bottom: 3px !important;
		transition: color 0.3s ease !important;
		font-size: 15px !important;
		line-height: 2 !important;
	}
	#menu-footer-menu-1 li a:hover,
	#menu-footer-menu-2 li a:hover,
	#menu-copyright-menu li a:hover {
		color: #FFCC00 !important;
	}
	#menu-footer-menu-1 li a::before,
	#menu-footer-menu-2 li a::before,
	#menu-copyright-menu li a::before {
		content: "" !important;
		position: absolute !important;
		left: 0 !important;
		bottom: 0 !important;
		width: 100% !important;
		height: 1px !important;
		background: #FFCC00 !important;
		transform: scaleX(0) !important;
		transform-origin: left center !important;
		transition: transform 0.35s ease !important;
	}
	#menu-footer-menu-1 li a:hover::before,
	#menu-footer-menu-2 li a:hover::before,
	#menu-copyright-menu li a:hover::before {
		transform: scaleX(1) !important;
	}

	.rt-social-item a:hover { background: #FFCC00 !important; color: #000 !important; }

	/* 2. Submit Button Fix */
	form.frm-fluent-form .ff-btn-submit,
	form.frm-fluent-form button[type="submit"].ff-btn-submit,
	.rt-contact-form .ff-btn-submit,
	.rt-contact-form button.ff-btn-submit {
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
	.rt-contact-form button.ff-btn-submit:focus {
		background: #FFCC00 !important;
		background-color: #FFCC00 !important;
		color: #000000 !important;
		border-color: #FFCC00 !important;
	}

	.rt-contact-form form.ff_form_instance_6_1 .ff-btn-submit,
	.rt-contact-form form.fluent_form_6 .ff-btn-submit,
	.rt-contact-form .ff-btn-submit:not(.ff_btn_no_style) {
		background-color: #000000 !important;
		color: #ffffff !important;
	}
	.rt-contact-form form.ff_form_instance_6_1 .ff-btn-submit:hover,
	.rt-contact-form form.fluent_form_6 .ff-btn-submit:hover,
	.rt-contact-form .ff-btn-submit:not(.ff_btn_no_style):hover {
		background-color: #FFCC00 !important;
		color: #000000 !important;
	}

	.rt-contact-form .ff-btn-submit i {
		color: inherit !important;
		font-style: normal !important;
	}

	/* 3. Responsive Fixes */
	@media (max-width: 991px) {
		.footer-top-row { grid-template-columns: repeat(2,1fr) !important; }
	}
	@media (max-width: 767px) {
		.footer-top-row { grid-template-columns: 1fr !important; gap: 30px !important; padding-top: 60px !important; padding-bottom: 40px !important; }
		.elementor-6589 .e-con-inner { flex-direction: column !important; text-align: center !important; }
		#menu-copyright-menu { flex-wrap: wrap !important; justify-content: center !important; gap: 16px !important; }
		.kariez-breadcrumb-wrapper { padding-top: 110px !important; padding-bottom: 60px !important; }
		.kariez-breadcrumb-wrapper .entry-title { font-size: 30px !important; }
		.contact-left-col, .rt-contact-form { flex: 0 0 100% !important; max-width: 100% !important; }
		.rt-contact-form .ff-t-container { flex-direction: column !important; gap: 0 !important; }
	}

	/* 4. MOBILE OVERHAUL PATCH */
	@media (max-width: 991px) {
		.site-header .site-title a { font-size: 20px !important; }
		.site-header .main-header-section { padding-top: 15px !important; padding-bottom: 15px !important; }
		.rt-contact-info .info-title { font-size: 24px !important; font-weight: 600 !important; }
		.rt-contact-info .content-holder > p { font-size: 15px !important; line-height: 1.6 !important; }
		.rt-contact-form .fluentform-widget-title { font-size: 24px !important; font-weight: 600 !important; }
		.rt-contact-form .fluentform-widget-description { font-size: 15px !important; line-height: 1.6 !important; }
		.rt-contact-form .ff-el-form-control { font-size: 15px !important; padding: 12px 15px !important; width: 100% !important; box-sizing: border-box !important; }
		.rt-contact-info .contact-list li { font-size: 15px !important; gap: 10px !important; }
		.rt-contact-info .contact-list li i { font-size: 16px !important; width: 20px !important; }
		.contact-map iframe { height: 300px !important; }
	}
	.contact-alert {
    padding: 15px 18px;
    margin-bottom: 20px;
    border-radius: 6px;
    font-size: 14px;
    line-height: 1.6;
}

.contact-success {
    background: #d1e7dd;
    color: #0f5132;
    border-left: 4px solid #198754;
}

.contact-error {
    background: #f8d7da;
    color: #842029;
    border-left: 4px solid #dc3545;
}
</style>

<!-- ============================== SCRIPTS ============================== -->
<script src="https://thunderboltcarriers.com/wp-includes/js/jquery/jquery.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/swiper.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/wow.min.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/headroom.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/appear.js"></script>
<script src="https://thunderboltcarriers.com/wp-content/themes/kariez/assets/js/scripts.js"></script>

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

	function initForm() {
    var form = document.getElementById('contactForm');

    if (!form) return;

    form.addEventListener('submit', function() {
        var button = form.querySelector('button[type="submit"]');

        if (button) {
            button.disabled = true;
            button.innerHTML = 'Sending... <i class="fa-solid fa-spinner fa-spin"></i>';
        }
    });
}

	function initPreloader(){
		var p = document.getElementById('preloader');
		if (!p) return;
		setTimeout(function(){ p.style.opacity='0'; p.style.visibility='hidden'; setTimeout(function(){ p.remove(); },400); }, 400);
	}

	function boot(){
		initHeadroom();
		initOffcanvas();
		initBackToTop();
		initForm();
		initPreloader();
	}
	if (document.readyState === 'loading'){ document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();

<script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>

</body>
</html>