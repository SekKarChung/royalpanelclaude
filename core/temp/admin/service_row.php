<?php
    // Expects: $service, $c, $category, $currencyMap, $defaultCurrency
    $api_detail = json_decode($service["api_detail"], true) ?: [];
?>
<tr id="serviceshowcategory-<?=$c?>-<?=$service['service_id']?>" class="ui-state-default <?php if( $service["service_type"] == 1 ): echo "grey"; endif; ?>"  data-category="category-<?=$c?>" data-id="service-<?php echo $service["service_id"] ?>" data-service="<?php echo htmlspecialchars($service["service_name"]); ?>" data-api-service="<?php echo $service["api_service"]; ?>" data-category-name="<?php echo htmlspecialchars($category); ?>">
    <?php if( !empty($service["service_id"])  ):?>
    <td class="service-block__checker">
        <?php if($service["api_servicetype"]==1): echo '<div class="service-block__danger"></div>'; endif;?>
        <span></span>
        <label class="service-block__checkbox">
            <span class="service-block__drag handle" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                <path d="M7 2c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm6-8c1.104 0 2-.896 2-2s-.896-2-2-2-2 .896-2 2 .896 2 2 2zm0 2c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2zm0 6c-1.104 0-2 .896-2 2s.896 2 2 2 2-.896 2-2-.896-2-2-2z"></path>
                </svg>
            </span>
            <input id="svc-<?= (int)$service['service_id'] ?>" type="checkbox" class="selectOrder" name="service[<?= (int)$service['service_id'] ?>]" value="1">
        </label>
    </td>
    <td class="service-block__id"><?php echo $service["service_id"] ?></td>
    <td class="service-block__service"><?php if( $service["service_secret"] == 1 ): echo '<small data-toggle="tooltip" data-placement="top" title="" data-original-title="secret service"><i class="fa fa-lock"></i></small> '; endif; echo $service["service_name"]; ?></td>
    <td class="service-block__type" style="white-space:nowrap;">
    <?php 
        echo servicePackageType($service["service_package"]); 

        // Display "Subscription reselling" if api_servicetype is set to that
        if ($service["api_servicetype"] == 'Subscription reselling') {
            echo ' <span class="label label-info" style="font-size: 10px;">Reselling</span>';
        }

        // Show each flag independently so drip-feed doesn't gate the others
        if ($service["service_dripfeed"] == 2) {
            echo ' <i class="fa fa-tint" title="Drip-feed enabled"></i>';
        }
        if ($service["cancel_type"] == 2) {
            echo ' <i class="fa fa-ban" title="Cancel enabled"></i>';
        }
        if ($service["refill_type"] == 2) {
            echo ' <i class="fa fa-refresh" title="Refill enabled"></i>';
        }
    ?>
    </td>


    <td class="service-block__provider"><?php if( $service["service_api"] != 0 ): echo $service["api_name"]; else: echo "Manual"; endif;  ?> <?php if( $service["service_api"] != 0 ): echo '<div class="service-block__provider-value">'.$service["api_service"].'</div>'; endif; ?></td>
    <td class="service-block__rate">
        <?php
        $api_price = isset($api_detail["rate"]) ? (float)$api_detail["rate"] : null;
        $api_currency = strtoupper($api_detail['currency'] ?? '');
        $storePrice = (float)$service["service_price"];
        
        $converted_price = null;
        if ($api_price !== null && $api_currency && isset($currencyMap[$api_currency])) {
            $inverse_rate = (float)$currencyMap[$api_currency]['inverse'];
            if ($inverse_rate > 0) {
                $converted_price = $api_price * $inverse_rate;
            }
        }
        
        $priceMismatch = (
            $converted_price !== null
            && $service['service_type'] != 1
            && $service['service_api'] != 0
            && $storePrice < $converted_price
        );
        ?>
        
        <div class="price-main <?= $priceMismatch ? 'price--mismatch' : '' ?>">
            <?= rtrim(rtrim(number_format($storePrice, 4, '.', ''), '0'), '.') ?>
        </div>

        <?php if ($service["service_api"] != 0 && $api_price !== null): ?>
        <div class="api-price">
            <?php 
                if ($converted_price !== null) {
                    echo "<small>≈ " . $defaultCurrency['symbol'] . rtrim(rtrim(number_format($converted_price, 4, '.', ''), '0'), '.') . "</small>";
                } elseif ($api_price !== null) {
                    // Fallback if conversion isn't possible
                    $provider_curr_symbol = $currencyMap[$api_currency]['symbol'] ?? '';
                    echo "<small>" . $provider_curr_symbol . rtrim(rtrim(number_format($api_price, 4, '.', ''), '0'), '.');
                    if ($api_currency) echo " (" . $api_currency . ")";
                    echo "</small>";
                }
            ?>
        </div>
        <?php endif; ?>
    </td>
    <td class="service-block__minorder">
        <div><span class="service-sync__wrap"><?php if( $service["sync_min"] == 1): ?><div class="service-sync__icon"></div><?php endif; ?><span><?= $service["service_min"] ?></span></span></div>
        <?php 
        if( $service["sync_min"] == 0 && $service["service_api"] != 0):
        echo '<div class="service-block__provider-value">'.($api_detail["min"] ?? '').'</div>';
        endif;
        ?>
    </td>
    <td class="service-block__minorder">
        <div><span class="service-sync__wrap"><?php if( $service["sync_max"] == 1): ?><div class="service-sync__icon"></div><?php endif; ?><span><?= $service["service_max"] ?></span></span></div>
        <?php
        if( $service["sync_max"] == 0 && $service["service_api"] != 0):
        echo '<div class="service-block__provider-value">'.($api_detail["max"] ?? '').'</div>';
        endif; ?>
    </td>
    <td class="service-block__visibility">
        <div class="service-block__status-container">
            <div class="service-block__status-text">
            <?php if ($service["service_type"] == 1): ?>
                <span>Disabled</span>
                <?php if ($service["api_servicetype"] == 1): ?>
                <span class="fa fa-exclamation-circle" style="color:red;" title="Service provider has removed the service"></span>
                <?php endif; ?>
            <?php else: ?>
                <span>Enabled</span>
                <?php if ($service["api_servicetype"] == 1): ?>
                <span class="fa fa-exclamation-circle" style="color:red;" title="Service provider has removed the service"></span>
                <?php endif; ?>
            <?php endif; ?>
            </div>
        </div>
    </td>

    <td class="service-block__action">
        <div class="dropdown">
        <button type="button" class="btn btn-default btn-xs dropdown-toggle btn-xs-caret" data-toggle="dropdown">Actions <span class="caret"></span></button>
        <ul class="dropdown-menu">
            <?php 
            $isSubscription = in_array($service["service_package"], [11, 12, 13, 14, 15, 16]);
            $editAction = $isSubscription ? "edit_subscriptions" : "edit_service";
            $editLabel = $isSubscription ? "Edit Subscription" : "Edit Service";
            ?>
            <li><a style="cursor:pointer;"  data-toggle="modal" data-target="#modalDiv" data-action="<?=$editAction?>" data-id="<?=$service["service_id"]?>"><?=$editLabel?></a></li>
            <li><a style="cursor:pointer;"  data-toggle="modal" data-target="#modalDiv" data-action="edit_description" data-id="<?=$service["service_id"]?>">Edit Description</a></li>
            <?php if( $service["service_type"] == 1 ): $type = "service-active"; else: $type = "service-deactive"; endif; ?>
            <li><a href="javascript:void(0);" class="ajax-service-action" data-url="<?php echo site_url("admin/services/".$type."/".$service["service_id"]) ?>" data-action="<?=$type?>" data-id="<?=$service["service_id"]?>"><?php if( $service["service_type"] == 1 ): echo "Activate Service"; else: echo "Disable Service"; endif; ?></a></li>
            <li><a href="javascript:void(0);" class="ajax-service-action" data-url="<?php echo site_url("admin/services/del_price/".$service["service_id"]) ?>" data-action="del_price" data-id="<?=$service["service_id"]?>">Reset Discounts</a></li>
            <li><a href="#"data-toggle="modal" data-target="#confirmChange" data-href="<?php echo site_url("admin/services/delete/".$service["service_id"]) ?>">Delete service</a></li>

            <li>
            <a href="<?php echo site_url("admin/services/duplicate/".$service["service_id"]) ?>">
                Duplicate Service
            </a>
            </li>

        </ul>
        </div>
    </td>
    <?php endif; ?>
</tr>
