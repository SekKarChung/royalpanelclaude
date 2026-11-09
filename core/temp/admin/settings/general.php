<div class="col-md-8">
        <?php if( $success ): ?>
          <div class="alert alert-success "><?php echo $successText; ?></div>
        <?php endif; ?>
           <?php if( $error ): ?>
          <div class="alert alert-danger "><?php echo $errorText; ?></div>
        <?php endif; ?>

  <div class="panel panel-default">
    <div class="panel-body">
      <form action="" method="post" enctype="multipart/form-data" id="new">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">

        <div class="form-group">
          <div class="row">
            <div class="col-md-10">
              <label for="preferenceLogo" class="control-label">Logo <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Upload your panel logo. Recommended: 200x80px PNG"></span></label>
              <input type="file" name="logo" id="preferenceLogo" accept="image/png, image/jpeg, image/jpg, image/gif">
                        <p class="help-block">200 x 80px .png are the recommended sizes</p>
            </div>
            <div class="col-md-2">
              <?php if( $settings["site_logo"] ):  ?>
                <div class="setting-block__image">
                      <img class="img-thumbnail" src="<?=htmlspecialchars($settings["site_logo"], ENT_QUOTES, 'UTF-8')?>" alt="Current panel logo">
                    <div class="setting-block__image-remove">
                      <a href="" data-toggle="modal" data-target="#confirmChange" data-href="<?=htmlspecialchars(site_url("admin/settings/general/delete-logo"), ENT_QUOTES, 'UTF-8')?>"><span class="fa fa-remove"></span></a>
                    </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <div class="form-group">
          <div class="row">
            <div class="col-md-11">
              <label for="preferenceFavicon" class="control-label">Favicon <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Upload your browser tab favicon. Recommended: 16x16px PNG"></span></label>
              <input type="file" name="favicon" id="preferenceFavicon" accept="image/png, image/jpeg, image/jpg, image/gif">
                        <p class="help-block">16 x 16px .png are the recommended sizes</p>
            </div>
            <div class="col-md-1">
              <?php if( $settings["favicon"] ):  ?>
                <div class="setting-block__image">
                    <img class="img-thumbnail" src="<?=htmlspecialchars($settings["favicon"], ENT_QUOTES, 'UTF-8')?>" alt="Current favicon">
                    <div class="setting-block__image-remove">
                      <a href="" data-toggle="modal" data-target="#confirmChange" data-href="<?=htmlspecialchars(site_url("admin/settings/general/delete-favicon"), ENT_QUOTES, 'UTF-8')?>"><span class="fa fa-remove"></span></a>
                    </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
   <hr>
   <div class="form-group">
          <label class="control-label">Panel Name <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The display name of your SMM panel shown throughout the site"></span></label>
          <input type="text" class="form-control" name="name" maxlength="255" required value="<?=htmlspecialchars($settings["site_name"], ENT_QUOTES, 'UTF-8')?>">
        </div>

        <div class="form-group">
                            <label class="control-label" for="createorderform-currency">Currency <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Select the default currency for your panel. Exchange rates update automatically when changed"></span></label>


                            <div class="alert alert-info" ><p style="color:#D90429;">
Note : If you changed currency something to something then wait 5min for changing rates according to you currency.</p></div>

                            <select class="form-control" name="site_currency" >

                                 <?php
                                foreach($currencies as $curr){
                                    if($settings["site_currency"] == $curr["id"]){
                                        echo '<option selected value="'.(int)$curr["id"].'">'.htmlspecialchars($curr["name"], ENT_QUOTES, 'UTF-8').'</option>';
                                    }else{
                                        echo '<option value="'.(int)$curr["id"].'">'.htmlspecialchars($curr["name"].' ( '.$curr["symbol"].' )', ENT_QUOTES, 'UTF-8').'</option>';
                                    }
                                }

                        ?>

                                                            </select>
                        </div>




                       <div class="form-group">
          <label class="control-label">Currency Converter <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the currency converter feature for users to switch between currencies"></span></label>
          <select class="form-control" name="cr_onn">
            <option value="1" <?= $settings["cr_onn"] == 1 ? "selected" : null; ?>>
Off

</option>
            <option value="2" <?= $settings["cr_onn"] == 2 ? "selected" : null; ?> >
On
</option>
          </select>
        </div>

        <div class="row">
          <div class="form-group col-md-6">
            <label class="control-label" for="userBalancePrecision">User balance rounding format <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Controls how user balances are displayed. Stored ledger values keep their full precision"></span></label>
            <select class="form-control" name="user_balance_precision" id="userBalancePrecision">
              <option value="0" <?= (int)($settings["user_balance_precision"] ?? 2) === 0 ? "selected" : "" ?>>Ones (1)</option>
              <option value="1" <?= (int)($settings["user_balance_precision"] ?? 2) === 1 ? "selected" : "" ?>>Tenths (1.1)</option>
              <option value="2" <?= (int)($settings["user_balance_precision"] ?? 2) === 2 ? "selected" : "" ?>>Hundredth (1.11)</option>
              <option value="3" <?= (int)($settings["user_balance_precision"] ?? 2) === 3 ? "selected" : "" ?>>Thousandth (1.111)</option>
            </select>
            <p class="help-block">Controls how user balances are displayed. Stored ledger values keep their full precision.</p>
          </div>
          <div class="form-group col-md-6">
            <label class="control-label" for="rateRoundingPrecision">Services and Orders Rate rounding <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Controls displayed service rates and order charges without reducing internal calculation precision"></span></label>
            <select class="form-control" name="rate_rounding_precision" id="rateRoundingPrecision">
              <option value="0" <?= (int)($settings["rate_rounding_precision"] ?? 4) === 0 ? "selected" : "" ?>>Ones (1)</option>
              <option value="1" <?= (int)($settings["rate_rounding_precision"] ?? 4) === 1 ? "selected" : "" ?>>Tenths (1.1)</option>
              <option value="2" <?= (int)($settings["rate_rounding_precision"] ?? 4) === 2 ? "selected" : "" ?>>Hundredth (1.11)</option>
              <option value="3" <?= (int)($settings["rate_rounding_precision"] ?? 4) === 3 ? "selected" : "" ?>>Thousandth (1.111)</option>
              <option value="4" <?= (int)($settings["rate_rounding_precision"] ?? 4) === 4 ? "selected" : "" ?>>Ten-Thousandth (1.1111)</option>
            </select>
            <p class="help-block">Controls displayed service rates and order charges without reducing internal calculation precision.</p>
          </div>
        </div>

        <div class="form-group">
          <label class="control-label" for="minimumDripfeedInterval">Minimum drip-feed interval <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The minimum interval accepted for drip-feed orders across every service, including API orders"></span></label>
          <div class="input-group">
            <input type="number" class="form-control" name="minimum_dripfeed_interval" id="minimumDripfeedInterval" min="1" max="525600" step="1" required value="<?=htmlspecialchars((string)($settings["minimum_dripfeed_interval"] ?? 1), ENT_QUOTES, 'UTF-8')?>">
            <span class="input-group-addon">minutes</span>
          </div>
          <p class="help-block">The minimum interval accepted for drip-feed orders across every service, including API orders.</p>
        </div>


     <div class="form-group">
            <label class="control-label">Time period <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Select the timezone used for displaying dates and times throughout the panel"></span></label>
            <select class="form-control" name="timezone">
                        <?php
                                foreach($timezones as $timezoneKey => $timezoneVal){
                                    if($settings["site_timezone"] == $timezoneVal["timezone"]){
                                        echo '<option selected value="'.$timezoneVal["timezone"].'">'.$timezoneVal["label"].'</option>';
                                    }else{
                                        echo '<option value="'.$timezoneVal["timezone"].'">'.$timezoneVal["label"].'</option>';
                                    }
                                }

                        ?>
              </select>
          </div>
        <div class="form-group">
          <label class="control-label">Maintenance mode <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Toggle maintenance mode. When On, the site shows a maintenance page to visitors instead of the normal site"></span></label>
          <select class="form-control" name="site_maintenance">
            <option value="1" <?= $settings["site_maintenance"] == 1 ? "selected" : null; ?>>On</option>
            <option value="2" <?= $settings["site_maintenance"] == 2 ? "selected" : null; ?> >Off</option>
          </select>
        </div>
        <hr>


          <!-- start -->

         <div class="row">
          <div class="form-group col-md-6">

          <label class="control-label">Transfer funds <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the ability for users to transfer funds between their accounts"></span></label>
          <select class="form-control" name="enable_transfer_funds">
            <option value="1" <?= $settings["enable_transfer_funds"] == 1 ? "selected" : null; ?>>Enabled</option>
            <option value="2" <?= $settings["enable_transfer_funds"] == 2 ? "selected" : null; ?> >Disabled</option>
          </select>
          </div>

          <div class="form-group col-md-6">
                <label class="control-label">Coupon Code <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the coupon code feature allowing users to apply discount codes at checkout"></span></label>
         <select class="form-control" name="coupon_code">
            <option value="1" <?= $settings["coupon_code"] == 1 ? "selected" : null; ?>>Enabled</option>
            <option value="2" <?= $settings["coupon_code"] == 2 ? "selected" : null; ?> >Disabled</option>
          </select>
          </div>
          </div>
        <hr>

        <!-- end -->

        <div class="form-group">
          <label class="control-label">Support System <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the ticket-based support system for customer inquiries"></span></label>
          <select class="form-control" name="ticket_system">
            <option value="2" <?= $settings["ticket_system"] == 2 ? "selected" : null; ?> >On</option>
            <option value="1" <?= $settings["ticket_system"] == 1 ? "selected" : null; ?>>Off</option>
          </select>
        </div>
                <?php if( $settings["ticket_system"] == 2): ?>
        <div class="form-group">
          <label class="control-label">Maximum pending tickets per user <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Limit the number of open/unresolved support tickets a single user can have at once"></span></label>
          <select class="form-control" name="max_ticket">
            <option value="1" <?= $settings["max_ticket"] == 1 ? "selected" : null; ?>>1</option>
<option value="2" <?= $settings["max_ticket"] == 2 ? "selected" : null; ?>>2 (Suggested)</option>
<option value="3" <?= $settings["max_ticket"] == 3 ? "selected" : null; ?>>3</option>
<option value="4" <?= $settings["max_ticket"] == 4 ? "selected" : null; ?>>4</option>
<option value="5" <?= $settings["max_ticket"] == 5 ? "selected" : null; ?>>5</option>
<option value="6" <?= $settings["max_ticket"] == 6 ? "selected" : null; ?>>6</option>
<option value="7" <?= $settings["max_ticket"] == 7 ? "selected" : null; ?>>7</option>
<option value="8" <?= $settings["max_ticket"] == 8 ? "selected" : null; ?>>8</option>
<option value="9" <?= $settings["max_ticket"] == 9 ? "selected" : null; ?>>9</option>
<option value="99" <?= $settings["max_ticket"] == 99 ? "selected" : null; ?>>Unlimited</option>
          </select>
        </div> <hr />
    <?php endif; ?>


              <div class="form-group">
          <label class="control-label">New User <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable new user registration on the panel"></span></label>
          <select class="form-control" name="registration_page">
            <option value="2" <?= $settings["register_page"] == 2 ? "selected" : null; ?>>On</option>
            <option value="1" <?= $settings["register_page"] == 1 ? "selected" : null; ?>>Off</option>
          </select>
        </div>
        <div class="form-group">
          <label class="control-label">Number Field <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable a custom phone number field during user registration"></span></label>
          <select class="form-control" name="skype_area">
            <option value="2" <?= $settings["skype_area"] == 2 ? "selected" : null; ?>>Enable</option>
            <option value="1" <?= $settings["skype_area"] == 1 ? "selected" : null; ?>>Disable</option>
          </select>
        </div>

        <div class="form-group">
          <label class="control-label">Namespace <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the ability for users to set a custom username/namespace"></span></label>
          <select class="form-control" name="name_secret">
            <option value="2" <?= $settings["name_secret"] == 2 ? "selected" : null; ?>>Enable</option>
            <option value="1" <?= $settings["name_secret"] == 1 ? "selected" : null; ?>>Disable</option>
          </select>
        </div>

        <div class="form-group">
          <label class="control-label">contract at registration <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Require users to accept terms and conditions during registration"></span></label>
          <select class="form-control" name="terms_checkbox">
            <option value="2" <?= $settings["terms_checkbox"] == 2 ? "selected" : null; ?>>Enable</option>
            <option value="1" <?= $settings["terms_checkbox"] == 1 ? "selected" : null; ?>>Disable</option>
          </select>
        </div>
        <div class="form-group">
          <label class="control-label">Confirmation at order <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Require users to confirm terms before placing a new order"></span></label>
          <select class="form-control" name="neworder_terms">
            <option value="2" <?= $settings["neworder_terms"] == 2 ? "selected" : null; ?>>Enable</option>
            <option value="1" <?= $settings["neworder_terms"] == 1 ? "selected" : null; ?>>Disable</option>
          </select>
        </div>

         <div class="row">
            <div class="form-group col-md-6">
                <label class="control-label">I forgot my password <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the password reset feature on the login page"></span></label>
                <select class="form-control" name="resetpass">
                  <option value="2" <?= $settings["resetpass_page"] == 2 ? "selected" : null; ?> >Enable</option>
                  <option value="1" <?= $settings["resetpass_page"] == 1 ? "selected" : null; ?>>Disable</option>
                </select>
            </div>

            <div class="form-group col-md-6">
                <label class="control-label">Transfer funds percentage <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Fee percentage charged when users transfer funds to each other (0-100%)"></span></label>
                <input type="number" min="0" max="100" step="0.01" value="<?=htmlspecialchars((string)$settings["fundstransfer_fees"], ENT_QUOTES, 'UTF-8')?>" class="form-control" name="fundstransfer_fees">
            </div>
        </div>
        <hr>
      <div class="row">
        <div class="form-group col-md-6">
            <label class="control-label">service list <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Control who can view the services list: everyone (including guests) or logged-in members only"></span></label>
            <select class="form-control" name="service_list">
              <option value="2" <?php if($settings["service_list"] == 2){ echo "selected"; } ?>>Open to everyone</option>
              <option value="1" <?php if($settings["service_list"] == 1){ echo "selected"; } ?>>members only</option>
            </select>
        </div>

         <div class="form-group col-md-6">
            <label class="control-label">Auto Refill <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable the automatic refill feature that lets users auto-top-up their balance"></span></label>
            <select class="form-control" name="auto_refill">
              <option value="2" <?php if($settings["auto_refill"] == 2){ echo "selected"; } ?>>Enable</option>
              <option value="1" <?php if($settings["auto_refill"] == 1){ echo "selected"; } ?>>Disable</option>
            </select> </div>
        <div class="form-group col-md-6">
            <label class="control-label">Average completion times <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Show estimated average completion time for each service to help users choose"></span></label>
            <select class="form-control" name="avarage">
              <option value="2" <?php if($settings["avarage"] == 2){ echo "selected"; } ?>>Enable</option>
              <option value="1" <?php if($settings["avarage"] == 1){ echo "selected"; } ?>>Disable</option>
            </select>
        </div>

            <div class="form-group col-md-6">
            <label class="control-label">If Service Down on Provider <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Action when a provider reports a service as down: Just Alert sends a notification, Warn &amp; Disable also hides the service"></span></label>
            <select class="form-control" name="ser_sync">
              <option value="2" <?= $settings["ser_sync"] == 2 ? "selected" : null; ?> >Just Alert</option>
              <option value="1" <?= $settings["ser_sync"] == 1 ? "selected" : null; ?>>Warn & Disable Service</option>
            </select>
        </div>
        </div>
<hr>
<div class="row">
<div class="form-group col-md-6">
            <label class="control-label">SMS Verification <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Require users to verify their phone number via SMS code before accessing the panel"></span></label>
            <select class="form-control" name="sms_verify">
              <option value="2" <?= $settings["sms_verify"] == 2 ? "selected" : null; ?> >Enable</option>
              <option value="1" <?= $settings["sms_verify"] == 1 ? "selected" : null; ?>>Disable</option>
            </select>
        </div>
        <div class="form-group col-md-6">
            <label class="control-label">Email Verification <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Require users to verify their email address before accessing the panel"></span></label>
            <select class="form-control" name="mail_verify">
              <option value="2" <?php if($settings["mail_verify"] == 2){ echo "selected"; } ?>>Enable</option>
              <option value="1" <?php if($settings["mail_verify"] == 1){ echo "selected"; } ?>>Disable</option>
            </select>
        </div>
    </div>
        <hr />




        <hr/>
<div class="alert" style="background-color:rgba(252, 98, 56); color: #fff;">
        <div class="form-group">
                      <label class="control-label">Admin 2fa <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable two-factor authentication for admin accounts for added security"></span></label>
            <select class="form-control" name="otp">
              <option value="2" <?= $settings["otp"] == 2 ? "selected" : null; ?> >Enable</option>
              <option value="1" <?= $settings["otp"] == 1 ? "selected" : null; ?>>Disable</option>
            </select>
        </div>
</div>

<hr>

        <!-- start -->


        <div style="background-color:rgba(6,122,221);color:#fff;" class="alert">
        <div class="row">
          <div class="form-group col-md-3">

           <label class="control-label">Google Login <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable Sign in with Google OAuth for user authentication"></span></label>
            <select class="form-control" name="google">
              <option value="2" <?php if($settings["google"] == 2){ echo "selected"; } ?>>Enable</option>
              <option value="1" <?php if($settings["google"] == 1){ echo "selected"; } ?>>Disable</option>
            </select>
          </div>

          <div class="form-group col-md-3">

          <label class="control-label">RedirectUri <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The OAuth redirect URL configured in your Google Cloud Console. Copy this into Google's authorized redirect URIs"></span></label>
          <input type="text" class="form-control"  value="<?php echo site_url("google")?>" disabled>

          </div>
          <div class="form-group col-md-3">
                     <label class="control-label">Client Id <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Your Google OAuth 2.0 Client ID from the Google Cloud Console credentials page"></span></label>
          <input type="password" class="form-control" name="gkey" value="<?=htmlspecialchars($settings["gkey"], ENT_QUOTES, 'UTF-8')?>" autocomplete="off">

          </div>

          <div class="form-group col-md-3">
                     <label class="control-label">Client Secret <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Your Google OAuth 2.0 Client Secret from the Google Cloud Console credentials page"></span></label>
          <input type="password" class="form-control" name="gsecret" value="<?=htmlspecialchars($settings["gsecret"], ENT_QUOTES, 'UTF-8')?>" autocomplete="off">

          </div>

        </div></div>
        <hr>

        <!-- end -->

        <div class="form-group">
          <label class="control-label">Music url<span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="URL to a background music file that will play on the panel. Leave empty to disable"></span></label>
          <textarea class="form-control" rows="2" name="music_url"><?=htmlspecialchars((string)$settings["music_url"], ENT_QUOTES, 'UTF-8')?></textarea>
        </div>

        <div class="form-group">
          <label class="control-label">Header Code Field (Visible on All Pages) <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Custom HTML, CSS, or JavaScript injected inside the &lt;head&gt; tag. Visible on every page"></span></label>
          <textarea class="form-control" rows="7" name="custom_header" placeholder='<style type="text/css">...</style>'><?=htmlspecialchars((string)$settings["custom_header"], ENT_QUOTES, 'UTF-8')?></textarea>
        </div>
        <div class="form-group">
          <label>Footer Code Field (Visible on All Pages) <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Custom HTML or JavaScript injected before the closing &lt;/body&gt; tag. Visible on every page"></span></label>
          <textarea class="form-control" rows="7" name="custom_footer" placeholder='<script>...</script>'><?=htmlspecialchars((string)$settings["custom_footer"], ENT_QUOTES, 'UTF-8')?></textarea>
        </div>
    <hr>
	<div class="form-group field-editgeneralform-skype_field required">
<label class="control-label" for="editgeneralform-skype_field">Banner Confirmation <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Activates banner popup notification on the panel"></span> </label>
          <select class="form-control" name="panner_confirmation">
            <option value="1" <?= $settings["panner_confirmation"] == 1 ? "selected" : null; ?> >Enabled</option>
            <option value="2" <?= $settings["panner_confirmation"] == 2 ? "selected" : null; ?>>Disabled</option>
          </select>
          </div>

        <div class="form-group">
          <label class="control-label">Banner text  (Ar) <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Banner notification text in Arabic, displayed when banner confirmation is enabled"></span></label>
          <input type="text" class="form-control" dir="rtl" name="banner_text_ar" value="<?=htmlspecialchars((string)$settings["banner_text_ar"], ENT_QUOTES, 'UTF-8')?>">
        </div>
        <div class="form-group">
          <label class="control-label">Banner text  (En) <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Banner notification text in English, displayed when banner confirmation is enabled"></span></label>
          <input type="text" class="form-control"  name="banner_text_en" value="<?=htmlspecialchars((string)$settings["banner_text_en"], ENT_QUOTES, 'UTF-8')?>">
        </div>

         <div class="form-group">
          <label class="control-label">Banner url <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The link that the banner notification redirects to when clicked"></span></label>
          <input type="text" class="form-control" name="banner_url" value="<?=htmlspecialchars((string)$settings["banner_url"], ENT_QUOTES, 'UTF-8')?>">
        </div>

          <hr>

        <!--  <div class="form-group field-editgeneralform-skype_field required">
<label class="control-label" for="editgeneralform-skype_field">Notifications Confirmation <div class="tooltip5">  <span class="fas fa-info-circle"></span><span class="tooltiptext5">(Enables mandatory email confirmation for the user after signing up)</span></div> </label>
          <select class="form-control" name="notifacon_popup">
            <option value="1" <?= $settings["notifacon_popup"] == 1 ? "selected" : null; ?> >Enabled</option>
            <option value="2" <?= $settings["notifacon_popup"] == 2 ? "selected" : null; ?>>Disabled</option>
          </select>
          </div>

           <div class="form-group">
          <label  class="control-label">Notifications message </label>
          <input type="text" class="form-control" name="notifications_message" value="<?=htmlspecialchars((string)$settings["notifications_message"], ENT_QUOTES, 'UTF-8')?>">
        </div>

         <div class="form-group">
          <label  class="control-label">Notifications Url </label>
          <input type="text" class="form-control" name="notifications_url" value="<?=htmlspecialchars((string)$settings["notifications_url"], ENT_QUOTES, 'UTF-8')?>">
        </div>

         <div class="form-group">
          <label  class="control-label">Notifications Url Text</label>
          <input type="text" class="form-control" name="notifications_url_text" value="<?=htmlspecialchars((string)$settings["notifications_url_text"], ENT_QUOTES, 'UTF-8')?>">
        </div> -->

        <div class="form-group">
          <label class="control-label">Scraper Proxy (Optional) <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Proxy URL for the Instagram browser scraper. Leave empty to use a direct connection. Format: http://user:pass@host:port"></span></label>
          <input type="text" class="form-control" name="scraper_proxy" value="<?=htmlspecialchars($settings["scraper_proxy"] ?? "", ENT_QUOTES, "UTF-8")?>" placeholder="e.g. http://user:pass@host:port or socks5://host:port">
          <p class="help-block">Proxy for Instagram browser scraper. Leave empty to use direct connection.</p>
        </div>

        <button type="submit" class="btn btn-primary">Update</button>
      </form>
    </div>
  </div>
</div>

<div class="modal modal-center fade" id="confirmChange" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" data-backdrop="static">
 <div class="modal-dialog modal-dialog-center" role="document">
   <div class="modal-content">
     <div class="modal-body text-center">
       <h4>Do you confirm Updates?</h4>
       <div align="center">
         <a class="btn btn-primary" href="" id="confirmYes">Yes</a>
         <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
       </div>
     </div>
   </div>
 </div>
</div>

<script>
// S-ADM-06: logo/favicon deletion is a POST + CSRF action; the token never goes in a URL.
(function () {
  function submitPost(action) {
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? (meta.getAttribute("content") || "") : "";
    var form = document.createElement("form");
    form.method = "post";
    form.action = action;
    form.style.display = "none";
    var input = document.createElement("input");
    input.type = "hidden";
    input.name = "csrf_token";
    input.value = token;
    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
  }
  window.addEventListener("click", function (e) {
    var el = e.target;
    while (el && el.id !== "confirmYes") { el = el.parentElement; }
    if (!el) return;
    var href = el.getAttribute("href") || "";
    if (!/\/admin\/settings\/general\/delete-(logo|favicon)/.test(href)) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    submitPost(href.split("?")[0]);
  }, true);
})();
</script>
