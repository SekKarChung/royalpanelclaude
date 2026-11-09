<div class="col-md-8">
            <?php if(!empty($_SESSION["alert_settings_success"])): ?>
          <div class="alert alert-success "><?php echo htmlspecialchars($_SESSION["alert_settings_message"] ?? 'Settings updated successfully'); ?></div>
        <?php unset($_SESSION["alert_settings_success"], $_SESSION["alert_settings_message"]); endif; ?>
           <?php if(!empty($_SESSION["alert_settings_error"])): ?>
          <div class="alert alert-danger "><?php echo htmlspecialchars($_SESSION["alert_settings_error_message"] ?? 'Failed to update settings. Please try again.'); ?></div>
        <?php unset($_SESSION["alert_settings_error"], $_SESSION["alert_settings_error_message"]); endif; ?>
  <div class="panel panel-default">
    <div class="panel-body">

      <form action="" method="post" enctype="multipart/form-data">
        <?php if (!empty($_SESSION["csrf_token"])): ?>
        <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, 'UTF-8')?>">
        <?php endif; ?>


<div class="settings-emails__block">
    <div class="settings-emails__block-title">
    Notification Settings   </div>
    <div class="settings-emails__block-body">
        <table>
            <thead>
            <tr>
                <th class="settings-emails__th-name"></th>
                <th class="settings-emails__th-actions"></th>
            </tr>
            </thead>
            <tbody>
                            <tr class="settings-emails__row <?=($settings["alert_apibalance"] == 1 ? 'grey' : '')?>">
                <td>
                    <div class="settings-emails__row-name">API Low Balance</div>
                    <div class="settings-emails__row-description <?=($settings["alert_apibalance"] == 1 ? 'grey' : '')?>">
                    You'll get a notification if your balance drops below the amount you set.                 </div>
                </td>
                <td class="settings-emails__td-actions">

                          <?php if($settings["alert_apibalance"] == 2): ?>
                  <div class="tt" style="font-size: 1.5em;">
                       <a href="<?=site_url('admin/settings/alert/off/alert_apibalance')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">
<span class="text-success"><i class="fa-solid fa-toggle-on fa-lg"></i></span></a>
</div>
                        <?php else: ?>
                         <div class="tt" style="font-size: 1.5em;">

 <a href="<?=site_url('admin/settings/alert/on/alert_apibalance')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">

<span style="color: #999;"><i class="fa-solid fa-toggle-off fa-lg"></i></span>

</a> </div>
                        <?php endif; ?>
                </td>

            </tr>


                            <tr class="settings-emails__row <?=($settings["alert_newmanuelservice"] == 1 ? 'grey' : '')?>">
                <td>
                    <div class="settings-emails__row-name">New Manual Order Notification</div>
                    <div class="settings-emails__row-description <?=($settings["alert_newmanuelservice"] == 1 ? 'grey' : '')?>">
                    Notification sent if new manual orders are received.</div>
                </td>
                <td class="settings-emails__td-actions">

              <?php if($settings["alert_newmanuelservice"] == 2): ?>
                  <div class="tt" style="font-size: 1.5em;">
                       <a href="<?=site_url('admin/settings/alert/off/alert_newmanuelservice')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">
<span class="text-success"><i class="fa-solid fa-toggle-on fa-lg"></i></span></a>
</div>
                        <?php else: ?>
                         <div class="tt" style="font-size: 1.5em;">

 <a href="<?=site_url('admin/settings/alert/on/alert_newmanuelservice')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">

<span style="color: #999;"><i class="fa-solid fa-toggle-off fa-lg"></i></span>

</a> </div>
                        <?php endif; ?>
                </td>

            </tr>


                            <tr class="settings-emails__row <?=($settings["alert_newpayment"] == 1 ? 'grey' : '')?>">
                <td>
                    <div class="settings-emails__row-name">New Payment Notice</div>
                    <div class="settings-emails__row-description <?=($settings["alert_newpayment"] == 1 ? 'grey' : '')?>">
                    Notification will be sent if new payment is received.</div>
                </td>
                <td class="settings-emails__td-actions">

                 <?php if($settings["alert_newpayment"] == 2): ?>
                  <div class="tt" style="font-size: 1.5em;">
                       <a href="<?=site_url('admin/settings/alert/off/alert_newpayment')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">
<span class="text-success"><i class="fa-solid fa-toggle-on fa-lg"></i></span></a>
</div>
                        <?php else: ?>
                         <div class="tt" style="font-size: 1.5em;">

 <a href="<?=site_url('admin/settings/alert/on/alert_newpayment')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">

<span style="color: #999;"><i class="fa-solid fa-toggle-off fa-lg"></i></span>

</a> </div>
                        <?php endif; ?>
                </td>

            </tr>

             <tr class="settings-emails__row <?=($settings["alert_newbankpayment"] == 1 ? 'grey' : '')?>">
                <td>
                    <div class="settings-emails__row-name">New Bank Payment Request Notification</div>
                    <div class="settings-emails__row-description <?=($settings["alert_newbankpayment"] == 1 ? 'grey' : '')?>">
                    Notification will be sent if new payment request is received.</div>
                </td>
                <td class="settings-emails__td-actions">

                 <?php if($settings["alert_newbankpayment"] == 2): ?>
                  <div class="tt" style="font-size: 1.5em;">
                       <a href="<?=site_url('admin/settings/alert/off/alert_newbankpayment')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">
<span class="text-success"><i class="fa-solid fa-toggle-on fa-lg"></i></span></a>
</div>
                        <?php else: ?>
                         <div class="tt" style="font-size: 1.5em;">

 <a href="<?=site_url('admin/settings/alert/on/alert_newbankpayment')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">

<span style="color: #999;"><i class="fa-solid fa-toggle-off fa-lg"></i></span>

</a> </div>
                        <?php endif; ?>
                </td>

            </tr>


                            <tr class="settings-emails__row <?=($settings["alert_failorder"] == 1 ? 'grey' : '')?>">
                <td>
                    <div class="settings-emails__row-name">New Failed Order Notification</div>
                    <div class="settings-emails__row-description <?=($settings["alert_failorder"] == 1 ? 'grey' : '')?>">
                    Notification will be sent if new failed order is received.</div>
                </td>
                <td class="settings-emails__td-actions">

             <?php if($settings["alert_failorder"] == 2): ?>
                  <div class="tt" style="font-size: 1.5em;">
                       <a href="<?=site_url('admin/settings/alert/off/alert_failorder')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">
<span class="text-success"><i class="fa-solid fa-toggle-on fa-lg"></i></span></a>
</div>
                        <?php else: ?>
                         <div class="tt" style="font-size: 1.5em;">

 <a href="<?=site_url('admin/settings/alert/on/alert_failorder')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">

<span style="color: #999;"><i class="fa-solid fa-toggle-off fa-lg"></i></span>

</a> </div>
                        <?php endif; ?>
                </td>

            </tr>


                            <tr class="settings-emails__row <?=($settings["alert_serviceapialert"] == 1 ? 'grey' : '')?>">
                <td>
                    <div class="settings-emails__row-name">Changing Provider Information</div>
                    <div class="settings-emails__row-description <?=($settings["alert_serviceapialert"] == 1 ? 'grey' : '')?>">
                    You will receive notifications of All Updates Related to the Services at the Service Provider.</div>
                </td>
                <td class="settings-emails__td-actions">


                    <?php if($settings["alert_serviceapialert"] == 2): ?>
                  <div class="tt" style="font-size: 1.5em;">
                       <a href="<?=site_url('admin/settings/alert/off/alert_serviceapialert')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">
<span class="text-success"><i class="fa-solid fa-toggle-on fa-lg"></i></span></a>
</div>
                        <?php else: ?>
                         <div class="tt" style="font-size: 1.5em;">

 <a href="<?=site_url('admin/settings/alert/on/alert_serviceapialert')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">

<span style="color: #999;"><i class="fa-solid fa-toggle-off fa-lg"></i></span>

</a> </div>
                        <?php endif; ?>
                </td>
            </tr>

                            <tr class="settings-emails__row <?=($settings["alert_newticket"] == 1 ? 'grey' : '')?>">
                <td>
                    <div class="settings-emails__row-name">New Support Notice</div>
                    <div class="settings-emails__row-description <?=($settings["alert_newticket"] == 1 ? 'grey' : '')?>">
                    You will be notified when a new ticket is created.                    </div>
                </td>
                <td class="settings-emails__td-actions">

                          <?php if($settings["alert_newticket"] == 2): ?>
                  <div class="tt" style="font-size: 1.5em;">
                       <a href="<?=site_url('admin/settings/alert/off/alert_newticket')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">
<span class="text-success"><i class="fa-solid fa-toggle-on fa-lg"></i></span></a>
</div>
                        <?php else: ?>
                         <div class="tt" style="font-size: 1.5em;">

 <a href="<?=site_url('admin/settings/alert/on/alert_newticket')?>" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i>';" class="text-decoration-none">

<span style="color: #999;"><i class="fa-solid fa-toggle-off fa-lg"></i></span>

</a> </div>
                        <?php endif; ?>
                </td>
            </tr>

                        </tbody>
        </table>
    </div>
</div>
<div class="settings-emails__block">
            <div class="settings-emails__block-title">Authorized Information</div>
        <div class="settings-emails__block-body">
            <table>
                <thead>
                <tr>
                    <th class="settings-emails__th-email-name"></th>
                    <th class="settings-emails__th-email-count"></th>
                    <th class="settings-emails__th-actions"></th>
                </tr>
                </thead>
                <tbody>
                                    <tr class="settings-emails__row">
                        <td>
                            <div class="settings-emails__row-name"><?=htmlspecialchars($settings["admin_mail"] ?? 'Not Set', ENT_QUOTES, 'UTF-8')?></div>
                        </td>
                        <td>
                            <div class="settings-emails__row-emails-count">
<?php

$count = 0;
if($settings["alert_apibalance"] == 2 ){
    $count = $count+1;
}
if($settings["alert_failorder"] == 2 ){
    $count = $count+1;
}
if($settings["alert_newmanuelservice"] == 2 ){
    $count = $count+1;
}
if($settings["alert_serviceapialert"] == 2 ){
    $count = $count+1;
}
if($settings["alert_newbankpayment"] == 2 ){
    $count = $count+1;
}
if($settings["alert_newpayment"] == 2 ){
    $count = $count+1;
}
if($settings["alert_newticket"] == 2 ){
    $count = $count+1;
}


                            echo "$count Active notifications"; ?>
                            </div>
                        </td>
                        <td class="settings-emails__td-actions">
                       <a href="javascript:;" onclick="showMe('gizlebeni');" class="btn btn-xs btn-default">
                       Edit                    </a>
                        </td>
                    </tr>

                                </tbody>
            </table>
        </div>

</div>
<div id="gizlebeni" class="row" style="display: none;">

             <div class="form-group col-md-6">
           <label class="control-label">Email Address to Receive Notification <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The email address where all notification alerts will be sent"></span></label>
            <input type="email" id="admin_mail" class="form-control" name="admin_mail" value="<?=htmlspecialchars($settings["admin_mail"] ?? '', ENT_QUOTES, 'UTF-8')?>" required placeholder="admin@example.com">
            </div>

            <div class="form-group col-md-6">
            <label class="control-label">Notification Phone Number <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The phone number where SMS notification alerts will be sent"></span></label>
            <input type="tel" id="admin_telephone" class="form-control" name="admin_telephone" value="<?=htmlspecialchars($settings["admin_telephone"] ?? '', ENT_QUOTES, 'UTF-8')?>" pattern="[0-9+\-\s]{10,20}" placeholder="+1234567890">
            </div>

             </div>
<hr>
        <div class="row">
          <div class="col-md-12 form-group">
            <label for="alert_type" class="control-label">Notification Form <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Choose how notifications are delivered: Email only, SMS only, or both Email and SMS"></span></label>
            <select id="alert_type" class="form-control" name="alert_type">
              <option value="3" <?= $settings["alert_type"] == 3 ? "selected" : null; ?> >Email and SMS</option>
              <option value="2" <?= $settings["alert_type"] == 2 ? "selected" : null; ?>>Email</option>
              <option value="1" <?= $settings["alert_type"] == 1 ? "selected" : null; ?>>SMS</option>
            </select>
          </div>
        <div class="form-group col-md-6">
            <label for="resetsms" class="control-label">Password Renewal via SMS <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Allow users to reset their password via SMS verification code"></span></label>
            <select id="resetsms" class="form-control" name="resetsms">
              <option value="2" <?= $settings["resetpass_sms"] == 2 ? "selected" : null; ?> >Active</option>
              <option value="1" <?= $settings["resetpass_sms"] == 1 ? "selected" : null; ?>>Passive</option>
            </select>
          </div>
          <div class="form-group col-md-6">
            <label for="resetmail" class="control-label">Password Renewal by Email <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Allow users to reset their password via email verification link"></span></label>
            <select id="resetmail" class="form-control" name="resetmail">
              <option value="2" <?= $settings["resetpass_email"] == 2 ? "selected" : null; ?> >Active</option>
              <option value="1" <?= $settings["resetpass_email"] == 1 ? "selected" : null; ?>>Passive</option>
            </select>
          </div>

          <div class="col-md-12 help-block">
         <small>SMS is the healthiest notification method.</small>
        </div>
        </div>
        <hr>
        <div class="row">
          <div class="col-md-3 form-group">
            <label for="sms_provider" class="control-label">SMS Provider <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Select the SMS gateway provider used to send notification messages"></span></label>
            <select id="sms_provider" class="form-control" name="sms_provider">
              <option value="bizimsms" <?= $settings["sms_provider"] == "bizimsms" ? "selected" : null; ?> >Bizimsms</option>
              <option value="netgsm" <?= $settings["sms_provider"] == "netgsm" ? "selected" : null; ?> >NetGSM</option>
            </select>
          </div>
          <div class="form-group col-md-3">
            <label for="sms_title" class="control-label">SMS Header <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The sender name/ID that appears as the SMS originator on recipients' phones"></span></label>
            <input type="text" id="sms_title" class="form-control" name="sms_title" value="<?=htmlspecialchars($settings["sms_title"] ?? '', ENT_QUOTES, 'UTF-8')?>">
          </div>
          <div class="form-group col-md-3">
            <label for="sms_user" class="control-label">Username <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Your SMS provider account username or API key"></span></label>
            <input type="text" id="sms_user" class="form-control" name="sms_user" value="<?=htmlspecialchars($settings["sms_user"] ?? '', ENT_QUOTES, 'UTF-8')?>">
          </div>
          <div class="form-group col-md-3">
            <label for="sms_pass" class="control-label">password <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Your SMS provider account password or API secret key"></span></label>
            <input type="password" id="sms_pass" class="form-control" name="sms_pass" value="<?=htmlspecialchars($settings["sms_pass"] ?? '', ENT_QUOTES, 'UTF-8')?>" autocomplete="new-password">
          </div>
          <div class="col-md-12 help-block">
         <small><i class="fa fa-warning"></i> <code>Bizim SMS</code> Type your API Key in the password section for.</small><br>
         <small>Pay attention to Turkish characters when writing the SMS Title..</small>
         </div>
        </div>
        <hr>
        <div class="row">
          <div class="form-group col-md-6">
            <label for="smtp_user" class="control-label">Email <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The SMTP email address used to send outgoing notification emails"></span></label>
            <input type="text" id="smtp_user" class="form-control" name="smtp_user" value="<?=htmlspecialchars($settings["smtp_user"] ?? '', ENT_QUOTES, 'UTF-8')?>">
          </div>
          <div class="form-group col-md-6">
            <label for="smtp_pass" class="control-label">E mail password <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The password or app-specific password for the SMTP email account"></span></label>
            <input type="password" id="smtp_pass" class="form-control" name="smtp_pass" value="<?=htmlspecialchars($settings["smtp_pass"] ?? '', ENT_QUOTES, 'UTF-8')?>" autocomplete="new-password">
          </div>
          <div class="form-group col-md-6">
            <label for="smtp_server" class="control-label">SMTP Server <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The hostname of your SMTP server (e.g. smtp.gmail.com)"></span></label>
            <input type="text" id="smtp_server" class="form-control" name="smtp_server" value="<?=htmlspecialchars($settings["smtp_server"] ?? '', ENT_QUOTES, 'UTF-8')?>">
          </div>
          <div class="form-group col-md-3">
            <label for="smtp_port" class="control-label">SMTP Port <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The port number for your SMTP server (e.g. 587 for TLS, 465 for SSL, 25 for none)"></span></label>
            <input type="text" id="smtp_port" class="form-control" name="smtp_port" value="<?=htmlspecialchars($settings["smtp_port"] ?? '', ENT_QUOTES, 'UTF-8')?>">
          </div>
          <div class="col-md-3 form-group">
            <label for="smtp_protocol" class="control-label">SMTP Protocol <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Select the encryption protocol: TLS (recommended), SSL, or no encryption"></span></label>
            <select id="smtp_protocol" class="form-control" name="smtp_protocol">
              <option value="0" <?= $settings["smtp_protocol"] == 0 ? "selected" : null; ?> >no</option>
              <option value="tls" <?= $settings["smtp_protocol"] == "tls" ? "selected" : null; ?>>TLS</option>
              <option value="ssl" <?= $settings["smtp_protocol"] == "ssl" ? "selected" : null; ?>>SSL</option>
            </select>
          </div>
        </div>

        <hr>
        <button type="submit" class="btn btn-primary">Update</button>
      </form>

<script type="text/javascript">
// show/hide
function showMe(blockId) {
     var element = document.getElementById(blockId);
     var currentDisplay = element.style.display;

     if (currentDisplay === 'none' || currentDisplay === '') {
          element.style.display = 'block';
     } else {
          element.style.display = 'none';
     }
}

// S-ADM-06: notification on/off toggles are POST + CSRF; never put the token in a URL.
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
        while (el && el.tagName !== "A") { el = el.parentElement; }
        if (!el) return;
        var href = el.getAttribute("href") || "";
        if (!/\/admin\/settings\/alert\/(on|off)\//.test(href)) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        submitPost(href);
    }, true);
})();
</script>