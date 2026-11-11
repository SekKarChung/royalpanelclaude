<!DOCTYPE html>
<html lang="en">
<head>
  <?php if (isset($adminPageHead)) echo $adminPageHead; ?>
  <meta name="csrf-token" content="<?=htmlspecialchars($_SESSION['csrf_token'] ?? '')?>">
  <base href="<?=site_url()?>">
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php
    $admin_titles = [
        'clients'       => 'Users',
        'orders'        => 'Orders',
        'subscriptions' => 'Subscriptions',
        'dripfeeds'     => 'Drip-feed',
        'refill'        => 'Refill',
        'tasks'         => 'Cancel Tasks',
        'services'      => 'Services',
        'payments'      => 'Payments',
        'tickets'       => 'Support',
        'child-panels'  => 'Child Panels',
        'appearance'    => 'Appearance',
        'broadcasts'    => 'Broadcasts',
        'update-prices' => 'Update Prices',
        'kuponlar'      => 'Coupon Code',
        'reports'       => 'Reports',
        'logs'          => 'Logs',
        'provider_logs' => 'Provider Logs',
        'guard_logs'    => 'Guard Logs',
        'settings'      => 'Settings',
        'account'       => 'Admin Account',
        'manager'       => 'System Manager'
    ];
    $current_route = route(1);
    $page_title = $admin_titles[$current_route] ?? ucwords(str_replace(['-','_'], ' ', $current_route ?: 'Dashboard'));
    if (in_array($current_route, ['settings', 'appearance', 'manager']) && route(2)) {
        $page_title .= ' - ' . ucwords(str_replace('-', ' ', route(2)));
    }
    echo htmlspecialchars($page_title . (isset($settings['site_name']) ? ' | ' . $settings['site_name'] : ''), ENT_QUOTES, 'UTF-8');
  ?></title>

  <!-- CSS Stylesheets -->
  <link href="/assets/css/admin/custom.css" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/admin/bootstrap.css">
  <link rel="stylesheet" href="/assets/css/admin/style.css">
  <link rel="stylesheet" href="/assets/css/admin/toastDemo.css">
  <link rel="stylesheet" href="/assets/js/datepicker/css/bootstrap-datepicker3.min.css">
  <link rel="stylesheet" href="/assets/css/admin/tinytoggle.min.css">
  <link href="/assets/third-party/admin/summernote.min.css" rel="stylesheet">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-select/1.7.5/css/bootstrap-select.min.css">
   <!-- Bootstrap 3 glyphicons dropped: their font host is not in the CSP font-src allowlist.
        Icon classes resolve through the Font Awesome sheets below instead. -->
   <link href="https://cdn.jsdelivr.net/npm/remixicon@2.5.0/fonts/remixicon.css" rel="stylesheet">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
   <!-- FontAwesome 6.5.2 (Latest) - Moved after 4.7 to ensure precedence for new icons like x-twitter -->
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />

   <!-- Service Table Custom Styles -->
   <link rel="stylesheet" href="/assets/css/admin/services-table.css?v=<?php echo time(); ?>">

<!-- First, add the required dependencies in the head section or before closing body tag -->
<script src="/assets/third-party/admin/jquery.min.js"></script>
<script src="/assets/third-party/admin/moment.min.js"></script>
<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css" />
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script type="text/javascript" src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css">
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>

<!-- RoyalPanel Frontend Debug/Error Tracking -->
<script src="/assets/js/debug.js"></script>
<script>
DebugLogger.init({level: 'warn'});
</script>




  <style>
    .tickmark {
      display: inline-block;
      width: 10px;
      height: 10px;
      border-radius: 50%;
      background-color: blue;
    }

    /* ── Enhanced Admin Tooltip Styles ── */
    .tooltip .tooltip-inner {
      max-width: 380px;
      min-width: 220px;
      padding: 13px 16px 14px;
      font-size: 13px;
      line-height: 1.55;
      color: #334155;
      background-color: #ffffff;
      border: 1px solid #dbe4f0;
      border-left: 4px solid #3b82f6;
      border-radius: 7px;
      box-shadow: 0 10px 26px rgba(15, 23, 42, 0.16), 0 2px 6px rgba(15, 23, 42, 0.08);
      text-align: left;
      white-space: normal;
      overflow-wrap: anywhere;
      word-break: normal;
    }

    .settings_menus ~ .tooltip,
    body > .tooltip {
      z-index: 1080;
    }

    .tooltip.top .tooltip-arrow,
    .tooltip.top-left .tooltip-arrow,
    .tooltip.top-right .tooltip-arrow { border-top-color: #dbe4f0; }
    .tooltip.right .tooltip-arrow { border-right-color: #dbe4f0; }
    .tooltip.left .tooltip-arrow { border-left-color: #dbe4f0; }
    .tooltip.bottom .tooltip-arrow,
    .tooltip.bottom-left .tooltip-arrow,
    .tooltip.bottom-right .tooltip-arrow { border-bottom-color: #dbe4f0; }

    /* Settings help is rendered as a visible dialog card above the icon. */
    .settings-info-dialog.popover {
      display: block;
      max-width: 380px;
      min-width: 220px;
      padding: 0;
      border: 1px solid #dbe4f0;
      border-left: 4px solid #3b82f6;
      border-radius: 7px;
      background: #ffffff;
      box-shadow: 0 10px 26px rgba(15, 23, 42, 0.16), 0 2px 6px rgba(15, 23, 42, 0.08);
      z-index: 1080;
    }
    .settings-info-dialog .popover-title {
      padding: 12px 15px 3px;
      border: 0;
      background: transparent;
      color: #1d4ed8;
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.06em;
      line-height: 1.2;
      text-transform: uppercase;
    }
    .settings-info-dialog .popover-content {
      padding: 4px 15px 13px;
      color: #334155;
      font-size: 13px;
      line-height: 1.55;
      overflow-wrap: anywhere;
      white-space: normal;
    }
    .settings-info-dialog.top > .arrow,
    .settings-info-dialog.top > .arrow:after {
      border-top-color: #dbe4f0;
    }

    /* Info-circle icon hover hint */
    label .fa-info-circle {
      display: inline-block;
      position: relative;
      top: -1px;
      color: #94a3b8;
      cursor: help;
      transition: color 0.15s ease;
      margin-left: 4px;
      padding: 2px;
      border-radius: 50%;
    }
    label:hover .fa-info-circle {
      color: #3b82f6;
    }
    label .fa-info-circle:focus {
      outline: 2px solid rgba(59, 130, 246, 0.45);
      outline-offset: 2px;
      color: #2563eb;
    }
  </style>

</head>
<body class='<?php if($user['admin_theme'] == 2){ echo 'dark-mode'; } ?>'>
<nav  class='navbar navbar-fixed-top navbar-default'>
<div class='container-fluid'>
<div class='navbar-header'>
<button type='button' class='navbar-toggle collapsed' data-toggle='collapse' data-target='#bs-navbar-collapse'>
<span class='sr-only'>Toggle navigation</span>
<span class='icon-bar'></span>
<span class='icon-bar'></span>
<span class='icon-bar'></span>
</button>
</div>
<div class='collapse navbar-collapse' data-nav='navbar-priority' id='bs-navbar-collapse'>
<ul id='navResponsive' class='nav navbar-nav navbar-left-block'>
<?php if( $user['access']['admin_access']  && $_SESSION['neira_adminlogin']  ): ?>
<?php if( $user['access']['users'] ): ?>
<li class='<?php if( route(1) == 'clients' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/clients') ?>'>Users</a></li>
<?php endif; ?>
<?php if( $user['access']['orders'] ): ?>
<li class='<?php if( route(1) == 'orders' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/orders') ?>'>Orders</a></li>
<?php endif; ?>
<?php if( $user['access']['subscriptions'] ):

$a1 = countRow(['table'=>'services','where'=>['service_package'=>11]]);
$a2 = countRow(['table'=>'services','where'=>['service_package'=>12]]);
$a3 = countRow(['table'=>'services','where'=>['service_package'=>13]]);
$a4 = countRow(['table'=>'services','where'=>['service_package'=>14]]);
$a5 = countRow(['table'=>'services','where'=>['service_package'=>15]]);
$a6 = countRow(['table'=>'services','where'=>['service_package'=>16]]);
$a7 = countRow(['table'=>'services','where'=>['service_package'=>17]]);
$a8 = countRow(['table'=>'services','where'=>['service_package'=>18]]);
$a9 = countRow(['table'=>'services','where'=>['service_package'=>19]]);?>

<?php if($a1>0 || $a2>0 || $a3>0 || $a4>0 || $a5>0 || $a6>0 || $a7>0 || $a8>0 || $a9>0):	?>
<li class='<?php if( route(1) == 'subscriptions' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/subscriptions') ?>'>Subscriptions</a></li>
<?php endif; endif; ?>
<?php if( $user['access']['dripfeed'] ): ?>
<?php if(countRow(['table'=>'services','where'=>['service_dripfeed'=>2]])>0):	?>
<li class='<?php if( route(1) == 'dripfeeds' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/dripfeeds') ?>'> Drip-feed</a></li>
<?php endif; endif; ?>






<li class='<?php if( route(1) == 'refill' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/refill') ?>'>Refill</a></li>
<li class='<?php if( route(1) == 'tasks' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/tasks') ?>'>Cancel</a></li>



<?php if( $user['access']['services'] ): ?>
<li class='<?php if( route(1) == 'services' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/services') ?>'>Services</a></li>
<?php endif; ?>
<?php if( $user['access']['payments'] ): ?>
<li class='<?php if( route(1) == 'payments' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/payments') ?>'> Payments <?php if(countRow(['table'=>'payments','where'=>['payment_method'=>7,'payment_status'=>1]])): ?><span class='badge' style='background-color: #6d47bb'><?=countRow(['table'=>'payments','where'=>['payment_method'=>7,'payment_status'=>1]]);?></span> <?php endif; ?></a></li>
<?php endif; ?>
<?php if( $user['access']['tickets'] ): ?>
<li class='<?php if( route(1) == 'tickets' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/tickets') ?>'>Support <?php if( countRow(['table'=>'tickets','where'=>['client_new'=>2]]) ): ?> <span class='badge' style='background-color: #6d47bb'><?=countRow(['table'=>'tickets','where'=>['client_new'=>2]]);?></span><?php endif; ?> </a></li>
<?php endif; ?>

<?php if( isset($user['access']['child_panels']) && $user['access']['child_panels'] && ($settings['panel_selling'] == 2 || countRow(['table'=>'child_panels','where'=>['panel_status'=>'active']]))): ?>
<li class='<?php if( route(1) == 'child-panels' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/child-panels') ?>'>Child Panels

<?php if( countRow(['table'=>'child_panels','where'=>['panel_status'=>'pending']]) ): ?>

<span class='badge' style='background-color: #6d47bb'><?=countRow(['table'=>'child_panels','where'=>['panel_status'=>'pending']]);?></span>

<?php endif; ?>
</a></li>
<?php endif; ?>


<li class='<?php if( route(1) == 'appearance' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/appearance') ?>'>Appearance</a></li>



<li class="dropdown">
              <a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">Additionals <span class="caret"></span></a>
              <ul class="dropdown-menu dropdown-max-height">



				 <li class="<?php if (route(1) == "broadcasts") : echo 'active';
                        endif; ?>"><a class="ajax-link" href="<?php echo site_url("admin/broadcasts") ?>"><span> Broadcasts</span></a>
                </li>

                 <li class="<?php if (route(1) == "update-prices") : echo 'active';
                        endif; ?>"><a class="ajax-link" href="<?php echo site_url("admin/update-prices") ?>"><span>Update Prices</span></a>
                </li>

				 <li class="<?php if (route(1) == "kuponlar") : echo 'active';
                        endif; ?>"><a class="ajax-link" href="<?php echo site_url("admin/kuponlar") ?>"><span> Coupon Code</span></a>
                </li>




<?php if( $user['access']['reports'] ): ?>
<li class='<?php if( route(1) == 'reports' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/reports') ?>'>Reports</a></li>




<?php if( $user['access']['logs'] ): ?>
<li class='<?php if( route(1) == 'logs' || route(1) == 'provider_logs' || route(1) == 'guard_logs' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/logs') ?>'>Logs <?php if(countRow(['table'=>'guard_log'])): ?>
<span class='badge' style='background-color: #6d47bb'><?=countRow(['table'=>'guard_log']);?></span>
<?php endif; ?></a></li>
<?php endif; ?>
<?php endif; ?>

              </ul>
            </li>



<li class='<?php if( route(1) == 'settings' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/settings') ?>'>Settings</a></li>









<?php endif; ?>

</ul>
<ul id='w4' class='nav navbar-nav navbar-right'>
<?php
$e = htmlspecialchars((string) route(1), ENT_QUOTES, 'UTF-8');

// Link to the client-facing panel (real destination instead of the old dead link)
echo "<li><a href='" . htmlspecialchars(site_url(), ENT_QUOTES, 'UTF-8') . "' target='_blank' rel='noopener noreferrer'>View Panel</a></li>";

if( $user['admin_theme'] == 2 ):
echo "<li class='nav-dark-mode'><a href='/admin?theme=1&refer=".$e."'><i class='fa fa-sun'></i></a></li>";
else:
echo "<li class='nav-dark-mode'><a href='/admin?theme=2&refer=".$e."'><i class='fa fa-moon'></i></a></li>";
endif;
?>
  <li class="dropdown">
    <a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false"><i class="fa fa-user" aria-hidden="true"></i> <span class="caret"></span></a>
    <ul class="dropdown-menu dropdown-max-height">
      <li class='<?php if( route(1) == 'account' ): echo 'active'; endif; ?>'><a href='<?php echo site_url('admin/account') ?>'>Admin Account</a></li>
      <li><a href="<?php echo site_url('admin/logout'); ?>">Log Out</a></li>
    </ul>
  </li>
</ul>
</div>
</div>

</nav>


<?php if(isset($updateDetails) && is_array($updateDetails) && isset($updateDetails['current']) && isset($updateDetails['last']) && $updateDetails['current'] != $updateDetails['last']): ?>
<script>alert('A new update is available! You need to update from the S icon on the admin panel menu.')</script>
<div class="col-md-12">
    <div class="alert alert-danger">
    A new update is available! You need to update from the S icon on the admin panel menu
    </div>
</div>
<?php endif; ?>
