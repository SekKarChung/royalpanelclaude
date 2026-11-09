<?php
//edit_code.php
$id = $_POST["id"];
$int = $conn->prepare("SELECT * FROM integrations WHERE id=:id");
$int->execute(["id" => $id]);
$int = $int->fetch(PDO::FETCH_ASSOC);

// Specialized modal for WhatsApp button (integration id 29)
if ((int)$id === 29) {
    $serviceName   = 'WhatsApp';
    $defaultLabel  = 'WhatsApp';
    $fieldName     = 'wa_phone';
    $positionName  = 'wa_position';
    $messageName   = 'wa_message';
    $labelName     = 'wa_label';
    $mobileName    = 'wa_show_mobile';

    // Prefill values from config JSON (if present) or by parsing stored code
    $prev = [
        'username'    => '',
        'position'    => 'right',
        'message'     => '',
        'label'       => $defaultLabel,
        'show_mobile' => '1',
    ];

    // If config column exists and has data
    if (isset($int['config']) && is_string($int['config']) && strlen($int['config']) > 0) {
        $cfg = json_decode($int['config'], true);
        if (is_array($cfg) && (!empty($cfg['service']) && $cfg['service'] === 'whatsapp')) {
            $prev['username']    = isset($cfg['username']) ? (string)$cfg['username'] : $prev['username'];
            $prev['position']    = isset($cfg['position']) ? (string)$cfg['position'] : $prev['position'];
            $prev['message']     = isset($cfg['message']) ? (string)$cfg['message'] : $prev['message'];
            $prev['label']       = isset($cfg['label']) ? (string)$cfg['label'] : $prev['label'];
            $prev['show_mobile'] = isset($cfg['show_mobile']) ? (string)$cfg['show_mobile'] : $prev['show_mobile'];
        }
    }

    // Fallback: parse from saved HTML code
    if (empty($prev['username'])) {
        $codeHtml = isset($int['code']) ? (string)$int['code'] : '';
        if (preg_match('/data-phone="([^"]+)"/i', $codeHtml, $m))       { $prev['username'] = $m[1]; }
        if (preg_match('/href="https?:\/\/wa\.me\/([0-9]+)/i', $codeHtml, $m)) { $prev['username'] = $prev['username'] ?: $m[1]; }
        if (preg_match('/[?&]text=([^&"]+)/i', $codeHtml, $m))          { $prev['message'] = urldecode($m[1]); }
        if (preg_match('/data-position="(left|right)"/i', $codeHtml, $m)){ $prev['position'] = $m[1]; }
        if (preg_match('/data-label="([^"]*)"/i', $codeHtml, $m))       { $prev['label'] = $m[1]; }
        if (preg_match('/data-show-mobile="(0|1)"/i', $codeHtml, $m))   { $prev['show_mobile'] = $m[1]; }
    }

    // Build the simplified WhatsApp form (NO code area)
    $return  = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\n";
    $return .= "<input type=\"hidden\" name=\"csrf_token\" value=\"". $_SESSION["csrf_token"] ."\">\n";
    $return .= "  <div class=\"modal-body\">\n";
    $return .= "    <div id=\"editIntegrationError\" class=\"error-summary alert alert-danger hidden\"></div>\n";
    $return .= "    <div class=\"form edit-integration-modal-body\">\n";

    // Phone or link
    $return .= "      <div class=\"form-group\">\n";
    $return .= "        <label class=\"control-label\">Phone number or WhatsApp link</label>\n";
    $return .= "        <input type=\"text\" class=\"form-control\" name=\"{$fieldName}\" value=\"" . htmlspecialchars($prev['username']) . "\" placeholder=\"e.g. 60123456789 or https://wa.me/60123456789\">\n";
    $return .= "        <small class=\"form-text text-muted\">Use country code without + (e.g. MY: 60, US: 1). A full wa.me link is also accepted.</small>\n";
    $return .= "      </div>\n";

    // Position
    $return .= "      <div class=\"form-group\">\n";
    $return .= "        <label class=\"control-label\">Position</label>\n";
    $return .= "        <select class=\"form-control\" name=\"{$positionName}\">\n";
    $return .= "          <option value=\"left\""  . ($prev['position']==='left'  ?' selected':'') . ">Left</option>\n";
    $return .= "          <option value=\"right\"" . ($prev['position']==='right' ?' selected':'') . ">Right</option>\n";
    $return .= "        </select>\n";
    $return .= "      </div>\n";

    // Helpful extras (already supported by your handler): label, message, mobile visibility
    $return .= "      <div class=\"form-group\">\n";
    $return .= "        <label class=\"control-label\">Button label (optional)</label>\n";
    $return .= "        <input type=\"text\" class=\"form-control\" name=\"{$labelName}\" value=\"" . htmlspecialchars($prev['label']) . "\" placeholder=\"WhatsApp\">\n";
    $return .= "      </div>\n";

    $return .= "      <div class=\"form-group\">\n";
    $return .= "        <label class=\"control-label\">Pre-filled message (optional)</label>\n";
    $return .= "        <input type=\"text\" class=\"form-control\" name=\"{$messageName}\" value=\"" . htmlspecialchars($prev['message']) . "\" placeholder=\"Hi, I need help...\">\n";
    $return .= "      </div>\n";

    $return .= "      <div class=\"form-group\">\n";
    $return .= "        <label class=\"control-label\">Show on mobile</label>\n";
    $return .= "        <select class=\"form-control\" name=\"{$mobileName}\">\n";
    $return .= "          <option value=\"1\"" . ($prev['show_mobile']==='1'?' selected':'') . ">Yes</option>\n";
    $return .= "          <option value=\"0\"" . ($prev['show_mobile']==='0'?' selected':'') . ">No</option>\n";
    $return .= "        </select>\n";
    $return .= "      </div>\n";

    // Visibility
    $return .= "      <div class=\"form-group\">\n";
    $return .= "        <label class=\"control-label\">Visibility</label>\n";
    $return .= "        <select class=\"form-control\" name=\"visibility\">\n";
    $return .= "          <option value=\"1\"" . ((int)$int['visibility']===1?' selected':'') . ">All</option>\n";
    $return .= "          <option value=\"2\"" . ((int)$int['visibility']===2?' selected':'') . ">Not logged in</option>\n";
    $return .= "          <option value=\"3\"" . ((int)$int['visibility']===3?' selected':'') . ">Signed in</option>\n";
    $return .= "        </select>\n";
    $return .= "      </div>\n";

    $return .= "    </div>\n";
    $return .= "  </div>\n";
    $return .= "  <div class=\"modal-footer\">\n";
    $return .= "    <button type=\"submit\" class=\"btn btn-primary\">Update</button>\n";
    $return .= "    <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\n";
    $csrfToken = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
    $return .= "    <a href=\"#\" data-post-url=\"" . site_url("admin/settings/integrations/disabled/" . $id) . "\" data-confirm-text=\"Are you sure you want to deactivate this integration?\" class=\"btn btn-link pull-right deactivate-integration-btn\">deactivate</a>\n";
    $return .= "  </div>\n";
    $return .= "</form>\n";

    echo json_encode(["content" => $return, "title" => "Edit integration (ID: " . $id . ")"]);
    exit();
}

// Specialized modal for Facebook chat (integration id 32) and Telegram button (integration id 33)
if ((int)$id === 32 || (int)$id === 33) {
    // Determine integration type and set variables
    $isTelegram = (int)$id === 33;
    $isFacebook = (int)$id === 32;

    if ($isTelegram) {
        $serviceName     = 'Telegram';
        $defaultLabel    = 'Telegram';
        $placeholderText = 'e.g. @username or https://t.me/username';
        $helpText        = 'Enter Telegram username (with or without @) or full Telegram link (https://t.me/<username>). For bots, you can also add an optional "start" payload.';
        $fieldName       = 'tg_username';
        $positionName    = 'tg_position';
        $labelName       = 'tg_label';
        $mobileName      = 'tg_show_mobile';
    } else { // Facebook
        $serviceName     = 'Facebook Messenger';
        $defaultLabel    = 'Messenger';
        $placeholderText = 'e.g. yourpage or https://m.me/yourpage';
        $helpText        = 'Enter Facebook Page username or full Messenger link (https://m.me/<page>). You can optionally add a "ref" value for tracking.';
        $fieldName       = 'fb_page';
        $positionName    = 'fb_position';
        $labelName       = 'fb_label';
        $mobileName      = 'fb_show_mobile';
    }

    // Prefill values from config (preferred) or parse from code as fallback
    $prev = [
        'username'      => '',
        'position'      => 'right',
        'label'         => $defaultLabel,
        'show_mobile'   => '1',
        'theme_color'   => $isFacebook ? '#1877f2' : ($isTelegram ? '#0088cc' : ''),
        // Extended options used by both integrations
        'size'          => 'md',       // sm | md | lg
        'icon_only'     => '0',        // 0 | 1
        'offset_x'      => '16',       // px
        'offset_y'      => '16',       // px
        'aria_label'    => $isFacebook ? 'Messenger' : 'Chat on Telegram',
        // FB-specific extras
        'ref'           => '',         // ?ref=... for m.me links
        'greeting'      => '',         // optional, shown as data attribute
        // TG-only extras
        'dest_type'     => 'user',
        'start_payload' => '',
    ];

    // If config column exists and has data
    if (isset($int['config']) && is_string($int['config']) && strlen($int['config']) > 0) {
        $cfg = json_decode($int['config'], true);
        if (is_array($cfg)) {
            if (!empty($cfg['service']) && (
                ($isTelegram && $cfg['service'] === 'telegram') ||
                ($isFacebook && $cfg['service'] === 'facebook')
            )) {
                foreach ([
                    'username','position','label','show_mobile','theme_color',
                    'size','icon_only','offset_x','offset_y','aria_label',
                    'dest_type','start_payload',  // TG
                    'ref','greeting'              // FB
                ] as $k) {
                    if (isset($cfg[$k])) { $prev[$k] = (string)$cfg[$k]; }
                }
            }
        }
    }

    // Fallback: parse existing code if config empty/missing
        $codeHtml = isset($int['code']) ? (string)$int['code'] : '';
        if ($isTelegram) {
        if (empty($prev['username']) || empty($int['config'])) {
            if (preg_match('/data-username="([^"]+)"/i', $codeHtml, $m)) { $prev['username'] = $m[1]; }
            if (preg_match('/href="https?:\\/\\/t\\.me\\/([^?"\\s]+)/i', $codeHtml, $m)) { $prev['username'] = $prev['username'] ?: $m[1]; }
            if (preg_match('/[?&]start=([^&"]+)/i', $codeHtml, $m))      { $prev['start_payload'] = urldecode($m[1]); }
            if (preg_match('/data-position="(left|right)"/i', $codeHtml, $m)) { $prev['position'] = $m[1]; }
            if (preg_match('/data-label="([^"]*)"/i', $codeHtml, $m))         { $prev['label'] = $m[1]; }
            if (preg_match('/data-show-mobile="(0|1)"/i', $codeHtml, $m))     { $prev['show_mobile'] = $m[1]; }
            if (preg_match('/data-size="(sm|md|lg)"/i', $codeHtml, $m))       { $prev['size'] = $m[1]; }
            if (preg_match('/data-icon-only="(0|1)"/i', $codeHtml, $m))       { $prev['icon_only'] = $m[1]; }
            if (preg_match('/data-offset-x="([0-9]+)"/i', $codeHtml, $m))     { $prev['offset_x'] = $m[1]; }
            if (preg_match('/data-offset-y="([0-9]+)"/i', $codeHtml, $m))     { $prev['offset_y'] = $m[1]; }
            if (preg_match('/data-aria-label="([^"]*)"/i', $codeHtml, $m))    { $prev['aria_label'] = $m[1]; }
        }
    } else { // Facebook fallbacks
        if (empty($prev['username']) || empty($int['config'])) {
            if (preg_match('/data-username="([^"]+)"/i', $codeHtml, $m)) { $prev['username'] = $m[1]; }
            if (preg_match('/href="https?:\\/\\/m\\.me\\/([^?"\\s]+)/i', $codeHtml, $m)) { $prev['username'] = $prev['username'] ?: $m[1]; }
            if (preg_match('/[?&]ref=([^&"]+)/i', $codeHtml, $m))        { $prev['ref'] = urldecode($m[1]); }
            if (preg_match('/data-position="(left|right)"/i', $codeHtml, $m)) { $prev['position'] = $m[1]; }
            if (preg_match('/data-label="([^"]*)"/i', $codeHtml, $m))         { $prev['label'] = $m[1]; }
            if (preg_match('/data-show-mobile="(0|1)"/i', $codeHtml, $m))     { $prev['show_mobile'] = $m[1]; }
            if (preg_match('/data-theme-color="([^"]+)"/i', $codeHtml, $m))   { $prev['theme_color'] = $m[1]; }
            if (preg_match('/data-greeting="([^"]*)"/i', $codeHtml, $m))      { $prev['greeting'] = $m[1]; }
            if (preg_match('/data-size="(sm|md|lg)"/i', $codeHtml, $m))       { $prev['size'] = $m[1]; }
            if (preg_match('/data-icon-only="(0|1)"/i', $codeHtml, $m))       { $prev['icon_only'] = $m[1]; }
            if (preg_match('/data-offset-x="([0-9]+)"/i', $codeHtml, $m))     { $prev['offset_x'] = $m[1]; }
            if (preg_match('/data-offset-y="([0-9]+)"/i', $codeHtml, $m))     { $prev['offset_y'] = $m[1]; }
            if (preg_match('/data-aria-label="([^"]*)"/i', $codeHtml, $m))    { $prev['aria_label'] = $m[1]; }
        }
    }

    // Build modal HTML
    $return  = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\n";
    $return .= "<input type=\"hidden\" name=\"csrf_token\" value=\"". $_SESSION["csrf_token"] ."\">\n\n";
    $return .= "  <div class=\"modal-body\">\n";
    $return .= "    <div id=\"editIntegrationError\" class=\"error-summary alert alert-danger hidden\"></div>\n";
    $return .= "    <div class=\"form edit-integration-modal-body\">\n";

    if ($isTelegram) {
        // === TELEGRAM FORM ===
        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Destination type</label>\n";
        $return .= "        <select class=\"form-control\" name=\"tg_dest_type\">\n";
        foreach (['user'=>'User / Profile','channel'=>'Channel','group'=>'Group','bot'=>'Bot'] as $v=>$label) {
            $sel = ($prev['dest_type']===$v)?' selected':'';
            $return .= "          <option value=\"{$v}\"{$sel}>{$label}</option>\n";
        }
        $return .= "        </select>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Telegram username or link</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"tg_username\" value=\"" . htmlspecialchars($prev['username']) . "\" placeholder=\"" . $placeholderText . "\">\n";
        $return .= "        <small class=\"form-text text-muted\">" . htmlspecialchars($helpText) . "</small>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Start payload (bots only, optional)</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"tg_start_payload\" value=\"" . htmlspecialchars($prev['start_payload']) . "\" placeholder=\"e.g. support_welcome\">\n";
        $return .= "        <small class=\"form-text text-muted\">Sent as <code>?start=…</code> when opening a bot.</small>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Button label</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"tg_label\" value=\"" . htmlspecialchars($prev['label']) . "\" placeholder=\"Telegram\">\n";
        $return .= "        <div class=\"checkbox\"><label><input type=\"checkbox\" name=\"tg_icon_only\" value=\"1\"".($prev['icon_only']==='1'?' checked':'')."> Icon-only (hide text label)</label></div>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Size</label>\n";
        $return .= "        <select class=\"form-control\" name=\"tg_size\">\n";
        foreach (['sm'=>'Small','md'=>'Medium','lg'=>'Large'] as $v=>$label) {
            $sel = ($prev['size']===$v)?' selected':'';
            $return .= "          <option value=\"{$v}\"{$sel}>{$label}</option>\n";
        }
        $return .= "        </select>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Position</label>\n";
        $return .= "        <div class=\"row\"><div class=\"col-sm-4\"><select class=\"form-control\" name=\"tg_position\">\n";
        $return .= "          <option value=\"left\"" . ($prev['position']==='left'?' selected':'') . ">Left</option>\n";
        $return .= "          <option value=\"right\"" . ($prev['position']==='right'?' selected':'') . ">Right</option>\n";
        $return .= "        </select></div>\n";
        $return .= "        <div class=\"col-sm-4\"><input type=\"number\" class=\"form-control\" name=\"tg_offset_x\" value=\"" . htmlspecialchars($prev['offset_x']) . "\" min=\"0\" placeholder=\"Offset X (px)\"></div>\n";
        $return .= "        <div class=\"col-sm-4\"><input type=\"number\" class=\"form-control\" name=\"tg_offset_y\" value=\"" . htmlspecialchars($prev['offset_y']) . "\" min=\"0\" placeholder=\"Offset Y (px)\"></div></div>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Theme color</label>\n";
        $return .= "        <input type=\"color\" class=\"form-control\" name=\"tg_theme_color\" value=\"" . htmlspecialchars($prev['theme_color']) . "\">\n";
        $return .= "        <small class=\"form-text text-muted\">Defaults to Telegram brand color.</small>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Accessibility label (ARIA)</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"tg_aria_label\" value=\"" . htmlspecialchars($prev['aria_label']) . "\" placeholder=\"Chat on Telegram\">\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Show on mobile</label>\n";
        $return .= "        <select class=\"form-control\" name=\"tg_show_mobile\">\n";
        $return .= "          <option value=\"1\"" . ($prev['show_mobile']==='1'?' selected':'') . ">Yes</option>\n";
        $return .= "          <option value=\"0\"" . ($prev['show_mobile']==='0'?' selected':'') . ">No</option>\n";
        $return .= "        </select>\n";
        $return .= "      </div>\n";
        } else {
        // === FACEBOOK FORM ===
        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Facebook Page username or Messenger link</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"fb_page\" value=\"" . htmlspecialchars($prev['username']) . "\" placeholder=\"" . $placeholderText . "\">\n";
        $return .= "        <small class=\"form-text text-muted\">" . htmlspecialchars($helpText) . "</small>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Button label</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"fb_label\" value=\"" . htmlspecialchars($prev['label']) . "\" placeholder=\"Messenger\">\n";
        $return .= "        <div class=\"checkbox\"><label><input type=\"checkbox\" name=\"fb_icon_only\" value=\"1\"".($prev['icon_only']==='1'?' checked':'')."> Icon-only (hide text label)</label></div>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Size</label>\n";
        $return .= "        <select class=\"form-control\" name=\"fb_size\">\n";
        foreach (['sm'=>'Small','md'=>'Medium','lg'=>'Large'] as $v=>$label) {
            $sel = ($prev['size']===$v)?' selected':'';
            $return .= "          <option value=\"{$v}\"{$sel}>{$label}</option>\n";
        }
        $return .= "        </select>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Position</label>\n";
        $return .= "        <div class=\"row\"><div class=\"col-sm-4\"><select class=\"form-control\" name=\"fb_position\">\n";
        $return .= "          <option value=\"left\"" . ($prev['position']==='left'?' selected':'') . ">Left</option>\n";
        $return .= "          <option value=\"right\"" . ($prev['position']==='right'?' selected':'') . ">Right</option>\n";
        $return .= "        </select></div>\n";
        $return .= "        <div class=\"col-sm-4\"><input type=\"number\" class=\"form-control\" name=\"fb_offset_x\" value=\"" . htmlspecialchars($prev['offset_x']) . "\" min=\"0\" placeholder=\"Offset X (px)\"></div>\n";
        $return .= "        <div class=\"col-sm-4\"><input type=\"number\" class=\"form-control\" name=\"fb_offset_y\" value=\"" . htmlspecialchars($prev['offset_y']) . "\" min=\"0\" placeholder=\"Offset Y (px)\"></div></div>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Theme color</label>\n";
        $return .= "        <input type=\"color\" class=\"form-control\" name=\"fb_theme_color\" value=\"" . htmlspecialchars($prev['theme_color']) . "\">\n";
        $return .= "        <small class=\"form-text text-muted\">Defaults to Facebook brand color if unchanged.</small>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Ref parameter (optional)</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"fb_ref\" value=\"" . htmlspecialchars($prev['ref']) . "\" placeholder=\"e.g. support_widget\">\n";
        $return .= "        <small class=\"form-text text-muted\">Appended as <code>?ref=…</code> to your m.me link for tracking.</small>\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Greeting (optional)</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"fb_greeting\" value=\"" . htmlspecialchars($prev['greeting']) . "\" placeholder=\"Hi! How can we help you?\">\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Accessibility label (ARIA)</label>\n";
        $return .= "        <input type=\"text\" class=\"form-control\" name=\"fb_aria_label\" value=\"" . htmlspecialchars($prev['aria_label']) . "\" placeholder=\"Messenger\">\n";
        $return .= "      </div>\n";

        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">Show on mobile</label>\n";
        $return .= "        <select class=\"form-control\" name=\"fb_show_mobile\">\n";
        $return .= "          <option value=\"1\"" . ($prev['show_mobile']==='1'?' selected':'') . ">Yes</option>\n";
        $return .= "          <option value=\"0\"" . ($prev['show_mobile']==='0'?' selected':'') . ">No</option>\n";
        $return .= "        </select>\n";
        $return .= "      </div>\n";
    }

    // Visibility (kept as in your schema)
    $return .= "      <div class=\"form-group field-editintegrationform-visibility\">\n";
    $return .= "        <label class=\"control-label\" for=\"editintegrationform-visibility\">Visibility</label>\n";
    $return .= "        <select class=\"form-control\" name=\"visibility\">\n";
    foreach ([1=>'All',2=>'Not logged in',3=>'Signed in'] as $v=>$label) {
        $sel = ((int)$int['visibility']==$v)?' selected':'';
        $return .= "          <option value=\"{$v}\"{$sel}>{$label}</option>\n";
    }
    $return .= "        </select>\n";
    $return .= "      </div>\n";

    $return .= "    </div>\n  </div>\n";
    $return .= "  <div class=\"modal-footer\">\n";
    $return .= "    <button type=\"submit\" class=\"btn btn-primary\">Update</button>\n";
    $return .= "    <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\n";
    $csrfToken = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
    $return .= "    <a href=\"#\" data-post-url=\"" . site_url("admin/settings/integrations/disabled/" . $id) . "\" data-confirm-text=\"Are you sure you want to deactivate this integration?\" class=\"btn btn-link pull-right deactivate-integration-btn\">deactivate</a>\n";
    $return .= "  </div>\n</form>";

    echo json_encode(["content" => $return, "title" => "Edit integration (ID: " . $id . ")"]);
    exit;
}
// Specialized modals for no-code editing of common integrations (IDs 1..12)
if (in_array((int)$id, [1,3,4], true)) {
    $iid = (int)$id;
    $service = [
        1 => 'beamer',
        3 => 'ga4',
        4 => 'gtm'
    ][$iid];

    // Defaults per service
    $prev = [
        'service' => $service,
        'visibility' => (string)($int['visibility'] ?? '1')
    ];

    // Load from config JSON if present
    if (isset($int['config']) && is_string($int['config']) && $int['config'] !== '') {
        $cfg = json_decode($int['config'], true);
        if (is_array($cfg) && (isset($cfg['service']) && $cfg['service'] === $service)) {
            foreach ($cfg as $k=>$v) { if (is_scalar($v)) { $prev[$k] = (string)$v; } }
        }
    }

    // Service-specific field schema (name => [label, placeholder])
    $fields = [];
    switch ($iid) {
        case 1: // Beamer
            $fields = [
                'beamer_product_id' => ['Beamer Product ID', 'e.g. abcdefghijklmnop']
            ]; break;
        case 3: // Google Analytics 4
            $fields = [
                'ga_measurement_id' => ['GA4 Measurement ID', 'e.g. G-XXXXXXX'],
                'ga_anonymize_ip' => ['Anonymize IP', '']
            ];
            $prev['ga_anonymize_ip'] = $prev['ga_anonymize_ip'] ?? '1';
            break;
        case 4: // Google Tag Manager
            $fields = [
                'gtm_container_id' => ['GTM Container ID', 'e.g. GTM-XXXXXXX']
            ]; break;
    }

    // Build form
    $return  = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\n";
    $return .= "<input type=\"hidden\" name=\"csrf_token\" value=\"". $_SESSION["csrf_token"] ."\">\n";
    $return .= "  <div class=\"modal-body\">\n";
    $return .= "    <div id=\"editIntegrationError\" class=\"error-summary alert alert-danger hidden\"></div>\n";
    $return .= "    <div class=\"form edit-integration-modal-body\">\n";

    foreach ($fields as $name => $meta) {
        list($label, $ph) = $meta;
        if ($name === 'ga_anonymize_ip') {
            $checked = (isset($prev['ga_anonymize_ip']) && $prev['ga_anonymize_ip'] === '1') ? ' checked' : '';
            $return .= "      <div class=\"form-group\">\n";
            $return .= "        <div class=\"checkbox\"><label><input type=\"checkbox\" name=\"ga_anonymize_ip\" value=\"1\"{$checked}> Anonymize IP addresses</label></div>\n";
            $return .= "      </div>\n";
            continue;
        }
        $val = isset($prev[$name]) ? htmlspecialchars($prev[$name]) : '';
        $type = (stripos($name,'color')!==false) ? 'color' : 'text';
        $return .= "      <div class=\"form-group\">\n";
        $return .= "        <label class=\"control-label\">{$label}</label>\n";
        $return .= "        <input type=\"{$type}\" class=\"form-control\" name=\"{$name}\" value=\"{$val}\" placeholder=\"{$ph}\">\n";
        $return .= "      </div>\n";
    }

    // Visibility
    $return .= "      <div class=\"form-group field-editintegrationform-visibility\">\n";
    $return .= "        <label class=\"control-label\">Visibility</label>\n";
    $return .= "        <select class=\"form-control\" name=\"visibility\">\n";
    foreach ([1=>'All',2=>'Not logged in',3=>'Signed in'] as $v=>$label) {
        $sel = ((int)$int['visibility']===$v)?' selected':'';
        $return .= "          <option value=\"{$v}\"{$sel}>{$label}</option>\n";
    }
    $return .= "        </select>\n";
    $return .= "      </div>\n";

    $return .= "    </div>\n  </div>\n";
    $return .= "  <div class=\"modal-footer\">\n";
    $return .= "    <button type=\"submit\" class=\"btn btn-primary\">Update</button>\n";
    $return .= "    <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\n";
    $csrfToken = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
    $return .= "    <a href=\"#\" data-post-url=\"" . site_url("admin/settings/integrations/disabled/" . $id) . "\" data-confirm-text=\"Are you sure you want to deactivate this integration?\" class=\"btn btn-link pull-right deactivate-integration-btn\">deactivate</a>\n";
    $return .= "  </div>\n";
    $return .= "</form>\n";

echo json_encode(["content" => $return, "title" => "Edit integration (ID: " . $id . ")"]);
    exit();
}

// AnnounceKit (30) & Getsitecontrol (2) — use generic code editor
if (in_array((int)$id, [2,5,6,7,8,9,10,11,12,30])) {
    $return = "<form class=\"form\" action=\"" . site_url("admin/settings/integrations/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\n";
    $return .= "<input type=\"hidden\" name=\"csrf_token\" value=\"". $_SESSION["csrf_token"] ."\">\n\n";
    $return .= "  <div class=\"modal-body\">\n";
    $return .= "    <div id=\"editIntegrationError\" class=\"error-summary alert alert-danger hidden\"></div>\n";
    $return .= "    <div class=\"form edit-integration-modal-body\">\n";
    $return .= "      <div class=\"form-group field-editintegrationform-code\">\n";
    $return .= "        <label class=\"control-label\" for=\"editintegrationform-code\">Embed code</label>\n";
    $return .= "        <textarea id=\"editintegrationform-code\" class=\"form-control\" name=\"code\" rows=\"7\" placeholder=\"\">" . htmlspecialchars($int["code"] ?? "", ENT_QUOTES, 'UTF-8') . "</textarea>\n";
    $return .= "      </div>\n";
    $return .= "      <div class=\"form-group field-editintegrationform-visibility\">\n";
    $return .= "        <label class=\"control-label\" for=\"editintegrationform-visibility\">Visibility</label>\n";
    $return .= "        <select class=\"form-control\" name=\"visibility\">\n";
    $return .= "          <option value=\"1\" ".((int)$int['visibility']===1?'selected':'').">all pages</option>\n";
    $return .= "          <option value=\"2\" ".((int)$int['visibility']===2?'selected':'').">Not logged in</option>\n";
    $return .= "          <option value=\"3\" ".((int)$int['visibility']===3?'selected':'').">Signed in</option>\n";
    $return .= "        </select>\n";
    $return .= "      </div>\n";
    $return .= "    </div>\n  </div>\n";
    $return .= "  <div class=\"modal-footer\">\n";
    $return .= "    <button type=\"submit\" class=\"btn btn-primary\">Update</button>\n";
    $return .= "    <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\n";
    $csrfToken = htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8');
    $return .= "    <a href=\"#\" data-post-url=\"" . site_url("admin/settings/integrations/disabled/" . $id) . "\" data-confirm-text=\"Are you sure you want to deactivate this integration?\" class=\"btn btn-link pull-right deactivate-integration-btn\">deactivate</a>\n";
    $return .= "  </div>\n";
    $return .= "</form>\n";

    echo json_encode(["content" => $return, "title" => "Edit integration (ID: " . $id . ")"]);
    exit();
}