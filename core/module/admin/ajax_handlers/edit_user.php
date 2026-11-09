<?php
try {
$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    echo json_encode(["status" => "error", "error" => "Invalid user ID."]);
    exit;
}

// The authenticated admin is the global $user loaded by int.php. Never trust
// a cookie for authorization decisions.
$actor = is_array($user ?? null) ? $user : [];
$actorAccess = is_array($actor["access"] ?? null) ? $actor["access"] : [];
$actorIsSuperAdmin = !empty($actorAccess["admins"]);

$stmt = $conn->prepare("SELECT * FROM clients WHERE client_id=:id LIMIT 1");
$stmt->execute(["id" => $id]);
$target = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$target) {
    echo json_encode(["status" => "error", "error" => "User not found."]);
    exit;
}

$access = json_decode((string)($target["access"] ?? ""), true);
if (!is_array($access)) {
    $access = [];
}

if (!empty($access["admin_access"]) && !$actorIsSuperAdmin) {
    echo json_encode(["status" => "error", "error" => "You do not have permission to edit an administrator account."]);
    exit;
}

$h = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};

$activePayments = $conn->prepare("SELECT id, method_name, method_extras FROM payment_methods WHERE method_type=:type ORDER BY method_line ASC");
$activePayments->execute(['type' => 2]);
$activePayments = $activePayments->fetchAll(PDO::FETCH_ASSOC);
$allowedPmIds = isset($access['allowed_payment_methods']) && is_array($access['allowed_payment_methods'])
    ? $access['allowed_payment_methods']
    : array_column($activePayments, 'id');

$csrf = '<input type="hidden" name="csrf_token" value="' . $h($_SESSION['csrf_token'] ?? '') . '">';

$sections = [];

// ======= SECTION: Profile Information =======
$profileHtml = '<div class="edit-user-section">';
$profileHtml .= '<div class="edit-user-section__header"><i class="fa fa-user"></i> Profile Information</div>';
$profileHtml .= '<div class="edit-user-section__body">';
$profileHtml .= '<div class="row">';

if ($settings["name_secret"] == 2) {
    $profileHtml .= '<div class="col-xs-6"><div class="form-group"><label class="form-group__service-name">First Name</label><input type="text" class="form-control" name="first_name" value="' . $h($target["first_name"]) . '"></div></div>';
    $profileHtml .= '<div class="col-xs-6"><div class="form-group"><label class="form-group__service-name">Last Name</label><input type="text" class="form-control" name="last_name" value="' . $h($target["last_name"]) . '"></div></div>';
}

$profileHtml .= '</div>'; // end row

$profileHtml .= '<div class="row">';
$profileHtml .= '<div class="col-xs-6"><div class="form-group"><label>Username</label><input type="text" name="username" class="form-control" value="' . $h($target["username"]) . '"></div></div>';
$profileHtml .= '<div class="col-xs-6"><div class="form-group"><label>E-mail</label><input type="text" name="email" value="' . $h($target["email"]) . '" class="form-control"></div></div>';
$profileHtml .= '</div>'; // end row

if ($settings["skype_area"] == 2) {
    $profileHtml .= '<div class="form-group"><label>Phone Number</label>';
    $profileHtml .= '<div style="display:flex;gap:8px;">';
    $profileHtml .= '<select name="country_code" class="form-control" style="max-width:160px;flex-shrink:0;">';
    $profileHtml .= '<option value="+60" selected>+60 (MY) Malaysia</option>';
    $profileHtml .= '<option value="+93">+93 (AF) Afghanistan</option>';
    $profileHtml .= '<option value="+355">+355 (AL) Albania</option>';
    $profileHtml .= '<option value="+213">+213 (DZ) Algeria</option>';
    $profileHtml .= '<option value="+376">+376 (AD) Andorra</option>';
    $profileHtml .= '<option value="+244">+244 (AO) Angola</option>';
    $profileHtml .= '<option value="+54">+54 (AR) Argentina</option>';
    $profileHtml .= '<option value="+374">+374 (AM) Armenia</option>';
    $profileHtml .= '<option value="+61">+61 (AU) Australia</option>';
    $profileHtml .= '<option value="+43">+43 (AT) Austria</option>';
    $profileHtml .= '<option value="+994">+994 (AZ) Azerbaijan</option>';
    $profileHtml .= '<option value="+973">+973 (BH) Bahrain</option>';
    $profileHtml .= '<option value="+880">+880 (BD) Bangladesh</option>';
    $profileHtml .= '<option value="+375">+375 (BY) Belarus</option>';
    $profileHtml .= '<option value="+32">+32 (BE) Belgium</option>';
    $profileHtml .= '<option value="+501">+501 (BZ) Belize</option>';
    $profileHtml .= '<option value="+229">+229 (BJ) Benin</option>';
    $profileHtml .= '<option value="+975">+975 (BT) Bhutan</option>';
    $profileHtml .= '<option value="+591">+591 (BO) Bolivia</option>';
    $profileHtml .= '<option value="+387">+387 (BA) Bosnia &amp; Herzegovina</option>';
    $profileHtml .= '<option value="+267">+267 (BW) Botswana</option>';
    $profileHtml .= '<option value="+55">+55 (BR) Brazil</option>';
    $profileHtml .= '<option value="+673">+673 (BN) Brunei</option>';
    $profileHtml .= '<option value="+359">+359 (BG) Bulgaria</option>';
    $profileHtml .= '<option value="+226">+226 (BF) Burkina Faso</option>';
    $profileHtml .= '<option value="+257">+257 (BI) Burundi</option>';
    $profileHtml .= '<option value="+855">+855 (KH) Cambodia</option>';
    $profileHtml .= '<option value="+237">+237 (CM) Cameroon</option>';
    $profileHtml .= '<option value="+1">+1 (CA) Canada</option>';
    $profileHtml .= '<option value="+238">+238 (CV) Cape Verde</option>';
    $profileHtml .= '<option value="+236">+236 (CF) Central African Republic</option>';
    $profileHtml .= '<option value="+235">+235 (TD) Chad</option>';
    $profileHtml .= '<option value="+56">+56 (CL) Chile</option>';
    $profileHtml .= '<option value="+86">+86 (CN) China</option>';
    $profileHtml .= '<option value="+57">+57 (CO) Colombia</option>';
    $profileHtml .= '<option value="+269">+269 (KM) Comoros</option>';
    $profileHtml .= '<option value="+242">+242 (CG) Congo</option>';
    $profileHtml .= '<option value="+243">+243 (CD) Congo (DRC)</option>';
    $profileHtml .= '<option value="+506">+506 (CR) Costa Rica</option>';
    $profileHtml .= '<option value="+385">+385 (HR) Croatia</option>';
    $profileHtml .= '<option value="+53">+53 (CU) Cuba</option>';
    $profileHtml .= '<option value="+357">+357 (CY) Cyprus</option>';
    $profileHtml .= '<option value="+420">+420 (CZ) Czech Republic</option>';
    $profileHtml .= '<option value="+45">+45 (DK) Denmark</option>';
    $profileHtml .= '<option value="+253">+253 (DJ) Djibouti</option>';
    $profileHtml .= '<option value="+593">+593 (EC) Ecuador</option>';
    $profileHtml .= '<option value="+20">+20 (EG) Egypt</option>';
    $profileHtml .= '<option value="+503">+503 (SV) El Salvador</option>';
    $profileHtml .= '<option value="+372">+372 (EE) Estonia</option>';
    $profileHtml .= '<option value="+251">+251 (ET) Ethiopia</option>';
    $profileHtml .= '<option value="+679">+679 (FJ) Fiji</option>';
    $profileHtml .= '<option value="+358">+358 (FI) Finland</option>';
    $profileHtml .= '<option value="+33">+33 (FR) France</option>';
    $profileHtml .= '<option value="+241">+241 (GA) Gabon</option>';
    $profileHtml .= '<option value="+220">+220 (GM) Gambia</option>';
    $profileHtml .= '<option value="+995">+995 (GE) Georgia</option>';
    $profileHtml .= '<option value="+49">+49 (DE) Germany</option>';
    $profileHtml .= '<option value="+233">+233 (GH) Ghana</option>';
    $profileHtml .= '<option value="+30">+30 (GR) Greece</option>';
    $profileHtml .= '<option value="+502">+502 (GT) Guatemala</option>';
    $profileHtml .= '<option value="+224">+224 (GN) Guinea</option>';
    $profileHtml .= '<option value="+245">+245 (GW) Guinea-Bissau</option>';
    $profileHtml .= '<option value="+592">+592 (GY) Guyana</option>';
    $profileHtml .= '<option value="+509">+509 (HT) Haiti</option>';
    $profileHtml .= '<option value="+504">+504 (HN) Honduras</option>';
    $profileHtml .= '<option value="+852">+852 (HK) Hong Kong</option>';
    $profileHtml .= '<option value="+36">+36 (HU) Hungary</option>';
    $profileHtml .= '<option value="+354">+354 (IS) Iceland</option>';
    $profileHtml .= '<option value="+91">+91 (IN) India</option>';
    $profileHtml .= '<option value="+62">+62 (ID) Indonesia</option>';
    $profileHtml .= '<option value="+98">+98 (IR) Iran</option>';
    $profileHtml .= '<option value="+964">+964 (IQ) Iraq</option>';
    $profileHtml .= '<option value="+353">+353 (IE) Ireland</option>';
    $profileHtml .= '<option value="+972">+972 (IL) Israel</option>';
    $profileHtml .= '<option value="+39">+39 (IT) Italy</option>';
    $profileHtml .= '<option value="+225">+225 (CI) Ivory Coast</option>';
    $profileHtml .= '<option value="+81">+81 (JP) Japan</option>';
    $profileHtml .= '<option value="+962">+962 (JO) Jordan</option>';
    $profileHtml .= '<option value="+7">+7 (KZ) Kazakhstan</option>';
    $profileHtml .= '<option value="+254">+254 (KE) Kenya</option>';
    $profileHtml .= '<option value="+965">+965 (KW) Kuwait</option>';
    $profileHtml .= '<option value="+996">+996 (KG) Kyrgyzstan</option>';
    $profileHtml .= '<option value="+856">+856 (LA) Laos</option>';
    $profileHtml .= '<option value="+371">+371 (LV) Latvia</option>';
    $profileHtml .= '<option value="+961">+961 (LB) Lebanon</option>';
    $profileHtml .= '<option value="+266">+266 (LS) Lesotho</option>';
    $profileHtml .= '<option value="+231">+231 (LR) Liberia</option>';
    $profileHtml .= '<option value="+218">+218 (LY) Libya</option>';
    $profileHtml .= '<option value="+423">+423 (LI) Liechtenstein</option>';
    $profileHtml .= '<option value="+370">+370 (LT) Lithuania</option>';
    $profileHtml .= '<option value="+352">+352 (LU) Luxembourg</option>';
    $profileHtml .= '<option value="+853">+853 (MO) Macau</option>';
    $profileHtml .= '<option value="+389">+389 (MK) North Macedonia</option>';
    $profileHtml .= '<option value="+261">+261 (MG) Madagascar</option>';
    $profileHtml .= '<option value="+265">+265 (MW) Malawi</option>';
    $profileHtml .= '<option value="+960">+960 (MV) Maldives</option>';
    $profileHtml .= '<option value="+223">+223 (ML) Mali</option>';
    $profileHtml .= '<option value="+356">+356 (MT) Malta</option>';
    $profileHtml .= '<option value="+692">+692 (MH) Marshall Islands</option>';
    $profileHtml .= '<option value="+222">+222 (MR) Mauritania</option>';
    $profileHtml .= '<option value="+230">+230 (MU) Mauritius</option>';
    $profileHtml .= '<option value="+52">+52 (MX) Mexico</option>';
    $profileHtml .= '<option value="+691">+691 (FM) Micronesia</option>';
    $profileHtml .= '<option value="+373">+373 (MD) Moldova</option>';
    $profileHtml .= '<option value="+377">+377 (MC) Monaco</option>';
    $profileHtml .= '<option value="+976">+976 (MN) Mongolia</option>';
    $profileHtml .= '<option value="+382">+382 (ME) Montenegro</option>';
    $profileHtml .= '<option value="+212">+212 (MA) Morocco</option>';
    $profileHtml .= '<option value="+258">+258 (MZ) Mozambique</option>';
    $profileHtml .= '<option value="+95">+95 (MM) Myanmar</option>';
    $profileHtml .= '<option value="+264">+264 (NA) Namibia</option>';
    $profileHtml .= '<option value="+674">+674 (NR) Nauru</option>';
    $profileHtml .= '<option value="+977">+977 (NP) Nepal</option>';
    $profileHtml .= '<option value="+31">+31 (NL) Netherlands</option>';
    $profileHtml .= '<option value="+64">+64 (NZ) New Zealand</option>';
    $profileHtml .= '<option value="+505">+505 (NI) Nicaragua</option>';
    $profileHtml .= '<option value="+227">+227 (NE) Niger</option>';
    $profileHtml .= '<option value="+234">+234 (NG) Nigeria</option>';
    $profileHtml .= '<option value="+82">+82 (KR) South Korea</option>';
    $profileHtml .= '<option value="+47">+47 (NO) Norway</option>';
    $profileHtml .= '<option value="+968">+968 (OM) Oman</option>';
    $profileHtml .= '<option value="+92">+92 (PK) Pakistan</option>';
    $profileHtml .= '<option value="+680">+680 (PW) Palau</option>';
    $profileHtml .= '<option value="+970">+970 (PS) Palestine</option>';
    $profileHtml .= '<option value="+507">+507 (PA) Panama</option>';
    $profileHtml .= '<option value="+675">+675 (PG) Papua New Guinea</option>';
    $profileHtml .= '<option value="+595">+595 (PY) Paraguay</option>';
    $profileHtml .= '<option value="+51">+51 (PE) Peru</option>';
    $profileHtml .= '<option value="+63">+63 (PH) Philippines</option>';
    $profileHtml .= '<option value="+48">+48 (PL) Poland</option>';
    $profileHtml .= '<option value="+351">+351 (PT) Portugal</option>';
    $profileHtml .= '<option value="+974">+974 (QA) Qatar</option>';
    $profileHtml .= '<option value="+40">+40 (RO) Romania</option>';
    $profileHtml .= '<option value="+7">+7 (RU) Russia</option>';
    $profileHtml .= '<option value="+250">+250 (RW) Rwanda</option>';
    $profileHtml .= '<option value="+685">+685 (WS) Samoa</option>';
    $profileHtml .= '<option value="+378">+378 (SM) San Marino</option>';
    $profileHtml .= '<option value="+239">+239 (ST) Sao Tome &amp; Principe</option>';
    $profileHtml .= '<option value="+966">+966 (SA) Saudi Arabia</option>';
    $profileHtml .= '<option value="+221">+221 (SN) Senegal</option>';
    $profileHtml .= '<option value="+381">+381 (RS) Serbia</option>';
    $profileHtml .= '<option value="+248">+248 (SC) Seychelles</option>';
    $profileHtml .= '<option value="+232">+232 (SL) Sierra Leone</option>';
    $profileHtml .= '<option value="+65">+65 (SG) Singapore</option>';
    $profileHtml .= '<option value="+421">+421 (SK) Slovakia</option>';
    $profileHtml .= '<option value="+386">+386 (SI) Slovenia</option>';
    $profileHtml .= '<option value="+677">+677 (SB) Solomon Islands</option>';
    $profileHtml .= '<option value="+252">+252 (SO) Somalia</option>';
    $profileHtml .= '<option value="+27">+27 (ZA) South Africa</option>';
    $profileHtml .= '<option value="+34">+34 (ES) Spain</option>';
    $profileHtml .= '<option value="+94">+94 (LK) Sri Lanka</option>';
    $profileHtml .= '<option value="+249">+249 (SD) Sudan</option>';
    $profileHtml .= '<option value="+597">+597 (SR) Suriname</option>';
    $profileHtml .= '<option value="+268">+268 (SZ) Eswatini</option>';
    $profileHtml .= '<option value="+46">+46 (SE) Sweden</option>';
    $profileHtml .= '<option value="+41">+41 (CH) Switzerland</option>';
    $profileHtml .= '<option value="+886">+886 (TW) Taiwan</option>';
    $profileHtml .= '<option value="+992">+992 (TJ) Tajikistan</option>';
    $profileHtml .= '<option value="+255">+255 (TZ) Tanzania</option>';
    $profileHtml .= '<option value="+66">+66 (TH) Thailand</option>';
    $profileHtml .= '<option value="+228">+228 (TG) Togo</option>';
    $profileHtml .= '<option value="+676">+676 (TO) Tonga</option>';
    $profileHtml .= '<option value="+216">+216 (TN) Tunisia</option>';
    $profileHtml .= '<option value="+90">+90 (TR) Turkey</option>';
    $profileHtml .= '<option value="+993">+993 (TM) Turkmenistan</option>';
    $profileHtml .= '<option value="+688">+688 (TV) Tuvalu</option>';
    $profileHtml .= '<option value="+256">+256 (UG) Uganda</option>';
    $profileHtml .= '<option value="+380">+380 (UA) Ukraine</option>';
    $profileHtml .= '<option value="+971">+971 (AE) United Arab Emirates</option>';
    $profileHtml .= '<option value="+44">+44 (GB) United Kingdom</option>';
    $profileHtml .= '<option value="+1">+1 (US) United States</option>';
    $profileHtml .= '<option value="+598">+598 (UY) Uruguay</option>';
    $profileHtml .= '<option value="+998">+998 (UZ) Uzbekistan</option>';
    $profileHtml .= '<option value="+678">+678 (VU) Vanuatu</option>';
    $profileHtml .= '<option value="+58">+58 (VE) Venezuela</option>';
    $profileHtml .= '<option value="+84">+84 (VN) Vietnam</option>';
    $profileHtml .= '<option value="+967">+967 (YE) Yemen</option>';
    $profileHtml .= '<option value="+260">+260 (ZM) Zambia</option>';
    $profileHtml .= '<option value="+263">+263 (ZW) Zimbabwe</option>';
    $profileHtml .= '</select>';
    $profileHtml .= '<input type="text" name="phone_number" class="form-control" value="" placeholder="Phone number" maxlength="15">';
    $profileHtml .= '</div>';
    $profileHtml .= '<input type="hidden" name="telephone" id="full_telephone" value="' . $h($target["telephone"]) . '">';
    $profileHtml .= '</div>';
}

$profileHtml .= '</div></div>';
$sections[] = $profileHtml;

// ======= SECTION: API Key =======
$apiHtml = '<div class="edit-user-section">';
$apiHtml .= '<div class="edit-user-section__header"><i class="fa fa-key"></i> API Key</div>';
$apiHtml .= '<div class="edit-user-section__body">';
$apiHtml .= '<div class="form-group">';
$apiHtml .= '<label>API Key</label>';
$apiHtml .= '<div class="input-group">';
$apiHtml .= '<input type="text" class="form-control" value="' . $h($target["apikey"]) . '" id="api_key" disabled>';
$apiHtml .= '<span class="input-group-btn"><button type="button" class="btn btn-default js-regenerate-apikey" data-url="' . $h(site_url("admin/clients/change_apikey/" . (int)$target["client_id"])) . '"><i class="fa fa-random" data-toggle="tooltip" data-placement="bottom" title="Generate API Key"></i></button></span>';
$apiHtml .= '</div>';
$apiHtml .= '</div>';
$apiHtml .= '</div></div>';
$sections[] = $apiHtml;

// ======= SECTION: Financial Settings =======
$debtSelected2 = ($target["balance_type"] == 2) ? 'selected' : '';
$debtSelected1 = ($target["balance_type"] == 1) ? 'selected' : '';
$debtLimitDisplay = ($target["balance_type"] == 2) ? 'display:none;' : '';

$financialHtml = '<div class="edit-user-section">';
$financialHtml .= '<div class="edit-user-section__header"><i class="fa fa-money-bill"></i> Financial Settings</div>';
$financialHtml .= '<div class="edit-user-section__body">';
$financialHtml .= '<div class="row">';
$financialHtml .= '<div class="col-xs-6"><div class="form-group"><label>Allow Negative Balance (Debt) <i class="fa fa-question-circle" data-toggle="tooltip" title="If Yes, this user can have a negative balance up to the Max Debt Amount. If No, the balance cannot go below 0."></i></label><select class="form-control" id="debit" name="balance_type"><option value="2" ' . $debtSelected2 . '>No (Balance cannot go below 0)</option><option value="1" ' . $debtSelected1 . '>Yes (Debt allowed up to max amount)</option></select></div></div>';
$financialHtml .= '<div class="col-xs-6"><div class="form-group" id="debit_limit" style="' . $debtLimitDisplay . '"><label>Max Debt Amount</label><input type="text" name="debit_limit" class="form-control" value="' . $h($target["debit_limit"]) . '"></div></div>';
$financialHtml .= '</div>';
$financialHtml .= '</div></div>';
$sections[] = $financialHtml;

// ======= SECTION: Admin Access (only for administrators who may edit permissions) =======
if ($actorIsSuperAdmin) {
    $hasAdminAccess = !empty($access["admin_access"]);
    $adminAccessSelected0 = $hasAdminAccess ? '' : 'selected';
    $adminAccessSelected1 = $hasAdminAccess ? 'selected' : '';
    $adminLimitDisplay = $hasAdminAccess ? '' : 'display:none;';

    $adminHtml = '<div class="edit-user-section">';
    $adminHtml .= '<div class="edit-user-section__header"><i class="fa fa-shield-halved"></i> Admin Access</div>';
    $adminHtml .= '<div class="edit-user-section__body">';
    $adminHtml .= '<div class="form-group">';
    $adminHtml .= '<label>Grant Admin Panel Access? <i class="fa fa-question-circle" data-toggle="tooltip" title="No = Regular client account. Yes = Sub-admin who can log into the admin panel with the permissions selected below."></i></label>';
    $adminHtml .= '<select class="form-control" id="limit" name="access[admin_access]">';
    $adminHtml .= '<option value="0" ' . $adminAccessSelected0 . '>No (Regular client)</option>';
    $adminHtml .= '<option value="1" ' . $adminAccessSelected1 . '>Yes (Sub-admin with permissions)</option>';
    $adminHtml .= '</select>';
    $adminHtml .= '</div>';

    // Permissions grid - grouped
    $adminHtml .= '<div id="admin_limit" style="' . $adminLimitDisplay . '">';
    $adminHtml .= '<div class="form-group">';
    $adminHtml .= '<label style="display:flex;align-items:center;justify-content:space-between;">';
    $adminHtml .= '<span>Permissions</span>';
    $adminHtml .= '<span><button type="button" class="btn btn-xs btn-default" onclick="selectAllPerms(true)">Select All</button> <button type="button" class="btn btn-xs btn-default" onclick="selectAllPerms(false)">None</button></span>';
    $adminHtml .= '</label>';

    $permissionGroups = [
        'User Management' => [
            ['key' => 'users', 'label' => 'Users'],
        ],
        'Order & Services' => [
            ['key' => 'orders', 'label' => 'Orders'],
            ['key' => 'services', 'label' => 'Services'],
            ['key' => 'subscriptions', 'label' => 'Subscriptions'],
            ['key' => 'dripfeed', 'label' => 'Drip-feed'],
            ['key' => 'tasks', 'label' => 'Tasks'],
            ['key' => 'refill', 'label' => 'Refill'],
            ['key' => 'update-prices', 'label' => 'Update Prices'],
            ['key' => 'kuponlar', 'label' => 'Coupon Codes'],
        ],
        'Financial' => [
            ['key' => 'payments', 'label' => 'Payments'],
            ['key' => 'payments_settings', 'label' => 'Payment Settings'],
            ['key' => 'bank_accounts', 'label' => 'Bank Accounts'],
            ['key' => 'payments_bonus', 'label' => 'Payment Bonuses'],
            ['key' => 'currency_settings', 'label' => 'Currency Settings'],
        ],
        'Support & Content' => [
            ['key' => 'tickets', 'label' => 'Support Requests'],
            ['key' => 'pages', 'label' => 'Pages'],
            ['key' => 'blog', 'label' => 'Blog'],
            ['key' => 'menu', 'label' => 'Menu Settings'],
            ['key' => 'subject', 'label' => 'Subject Headings'],
            ['key' => 'broadcasts', 'label' => 'Broadcasts'],
        ],
        'System' => [
            ['key' => 'general_settings', 'label' => 'Settings'],
            ['key' => 'providers', 'label' => 'Providers'],
            ['key' => 'modules', 'label' => 'Modules'],
            ['key' => 'themes', 'label' => 'Theme Settings'],
            ['key' => 'language', 'label' => 'Language Settings'],
            ['key' => 'alert_settings', 'label' => 'Notification Settings'],
        ],
        'Security & Logs' => [
            ['key' => 'logs', 'label' => 'Logs'],
            ['key' => 'provider_logs', 'label' => 'Provider Logs'],
            ['key' => 'guard_logs', 'label' => 'Protection Logs'],
            ['key' => 'admins', 'label' => 'Manage administrator accounts'],
            ['key' => 'fake_order_settings', 'label' => 'Fake Order Settings'],
        ],
        'Other' => [
            ['key' => 'reports', 'label' => 'Statistics'],
            ['key' => 'child_panels', 'label' => 'Child Panels'],
        ],
    ];

    // Keys supported by the server-side whitelist but without a control in this
    // grid must be submitted as hidden fields, otherwise saving would erase them.
    // Keep in sync with clientsSanitizeAccess() in core/module/admin/clients.php.
    $knownAccessKeys = [
        'users', 'orders', 'subscriptions', 'dripfeed', 'tasks', 'services',
        'payments', 'payments_settings', 'bank_accounts', 'payments_bonus',
        'currency_settings', 'tickets', 'pages', 'blog', 'menu',
        'subject', 'general_settings', 'providers', 'modules', 'themes',
        'language', 'alert_settings', 'logs', 'provider_logs', 'guard_logs',
        'admins', 'fake_order_settings', 'reports', 'child_panels',
        'update-prices', 'kuponlar', 'refill', 'broadcasts',
    ];
    $renderedAccessKeys = [];
    foreach ($permissionGroups as $perms) {
        foreach ($perms as $perm) {
            $renderedAccessKeys[] = $perm['key'];
        }
    }

    foreach ($permissionGroups as $groupName => $perms) {
        $adminHtml .= '<div class="perm-group">';
        $adminHtml .= '<div class="perm-group__title">' . $groupName . '</div>';
        $adminHtml .= '<div class="perm-group__items">';
        foreach ($perms as $perm) {
            $checked = !empty($access[$perm['key']]) ? 'checked' : '';
            $adminHtml .= '<label class="perm-checkbox">';
            $adminHtml .= '<input type="checkbox" class="access perm-input" name="access[' . $perm['key'] . ']" value="1" ' . $checked . '> ' . $perm['label'];
            $adminHtml .= '</label>';
        }
        $adminHtml .= '</div></div>';
    }

    foreach ($knownAccessKeys as $key) {
        if (!in_array($key, $renderedAccessKeys, true) && !empty($access[$key])) {
            $adminHtml .= '<input type="hidden" name="access[' . $key . ']" value="1">';
        }
    }

    $adminHtml .= '</div></div>'; // end admin_limit, form-group
    $adminHtml .= '</div></div>'; // end section__body, section
    $sections[] = $adminHtml;
}

// ======= SECTION: Allowed Payment Methods =======
$pmHtml = '<div class="edit-user-section">';
$pmHtml .= '<div class="edit-user-section__header"><i class="fa fa-credit-card"></i> Allowed Payment Methods</div>';
$pmHtml .= '<div class="edit-user-section__body">';
$pmHtml .= '<div class="form-group">';
$pmHtml .= '<label style="display:flex;align-items:center;justify-content:space-between;">';
$pmHtml .= '<span>Select which payment methods this user can see and use</span>';
$pmHtml .= '<span><button type="button" class="btn btn-xs btn-default" onclick="selectAllPm(true)">All</button> <button type="button" class="btn btn-xs btn-default" onclick="selectAllPm(false)">None</button></span>';
$pmHtml .= '</label>';
$pmHtml .= '<div class="pm-grid">';

foreach ($activePayments as $pm) {
    $extras = json_decode((string)($pm["method_extras"] ?? ""), true);
    $pmLabel = is_array($extras) && !empty($extras["name"]) ? $extras["name"] : ($pm["method_name"] ?? "");
    $pmName = $h($pmLabel);
    $checked = in_array($pm["id"], $allowedPmIds, false) ? 'checked' : '';
    $pmHtml .= '<label class="pm-checkbox">';
    $pmHtml .= '<input type="checkbox" name="allowed_payment_methods[]" value="' . (int)$pm["id"] . '" ' . $checked . '> ' . $pmName;
    $pmHtml .= '</label>';
}

$pmHtml .= '</div>';
$pmHtml .= '</div>';
$pmHtml .= '</div></div>';
$sections[] = $pmHtml;

// ======= BUILD FINAL OUTPUT =======
$formAction = site_url("admin/clients/edit/" . $target["username"]);

$styles = '<style>
.edit-user-form { padding: 0; }
.edit-user-form .modal-body { padding: 15px 20px; max-height: 75vh; overflow-y: auto; }
.edit-user-section { margin-bottom: 20px; border: 1px solid #e2e8f0; border-radius: 8px; background: #ffffff; box-shadow: 0 1px 3px rgba(0,0,0,0.02); }
.edit-user-section:last-child { margin-bottom: 0; }
.edit-user-section__header { background: #f7fafc; padding: 12px 16px; font-weight: 600; font-size: 14px; color: #2d3748; border-bottom: 1px solid #e2e8f0; border-radius: 8px 8px 0 0; }
.edit-user-section__header i { margin-right: 8px; color: #666; width: 16px; text-align: center; }
.edit-user-section__body { padding: 14px; background: #fff; border-radius: 0 0 6px 6px; }
.edit-user-section__body .form-group { margin-bottom: 12px; }
.edit-user-section__body .form-group:last-child { margin-bottom: 0; }
.edit-user-section__body label { font-size: 13px; font-weight: 500; color: #555; margin-bottom: 5px; }
.edit-user-section__body .form-control { font-size: 13px; }
.perm-group { margin-bottom: 10px; }
.perm-group:last-child { margin-bottom: 0; }
.perm-group__title { font-size: 12px; font-weight: 700; color: #a0aec0; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; padding-bottom: 6px; border-bottom: 1px solid #edf2f7; }
.perm-group__items { display: flex; flex-wrap: wrap; gap: 8px 12px; }
.perm-checkbox { display: inline-flex; align-items: center; font-size: 13px; font-weight: 500; color: #4a5568; margin: 0; cursor: pointer; padding: 6px 10px; background: #f7fafc; border: 1px solid #e2e8f0; border-radius: 6px; transition: all 0.2s ease; }
.perm-checkbox:hover { background: #f0f0f0; border-color: #ddd; }
.perm-checkbox input { margin-right: 6px; margin-top: 0; }
.pm-grid { display: flex; flex-wrap: wrap; gap: 6px 12px; max-height: 200px; overflow-y: auto; border: 1px solid #e0e0e0; padding: 10px; border-radius: 4px; background: #fafafa; }
.pm-checkbox { display: inline-flex; align-items: center; font-size: 13px; font-weight: normal; color: #444; margin: 0; cursor: pointer; padding: 4px 8px; background: #fff; border: 1px solid #e0e0e0; border-radius: 4px; }
.pm-checkbox:hover { background: #f5f5f5; }
.pm-checkbox input { margin-right: 6px; margin-top: 0; }
.edit-user-footer { padding: 12px 20px; border-top: 1px solid #e0e0e0; background: #fafafa; display: flex; justify-content: flex-end; gap: 8px; }
@media (max-width: 480px) {
  .edit-user-section__body .row > div { width: 100%; }
  .perm-group__items { flex-direction: column; gap: 4px; }
}
</style>';

ob_start();
?>
<script>
// Resize modal for edit user
(function(){
  var $modal = $("#modalDiv");
  var $dialog = $("#modalSize");
  $dialog.addClass("modal-lg");
  $modal.find(".modal-content").css("border-radius","6px");
})();

// Debt toggle
var debitVal = $("#debit").val();
if (debitVal == "2") { $("#debit_limit").hide(); } else { $("#debit_limit").show(); }
$("#debit").change(function(){
  var v = $(this).val();
  if (v == "2") { $("#debit_limit").slideUp(150); } else { $("#debit_limit").slideDown(150); }
});

// Admin access toggle
var limitVal = $("#limit").val();
if (limitVal == "0") { $("#admin_limit").hide(); } else { $("#admin_limit").show(); }
$("#limit").change(function(){
  var v = $(this).val();
  if (v == "0") { $("#admin_limit").slideUp(150); } else { $("#admin_limit").slideDown(150); }
});

// Select all / none for permissions
function selectAllPerms(checked) {
  $("#admin_limit .perm-input").prop("checked", checked);
}

// Select all / none for payment methods
function selectAllPm(checked) {
  $(".pm-grid input[type=checkbox]").prop("checked", checked);
}

// ======= Phone Number: parse existing value =======
var COUNTRY_CODES = ["+60","+93","+355","+213","+376","+244","+54","+374","+61","+43","+994","+973","+880","+375","+32","+501","+229","+975","+591","+387","+267","+55","+673","+359","+226","+257","+855","+237","+1","+238","+236","+235","+56","+86","+57","+269","+242","+243","+506","+385","+53","+357","+420","+45","+253","+593","+20","+503","+372","+251","+679","+358","+33","+241","+220","+995","+49","+233","+30","+502","+224","+245","+592","+509","+504","+852","+36","+354","+91","+62","+98","+964","+353","+972","+39","+225","+81","+962","+7","+254","+965","+996","+856","+371","+961","+266","+231","+218","+423","+370","+352","+853","+389","+261","+265","+960","+223","+356","+692","+222","+230","+52","+691","+373","+377","+976","+382","+212","+258","+95","+264","+674","+977","+31","+64","+505","+227","+234","+82","+47","+968","+92","+680","+970","+507","+675","+595","+51","+63","+48","+351","+974","+40","+250","+685","+378","+239","+966","+221","+381","+248","+232","+65","+421","+386","+677","+252","+27","+34","+94","+249","+597","+268","+46","+41","+886","+992","+255","+66","+228","+676","+216","+90","+993","+688","+256","+380","+971","+44","+598","+998","+678","+58","+84","+967","+260","+263"];

function initPhoneFields() {
  var fullTel = $("#full_telephone");
  var ccSelect = $("select[name=country_code]");
  var numInput = $("input[name=phone_number]");
  if (!fullTel.length || !ccSelect.length || !numInput.length) return;
  var val = fullTel.val() || "";
  if (!val) {
    // No phone on file: leave the hidden value empty so editing other fields
    // does not silently invent a "+60" phone that then fails validation.
    return;
  }
  var sorted = COUNTRY_CODES.slice().sort(function(a,b){ return b.length - a.length; });
  var matched = "";
  var rest = val;
  for (var i = 0; i < sorted.length; i++) {
    if (val.indexOf(sorted[i]) === 0) {
      matched = sorted[i];
      rest = val.substring(sorted[i].length).replace(/^\s+/, "");
      break;
    }
  }
  if (matched) {
    ccSelect.val(matched);
    numInput.val(rest);
    updateTelephone();
  } else {
    // Unrecognised format: show it as-is and preserve the stored value
    // unless the administrator actually changes the field.
    numInput.val(val.replace(/^\+/, ""));
  }
}

function updateTelephone() {
  var cc = $("select[name=country_code]").val() || "";
  var num = $("input[name=phone_number]").val().replace(/\D/g, "");
  $("#full_telephone").val(num === "" ? "" : cc + num);
}

$("select[name=country_code], input[name=phone_number]").on("change keyup input", updateTelephone);
initPhoneFields();

// Regenerate API key via POST (the old GET link was rejected by the controller)
$(document).off("click.clientsApiKey").on("click.clientsApiKey", ".js-regenerate-apikey", function () {
  var $btn = $(this);
  var url = $btn.data("url");
  if (!url || $btn.prop("disabled")) return;
  if (!confirm("Regenerate the API key? Existing integrations using the current key will stop working.")) return;
  var token = $btn.closest("form").find('input[name="csrf_token"]').val() || "";
  $btn.prop("disabled", true);
  $.ajax({
    url: url,
    type: "POST",
    dataType: "json",
    data: { ajax: 1, csrf_token: token }
  }).done(function (res) {
    if (res && res.status === "success" && res.apikey) {
      $("#api_key").val(res.apikey);
      $.toast({ heading: "Success", text: res.m || "API key regenerated.", icon: "success", loader: true, loaderBg: "#9EC600" });
    } else {
      $.toast({ heading: "Unsuccessful", text: (res && (res.m || res.error)) || "Operation failed", icon: "error", loader: true, loaderBg: "#9EC600" });
    }
  }).fail(function () {
    $.toast({ heading: "Error", text: "An unexpected error occurred.", icon: "error", loader: true, loaderBg: "#9EC600" });
  }).always(function () {
    $btn.prop("disabled", false);
  });
});

// Re-init tooltips in modal
$('[data-toggle="tooltip"]').tooltip();
</script>
<?php
$script = ob_get_clean();

$modalBody = '<div class="edit-user-form"><form class="form" action="' . $formAction . '" method="post" data-xhr="true">' . $csrf . '<div class="modal-body">' . implode("", $sections) . '</div><div class="edit-user-footer"><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Update User</button><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></form></div>';

$return = $styles . $modalBody . $script;

echo json_encode(["content" => $return, "title" => "Edit User: " . $h($target["username"])]);
} catch (Throwable $e) {
    error_log("edit_user.php: " . $e->getMessage());
    echo json_encode(["status" => "error", "error" => "Failed to load this user. Please try again."]);
}
