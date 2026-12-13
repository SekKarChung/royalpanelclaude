<?php include 'header.php'; ?>

<?php
    // Define Title and Context
    $actionTitle = "Earnings from Orders";
    if($action == "payments") $actionTitle = "Earnings from Payments";
    if($action == "orders") $actionTitle = "Order Count";

    // Prepare Data for Main Bar Chart (Monthly)
    $chartLabels = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
    $chartData = [];
    $totalYearly = 0;
    $totalNetYearly = 0;

    // Robustness check: Ensure variables are defined even if controller failed
    if(!isset($orderStatusDist)) $orderStatusDist = [];
    if(!isset($paymentDist)) $paymentDist = [];
    if(!isset($topServicesOrders)) $topServicesOrders = [];
    if(!isset($allServicesStats)) $allServicesStats = [];
    if(!isset($topUsers)) $topUsers = [];
    if(!isset($providerStats)) $providerStats = [];
    if(!isset($ticketStats)) $ticketStats = [];
    if(!isset($allUsers)) $allUsers = [];

    // Use local scoped helper functions
    for($m=1; $m<=12; $m++){
        $val = 0;
        if($action == "profit"){
            $valStr = reportMonthCharge($m, $year, ["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]);
            $val = (float)str_replace(',', '', $valStr);

            $netStr = reportMonthChargeNet($m, $year, ["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]);
            $netVal = (float)str_replace(',', '', $netStr);
            $totalNetYearly += $netVal;

        } elseif($action == "payments"){
            $valStr = reportMonthPayments($m, $year, ["methods"=>isset($_POST["methods"])?$_POST["methods"]:[], "user_filter"=>$_POST['user_filter'] ?? []]);
            $val = (float)str_replace(',', '', $valStr);
        } elseif($action == "orders"){
             $valStr = reportMonthOrders($m, $year, ["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]);
             $val = (float)str_replace(',', '', $valStr);
        }
        $chartData[] = $val;
        $totalYearly += $val;
    }

    // Prepare Data for Status Pie Chart
    $statusLabels = [];
    $statusData = [];
    $statusColors = [];
    $colorMap = [
        'Pending' => '#f0ad4e', 'In Progress' => '#5bc0de', 'Completed' => '#5cb85c',
        'Partial' => '#aa66cc', 'Processing' => '#0275d8', 'Canceled' => '#d9534f', 'Failed' => '#d9534f'
    ];
    foreach($orderStatusDist as $item){
        $statusLabels[] = $item['label'] ?? 'Unknown';
        $statusData[] = $item['count'] ?? 0;
        $statusColors[] = isset($colorMap[$item['label']]) ? $colorMap[$item['label']] : '#999';
    }

    // Prepare Data for Payment Pie Chart
    $paymentLabels = [];
    $paymentData = [];
    foreach($paymentDist as $item){
        $paymentLabels[] = $item['method_name'] ?? 'Unknown';
        $paymentData[] = $item['total'] ?? 0;
    }
?>

<div class="container-fluid">
    <!-- Header -->
    <div class="row hidden-print">
       <div class="col-lg-12">
           <h1 class="page-header" style="margin-top: 10px; margin-bottom: 20px; font-size: 24px; display: flex; justify-content: space-between; align-items: center;">
               <span>
                   <?php echo $actionTitle; ?>
                   <small class="text-muted">Report for <?php echo htmlspecialchars($year, ENT_QUOTES, 'UTF-8'); ?></small>
               </span>
               <button onclick="window.print()" class="btn btn-default"><i class="fa fa-print"></i> Print Report</button>
           </h1>
       </div>
   </div>

   <!-- Filter Bar -->
   <div class="row mb-3 hidden-print" style="margin-bottom: 20px;">
        <div class="col-md-12">
            <ul class="nav nav-tabs" style="border-bottom: 1px solid #ddd; float: left;">
                <li class="<?php if( $action == "profit" ): echo "active"; endif; ?>"><a href="<?php echo site_url("admin/reports") ?>">Earnings</a></li>
                <li class="<?php if( $action == "payments" ): echo "active"; endif; ?>"><a href="<?php echo site_url("admin/reports/payments") ?>">Payments</a></li>
                <li class="<?php if( $action == "orders" ): echo "active"; endif; ?>"><a href="<?php echo site_url("admin/reports/orders") ?>">Orders</a></li>
            </ul>

            <form class="form-inline pull-right" action="<?php echo site_url("admin/reports/".$action."?year=".$year) ?>" method="post" style="margin-top: 5px;">

                <div class="form-group">
                    <div class="btn-group" role="group">
                        <?php foreach($yearList as $yearl): ?>
                        <a href="<?php echo site_url("admin/reports/".$action."?year=".$yearl) ?>" class="btn btn-default <?php if( $yearl == $year ): echo "active"; endif; ?> ">
                            <?php echo $yearl; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- User Filter Dropdown -->
                <div class="form-group" style="margin-left: 10px;">
                   <select class="selectpicker" data-actions-box="true" data-live-search="true" name="user_filter[]" multiple=""
                            data-select-all-text="Select All" data-deselect-all-text="Deselect All" data-none-selected-text="All Users"
                            data-size="10" title="All Users" tabindex="-98" data-width="150px">
                        <?php foreach($allUsers as $u): ?>
                        <option value="<?php echo $u['client_id']; ?>" <?php if( !$_POST || (isset($_POST["user_filter"]) && in_array($u['client_id'], $_POST["user_filter"])) ): echo 'selected'; endif; ?>> <?php echo htmlspecialchars($u['username']); ?> </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Common Payment Method Filter -->
                <div class="form-group" style="margin-left: 10px;">
                    <select class="selectpicker" data-actions-box="true" data-live-search="true" name="methods[]" multiple=""
                            data-select-all-text="Select All" data-deselect-all-text="Deselect All" data-none-selected-text="Payment Methods"
                            data-max-options="100" data-size="10" title="Payment Methods" tabindex="-98">
                        <?php foreach($methods as $method ): ?>
                        <option value="<?php echo $method["id"]; ?>" <?php if( !$_POST || (isset($_POST["methods"]) && in_array($method["id"],$_POST["methods"])) ): echo 'selected'; endif; ?>> <?php echo $method["method_name"] ?> </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if( $action == "profit" || $action == "orders" ): ?>
                <div class="form-group" style="margin-left: 10px;">
                    <select class="selectpicker" data-actions-box="true" data-live-search="true" name="services[]" multiple=""
                            data-select-all-text="Select All" data-deselect-all-text="Deselect All" data-none-selected-text="Services"
                            data-max-options="100" data-size="10" title="Services" tabindex="-98">
                        <?php $c=0;foreach($serviceList as $category => $services ): $c++; ?>
                        <optgroup label="<?=$category?>">
                            <?php if( !empty($services[0]["service_id"]) ): ?>
                            <?php for($i=0;$i<count($services);$i++): ?>
                            <option value="<?php echo $services[$i]["service_id"]; ?>" <?php if( $_POST ): if( isset($_POST["services"]) && in_array($services[$i]["service_id"],$_POST["services"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>> <?php echo $services[$i]["service_id"]." - ".$services[$i]["service_name"] ?> </option>
                            <?php endfor; ?>
                            <?php endif; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-left: 10px;">
                    <select class="selectpicker" name="statuses[]" multiple=""
                            data-select-all-text="Select All" data-deselect-all-text="Deselect All" data-none-selected-text="Order Status"
                            data-max-options="100" data-size="10" title="Order Status" tabindex="-98">
                        <option value="cron" <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("cron",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>Waiting for Cron</option>
                        <option value="fail"  <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("fail",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>Failed</option>
                        <option value="pending"  <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("pending",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>Pending</option>
                        <option value="inprogress"  <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("inprogress",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>In Progress</option>
                        <option value="completed"  <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("completed",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>Completed</option>
                        <option value="partial"  <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("partial",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>Partially Completed</option>
                        <option value="canceled"  <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("canceled",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>Canceled</option>
                        <option value="processing"  <?php if( $_POST ): if( isset($_POST["statuses"]) && in_array("processing",$_POST["statuses"]) ): echo 'selected'; endif; else: echo 'selected'; endif; ?>>Processing</option>
                    </select>
                </div>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary" style="margin-left: 10px;">Update</button>
            </form>
            <div style="clear: both;"></div>
        </div>
   </div>

   <!-- Key Metrics Cards -->
   <div class="row">
       <div class="col-md-<?php echo ($action == 'profit') ? '6' : '12'; ?>">
           <div class="panel panel-primary">
               <div class="panel-heading">
                   <h3 class="panel-title">Total <?php echo ($action == 'orders') ? 'Orders' : 'Earnings'; ?></h3>
               </div>
               <div class="panel-body text-center">
                   <h2 style="margin: 10px 0; font-weight: bold; color: #337ab7;">
                       <?php echo number_format($totalYearly, 2); ?>
                   </h2>
               </div>
           </div>
       </div>
       <?php if($action == 'profit'): ?>
       <div class="col-md-6">
           <div class="panel panel-success">
               <div class="panel-heading">
                   <h3 class="panel-title">Net Profit</h3>
               </div>
               <div class="panel-body text-center">
                   <h2 style="margin: 10px 0; font-weight: bold; color: #3c763d;">
                       <?php echo number_format($totalNetYearly, 2); ?>
                   </h2>
               </div>
           </div>
       </div>
       <?php endif; ?>
   </div>

   <!-- Main Analytics Section -->
   <div class="row">
       <!-- Monthly Bar Chart -->
       <div class="col-lg-8 col-md-12">
           <div class="panel panel-default">
               <div class="panel-heading"><i class="fa fa-bar-chart"></i> Monthly Breakdown</div>
               <div class="panel-body">
                   <div style="height: 350px;">
                        <canvas id="reportChart"></canvas>
                   </div>
               </div>
           </div>
       </div>

       <!-- Side Analytics (Status Pie & Top Services) -->
       <div class="col-lg-4 col-md-12">
            <!-- Order Status Pie Chart -->
            <div class="panel panel-default">
                <div class="panel-heading"><i class="fa fa-pie-chart"></i> Order Status Distribution</div>
                <div class="panel-body">
                    <div style="height: 250px;">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Payment Methods Pie Chart (Always visible if data exists) -->
            <?php if(count($paymentDist) > 0): ?>
            <div class="panel panel-default">
                <div class="panel-heading"><i class="fa fa-pie-chart"></i> Payment Methods Volume</div>
                <div class="panel-body">
                    <div style="height: 250px;">
                        <canvas id="paymentChart"></canvas>
                    </div>
                </div>
            </div>
            <?php endif; ?>
       </div>
   </div>

   <!-- Top Lists Section -->
   <?php if($action != 'payments' && count($topServicesOrders) > 0): ?>
   <div class="row">
       <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading"><i class="fa fa-trophy"></i> Top 5 Most Popular Services (<?php echo $year; ?>)</div>
                <div class="panel-body p-0">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Service</th>
                                <th class="text-right">Orders</th>
                            </tr>
                        </thead>
                        <tbody>
                             <?php foreach($topServicesOrders as $service): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo $service['service_id'] ?? '-'; ?></strong> - <?php echo htmlspecialchars($service['service_name'] ?? 'Unknown'); ?>
                                    </td>
                                    <td class="text-right"><strong><?php echo number_format($service['count'] ?? 0); ?></strong></td>
                                </tr>
                             <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
       </div>
   </div>
   <?php endif; ?>

   <!-- Detail Report Tabs Section -->
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <i class="fa fa-list"></i> Detail Report
                </div>
                <div class="panel-body">
                    <!-- Nav tabs -->
                    <ul class="nav nav-tabs" role="tablist">
                        <li role="presentation" class="active"><a href="#tab_daily" aria-controls="tab_daily" role="tab" data-toggle="tab">Profits & Daily</a></li>
                        <li role="presentation"><a href="#tab_payments" aria-controls="tab_payments" role="tab" data-toggle="tab">Payments</a></li>
                        <li role="presentation"><a href="#tab_orders" aria-controls="tab_orders" role="tab" data-toggle="tab">Orders</a></li>
                        <li role="presentation"><a href="#tab_services" aria-controls="tab_services" role="tab" data-toggle="tab">Services</a></li>
                        <li role="presentation"><a href="#tab_users" aria-controls="tab_users" role="tab" data-toggle="tab">Users</a></li>
                        <li role="presentation"><a href="#tab_providers" aria-controls="tab_providers" role="tab" data-toggle="tab">Providers</a></li>
                        <li role="presentation"><a href="#tab_tickets" aria-controls="tab_tickets" role="tab" data-toggle="tab">Tickets</a></li>
                    </ul>

                    <!-- Tab panes -->
                    <div class="tab-content" style="margin-top: 15px;">

                        <!-- Daily Breakdown Tab -->
                        <div role="tabpanel" class="tab-pane active" id="tab_daily">
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped table-hover" style="margin-bottom: 0; font-size: 13px;">
                                    <thead>
                                    <tr class="active">
                                        <th class="text-center" style="width: 50px;">Day</th>
                                        <?php foreach($chartLabels as $month): ?>
                                            <th class="text-center"><?php echo substr($month, 0, 3); ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php if( $action == "profit" ): ?>
                                        <?php for ($day=1; $day <=31; $day++): ?>
                                            <tr>
                                                <td align="center" class="active"><b><?=$day?></b></td>
                                                <?php for( $month=1; $month<=12; $month++ ): ?>
                                                    <td align="center">
                                                        <?php echo ($day <= cal_days_in_month(CAL_GREGORIAN, $month, $year)) ? reportDayCharge($day,$month,$year,["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]) : '-'; ?>
                                                    </td>
                                                <?php endfor; ?>
                                            </tr>
                                        <?php endfor; ?>
                                        <tr class="info">
                                            <td align="center"><b>Gross</b></td>
                                            <?php for( $month=1; $month<=12; $month++ ): ?>
                                                <td align="center"><b><?php echo reportMonthCharge($month,$year,["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]); ?></b></td>
                                            <?php endfor; ?>
                                        </tr>
                                        <tr class="success">
                                            <td align="center"><b>Net</b></td>
                                            <?php for( $month=1; $month<=12; $month++ ): ?>
                                                <td align="center"><b><?php echo reportMonthChargeNet($month,$year,["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]); ?></b></td>
                                            <?php endfor; ?>
                                        </tr>
                                    <?php elseif( $action == "payments" ): ?>
                                        <?php for ($day=1; $day <=31; $day++): ?>
                                            <tr>
                                                <td align="center" class="active"><b><?=$day?></b></td>
                                                <?php for( $month=1; $month<=12; $month++ ): ?>
                                                    <td align="center">
                                                        <?php echo ($day <= cal_days_in_month(CAL_GREGORIAN, $month, $year)) ? reportDayPayments($day,$month,$year,["methods"=>isset($_POST["methods"])?$_POST["methods"]:[], "user_filter"=>$_POST['user_filter'] ?? []]) : '-'; ?>
                                                    </td>
                                                <?php endfor; ?>
                                            </tr>
                                        <?php endfor; ?>
                                        <tr class="info">
                                            <td align="center"><b>Total</b></td>
                                            <?php for( $month=1; $month<=12; $month++ ): ?>
                                                <td align="center"><b><?php echo reportMonthPayments($month,$year,["methods"=>isset($_POST["methods"])?$_POST["methods"]:[], "user_filter"=>$_POST['user_filter'] ?? []]); ?></b></td>
                                            <?php endfor; ?>
                                        </tr>
                                    <?php elseif( $action == "orders" ): ?>
                                        <?php for ($day=1; $day <=31; $day++): ?>
                                            <tr>
                                                <td align="center" class="active"><b><?=$day?></b></td>
                                                <?php for( $month=1; $month<=12; $month++ ): ?>
                                                    <td align="center">
                                                        <?php echo ($day <= cal_days_in_month(CAL_GREGORIAN, $month, $year)) ? reportDayOrders($day,$month,$year,["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]) : '-'; ?>
                                                    </td>
                                                <?php endfor; ?>
                                            </tr>
                                        <?php endfor; ?>
                                        <tr class="info">
                                            <td align="center"><b>Total</b></td>
                                            <?php for( $month=1; $month<=12; $month++ ): ?>
                                                <td align="center"><b><?php echo reportMonthOrders($month,$year,["services"=>isset($_POST["services"])?$_POST["services"]:[],"status"=>isset($_POST["statuses"])?$_POST["statuses"]:[], "user_filter"=>$_POST['user_filter'] ?? []]); ?></b></td>
                                            <?php endfor; ?>
                                        </tr>
                                    <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Payments Summary Tab -->
                        <div role="tabpanel" class="tab-pane" id="tab_payments">
                             <?php if(count($paymentDist) > 0): ?>
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Payment Method</th>
                                        <th class="text-right">Total Volume</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($paymentDist as $p): ?>
                                    <tr>
                                        <td><?php echo $p['method_name'] ?? 'Unknown'; ?></td>
                                        <td class="text-right"><?php echo number_format($p['total'] ?? 0, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                                <div class="alert alert-warning">No payment data available for this year.</div>
                            <?php endif; ?>
                        </div>

                        <!-- Orders Summary Tab -->
                        <div role="tabpanel" class="tab-pane" id="tab_orders">
                            <?php if(count($orderStatusDist) > 0): ?>
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Status</th>
                                        <th class="text-right">Order Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($orderStatusDist as $o): ?>
                                    <tr>
                                        <td><?php echo $o['label'] ?? 'Unknown'; ?></td>
                                        <td class="text-right"><?php echo number_format($o['count'] ?? 0); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                                <div class="alert alert-warning">No order data available for this year.</div>
                            <?php endif; ?>
                        </div>

                        <!-- Services Tab -->
                        <div role="tabpanel" class="tab-pane" id="tab_services">
                            <?php if(count($allServicesStats) > 0): ?>
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Service Name</th>
                                        <th class="text-right">Total Orders</th>
                                        <th class="text-right">Total Earnings</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($allServicesStats as $s): ?>
                                    <tr>
                                        <td><?php echo $s['service_id'] ?? ''; ?></td>
                                        <td><?php echo htmlspecialchars($s['service_name'] ?? 'Unknown'); ?></td>
                                        <td class="text-right"><?php echo number_format($s['count'] ?? 0); ?></td>
                                        <td class="text-right"><?php echo number_format($s['total_earnings'] ?? 0, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                                <div class="alert alert-info">No service data available.</div>
                            <?php endif; ?>
                        </div>

                        <!-- Users Tab -->
                        <div role="tabpanel" class="tab-pane" id="tab_users">
                            <?php if(count($topUsers) > 0): ?>
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Client ID</th>
                                        <th>Username</th>
                                        <th class="text-right">Total Orders</th>
                                        <th class="text-right">Total Spend</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($topUsers as $u): ?>
                                    <tr>
                                        <td><?php echo $u['client_id'] ?? ''; ?></td>
                                        <td><?php echo htmlspecialchars($u['username'] ?? 'Deleted User'); ?></td>
                                        <td class="text-right"><?php echo number_format($u['order_count'] ?? 0); ?></td>
                                        <td class="text-right"><?php echo number_format($u['total_spend'] ?? 0, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                                <div class="alert alert-info">No user data available.</div>
                            <?php endif; ?>
                        </div>

                        <!-- Providers Tab -->
                        <div role="tabpanel" class="tab-pane" id="tab_providers">
                            <?php if(count($providerStats) > 0): ?>
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Provider Name</th>
                                        <th class="text-right">Orders Processed</th>
                                        <th class="text-right">Total Charge</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($providerStats as $p): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($p['api_name'] ?? 'Unknown'); ?></td>
                                        <td class="text-right"><?php echo number_format($p['order_count'] ?? 0); ?></td>
                                        <td class="text-right"><?php echo number_format($p['total_charge'] ?? 0, 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                                <div class="alert alert-info">No provider data available.</div>
                            <?php endif; ?>
                        </div>

                        <!-- Tickets Tab -->
                        <div role="tabpanel" class="tab-pane" id="tab_tickets">
                            <?php if(count($ticketStats) > 0): ?>
                            <table class="table table-striped" style="max-width: 400px;">
                                <thead>
                                    <tr>
                                        <th>Status</th>
                                        <th class="text-right">Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($ticketStats as $t): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($t['label'] ?? 'Unknown'); ?></td>
                                        <td class="text-right"><?php echo number_format($t['count'] ?? 0); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                                <div class="alert alert-info">No ticket data available.</div>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Charts Initialization -->
<script src="/assets/third-party/admin/chart.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {

    // --- Main Monthly Chart ---
    var ctx = document.getElementById('reportChart').getContext('2d');
    var chartData = <?php echo json_encode($chartData); ?>;
    var chartLabels = <?php echo json_encode($chartLabels); ?>;
    var actionType = "<?php echo $action; ?>";
    var label = "<?php echo $actionTitle; ?>";

    var bgColor = 'rgba(54, 162, 235, 0.5)';
    var borderColor = 'rgba(54, 162, 235, 1)';

    if(actionType == 'profit') {
        bgColor = 'rgba(75, 192, 192, 0.5)';
        borderColor = 'rgba(75, 192, 192, 1)';
    } else if(actionType == 'orders') {
        bgColor = 'rgba(153, 102, 255, 0.5)';
        borderColor = 'rgba(153, 102, 255, 1)';
    }

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: chartLabels,
            datasets: [{
                label: label,
                data: chartData,
                backgroundColor: bgColor,
                borderColor: borderColor,
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                yAxes: [{
                    ticks: {
                        beginAtZero: true,
                        callback: function(value) {
                            return actionType != 'orders' ? value.toLocaleString(undefined, {minimumFractionDigits: 2}) : value;
                        }
                    }
                }]
            }
        }
    });

    // --- Status Pie Chart ---
    var ctxStatus = document.getElementById('statusChart');
    if(ctxStatus) {
        new Chart(ctxStatus.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($statusLabels); ?>,
                datasets: [{
                    data: <?php echo json_encode($statusData); ?>,
                    backgroundColor: <?php echo json_encode($statusColors); ?>
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                legend: { position: 'bottom', labels: { boxWidth: 12 } }
            }
        });
    }

    // --- Payment Method Pie Chart ---
    var ctxPayment = document.getElementById('paymentChart');
    if(ctxPayment) {
        new Chart(ctxPayment.getContext('2d'), {
            type: 'pie',
            data: {
                labels: <?php echo json_encode($paymentLabels); ?>,
                datasets: [{
                    data: <?php echo json_encode($paymentData); ?>,
                    backgroundColor: [
                        '#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40', '#E7E9ED', '#71B37C'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                legend: { position: 'bottom', labels: { boxWidth: 12 } }
            }
        });
    }
});
</script>

<!-- Print Styles -->
<style>
@media print {
    body * { visibility: hidden; }
    .container-fluid, .container-fluid * { visibility: visible; }
    .container-fluid { position: absolute; left: 0; top: 0; width: 100%; margin: 0; padding: 0; }
    .hidden-print { display: none !important; }
    .panel { border: 1px solid #ccc !important; box-shadow: none !important; margin-bottom: 5px; page-break-inside: avoid; }
    .table-responsive { overflow-x: visible !important; }
}
</style>

<?php include 'footer.php'; ?>