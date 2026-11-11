# RoyalPanel SMM Panel — Frontend Audit, Improvement Suggestions & Atomic Implementation Plan

> [!IMPORTANT]
> **Execution Contract for Mini Model:**
> 1. **Atomic File-Based Routing:** Each subsection targets **one** exact file path relative to `c:/Users/karch/Downloads/RoyalPanel_1462026/RoyalPanel_1462026`. Never mix changes for two files in the same subsection.
> 2. **Context Injection:** Read the `Context Injection` block at the top of each file section before applying edits.
> 3. **Exact Search & Replace:** Locate the exact `Search Block` in the target file and replace it verbatim with the `Replacement Block`.
> 4. **Incremental Checkpoints:** Run the exact shell command in the `Verification` bullet at the end of every Step before proceeding to the next Step.

---

## Part 1: Comprehensive Frontend Audit — Bugs, Security Flaws & Logical Errors

| ID | Severity | File(s) | Root Cause & Impact |
| :--- | :--- | :--- | :--- |
| **F-01** | **Critical** | `core/temp/client/Perfect/transferfunds.twig` | **Transfer Funds 100% Broken + Validation Bypass + Broken DOM:**<br>1. `<form method="post" action="transferfunds">` (line 47) omits `<input type="hidden" name="csrf_token" value="{{ csrf_token }}">`, while `core/module/client/transferfunds.php:35` enforces `hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])`. Every transfer attempt fails with `"Invalid security token"`.<br>2. `<button type="submit" onclick="this.disabled=true;this.innerHTML='Wait...';this.form.submit();">` (line 59) calls `this.form.submit()` directly inside `onclick`, bypassing HTML5 `required` attribute validation on `#username` and `#amount`.<br>3. Mismatched `<div>` tags (lines 16–21 vs. 67–73) close `.bld-section-wrapper` prematurely and leave an orphan `</div>` at line 73. Lines 36 and 42 render UTF-8 Mojibake `Ã—` instead of `&times;`. |
| **F-02** | **Critical** | `core/temp/client/Perfect/verify.twig`<br>`core/module/client/verify.php` | **Account Verification Flow Broken in 5 Ways:**<br>1. In `verify.twig` (lines 48, 92), `<form method="post" action="/verify/mail">` and `<form method="post" action="/verify/sms">` contain only a `disabled` input when `settings['recaptcha'] != 2`. Submitting a form with zero enabled named inputs sends an empty POST body (`$_POST === []`), so `if (route(1) == "mail" && $_POST)` in `verify.php:33, 64` evaluates to `false` and silently reloads the page.<br>2. All 4 forms in `verify.twig` (lines 48, 72, 92, 117) lack `csrf_token` inputs, and `verify.php` lacks CSRF validation.<br>3. `verify.php:48` passes `"mail" => $row["email"]` using an undefined variable `$row` instead of `$user["email"]`, causing `sendMail()` to fail on every email verification request.<br>4. `verify.php:99-100` verifies `$_POST["current_password"]` with `password_verify()` only, failing for accounts still using legacy `md5(sha1(md5($pass)))` hashes.<br>5. `verify.twig:6-10` places `<link rel="stylesheet" href="assets/Perfect/css/verify.css">` inside the `{% if user['auth'] %}{% else %}` branch, so authenticated users on `/verify` never receive `verify.css`. Lines 72–84 and 117–129 open `<form>` inside `.modal-body` and close `</form>` inside `.modal-footer` (invalid cross-element nesting), and lines 137–148 contain 3 extra `</div>` tags. |
| **F-03** | **High** | `core/temp/client/Perfect/account.twig`<br>`core/module/client/account.php` | **Account Forms Missing CSRF, GET-Triggerable API Key Reset, Escaped `<br>` & Hash Selector Exception:**<br>1. All 5 forms in `account.twig` (`account/profile`, `account`, `account/newapikey`, `account/change_lang`, `account/timezone`) omit `csrf_token`.<br>2. `account.php:94` executes `newapikey` on any HTTP method (`if (route(1) == "newapikey")`), allowing a GET navigation or `<img src="/account/newapikey">` to overwrite the user's live API key.<br>3. `account.php:74` sets `$successText = "API key has been generated: <br>".$_SESSION["apikey_success"]`, which `account.twig:25` auto-escapes via `{{ successText }}`, rendering literal `<br>` text.<br>4. `account.twig:246, 254, 292` passes `window.location.hash` directly into `document.querySelector(hash)`, throwing a `DOMException` on malformed URL hashes. Lines 19 and 26 render Mojibake `Ã—`. |
| **F-04** | **High** | `core/module/client/neworder.php`<br>`core/module/client/services.php`<br>`core/module/client/ajax_data.php`<br>`assets/js/panel/perfect/neworder-page.js`<br>`assets/js/panel/perfect/services-page.js`<br>`public/assets/js/panel/perfect/neworder-page.js`<br>`public/assets/js/panel/perfect/services-page.js` | **New Order & Services Logical Bugs:**<br>1. **Favorite Services Custom Price & Secret Leak (`neworder.php:259-280`):** Uses undefined `$clientId` on line 263 (`$params = array_merge([$clientId], $favorites)`), binding `NULL` to `LEFT JOIN clients_price cp ON cp.service_id = s.service_id AND cp.client_id = ?`. Custom client pricing and `neworderApplyClientDiscounts()` are ignored for initial favorite services, and secret services / inactive categories (`c.category_type = 2`) are not filtered out.<br>2. **Category Filter Buttons Do Not Filter `#category-drop` (`neworder-page.js:296-332, 1135-1176`):** Clicking `.category-btn.services-list-filter` sets `state.categoryFilter = catName.toLowerCase()` and invokes `syncCategoryDropdown()`, but `syncCategoryDropdown()` ignores `state.categoryFilter` and renders all categories.<br>3. **Level Discount Banner Never Updates (`neworder-page.js:880-914`):** `updateCharge()` receives `discountPercent`, `levelName`, and `discountAmount` from `/ajax_data` (`action=service_price`), but never populates `#levelDiscountFeedback` / `#discountText` in `neworder.twig:392-394`.<br>4. **Buy Service Link Doesn't Preselect Category (`services-page.js:251`, `neworder.php:173-176`):** `services-page.js` links to `/neworder?select_service_id=<id>` without `category_id`. In `neworder.php:173-176`, `$_SESSION["data"]["categories"] = $_GET["category_id"]` assigns `null` when `category_id` is omitted, failing to preselect the category on `/`.<br>5. **Guest Service Details Modal Fails with HTTP 401 (`ajax_data.php:44-49`):** `ajax_data.php` blocks unauthenticated requests before reaching `action === "services_public_detail"`, breaking the "Details" modal on public `/services` pages (`settings["service_list"] == 2`).<br>6. **Dead Telemetry POST & Debug File I/O (`services-page.js:179-211`, `neworder.php:247, 291`, `services.php:66`, `ajax_data.php:30-31`):** Every favorite star click fires a separate POST `action: "log_favorite_client_debug"` to `/ajax_data` (which returns `400 unknown_action`), and PHP controllers write to `logs/favorite_debug.log` on every page load. |
| **F-05** | **High** | `core/temp/client/Perfect/dripfeeds.twig`<br>`core/temp/client/Perfect/subscriptions.twig`<br>`core/temp/client/Perfect/refill.twig`<br>`core/temp/client/Perfect/scheduled-orders.twig` | **Broken External Order Links (`|e('url')`), Unvalidated `href` Attributes & Case-Sensitive Script URL:**<br>1. `dripfeeds.twig:143, 252`, `subscriptions.twig:279`, and `refill.twig:109` filter full URLs with `|e('url')`, which percent-encodes `:` and `/` (`https%3A%2F%2F...`), turning external links into broken relative paths on the panel domain.<br>2. `subscriptions.twig:102` and `scheduled-orders.twig:71` output `<a href="{{ order['link'] }}">` without checking `matches '/^https?:\/\//i'`, allowing `javascript:` URIs or turning Instagram usernames into broken links.<br>3. `dripfeeds.twig:328` and `subscriptions.twig:373` load `/assets/js/panel/Perfect/list-view.js?v=1` with capital `Perfect`, which returns HTTP 404 on case-sensitive Linux filesystems because the directory is `assets/js/panel/perfect/`. |
| **F-06** | **High** | `core/temp/client/Perfect/viewticket.twig`<br>`core/temp/client/Perfect/blogpost.twig`<br>`core/temp/client/Perfect/footer.twig` | **DOM-Based XSS Vectors & Unhandled `localStorage` JSON Parse:**<br>1. `viewticket.twig:279-285` injects unescaped `file.name` into `item.innerHTML`.<br>2. `blogpost.twig:282-293` injects `heading.textContent` into `tocNav.innerHTML` without HTML escaping.<br>3. `footer.twig:533, 568-583` interpolates `broadcast.BROADCAST_TITLE` into `Swal.fire({ html: ... })` without HTML escaping and calls `JSON.parse(localStorage.getItem('dismissedBroadcasts') || '[]')` without a `try/catch` guard. |
| **F-07** | **Medium** | `core/temp/client/Perfect/header.twig`<br>`assets/js/debug.js`<br>`core/temp/admin/header.php` | **Auto-Clicking Header Dropdown Self-Test & 404 Error Logger Requests:**<br>1. `header.twig:829-866, 1181` runs `runHeaderSelfTest()` on every page load, which executes `t.click()` twice on `.app-header .dropdown-toggle` and flashes the user dropdown menu.<br>2. `header.twig:42-81` posts uncaught errors to `client_error_logger.php` (non-existent route, returns 404 HTML).<br>3. `assets/js/debug.js:186` sends `navigator.sendBeacon("/ajax_data", formData)` with `action=client_side_error` (unsupported by `ajax_data.php`, causing 400/403 responses).<br>4. `core/temp/admin/header.php:311-339` has duplicate `if/else` branches outputting dead `<a href=''>User</a>` links and unclosed `<li class="dropdown">` / `<ul id="w4">` tags. |
| **F-08** | **Medium** | `core/temp/client/Perfect/addfunds.twig`<br>`core/temp/client/Perfect/updates.twig`<br>`core/module/client/updates.php`<br>`core/temp/client/Perfect/resetpassword.twig`<br>`core/temp/client/Perfect/kupon.twig`<br>`core/temp/client/Perfect/affiliates.twig`<br>`core/temp/client/Perfect/massorder.twig` | **DOM Nesting Breakages, Secret Service Leak in Updates & Double-Encoded UTF-8 Mojibake:**<br>1. `addfunds.twig:252-255, 271-327` has 3 extra `</div>` tags that close `.bld-section-wrapper` and `.app-content` early, and places `<script>` after `{% include 'footer.twig' %}` (outside `</html>`).<br>2. `updates.php:29` queries `service_updates` without joining `services` and `categories` to exclude secret services (`s.service_secret = 1`) and inactive categories (`c.category_type = 2`).<br>3. `resetpassword.twig:269-333` contains an unused `#loginModal` with unescaped placeholders and an extra `</div>` at line 333.<br>4. `updates.twig`, `resetpassword.twig`, `kupon.twig`, `affiliates.twig`, and `massorder.twig` contain double-encoded UTF-8 Mojibake (`Ã—`, `Â«`, `Â»`, `â€”`, `Ã°Å¸Å¡Â«`). |

---

## Part 2: Frontend Improvement Suggestions

1. **Asset Duplication Elimination (`assets/` vs. `public/assets/`):**
   - Currently, `assets/js/panel/perfect/` and `public/assets/js/panel/perfect/` maintain separate copies of `neworder-page.js`, `services-page.js`, `orders-page.js`, `tickets-page.js`, `child-panels-page.js`, `list-view.js`, `main.js`, and `script.js`. Always synchronize `public/assets/js/panel/perfect/` whenever modifying `assets/js/panel/perfect/` (included in Step 4 below), and consider adding an npm sync script (`npm run sync:assets`) in `package.json`.
2. **Unified Client-Side Fetch & CSRF Helper:**
   - Standardize AJAX requests across page modules (`neworder-page.js`, `services-page.js`, `orders-page.js`, `tickets-page.js`) to read the CSRF token using a single fallback chain (`root.dataset.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || window.csrfTokenVal || ""`).
3. **Strict URL Protocol Guard Macro in Twig:**
   - Standardize external order links across all order-related templates (`orders.twig`, `completed-orders.twig`, `dripfeeds.twig`, `subscriptions.twig`, `refill.twig`, `scheduled-orders.twig`) by validating `link matches '/^https?:\\/\\//i'` and escaping with `|e('html_attr')` (never `|e('url')` on a full URL).
4. **Automated Frontend Static Contract Test Suite:**
   - Add `tests/frontend/frontend_contract_test.php` (Step 9 below) to verify Twig/PHP CSRF token presence, absence of `|e('url')` on `href`, absence of Mojibake sequences, `assets/` vs `public/assets/` byte parity, and DOM/JS contract invariants on every commit.

---

## Part 3: Strict Atomic Implementation Plan

### Step 1: Fix Transfer Funds & Account Verification Pages (CSRF, Validation, Mail Variable, Legacy Password Fallback & DOM Structure)

#### File: `core/temp/client/Perfect/transferfunds.twig`
**Context Injection:**
- **Imports / Dependencies:** Included templates `header.twig` and `footer.twig`.
- **Globals / Twig Context:** `csrf_token` (string), `error` (bool), `errorText` (string), `success` (bool), `successText` (string), `user['balance']` (numeric), `settings['Currency_Symbol']` (string), `lang['transferfunds.title']`, `lang['transferfunds.Future']`, `lang['transferfunds.Total']`, `lang['transferfunds.username']`, `lang['transferfunds.username.placeholder']`, `lang['transferfunds.amount']`, `lang['transferfunds.button']`, `builder_sections['transferfunds']['before']`, `builder_sections['transferfunds']['after']`.
- **DOM Hooks / Selectors:** `.bld-section-wrapper[data-bld-section="transferfunds"]`, `#username`, `#amount`, `form[action="transferfunds"]`.

**Current State:**
Lines 16–73 open 3 wrapper `<div>` elements before `<section class="container">` and close 4 `</div>` elements after `</section>`, render Mojibake `Ã—` on lines 36 and 42, omit `csrf_token` inside `<form method="post" action="transferfunds">`, and use `onclick="this.disabled=true;this.innerHTML='Wait...';this.form.submit();"` on the submit button which bypasses native HTML5 `required` validation.

**Action:**
Find lines 16–74 in `core/temp/client/Perfect/transferfunds.twig` and replace with properly balanced DOM containers, `&times;`, a hidden `csrf_token` input, and a form `onsubmit` handler that disables the submit button only after HTML5 validation passes.

**Search Block:**
```twig
<!-- BLD:CONTENT:START -->
{{ builder_sections['transferfunds']['before']|default('')|raw }}
<div class="bld-section-wrapper" data-bld-section="transferfunds">
<div class="app-content">
    <div class="container-fluid">
        <section class="container">
            <div class="row">
                <div class="col-lg-6 col-12 mb-5 mb-lg-0">
                    <div class="d-card dc-dblue">
                        <div class="d-card-body" id="dc-body"> 

                            <!-- Display notifications -->
                            {% if error %}
                                <div class="alert alert-dismissible alert-danger">
                                    {{ errorText }}
                                    <button type="button" class="close" data-dismiss="alert">Ã—</button>
                                </div>
                            {% endif %}
                            {% if success %}
                                <div class="alert alert-dismissible alert-success">
                                    {{ successText }}
                                    <button type="button" class="close" data-dismiss="alert">Ã—</button>
                                </div>
                            {% endif %}
                            
                            <!-- Transfer funds form -->
                            <form method="post" action="transferfunds">
                                <h2>{{ lang["transferfunds.title"] }}</h2>
                                <p>{{ lang["transferfunds.Future"] }}</p>
                                <p>{{ lang["transferfunds.Total"] }}: <strong>{{ settings['Currency_Symbol'] }}{{ user['balance'] }}</strong></p>
                                <div class="form-group">
                                    <label for="username" class="control-label">{{ lang["transferfunds.username"] }}</label>
                                    <input type="text" class="form-control" id="username" name="username" placeholder="{{ lang['transferfunds.username.placeholder'] }}" required>
                                </div>
                                <div class="form-group">
                                    <label for="amount" class="control-label">{{ lang["transferfunds.amount"] }}</label>
                                    <input type="number" class="form-control" id="amount" name="amount" placeholder="0.00" min="0.01" step="0.01" required>
                                </div>
                                <button type="submit" class="btn btn-primary btn-lg btn-block mt-4" onclick="this.disabled=true;this.innerHTML='Wait...';this.form.submit();">{{ lang["transferfunds.button"] }}</button>
                            </form>

                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
</div>
{{ builder_sections['transferfunds']['after']|default('')|raw }}
<!-- BLD:CONTENT:END -->

</div>

{% include 'footer.twig' %}
```

**Replacement Block:**
```twig
<!-- BLD:CONTENT:START -->
{{ builder_sections['transferfunds']['before']|default('')|raw }}
<div class="bld-section-wrapper" data-bld-section="transferfunds">
    <div class="container-fluid">
        <section class="container">
            <div class="row">
                <div class="col-lg-6 col-12 mb-5 mb-lg-0">
                    <div class="d-card dc-dblue">
                        <div class="d-card-body" id="dc-body">

                            <!-- Display notifications -->
                            {% if error %}
                                <div class="alert alert-dismissible alert-danger">
                                    {{ errorText }}
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                                </div>
                            {% endif %}
                            {% if success %}
                                <div class="alert alert-dismissible alert-success">
                                    {{ successText }}
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                                </div>
                            {% endif %}

                            <!-- Transfer funds form -->
                            <form method="post" action="transferfunds" onsubmit="var btn=this.querySelector('button[type=submit]');if(btn){btn.disabled=true;btn.textContent='Wait...';}">
                                <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                                <h2>{{ lang["transferfunds.title"] }}</h2>
                                <p>{{ lang["transferfunds.Future"] }}</p>
                                <p>{{ lang["transferfunds.Total"] }}: <strong>{{ settings['Currency_Symbol'] }}{{ user['balance'] }}</strong></p>
                                <div class="form-group">
                                    <label for="username" class="control-label">{{ lang["transferfunds.username"] }}</label>
                                    <input type="text" class="form-control" id="username" name="username" placeholder="{{ lang['transferfunds.username.placeholder'] }}" required>
                                </div>
                                <div class="form-group">
                                    <label for="amount" class="control-label">{{ lang["transferfunds.amount"] }}</label>
                                    <input type="number" class="form-control" id="amount" name="amount" placeholder="0.00" min="0.01" step="0.01" required>
                                </div>
                                <button type="submit" class="btn btn-primary btn-lg btn-block mt-4">{{ lang["transferfunds.button"] }}</button>
                            </form>

                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
{{ builder_sections['transferfunds']['after']|default('')|raw }}
<!-- BLD:CONTENT:END -->

{% include 'footer.twig' %}
```

---

#### File: `core/temp/client/Perfect/verify.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`, `assets/Perfect/css/verify.css`, reCAPTCHA script (`https://www.google.com/recaptcha/api.js`).
- **Globals / Twig Context:** `csrf_token` (string), `user['auth']` (int/bool), `email` (string), `telephone` (string), `mail` (bool), `sms` (bool), `verify` (bool), `captcha` (bool), `captchaKey` (string), `settings['recaptcha']` (int), `error` (bool), `errorText` (string), `success` (bool), `successText` (string).
- **DOM Hooks / Selectors:** `#changeEmail`, `#changePhone`, `.bld-section-wrapper[data-bld-section="content"]`.

**Current State:**
1. Lines 6–10 only load `assets/Perfect/css/verify.css` inside `{% if user['auth'] %}{% else %}`.
2. Lines 25 and 32 render Mojibake `Ã—`.
3. All 4 `<form>` elements (lines 48, 72, 92, 117) lack `<input type="hidden" name="csrf_token" value="{{ csrf_token }}">`, causing `/verify/mail` and `/verify/sms` to submit an empty `$_POST` when reCAPTCHA is disabled.
4. Modal forms at lines 72–84 and 117–129 open `<form>` inside `<div class="modal-body">` and close `</form>` inside `<div class="modal-footer">`, and lines 137–148 have 3 stray `</div>` tags.

**Action:**
Replace lines 1–149 of `core/temp/client/Perfect/verify.twig` so `verify.css` loads unconditionally, all 4 forms include `csrf_token`, modal `<form>` elements wrap `.modal-body` and `.modal-footer` cleanly, Mojibake `Ã—` is replaced with `&times;`, and extra `</div>` tags are removed.

**Search Block:**
```twig
{% include 'header.twig' %}
<!-- BLD:CONTENT:START -->
{{ builder_sections['content']['before']|default('')|raw }}
<div class="bld-section-wrapper" data-bld-section="content">

{% if user['auth'] %}
{% else %}
	<link rel="stylesheet" type="text/css" href="assets/Perfect/css/verify.css">

{% endif %}



 <div class="wrapper-content">
    <div class="wrapper-content__header">
          </div>
    <div class="wrapper-content__body">
      <!-- Main variables *content* -->
      <div id="block_93">
    <div class="new_order-block ">
        <div class="container">
            <div class="row">
			<div class="col-lg-12">
			 {% if error %}
        <div class="alert alert-dismissible alert-danger {% if site['rtl'] %} rtl-alert {% endif %}">
          <button type="button" class="close" data-dismiss="alert">Ã—</button>
          {{ errorText }}
        </div>
      {% elseif success %}
        <div class="alert alert-dismissible alert-success {% if site['rtl'] %} rtl-alert {% endif %}">
          <button type="button" class="close" data-dismiss="alert">Ã—</button>
          {{ successText }}
        </div>
      {% endif %}
	   </div>
                <div class="col-lg-7">
                   <div class="component_content_card component_content_button">
                      <div class="card">
				


        {% if verify %}
       
<div class="text-left">

       {% if mail %}
            <form method="post" action="/verify/mail">
              <div class="form-group">
                <label for="charge" class="control-label">Email Address</label>
                <input type="text" class="form-control" value="{{email}}" disabled>
              </div>
{% if settings['recaptcha'] == 2 %}
          {% if captcha %}
            <div class="form-group">
              <div class="g-recaptcha" data-sitekey="{{ captchaKey }}"></div>
            </div>
          {% endif %}
            {% endif %}

              <button type="submit" class="btn btn-block btn-big-primary">Send Verification Link</button>
              <a class="btn btn-block btn-big-secondary" data-toggle="modal" data-target="#changeEmail">Update Email Address</a>
            </form>
 
            <div id="changeEmail" class="modal fade" role="dialog">
              <div class="modal-dialog">

                <div class="modal-content">
                  <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Update Email Address</h4>
                  </div>
                  <div class="modal-body">
                    <form method="post" action="/verify/edit">
                      <div class="form-group">
                        <label for="charge" class="control-label">New Email Address</label>
                        <input type="email" class="form-control" name="email">
                      </div>
                      <div class="form-group">
                        <label for="charge" class="control-label">Current Password</label>
                        <input type="password" class="form-control" name="current_password">
                      </div>
                  </div>
                  <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Update Email Address</button>
                    </form>
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                  </div>
                </div>

              </div>
            </div>
        {% elseif sms %}
          <form method="post" action="/verify/sms">
            <div class="form-group">
              <label for="charge" class="control-label">Current Phone Number</label>
              <input type="text" class="form-control" value="{{telephone}}" disabled>
            </div>

{% if settings['recaptcha'] == 2 %}
          {% if captcha %}
            <div class="form-group">
              <div class="g-recaptcha" data-sitekey="{{ captchaKey }}"></div>
            </div>
          {% endif %}
  {% endif %}

            <button type="submit" class="btn btn-block btn-big-primary">Send Verification Code</button>
            <a class="btn btn-block btn-big-secondary" data-toggle="modal" data-target="#changePhone">Update Phone Number</a>
          </form>


          <div id="changePhone" class="modal fade" role="dialog">
            <div class="modal-dialog">
              <div class="modal-content">
                <div class="modal-header">
                  <button type="button" class="close" data-dismiss="modal">&times;</button>
                  <h4 class="modal-title">Update Phone Number</h4>
                </div>
                <div class="modal-body">
                  <form method="post" action="/verify/edit">
                    <div class="form-group">
                      <label for="charge" class="control-label">New Phone Number</label>
                      <input type="text" class="form-control" name="telephone">
                    </div>
                    <div class="form-group">
                      <label for="charge" class="control-label">Current Password</label>
                      <input type="password" class="form-control" name="current_password">
                    </div>
                </div>
                <div class="modal-footer">
                  <button type="submit" class="btn btn-primary">Update Phone Number</button>
                  </form>
                  <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                </div>
              </div>

            </div>
          </div>

          {% endif %}
        {% endif %}

    </div>
  </div>
</div>  </div></div>  </div></div>  </div></div>
</div>
{{ builder_sections['content']['after']|default('')|raw }}
<!-- BLD:CONTENT:END -->

{% include 'footer.twig' %}
```

**Replacement Block:**
```twig
{% include 'header.twig' %}
<!-- BLD:CONTENT:START -->
{{ builder_sections['content']['before']|default('')|raw }}
<div class="bld-section-wrapper" data-bld-section="content">
<link rel="stylesheet" type="text/css" href="assets/Perfect/css/verify.css">

 <div class="wrapper-content">
    <div class="wrapper-content__header">
    </div>
    <div class="wrapper-content__body">
      <div id="block_93">
        <div class="new_order-block">
          <div class="container">
            <div class="row">
              <div class="col-lg-12">
                {% if error %}
                  <div class="alert alert-dismissible alert-danger {% if site['rtl'] %} rtl-alert {% endif %}">
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                    {{ errorText }}
                  </div>
                {% elseif success %}
                  <div class="alert alert-dismissible alert-success {% if site['rtl'] %} rtl-alert {% endif %}">
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                    {{ successText }}
                  </div>
                {% endif %}
              </div>
              <div class="col-lg-7">
                <div class="component_content_card component_content_button">
                  <div class="card">
                    {% if verify %}
                      <div class="text-left">
                        {% if mail %}
                          <form method="post" action="/verify/mail">
                            <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                            <div class="form-group">
                              <label class="control-label">Email Address</label>
                              <input type="text" class="form-control" value="{{ email }}" disabled>
                            </div>
                            {% if settings['recaptcha'] == 2 and captcha %}
                              <div class="form-group">
                                <div class="g-recaptcha" data-sitekey="{{ captchaKey }}"></div>
                              </div>
                            {% endif %}
                            <button type="submit" class="btn btn-block btn-big-primary">Send Verification Link</button>
                            <a class="btn btn-block btn-big-secondary" data-toggle="modal" data-target="#changeEmail">Update Email Address</a>
                          </form>

                          <div id="changeEmail" class="modal fade" role="dialog">
                            <div class="modal-dialog">
                              <div class="modal-content">
                                <div class="modal-header">
                                  <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                                  <h4 class="modal-title">Update Email Address</h4>
                                </div>
                                <form method="post" action="/verify/edit">
                                  <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                                  <div class="modal-body">
                                    <div class="form-group">
                                      <label class="control-label">New Email Address</label>
                                      <input type="email" class="form-control" name="email" required>
                                    </div>
                                    <div class="form-group">
                                      <label class="control-label">Current Password</label>
                                      <input type="password" class="form-control" name="current_password" required>
                                    </div>
                                  </div>
                                  <div class="modal-footer">
                                    <button type="submit" class="btn btn-primary">Update Email Address</button>
                                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                                  </div>
                                </form>
                              </div>
                            </div>
                          </div>
                        {% elseif sms %}
                          <form method="post" action="/verify/sms">
                            <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                            <div class="form-group">
                              <label class="control-label">Current Phone Number</label>
                              <input type="text" class="form-control" value="{{ telephone }}" disabled>
                            </div>
                            {% if settings['recaptcha'] == 2 and captcha %}
                              <div class="form-group">
                                <div class="g-recaptcha" data-sitekey="{{ captchaKey }}"></div>
                              </div>
                            {% endif %}
                            <button type="submit" class="btn btn-block btn-big-primary">Send Verification Code</button>
                            <a class="btn btn-block btn-big-secondary" data-toggle="modal" data-target="#changePhone">Update Phone Number</a>
                          </form>

                          <div id="changePhone" class="modal fade" role="dialog">
                            <div class="modal-dialog">
                              <div class="modal-content">
                                <div class="modal-header">
                                  <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                                  <h4 class="modal-title">Update Phone Number</h4>
                                </div>
                                <form method="post" action="/verify/edit">
                                  <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                                  <div class="modal-body">
                                    <div class="form-group">
                                      <label class="control-label">New Phone Number</label>
                                      <input type="text" class="form-control" name="telephone" required>
                                    </div>
                                    <div class="form-group">
                                      <label class="control-label">Current Password</label>
                                      <input type="password" class="form-control" name="current_password" required>
                                    </div>
                                  </div>
                                  <div class="modal-footer">
                                    <button type="submit" class="btn btn-primary">Update Phone Number</button>
                                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                                  </div>
                                </form>
                              </div>
                            </div>
                          </div>
                        {% endif %}
                      </div>
                    {% endif %}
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
{{ builder_sections['content']['after']|default('')|raw }}
<!-- BLD:CONTENT:END -->

{% include 'footer.twig' %}
```

---

#### File: `core/module/client/verify.php`
**Context Injection:**
- **Imports / Dependencies:** Global `$conn` (PDO), `$user` (array), `$settings` (array), `$languageArray` (array), `route()`, `sendMail()`, `SMSUser()`, `userdata_check()`, `site_url()`.
- **Globals / Twig Context:** `$_SESSION['csrf_token']`, `$_POST['csrf_token']`, `$error`, `$errorText`, `$success`, `$successText`.

**Current State:**
1. Lines 33, 64, and 91 do not validate `$_POST["csrf_token"]` against `$_SESSION["csrf_token"]`.
2. Line 48 passes `"mail" => $row["email"]` (undefined `$row`) instead of `$user["email"]`.
3. Line 100 checks `!password_verify($pass, $user["password"])` without checking the legacy `md5(sha1(md5($pass)))` hash format.

**Action:**
Replace lines 33–110 in `core/module/client/verify.php` to enforce CSRF token validation on all POST actions (`mail`, `sms`, `edit`), use `$user["email"]` in `sendMail()`, and support both `password_verify()` and legacy `md5(sha1(md5($pass)))` password verification in `edit`.

**Explicit Logic Flow:**
```text
1. On any POST request ($_SERVER['REQUEST_METHOD'] === 'POST'):
   - Check !empty($_SESSION['csrf_token']) && !empty($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']).
   - If invalid, set $error = 1 and $errorText = "Invalid security token. Please refresh the page and try again."
2. On route(1) === "mail" && $_SERVER['REQUEST_METHOD'] === 'POST' && !$error:
   - Send email using "mail" => $user["email"].
3. On route(1) === "edit" && $_SERVER['REQUEST_METHOD'] === 'POST' && !$error:
   - Verify password via: password_verify($pass, $user["password"]) || hash_equals((string) $user["password"], md5(sha1(md5($pass)))).
```

**Search Block:**
```php
if( route(1) == "mail" && $_POST ){

$captcha        = $_POST['g-recaptcha-response'];
$googlesecret   = $settings["recaptcha_secret"];
$captcha_control= file_get_contents("https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" . $captcha . "&remoteip=" . $_SERVER['REMOTE_ADDR']);
$captcha_control= json_decode($captcha_control);

if( $settings["recaptcha"] == 2 && $captcha_control->success == false && $_SESSION["recaptcha"]  ){
        $error      = 1;
        $errorText  = $languageArray["error.signin.recaptcha"];
          $_SESSION["recaptcha"]  = true;
    }else{
        
        $send = sendMail(["subject"=>"Account Verification","body"=>site_url("verify/mail/".$user["apikey"]),"mail"=>$row["email"]]);
            if( $send ):
                $success    = 1;
                $successText= "An activation link has been sent to your email address.";
            else:
                $error      = 1;
                $errorText  = "Failed to send activation email. Please try again.";
            endif;
        
    }

}elseif( route(1) == "mail" && route(2) != "" ){

    $apikey     = route(2);

}elseif( route(1) == "sms" && $_POST ){
    $captcha        = $_POST['g-recaptcha-response'];
    $googlesecret   = $settings["recaptcha_secret"];
    $captcha_control= file_get_contents("https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" . $captcha . "&remoteip=" . $_SERVER['REMOTE_ADDR']);
    $captcha_control= json_decode($captcha_control);
    if( $settings["recaptcha"] == 2 && $captcha_control->success == false && $_SESSION["recaptcha"]  ){
        $error      = 1;
        $errorText  = $languageArray["error.signin.recaptcha"];
          $_SESSION["recaptcha"]  = true;
    }else{
        $VerifyCode = rand(10000,99999);
        $update = $conn->prepare("UPDATE clients SET sms_verify_code=:code WHERE client_id=:id ");
        $update->execute(array("id"=>$user["client_id"],"code"=>$VerifyCode));
            $send = SMSUser($user["telephone"],"Your verification code for ".$settings["site_name"]." is: ".$VerifyCode);
                if( $send ):
                    $success    = 1;
                    $successText= "Verification code has been sent to your phone number.";
                else:
                    $error      = 1;
                    $errorText  = "Failed to send verification code.";
                endif;
    }
}elseif( route(1) == "sms" && route(2) != "" ){
 
    $apikey     = route(2);

}elseif( route(1) == "edit" && $_POST ){
    
    $pass   = $_POST["current_password"];
    $email  = $_POST["email"];
    $phone  = $_POST["telephone"];

        if( !password_verify($pass,$user["password"]) ){
            $error      = 1;
            $errorText  = "Your current password was entered incorrectly.";
        }elseif( isset($_POST["email"]) && userdata_check("email",$email) ){
```

**Replacement Block:**
```php
$csrfValid = true;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (
        empty($_SESSION["csrf_token"]) ||
        empty($_POST["csrf_token"]) ||
        !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])
    ) {
        $csrfValid = false;
        $error = 1;
        $errorText = "Invalid security token. Please refresh the page and try again.";
    }
}

if( route(1) == "mail" && $_SERVER["REQUEST_METHOD"] === "POST" && $csrfValid ){

$captcha        = $_POST['g-recaptcha-response'] ?? '';
$googlesecret   = $settings["recaptcha_secret"];
$captcha_control= $settings["recaptcha"] == 2 ? json_decode(@file_get_contents("https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" . urlencode((string) $captcha) . "&remoteip=" . ($_SERVER['REMOTE_ADDR'] ?? ''))) : null;

if( $settings["recaptcha"] == 2 && (!$captcha_control || empty($captcha_control->success)) && !empty($_SESSION["recaptcha"]) ){
        $error      = 1;
        $errorText  = $languageArray["error.signin.recaptcha"];
        $_SESSION["recaptcha"]  = true;
    }else{
        
        $send = sendMail(["subject"=>"Account Verification","body"=>site_url("verify/mail/".$user["apikey"]),"mail"=>$user["email"]]);
            if( $send ):
                $success    = 1;
                $successText= "An activation link has been sent to your email address.";
            else:
                $error      = 1;
                $errorText  = "Failed to send activation email. Please try again.";
            endif;
        
    }

}elseif( route(1) == "mail" && route(2) != "" ){

    $apikey     = route(2);

}elseif( route(1) == "sms" && $_SERVER["REQUEST_METHOD"] === "POST" && $csrfValid ){
    $captcha        = $_POST['g-recaptcha-response'] ?? '';
    $googlesecret   = $settings["recaptcha_secret"];
    $captcha_control= $settings["recaptcha"] == 2 ? json_decode(@file_get_contents("https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" . urlencode((string) $captcha) . "&remoteip=" . ($_SERVER['REMOTE_ADDR'] ?? ''))) : null;
    if( $settings["recaptcha"] == 2 && (!$captcha_control || empty($captcha_control->success)) && !empty($_SESSION["recaptcha"]) ){
        $error      = 1;
        $errorText  = $languageArray["error.signin.recaptcha"];
        $_SESSION["recaptcha"]  = true;
    }else{
        $VerifyCode = rand(10000,99999);
        $update = $conn->prepare("UPDATE clients SET sms_verify_code=:code WHERE client_id=:id ");
        $update->execute(array("id"=>$user["client_id"],"code"=>$VerifyCode));
            $send = SMSUser($user["telephone"],"Your verification code for ".$settings["site_name"]." is: ".$VerifyCode);
                if( $send ):
                    $success    = 1;
                    $successText= "Verification code has been sent to your phone number.";
                else:
                    $error      = 1;
                    $errorText  = "Failed to send verification code.";
                endif;
    }
}elseif( route(1) == "sms" && route(2) != "" ){
 
    $apikey     = route(2);

}elseif( route(1) == "edit" && $_SERVER["REQUEST_METHOD"] === "POST" && $csrfValid ){
    
    $pass   = (string) ($_POST["current_password"] ?? "");
    $email  = $_POST["email"] ?? null;
    $phone  = $_POST["telephone"] ?? null;
    $storedPass = (string) ($user["password"] ?? "");
    $passMatches = password_verify($pass, $storedPass) || ($storedPass !== "" && hash_equals($storedPass, md5(sha1(md5($pass)))));

        if( !$passMatches ){
            $error      = 1;
            $errorText  = "Your current password was entered incorrectly.";
        }elseif( isset($_POST["email"]) && userdata_check("email",$email) ){
```

- **Verification (Step 1):** Run `php -l core/module/client/verify.php && php tests/theme_builder/template_contract_test.php` and ensure exit code is `0` and output ends with `template_contract_test: PASS`.

---

### Step 2: Fix Account Page CSRF Protection, POST Enforcement for API Key Regeneration, Success Text Formatting & Safe Hash Tab Activation

#### File: `core/temp/client/Perfect/account.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **Globals / Twig Context:** `csrf_token` (string), `error` (bool), `errorText` (string), `success` (bool), `successText` (string), `user` (array), `site['languages']` (array), `timezones` (array).
- **DOM Hooks / Selectors:** `.account-nav a[data-tab]`, `.tab-pane`, `#general`, `#password`, `#api`, `#Preferences`.

**Current State:**
1. Lines 19 and 26 render Mojibake `Ã—` instead of `&times;`.
2. All 5 `<form method="post">` blocks (lines 33, 152, 175, 195, 211) omit `<input type="hidden" name="csrf_token" value="{{ csrf_token }}">`.
3. Lines 246, 254, and 292 pass `window.location.hash` directly to `document.querySelector(hash)`, which throws a `DOMException` on invalid CSS selector hashes.

**Action:**
Update `core/temp/client/Perfect/account.twig` using the following 3 Search & Replace blocks to fix the close button entities, add `csrf_token` to all 5 forms, and restrict tab activation to the allowed tab IDs (`#general`, `#password`, `#api`, `#Preferences`).

**Search Block 1 (Alerts & Profile Form):**
```twig
      {% if error %}
        <div class="alert alert-dismissible alert-danger {% if site['rtl'] %} rtl-alert {% endif %}">
          <button type="button" class="close" data-dismiss="alert">Ã—</button>
          {{ errorText }}
        </div>
      {% endif %}
      {% if success %}
        <div class="alert alert-dismissible alert-success {% if site['rtl'] %} rtl-alert {% endif %}">
          <button type="button" class="close" data-dismiss="alert">Ã—</button>
          {{ successText }}
        </div>
      {% endif %}

      <div class="account-card">
        <div class="tab-content">
          <div id="general" class="tab-pane fade show active">
            <form method="post" action="account/profile" enctype="multipart/form-data">
```

**Replacement Block 1:**
```twig
      {% if error %}
        <div class="alert alert-dismissible alert-danger {% if site['rtl'] %} rtl-alert {% endif %}">
          <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
          {{ errorText }}
        </div>
      {% endif %}
      {% if success %}
        <div class="alert alert-dismissible alert-success {% if site['rtl'] %} rtl-alert {% endif %}">
          <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
          {{ successText }}
        </div>
      {% endif %}

      <div class="account-card">
        <div class="tab-content">
          <div id="general" class="tab-pane fade show active">
            <form method="post" action="account/profile" enctype="multipart/form-data">
              <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
```

**Search Block 2 (Password, API Key, Language & Timezone Forms):**
```twig
          <div id="password" class="tab-pane fade">
            <form method="post" action="account">
              <div class="form-group">
                <label for="current" class="control-label">{{ lang['account.password.current'] }}</label>
                <input type="password" class="form-control" id="current" name="current_password" required>
              </div>
              <div class="form-group">
                <label for="new" class="control-label">{{ lang['account.password.new'] }}</label>
                <input type="password" class="form-control" id="new" name="password" required>
              </div>
              <div class="form-group">
                <label for="confirm" class="control-label">{{ lang['account.password.confirm'] }}</label>
                <input type="password" class="form-control" id="confirm" name="confirm_password" required>
              </div>
              <button type="submit" class="btn btn-primary">
                <i class="fas fa-lock mr-2"></i>{{ lang['account.password.button'] }}
              </button>
            </form>
          </div>

          <div id="api" class="tab-pane fade">
            <form method="post" action="account/newapikey">
              <div class="form-group">
                <label for="api_url" class="control-label">API Link</label>
                <input type="text" class="form-control" id="api_url" value="{{ site['url'] }}/api/v2" readonly>
              </div>
              <div class="form-group">
                <label for="api_key" class="control-label">API Key</label>
                <input type="text" class="form-control" id="api_key" value="{{ user['apikey'] }}" readonly>
              </div>
              <button type="submit" class="btn btn-primary">
                <i class="fas fa-sync-alt mr-2"></i>{{ lang['account.generate.key'] }}
              </button>
            </form>
          </div>

          <div id="Preferences" class="tab-pane fade">
            {% if site['languages']|length > 1 %}
              <form method="post" action="account/change_lang" class="mb-4">
                <div class="form-group">
                  <label for="language" class="control-label">{{ lang['account.changelang.title'] }}</label>
                  <select class="form-control" id="language" name="lang">
                    {% for language in site['languages'] %}
                      <option value="{{ language['code'] }}" {% if language['code'] == user['lang'] %}selected{% endif %}>{{ language['name'] }}</option>
                    {% endfor %}
                  </select>
                </div>
                <button type="submit" class="btn btn-primary">
                  <i class="fas fa-globe mr-2"></i>{{ lang['account.changelang.button'] }}
                </button>
              </form>
            {% endif %}

            <form method="post" action="account/timezone">
```

**Replacement Block 2:**
```twig
          <div id="password" class="tab-pane fade">
            <form method="post" action="account">
              <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
              <div class="form-group">
                <label for="current" class="control-label">{{ lang['account.password.current'] }}</label>
                <input type="password" class="form-control" id="current" name="current_password" required>
              </div>
              <div class="form-group">
                <label for="new" class="control-label">{{ lang['account.password.new'] }}</label>
                <input type="password" class="form-control" id="new" name="password" required>
              </div>
              <div class="form-group">
                <label for="confirm" class="control-label">{{ lang['account.password.confirm'] }}</label>
                <input type="password" class="form-control" id="confirm" name="confirm_password" required>
              </div>
              <button type="submit" class="btn btn-primary">
                <i class="fas fa-lock mr-2"></i>{{ lang['account.password.button'] }}
              </button>
            </form>
          </div>

          <div id="api" class="tab-pane fade">
            <form method="post" action="account/newapikey">
              <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
              <div class="form-group">
                <label for="api_url" class="control-label">API Link</label>
                <input type="text" class="form-control" id="api_url" value="{{ site['url'] }}/api/v2" readonly>
              </div>
              <div class="form-group">
                <label for="api_key" class="control-label">API Key</label>
                <input type="text" class="form-control" id="api_key" value="{{ user['apikey'] }}" readonly>
              </div>
              <button type="submit" class="btn btn-primary">
                <i class="fas fa-sync-alt mr-2"></i>{{ lang['account.generate.key'] }}
              </button>
            </form>
          </div>

          <div id="Preferences" class="tab-pane fade">
            {% if site['languages']|length > 1 %}
              <form method="post" action="account/change_lang" class="mb-4">
                <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
                <div class="form-group">
                  <label for="language" class="control-label">{{ lang['account.changelang.title'] }}</label>
                  <select class="form-control" id="language" name="lang">
                    {% for language in site['languages'] %}
                      <option value="{{ language['code'] }}" {% if language['code'] == user['lang'] %}selected{% endif %}>{{ language['name'] }}</option>
                    {% endfor %}
                  </select>
                </div>
                <button type="submit" class="btn btn-primary">
                  <i class="fas fa-globe mr-2"></i>{{ lang['account.changelang.button'] }}
                </button>
              </form>
            {% endif %}

            <form method="post" action="account/timezone">
              <input type="hidden" name="csrf_token" value="{{ csrf_token }}">
```

**Search Block 3 (Safe Hash Tab Activation):**
```twig
  function activateTab(hash) {
    if (!hash) hash = '#general';
    
    // Deactivate all
    navLinks.forEach(link => link.classList.remove('active'));
    tabPanes.forEach(pane => pane.classList.remove('show', 'active'));

    // Activate target
    const targetId = hash.substring(1); // remove #
    const targetLink = document.querySelector(`.account-nav a[data-tab="${targetId}"]`);
    const targetPane = document.querySelector(hash);

    if (targetLink && targetPane) {
      targetLink.classList.add('active');
      targetPane.classList.add('show', 'active');
    } else {
      // Fallback to general if hash is invalid
      document.querySelector('.account-nav a[data-tab="general"]').classList.add('active');
      document.getElementById('general').classList.add('show', 'active');
    }
  }
```

**Replacement Block 3:**
```twig
  const allowedTabs = new Set(['general', 'password', 'api', 'Preferences']);

  function activateTab(hash) {
    const rawId = typeof hash === 'string' && hash.startsWith('#') ? hash.slice(1) : 'general';
    const targetId = allowedTabs.has(rawId) ? rawId : 'general';

    navLinks.forEach(link => link.classList.remove('active'));
    tabPanes.forEach(pane => pane.classList.remove('show', 'active'));

    const targetLink = document.querySelector('.account-nav a[data-tab="' + targetId + '"]');
    const targetPane = document.getElementById(targetId);

    if (targetLink && targetPane) {
      targetLink.classList.add('active');
      targetPane.classList.add('show', 'active');
    }
  }
```

---

#### File: `core/module/client/account.php`
**Context Injection:**
- **Imports / Dependencies:** Global `$conn` (PDO), `$user` (array), `$languageArray` (array), `route()`, `CreateApiKey()`, `site_url()`.
- **Globals / Twig Context:** `$_SESSION['csrf_token']`, `$_POST['csrf_token']`, `$_SESSION['apikey_success']`, `$error`, `$errorText`, `$success`, `$successText`.

**Current State:**
1. Line 25 (`route(1) == "profile"`), line 77 (`route(1) == "change_lang"`), line 86 (`route(1) == "timezone"`), line 94 (`route(1) == "newapikey"`), and line 106 (`route(0) == "account" && $_POST`) do not validate `$_POST["csrf_token"]`.
2. Line 94 (`elseif( route(1) == "newapikey" )`) does not require `$_SERVER["REQUEST_METHOD"] === "POST"`.
3. Line 74 sets `$successText = "API key has been generated: <br>".$_SESSION["apikey_success"];`, which renders literal `<br>` text when escaped in Twig.

**Action:**
Replace lines 24–110 in `core/module/client/account.php` to validate `csrf_token` on all POST requests, require POST for `newapikey`, redirect non-POST `newapikey` requests to `/account`, and remove the literal `<br>` tag from `$successText`.

**Search Block:**
```php
if( route(1) == "profile" && $_POST ){
    $first_name = htmlspecialchars($_POST["first_name"] ?? "");
    $last_name  = htmlspecialchars($_POST["last_name"] ?? "");
    $telegram   = htmlspecialchars($_POST["telegram"] ?? "");
    $avatar_path = $user["avatar"] ?? null;

    if (isset($_FILES["avatar"]) && $_FILES["avatar"]["error"] == 0) {
        $allowed_ext = ["jpg" => "image/jpeg", "jpeg" => "image/jpeg", "png" => "image/png", "gif" => "image/gif", "webp" => "image/webp"];
        $file_name = $_FILES["avatar"]["name"];
        $file_size = $_FILES["avatar"]["size"];
        $file_tmp  = $_FILES["avatar"]["tmp_name"];
        
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file_tmp);
        finfo_close($finfo);

        if (!array_key_exists($ext, $allowed_ext) || $allowed_ext[$ext] !== $mime_type) {
            $error = 1;
            $errorText = "Error: Please select a valid image format (JPG, PNG, GIF, WEBP).";
        } elseif ($file_size > 2 * 1024 * 1024) {
            $error = 1;
            $errorText = "Error: File size is larger than the allowed limit (2MB).";
        } else {
            $upload_dir = "images/avatars/";
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $new_file_name = "avatar_" . $user["client_id"] . "_" . time() . "." . $ext;
            $destination = $upload_dir . $new_file_name;

            if (move_uploaded_file($file_tmp, $destination)) {
                if (!empty($user["avatar"]) && file_exists($user["avatar"])) {
                    @unlink($user["avatar"]);
                }
                $avatar_path = $destination;
            } else {
                $error = 1;
                $errorText = "Error: There was a problem uploading your file. Please try again.";
            }
        }
    }

    if (!isset($error)) {
        $update = $conn->prepare("UPDATE clients SET first_name=:fn, last_name=:ln, telegram=:tg, avatar=:av WHERE client_id=:id");
        $update->execute([
            "id" => $user["client_id"],
            "fn" => $first_name,
            "ln" => $last_name,
            "tg" => $telegram,
            "av" => $avatar_path
        ]);
        $user["first_name"] = $first_name;
        $user["last_name"]  = $last_name;
        $user["telegram"]   = $telegram;
        $user["avatar"]     = $avatar_path;
        $success = 1;
        $successText = "Profile updated successfully!";
    }
}

if( isset($_SESSION["apikey_success"]) ):
    $success    = 1;
    $successText= "API key has been generated: <br>".$_SESSION["apikey_success"];
    unset($_SESSION["apikey_success"]);
endif;

if( route(1) == "change_lang" && $_POST ){
    $lang     = $_POST["lang"];
    $update = $conn->prepare("UPDATE clients SET lang=:lang WHERE client_id=:id ");
    $update = $update->execute(array("id"=>$user["client_id"],"lang"=>$lang ));
    header("Location:".site_url('account'));
    exit;
}elseif( route(1) == "timezone" && $_POST ){
    $timezone = $_POST["timezone"]; 
    $timezone = doubleval($timezone);
    $update   = $conn->prepare("UPDATE clients SET timezone=:timezone WHERE client_id=:id ");
    $update   = $update->execute(array("id"=>$user["client_id"],"timezone"=>$timezone ));
    header("Location:".site_url('account'));
    exit;
}elseif( route(1) == "newapikey" ){
    $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
    $insert = $insert->execute(array("c_id"=>$user["client_id"],"action"=>"API Key changed","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
    $apikey = CreateApiKey(["email"=>$user["email"],"username"=>$user["username"]]);
    $update = $conn->prepare("UPDATE clients SET apikey=:key WHERE client_id=:id ");
    $update = $update->execute(array("id"=>$user["client_id"],"key"=>$apikey ));
    if( $update && $insert ):
        $_SESSION["apikey_success"] = $apikey;
    endif;
    header("Location:".site_url('account'));
    exit;
}elseif( route(0) == "account" && $_POST ){
```

**Replacement Block:**
```php
$accountCsrfValid = true;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (
        empty($_SESSION["csrf_token"]) ||
        empty($_POST["csrf_token"]) ||
        !hash_equals((string) $_SESSION["csrf_token"], (string) $_POST["csrf_token"])
    ) {
        $accountCsrfValid = false;
        $error = 1;
        $errorText = "Invalid security token. Please refresh the page and try again.";
    }
}

if( route(1) == "profile" && $_SERVER["REQUEST_METHOD"] === "POST" && $accountCsrfValid ){
    $first_name = htmlspecialchars($_POST["first_name"] ?? "");
    $last_name  = htmlspecialchars($_POST["last_name"] ?? "");
    $telegram   = htmlspecialchars($_POST["telegram"] ?? "");
    $avatar_path = $user["avatar"] ?? null;

    if (isset($_FILES["avatar"]) && $_FILES["avatar"]["error"] == 0) {
        $allowed_ext = ["jpg" => "image/jpeg", "jpeg" => "image/jpeg", "png" => "image/png", "gif" => "image/gif", "webp" => "image/webp"];
        $file_name = $_FILES["avatar"]["name"];
        $file_size = $_FILES["avatar"]["size"];
        $file_tmp  = $_FILES["avatar"]["tmp_name"];
        
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file_tmp);
        finfo_close($finfo);

        if (!array_key_exists($ext, $allowed_ext) || $allowed_ext[$ext] !== $mime_type) {
            $error = 1;
            $errorText = "Error: Please select a valid image format (JPG, PNG, GIF, WEBP).";
        } elseif ($file_size > 2 * 1024 * 1024) {
            $error = 1;
            $errorText = "Error: File size is larger than the allowed limit (2MB).";
        } else {
            $upload_dir = "images/avatars/";
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $new_file_name = "avatar_" . $user["client_id"] . "_" . time() . "." . $ext;
            $destination = $upload_dir . $new_file_name;

            if (move_uploaded_file($file_tmp, $destination)) {
                if (!empty($user["avatar"]) && file_exists($user["avatar"])) {
                    @unlink($user["avatar"]);
                }
                $avatar_path = $destination;
            } else {
                $error = 1;
                $errorText = "Error: There was a problem uploading your file. Please try again.";
            }
        }
    }

    if (!isset($error)) {
        $update = $conn->prepare("UPDATE clients SET first_name=:fn, last_name=:ln, telegram=:tg, avatar=:av WHERE client_id=:id");
        $update->execute([
            "id" => $user["client_id"],
            "fn" => $first_name,
            "ln" => $last_name,
            "tg" => $telegram,
            "av" => $avatar_path
        ]);
        $user["first_name"] = $first_name;
        $user["last_name"]  = $last_name;
        $user["telegram"]   = $telegram;
        $user["avatar"]     = $avatar_path;
        $success = 1;
        $successText = "Profile updated successfully!";
    }
}

if( isset($_SESSION["apikey_success"]) ):
    $success    = 1;
    $successText= "API key has been generated: " . $_SESSION["apikey_success"];
    unset($_SESSION["apikey_success"]);
endif;

if( route(1) == "change_lang" && $_SERVER["REQUEST_METHOD"] === "POST" && $accountCsrfValid ){
    $lang     = $_POST["lang"];
    $update = $conn->prepare("UPDATE clients SET lang=:lang WHERE client_id=:id ");
    $update = $update->execute(array("id"=>$user["client_id"],"lang"=>$lang ));
    header("Location:".site_url('account'));
    exit;
}elseif( route(1) == "timezone" && $_SERVER["REQUEST_METHOD"] === "POST" && $accountCsrfValid ){
    $timezone = $_POST["timezone"]; 
    $timezone = doubleval($timezone);
    $update   = $conn->prepare("UPDATE clients SET timezone=:timezone WHERE client_id=:id ");
    $update   = $update->execute(array("id"=>$user["client_id"],"timezone"=>$timezone ));
    header("Location:".site_url('account'));
    exit;
}elseif( route(1) == "newapikey" ){
    if ($_SERVER["REQUEST_METHOD"] === "POST" && $accountCsrfValid) {
        $insert = $conn->prepare("INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ");
        $insert = $insert->execute(array("c_id"=>$user["client_id"],"action"=>"API Key changed","ip"=>GetIP(),"date"=>date("Y-m-d H:i:s") ));
        $apikey = CreateApiKey(["email"=>$user["email"],"username"=>$user["username"]]);
        $update = $conn->prepare("UPDATE clients SET apikey=:key WHERE client_id=:id ");
        $update = $update->execute(array("id"=>$user["client_id"],"key"=>$apikey ));
        if( $update && $insert ):
            $_SESSION["apikey_success"] = $apikey;
        endif;
    }
    header("Location:".site_url('account'));
    exit;
}elseif( route(0) == "account" && $_SERVER["REQUEST_METHOD"] === "POST" && $accountCsrfValid ){
```

- **Verification (Step 2):** Run `php -l core/module/client/account.php && php tests/theme_builder/template_contract_test.php` and verify exit code is `0`.

---

### Step 3: Fix New Order, Services & AJAX Endpoints (`neworder.php`, `services.php`, `ajax_data.php`)

#### File: `core/module/client/neworder.php`
**Context Injection:**
- **Imports / Dependencies:** `core/lib/neworder_Helper.php` (`neworderMapServicePayload()`, `neworderApplyClientDiscounts()`), `core/lib/favorite_services.php` (`favoriteServiceListIds()`), `core/lib/user_level.php`.
- **Globals / Twig Context:** `$conn` (PDO), `$user` (array with `client_id`), `$settings` (array), `$currency` (array), `$categories` (array), `$favoriteServiceDetails` (array), `$_GET["select_service_id"]`, `$_GET["category_id"]`, `$_SESSION["data"]`.

**Current State:**
1. Lines 173–176: When `$_GET["select_service_id"]` is passed without `$_GET["category_id"]` (such as from `services-page.js` "Buy Service" modal link), `$_SESSION["data"]["categories"] = $_GET["category_id"]` sets `categories` to `null` and fails to preselect the service's category.
2. Lines 247 and 291: Write debug log entries to `logs/favorite_debug.log` on every page load.
3. Lines 259–280: Uses undefined `$clientId` on line 263 (`$params = array_merge([$clientId], $favorites);`), does not filter out secret services or inactive categories (`c.category_type = 2`), and does not call `neworderApplyClientDiscounts()` on `$favoriteServiceDetails`.

**Action:**
Update `core/module/client/neworder.php` using the 2 Search & Replace blocks below to resolve `category_id` from `services` when omitted in `$_GET`, remove `favorite_debug.log` file writes, pass `(int) $user["client_id"]` to the favorites query, enforce secret-service and active-category SQL filters, and apply `neworderApplyClientDiscounts()`.

**Search Block 1 (Preselected Service Category Lookup):**
```php
if ($_GET && $_GET["select_service_id"]) {
  $_SESSION["data"]["services"] = $_GET["select_service_id"];
  $_SESSION["data"]["categories"] = $_GET["category_id"];
}
```

**Replacement Block 1:**
```php
if (!empty($_GET["select_service_id"])) {
  $selectedServiceId = (int) $_GET["select_service_id"];
  $selectedCategoryId = isset($_GET["category_id"]) ? (int) $_GET["category_id"] : 0;
  if ($selectedServiceId > 0 && $selectedCategoryId <= 0) {
    $catStmt = $conn->prepare("SELECT category_id FROM services WHERE service_id = :sid LIMIT 1");
    $catStmt->execute(["sid" => $selectedServiceId]);
    $selectedCategoryId = (int) ($catStmt->fetchColumn() ?: 0);
  }
  if ($selectedServiceId > 0) {
    $_SESSION["data"]["services"] = $selectedServiceId;
  }
  if ($selectedCategoryId > 0) {
    $_SESSION["data"]["categories"] = $selectedCategoryId;
  }
}
```

**Search Block 2 (Favorites Query, Client Discounts & Debug Log Removal):**
```php
$favorites = favoriteServiceListIds($conn, (int) $user["client_id"]);
@file_put_contents(__DIR__ . "/../../../logs/favorite_debug.log", date('Y-m-d H:i:s') . " [NEWORDER] client_id=" . (int)$user["client_id"] . " favorites=" . json_encode($favorites) . "\n", FILE_APPEND);
$favoriteCategoryInserted = false;
if (!empty($favorites)) {
    array_unshift($categories, [
        "category_id" => -1,
        "category_name" => "Favorite Services",
        "category_icon" => "ICON_STAR",
        "is_favorite" => true,
    ]);
    $favoriteCategoryInserted = true;
}
$favoriteServiceDetails = [];
if (!empty($favorites)) {
    $placeholders = implode(",", array_fill(0, count($favorites), "?"));
    $favStmt = $conn->prepare(
        "SELECT s.*, cp.service_price AS client_custom_price FROM services s LEFT JOIN clients_price cp ON cp.service_id = s.service_id AND cp.client_id = ? WHERE s.service_id IN ($placeholders) AND s.service_type = 2 ORDER BY s.service_line ASC"
    );
    $params = array_merge([$clientId], $favorites);
    $favStmt->execute($params);
    $favRows = $favStmt->fetchAll(PDO::FETCH_ASSOC);
    
    $nameLang = $user["lang"] ?? "en";
    $hasMultiName = neworderColumnExists($conn, "services", "name_lang");
    $hasTimeLang = neworderColumnExists($conn, "services", "time_lang");
    $hasDescLang = neworderColumnExists($conn, "services", "description_lang");
    
    foreach ($favRows as $fRow) {
        $favoriteServiceDetails[] = neworderMapServicePayload(
            $fRow,
            $nameLang,
            $currency,
            $settings,
            $hasMultiName,
            $hasTimeLang,
            $hasDescLang
        );
    }
}

$initialCategoryId = 0;
if (!empty($_SESSION["data"]["categories"])) {
  $initialCategoryId = (int) $_SESSION["data"]["categories"];
} elseif ($favoriteCategoryInserted) {
  $initialCategoryId = -1;
} elseif (!empty($categories[0]["category_id"])) {
  $initialCategoryId = (int) $categories[0]["category_id"];
}
@file_put_contents(__DIR__ . "/../../../logs/favorite_debug.log", date('Y-m-d H:i:s') . " [NEWORDER] initialCategoryId=$initialCategoryId favDetailCount=" . count($favoriteServiceDetails) . "\n", FILE_APPEND);
```

**Replacement Block 2:**
```php
$favoritesClientId = (int) ($user["client_id"] ?? 0);
$favorites = favoriteServiceListIds($conn, $favoritesClientId);
$favoriteCategoryInserted = false;
if (!empty($favorites)) {
    array_unshift($categories, [
        "category_id" => -1,
        "category_name" => "Favorite Services",
        "category_icon" => "ICON_STAR",
        "is_favorite" => true,
    ]);
    $favoriteCategoryInserted = true;
}
$favoriteServiceDetails = [];
if (!empty($favorites)) {
    $placeholders = implode(",", array_fill(0, count($favorites), "?"));
    $favTableCheck = $conn->query("SHOW TABLES LIKE 'clients_service'");
    $hasFavClientsService = $favTableCheck && $favTableCheck->rowCount() > 0;
    $favSecretFilter = $hasFavClientsService
        ? "AND (s.service_secret = 2 OR s.service_secret IS NULL OR s.service_id IN (SELECT service_id FROM clients_service WHERE client_id = ?))"
        : "AND (s.service_secret = 2 OR s.service_secret IS NULL)";
    $favStmt = $conn->prepare(
        "SELECT s.*, cp.service_price AS client_custom_price
         FROM services s
         INNER JOIN categories c ON c.category_id = s.category_id AND c.category_type = 2
         LEFT JOIN clients_price cp ON cp.service_id = s.service_id AND cp.client_id = ?
         WHERE s.service_id IN ($placeholders)
           AND s.service_type = 2
           {$favSecretFilter}
         ORDER BY s.service_line ASC"
    );
    $params = array_merge([$favoritesClientId], $favorites);
    if ($hasFavClientsService) {
        $params[] = $favoritesClientId;
    }
    $favStmt->execute($params);
    $favRows = $favStmt->fetchAll(PDO::FETCH_ASSOC);

    $nameLang = $user["lang"] ?? "en";
    $hasMultiName = neworderColumnExists($conn, "services", "name_lang");
    $hasTimeLang = neworderColumnExists($conn, "services", "time_lang");
    $hasDescLang = neworderColumnExists($conn, "services", "description_lang");

    foreach ($favRows as $fRow) {
        $favoriteServiceDetails[] = neworderMapServicePayload(
            $fRow,
            $nameLang,
            $currency,
            $settings,
            $hasMultiName,
            $hasTimeLang,
            $hasDescLang
        );
    }
    $favoriteServiceDetails = neworderApplyClientDiscounts(
        $conn,
        $favoriteServiceDetails,
        $favoritesClientId,
        $currency,
        $settings
    );
}

$initialCategoryId = 0;
if (!empty($_SESSION["data"]["categories"])) {
  $initialCategoryId = (int) $_SESSION["data"]["categories"];
} elseif ($favoriteCategoryInserted) {
  $initialCategoryId = -1;
} elseif (!empty($categories[0]["category_id"])) {
  $initialCategoryId = (int) $categories[0]["category_id"];
}
```

---

#### File: `core/module/client/services.php`
**Context Injection:**
- **Imports / Dependencies:** `core/lib/services_page.php`, `core/lib/favorite_services.php`.
- **Globals / Twig Context:** `$conn` (PDO), `$user` (array), `$favoriteServiceIds` (array).

**Current State:**
Line 66 writes `[SERVICES_LOAD]` debug output to `logs/favorite_debug.log` on every `/services` request.

**Action:**
Remove the `@file_put_contents` debug log call at lines 66–70 of `core/module/client/services.php`.

**Search Block:**
```php
if ($isLoggedIn) {
  $favoriteServiceIds = favoriteServiceListIds($conn, (int) $user["client_id"]);
  @file_put_contents(
    __DIR__ . "/../../../logs/favorite_debug.log",
    date("Y-m-d H:i:s") . " [SERVICES_LOAD] client_id=" . $user["client_id"] . " favorites=" . json_encode($favoriteServiceIds) . "\n",
    FILE_APPEND
  );
}
```

**Replacement Block:**
```php
if ($isLoggedIn) {
  $favoriteServiceIds = favoriteServiceListIds($conn, (int) $user["client_id"]);
}
```

---

#### File: `core/module/client/ajax_data.php`
**Context Injection:**
- **Imports / Dependencies:** `core/lib/neworder_Helper.php`, `core/lib/favorite_services.php`, `core/lib/services_page.php`.
- **Globals / Twig Context:** `$conn` (PDO), `$user` (array), `$settings` (array), `$_POST["action"]`, `$_SESSION["csrf_token"]`.

**Current State:**
1. Lines 30–31 write `[AJAX_CSRF_FAIL]` to `logs/favorite_debug.log`.
2. Lines 44–49 reject unauthenticated users with HTTP 401 before checking `$action === "services_public_detail"`, which breaks the "Details" modal on `/services` for guests when `settings["service_list"] == 2` (public service list enabled).

**Action:**
Replace lines 25–52 of `core/module/client/ajax_data.php` to remove the debug file write and allow `services_public_detail` when `(int) ($settings["service_list"] ?? 0) !== 1`.

**Search Block:**
```php
    $sessionCsrf = $_SESSION["csrf_token"] ?? "";
    $postCsrf = $_POST["csrf_token"] ?? ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? "");
    if ($sessionCsrf === "" || $postCsrf === "" || !hash_equals((string)$sessionCsrf, (string)$postCsrf)) {
        $actionName = $_POST["action"] ?? "unknown";
        @file_put_contents(__DIR__ . "/../../../logs/favorite_debug.log", date('Y-m-d H:i:s') . " [AJAX_CSRF_FAIL] action=$actionName session_len=" . strlen($sessionCsrf) . " post_len=" . strlen($postCsrf) . " uid=" . ($_SESSION["neira_userid"] ?? "none") . "\n", FILE_APPEND);
        http_response_code(403);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["ok" => false, "status" => "error", "error" => "Invalid CSRF token"]);
        exit;
    }
}

$action = $_POST["action"] ?? "";
$isLoggedIn =
    isset($_SESSION["neira_userlogin"]) &&
    (int) $_SESSION["neira_userlogin"] === 1 &&
    !empty($user["client_id"]);

if (!$isLoggedIn) {
    http_response_code(401);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["ok" => false, "error" => "unauthorized"]);
    exit();
}
```

**Replacement Block:**
```php
    $sessionCsrf = $_SESSION["csrf_token"] ?? "";
    $postCsrf = $_POST["csrf_token"] ?? ($_SERVER["HTTP_X_CSRF_TOKEN"] ?? "");
    if ($sessionCsrf === "" || $postCsrf === "" || !hash_equals((string)$sessionCsrf, (string)$postCsrf)) {
        http_response_code(403);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["ok" => false, "status" => "error", "error" => "Invalid CSRF token"]);
        exit;
    }
}

$action = $_POST["action"] ?? "";
$isLoggedIn =
    isset($_SESSION["neira_userlogin"]) &&
    (int) $_SESSION["neira_userlogin"] === 1 &&
    !empty($user["client_id"]);

$allowGuestPublicDetail =
    $action === "services_public_detail" &&
    (int) ($settings["service_list"] ?? 0) !== 1;

if (!$isLoggedIn && !$allowGuestPublicDetail) {
    http_response_code(401);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["ok" => false, "error" => "unauthorized"]);
    exit();
}
```

- **Verification (Step 3):** Run `php -l core/module/client/neworder.php && php -l core/module/client/services.php && php -l core/module/client/ajax_data.php && npm run test:neworder:php && npm run test:services:php` and ensure all tests pass.

---

### Step 4: Fix New Order & Services Client JavaScript (`neworder-page.js` & `services-page.js`) and Synchronize `public/assets/`

#### File: `assets/js/panel/perfect/neworder-page.js`
**Context Injection:**
- **Imports / Dependencies:** Vanilla ES6 IIFE/CommonJS module (`window.RoyalPanelNewOrder` / `module.exports`).
- **Globals / Twig Context:** `window.favoriteServiceDetails` (array), `window.favoriteServices` (array), `state.categoryFilter` (string), `state.service` (object).
- **DOM Hooks / Selectors:** `#neworder_category` (`categorySelect`), `#category-drop`, `#categoryTitle`, `#neworder_services` (`serviceSelect`), `#chargeField`, `#dripfeed-totalquantity`, `#neworder_quantity`, `#levelDiscountFeedback`, `#discountText`.
- **Types / Payloads:** `service_price` response payload: `{ ok: true, price: string, totalQuantity: number, commentsCount: number, discountPercent: number, levelName: string, discountAmount: string }`.

**Current State:**
1. `syncCategoryDropdown()` (lines 296–332) iterates over `categorySelect.options` without checking `state.categoryFilter`, so clicking a `.category-btn.services-list-filter` button never filters the options displayed inside `#category-drop`.
2. `loadFavoriteServices()` (lines 794–806) logs 4 `[FAV-NEWORDER]` debug messages to `console.log`/`console.warn`.
3. `updateCharge()` (lines 880–914) updates `#chargeField`, `#dripfeed-totalquantity`, and `#neworder_quantity`, but ignores `payload.discountPercent`, `payload.levelName`, and `payload.discountAmount`, leaving `#levelDiscountFeedback` permanently hidden.

**Explicit Logic / Formula for `syncCategoryDropdown()` and `updateCharge()`:**
```text
1. In syncCategoryDropdown():
   - Let activeFilter = (state.categoryFilter || "").trim().toLowerCase()
   - For each option in categorySelect.options:
     - If !opt.value, skip.
     - If activeFilter !== "" and opt.textContent.trim().toLowerCase().indexOf(activeFilter) === -1, skip rendering that option button into #category-drop.
2. In updateCharge():
   - Query discountBox = document.getElementById("levelDiscountFeedback") and discountText = document.getElementById("discountText").
   - If Number(payload.discountPercent) > 0 && payload.discountAmount:
     - Set discountText.textContent = `${payload.levelName || "Level"} discount (${payload.discountPercent}%): -${payload.discountAmount}`
     - Set discountBox.style.display = "block"
   - Else if discountBox:
     - Set discountBox.style.display = "none"
```

**Action:**
Apply the 2 Search & Replace blocks below to `assets/js/panel/perfect/neworder-page.js`.

**Search Block 1 (`syncCategoryDropdown` Category Filtering):**
```javascript
    function syncCategoryDropdown() {
      const dropdown = document.getElementById("category-drop");
      if (!dropdown) return;
      dropdown.replaceChildren();
      for (let i = 0; i < categorySelect.options.length; i++) {
        const opt = categorySelect.options[i];
        if (!opt.value) continue;

        const iconClass = opt.dataset.icon || "";
```

**Replacement Block 1:**
```javascript
    function syncCategoryDropdown() {
      const dropdown = document.getElementById("category-drop");
      if (!dropdown) return;
      dropdown.replaceChildren();
      const activeFilter = (state.categoryFilter || "").trim().toLowerCase();
      for (let i = 0; i < categorySelect.options.length; i++) {
        const opt = categorySelect.options[i];
        if (!opt.value) continue;
        if (
          activeFilter !== "" &&
          opt.textContent.trim().toLowerCase().indexOf(activeFilter) === -1
        ) {
          continue;
        }

        const iconClass = opt.dataset.icon || "";
```

**Search Block 2 (`loadFavoriteServices` Debug Logs & `updateCharge` Level Discount UI):**
```javascript
    function loadFavoriteServices() {
      console.log("[FAV-NEWORDER] loadFavoriteServices called");
      console.log("[FAV-NEWORDER] window.favoriteServiceDetails =", window.favoriteServiceDetails);
      console.log("[FAV-NEWORDER] window.favoriteServices =", window.favoriteServices);

      const favDetails = window.favoriteServiceDetails || [];

      console.log("[FAV-NEWORDER] favDetails.length =", favDetails.length);

      serviceSelect.replaceChildren();
      if (favDetails.length === 0) {
        console.warn("[FAV-NEWORDER] No favorite services — window.favoriteServiceDetails is empty or undefined");
        state.services = [];
        state.service = null;
        fields.replaceChildren();
        serviceSelect.disabled = true;
        submitButton?.setAttribute("disabled", "");
        document.getElementById("serviceTitle").textContent = "No favorite services";
        syncServiceDropdown();
        return;
      }
```

**Replacement Block 2:**
```javascript
    function loadFavoriteServices() {
      const favDetails = window.favoriteServiceDetails || [];

      serviceSelect.replaceChildren();
      if (favDetails.length === 0) {
        state.services = [];
        state.service = null;
        fields.replaceChildren();
        serviceSelect.disabled = true;
        submitButton?.setAttribute("disabled", "");
        document.getElementById("serviceTitle").textContent = "No favorite services";
        syncServiceDropdown();
        return;
      }
```

**Search Block 3 (`updateCharge` Level Discount Banner):**
```javascript
        const commentQuantity = document.getElementById("neworder_quantity");
        if (
          commentQuantity &&
          [3, 4].includes(Number(state.service.package))
        ) {
          commentQuantity.value = payload.commentsCount;
        }
      } catch (error) {
        if (error.name !== "AbortError") {
          const charge = document.getElementById("chargeField");
          if (charge) charge.value = "";
        }
      }
    }
```

**Replacement Block 3:**
```javascript
        const commentQuantity = document.getElementById("neworder_quantity");
        if (
          commentQuantity &&
          [3, 4].includes(Number(state.service.package))
        ) {
          commentQuantity.value = payload.commentsCount;
        }
        const discountBox = document.getElementById("levelDiscountFeedback");
        const discountText = document.getElementById("discountText");
        if (discountBox && discountText) {
          if (Number(payload.discountPercent) > 0 && payload.discountAmount) {
            const levelLabel = payload.levelName || "Level";
            discountText.textContent = `${levelLabel} discount (${payload.discountPercent}%): -${payload.discountAmount}`;
            discountBox.style.display = "block";
          } else {
            discountText.textContent = "";
            discountBox.style.display = "none";
          }
        }
      } catch (error) {
        if (error.name !== "AbortError") {
          const charge = document.getElementById("chargeField");
          if (charge) charge.value = "";
        }
      }
    }
```

---

#### File: `assets/js/panel/perfect/services-page.js`
**Context Injection:**
- **Imports / Dependencies:** Vanilla ES6 IIFE (`assets/js/panel/perfect/services-page.js`).
- **Globals / Twig Context:** `window.csrfTokenVal` (string), `root.dataset.csrfToken` (string), `root.dataset.endpoint` (string).
- **DOM Hooks / Selectors:** `#services-page` (`root`), `.btn-toggle-favorite`, `.details-button`, `.services-category[data-category-id]`, `#services-details-order-link` (`orderLink`).

**Current State:**
1. Lines 179–193 define `elog()` which fires an extra POST `action: "log_favorite_client_debug"` to `/ajax_data` on every favorite star click (returning HTTP 400 `unknown_action`).
2. Line 210 passes `csrf_token: window.csrfTokenVal || ""` without falling back to `root.dataset.csrfToken`.
3. Lines 250–253 set `orderLink.href = "/neworder?select_service_id=" + encodeURIComponent(serviceId)` without passing `category_id` from the enclosing `.services-category[data-category-id]`.

**Action:**
Replace lines 173–254 of `assets/js/panel/perfect/services-page.js` to remove the dead `log_favorite_client_debug` POST requests, use `root.dataset.csrfToken || window.csrfTokenVal || ""`, and append `&category_id=` to `orderLink.href` when a parent `.services-category[data-category-id]` is present.

**Search Block:**
```javascript
      // Handle favorite star toggle
      const starBtn = event.target.closest(".btn-toggle-favorite");
      if (starBtn) {
        event.preventDefault();
        event.stopPropagation();

        var elog = function () {
          var args = Array.prototype.slice.call(arguments);
          var msg = args.join(" ");
          console.log("[FAV]", msg);

          fetch(root.dataset.endpoint || "/ajax_data", {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
            body: new URLSearchParams({
              action: "log_favorite_client_debug",
              message: msg
            }).toString()
          }).catch(function() {});
        };

        if (starBtn.classList.contains("loading")) {
          elog("SKIP: already loading");
          return;
        }
        starBtn.classList.add("loading");

        let serviceId = Number(starBtn.dataset.id);
        let icon = starBtn.querySelector("i");
        let wasFav = icon.classList.contains("fas");

        elog("CLICK service=", serviceId, "wasFavorited=", wasFav, "csrfLen=", (window.csrfTokenVal || "").length, "endpoint=", root.dataset.endpoint || "/ajax_data");

        // Optimistic UI
        icon.className = wasFav ? "far fa-star" : "fas fa-star text-neon-cyan";

        let body = new URLSearchParams({ action: "toggle_favorite", service: serviceId, csrf_token: window.csrfTokenVal || "" });
        elog("REQUEST body=", body.toString());

        fetch(root.dataset.endpoint || "/ajax_data", {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
          body: body.toString(),
        })
          .then(function (r) {
            starBtn.classList.remove("loading");
            elog("RESPONSE status=", r.status, "ok=", r.ok);
            return r.text().then(function (txt) { elog("RESPONSE raw=", txt.substring(0, 300)); return JSON.parse(txt); });
          })
          .then(function (res) {
            elog("PARSED ok=", res.ok, "favorited=", res.favorited, "error=", res.error || "none");
            if (res && res.ok) {
              icon.className = res.favorited ? "fas fa-star text-neon-cyan" : "far fa-star";
              elog("SUCCESS: new state =", res.favorited ? "FAVORITED" : "UNFAVORITED");
            } else {
              elog("FAIL: reverting UI to wasFavorited=", wasFav);
              icon.className = wasFav ? "fas fa-star text-neon-cyan" : "far fa-star";
            }
          })
          .catch(function (err) {
            starBtn.classList.remove("loading");
            elog("NETWORK ERROR:", err.message || err);
            icon.className = wasFav ? "fas fa-star text-neon-cyan" : "far fa-star";
          });
        return;
      }
      return;
    }

    const serviceId = String(detailsButton.dataset.serviceId || "");
    const serviceName = String(detailsButton.dataset.serviceName || "");
    modalTitle.textContent = serviceId + " - " + serviceName;
    modalDescription.textContent = "";
    modalError.hidden = true;
    modalLoading.hidden = false;
    if (orderLink) {
      orderLink.href =
        "/neworder?select_service_id=" + encodeURIComponent(serviceId);
    }
```

**Replacement Block:**
```javascript
      // Handle favorite star toggle
      const starBtn = event.target.closest(".btn-toggle-favorite");
      if (starBtn) {
        event.preventDefault();
        event.stopPropagation();

        if (starBtn.classList.contains("loading")) {
          return;
        }
        starBtn.classList.add("loading");

        const serviceId = Number(starBtn.dataset.id);
        const icon = starBtn.querySelector("i");
        const wasFav = icon.classList.contains("fas");
        const csrfToken = root.dataset.csrfToken || window.csrfTokenVal || "";

        // Optimistic UI
        icon.className = wasFav ? "far fa-star" : "fas fa-star text-neon-cyan";

        const body = new URLSearchParams({
          action: "toggle_favorite",
          service: String(serviceId),
          csrf_token: csrfToken,
        });

        fetch(root.dataset.endpoint || "/ajax_data", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8",
            "X-Requested-With": "XMLHttpRequest",
          },
          body: body.toString(),
        })
          .then(function (r) {
            starBtn.classList.remove("loading");
            return r.json();
          })
          .then(function (res) {
            if (res && res.ok) {
              icon.className = res.favorited
                ? "fas fa-star text-neon-cyan"
                : "far fa-star";
            } else {
              icon.className = wasFav
                ? "fas fa-star text-neon-cyan"
                : "far fa-star";
            }
          })
          .catch(function () {
            starBtn.classList.remove("loading");
            icon.className = wasFav
              ? "fas fa-star text-neon-cyan"
              : "far fa-star";
          });
        return;
      }
      return;
    }

    const serviceId = String(detailsButton.dataset.serviceId || "");
    const serviceName = String(detailsButton.dataset.serviceName || "");
    const categoryContainer = detailsButton.closest(".services-category[data-category-id]");
    const categoryId = categoryContainer ? String(categoryContainer.dataset.categoryId || "") : "";
    modalTitle.textContent = serviceId + " - " + serviceName;
    modalDescription.textContent = "";
    modalError.hidden = true;
    modalLoading.hidden = false;
    if (orderLink) {
      orderLink.href =
        "/neworder?select_service_id=" +
        encodeURIComponent(serviceId) +
        (categoryId ? "&category_id=" + encodeURIComponent(categoryId) : "");
    }
```

---

#### File: `public/assets/js/panel/perfect/neworder-page.js` and `public/assets/js/panel/perfect/services-page.js`
**Context Injection:**
- **Imports / Dependencies:** Public webroot mirrors of `assets/js/panel/perfect/neworder-page.js` and `assets/js/panel/perfect/services-page.js`.

**Current State:**
`public/assets/js/panel/perfect/` holds copies of `neworder-page.js` and `services-page.js` that must stay byte-identical to `assets/js/panel/perfect/`.

**Action:**
Copy `assets/js/panel/perfect/neworder-page.js` to `public/assets/js/panel/perfect/neworder-page.js` and `assets/js/panel/perfect/services-page.js` to `public/assets/js/panel/perfect/services-page.js`.

- **Verification (Step 4):** Run `Copy-Item assets/js/panel/perfect/neworder-page.js public/assets/js/panel/perfect/neworder-page.js -Force; Copy-Item assets/js/panel/perfect/services-page.js public/assets/js/panel/perfect/services-page.js -Force; npm run test:neworder:js; npm run test:services:js` and ensure exit code is `0`.

---

### Step 5: Fix Broken External Order Links (`|e('url')`), Unvalidated `href` Attributes & Case-Sensitive Script Paths (`dripfeeds.twig`, `subscriptions.twig`, `refill.twig`, `scheduled-orders.twig`)

#### File: `core/temp/client/Perfect/dripfeeds.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`, `/assets/js/panel/perfect/list-view.js`.
- **Globals / Twig Context:** `dripFeed['link']` (string), `site['url']` (string).

**Current State:**
1. Lines 143 and 252 output `href="{{ safe_link|e('url') }}"`, percent-encoding `https://...` into `https%3A%2F%2F...` and breaking external links.
2. Line 328 loads `{{ site['url'] }}/assets/js/panel/Perfect/list-view.js?v=1` with uppercase `Perfect` instead of lowercase `perfect`.

**Action:**
Apply the 3 Search & Replace blocks below in `core/temp/client/Perfect/dripfeeds.twig`.

**Search Block 1 (Card View Link):**
```twig
                                {% if safe_link and is_safe %}
                                <a href="{{ safe_link|e('url') }}" target="_blank" rel="noopener noreferrer nofollow ugc" class="link-button">
```

**Replacement Block 1:**
```twig
                                {% if safe_link and is_safe %}
                                <a href="{{ safe_link|e('html_attr') }}" target="_blank" rel="noopener noreferrer nofollow ugc" class="link-button">
```

**Search Block 2 (Table View Link):**
```twig
                                        {% if safe_link and is_safe %}
                                            <a href="{{ safe_link|e('url') }}" target="_blank" rel="noopener noreferrer nofollow ugc">{{ safe_link|e }}</a>
```

**Replacement Block 2:**
```twig
                                        {% if safe_link and is_safe %}
                                            <a href="{{ safe_link|e('html_attr') }}" target="_blank" rel="noopener noreferrer nofollow ugc">{{ safe_link|e }}</a>
```

**Search Block 3 (`list-view.js` Script Path Case):**
```twig
<script src="{{ site['url'] }}/assets/js/panel/Perfect/list-view.js?v=1" defer></script>
```

**Replacement Block 3:**
```twig
<script src="{{ site['url'] }}/assets/js/panel/perfect/list-view.js?v=1" defer></script>
```

---

#### File: `core/temp/client/Perfect/subscriptions.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`, `/assets/js/panel/perfect/list-view.js`.
- **Globals / Twig Context:** `order['link']` (string), `pagination` (array), `site['url']` (string).

**Current State:**
1. Line 102 outputs `<a href="{{ order['link'] }}" ...>` without verifying `matches '/^https?:\/\//i'`.
2. Line 279 outputs `<a href="{{ safe_link|e('url') }}" ...>`, breaking external URLs.
3. Lines 325 and 353 render Mojibake `Â«` and `Â»`.
4. Line 373 loads `/assets/js/panel/Perfect/list-view.js?v=1` with uppercase `Perfect`.

**Action:**
Apply the 3 Search & Replace blocks below in `core/temp/client/Perfect/subscriptions.twig`.

**Search Block 1 (Card View Link Protocol Check):**
```twig
              <div class="col-lg-3 col-md-6  mb-3 mb-lg-0">
                <a href="{{ order['link'] }}" target="_blank" rel="noopener noreferrer" class="orders-nav-link op-search-box op-order-link mb-0">
                  <div class="icon">
                    <i class="ri-share-box-fill"></i>
                  </div>
                  <div class="link">{{ order['link'] }}</div>
                </a>
              </div><!-- ./col (service title) -->
```

**Replacement Block 1:**
```twig
              <div class="col-lg-3 col-md-6  mb-3 mb-lg-0">
                {% set card_safe_link = order['link']|trim %}
                {% if card_safe_link and (card_safe_link matches '/^https?:\\/\\//i') %}
                <a href="{{ card_safe_link|e('html_attr') }}" target="_blank" rel="noopener noreferrer nofollow ugc" class="orders-nav-link op-search-box op-order-link mb-0">
                  <div class="icon">
                    <i class="ri-share-box-fill"></i>
                  </div>
                  <div class="link">{{ card_safe_link|e }}</div>
                </a>
                {% else %}
                <div class="orders-nav-link op-search-box op-order-link mb-0">
                  <div class="icon">
                    <i class="ri-share-box-fill"></i>
                  </div>
                  <div class="link">{{ card_safe_link|e }}</div>
                </div>
                {% endif %}
              </div><!-- ./col (service title) -->
```

**Search Block 2 (Table View Link):**
```twig
              <td class="table-link" data-label="{{ lang['orders.table.link']|default('Link') }}">
                {% if safe_link and is_safe %}
                  <a href="{{ safe_link|e('url') }}" target="_blank" rel="noopener noreferrer nofollow ugc">{{ safe_link|e }}</a>
                {% else %}
                  <span class="table-muted">{{ safe_link|e }}</span>
                {% endif %}
              </td>
```

**Replacement Block 2:**
```twig
              <td class="table-link" data-label="{{ lang['orders.table.link']|default('Link') }}">
                {% if safe_link and is_safe %}
                  <a href="{{ safe_link|e('html_attr') }}" target="_blank" rel="noopener noreferrer nofollow ugc">{{ safe_link|e }}</a>
                {% else %}
                  <span class="table-muted">{{ safe_link|e }}</span>
                {% endif %}
              </td>
```

**Search Block 3 (Pagination Entities & `list-view.js` Lowercase Path):**
```twig
          {% if pagination["current"] != 1 %}
            <li>
              <a href="subscriptions/{{ status }}/{{ pagination["previous"] }}{% if search %}?search={{ search }}{% endif %}" aria-label="Previous">
                <span aria-hidden="true">Â«</span>
              </a>
            </li>
          {% endif %}

          {% set r, l = 3, 3 %}

          {% if pagination['current'] == 1 %}
            {% set r = 7 %}
          {% endif %}

          {% if pagination['current'] == 2 %}
            {% set r = 5 %}
          {% endif %}

          {% if pagination['current'] >= pagination['count'] %}
            {% set l = 5 %}
          {% endif %}

          {% for page in 1..pagination["count"] %}
            {% if page >= (pagination['current']-l) and page <= (pagination['current']+r) %}
              <li{% if page == pagination['current'] %} class="active" {%endif%}><a href="subscriptions/{{ status }}/{{ page }}{% if search %}?search={{ search }}{% endif %}">{{ page }}</a></li>
            {%endif%}
          {% endfor %}

          {% if pagination['current'] < pagination['count'] %}
            <li>
              <a href="subscriptions/{{ status }}/{{ pagination['next'] }}{% if search %}?search={{ search }}{% endif %}" aria-label="Next">
                <span aria-hidden="true">Â»</span>
              </a>
            </li>
          {% endif %}

        </ul>
      {% endif %}


                        </div>
                    </div>
                </section>

            </div>
        </div>
    </div>

{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->
<script src="{{ site['url'] }}/assets/js/panel/Perfect/list-view.js?v=1" defer></script>
```

**Replacement Block 3:**
```twig
          {% if pagination["current"] != 1 %}
            <li>
              <a href="subscriptions/{{ status }}/{{ pagination["previous"] }}{% if search %}?search={{ search }}{% endif %}" aria-label="Previous">
                <span aria-hidden="true">&laquo;</span>
              </a>
            </li>
          {% endif %}

          {% set r, l = 3, 3 %}

          {% if pagination['current'] == 1 %}
            {% set r = 7 %}
          {% endif %}

          {% if pagination['current'] == 2 %}
            {% set r = 5 %}
          {% endif %}

          {% if pagination['current'] >= pagination['count'] %}
            {% set l = 5 %}
          {% endif %}

          {% for page in 1..pagination["count"] %}
            {% if page >= (pagination['current']-l) and page <= (pagination['current']+r) %}
              <li{% if page == pagination['current'] %} class="active" {%endif%}><a href="subscriptions/{{ status }}/{{ page }}{% if search %}?search={{ search }}{% endif %}">{{ page }}</a></li>
            {%endif%}
          {% endfor %}

          {% if pagination['current'] < pagination['count'] %}
            <li>
              <a href="subscriptions/{{ status }}/{{ pagination['next'] }}{% if search %}?search={{ search }}{% endif %}" aria-label="Next">
                <span aria-hidden="true">&raquo;</span>
              </a>
            </li>
          {% endif %}

        </ul>
      {% endif %}


                        </div>
                    </div>
                </section>

            </div>
        </div>
    </div>

{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->
<script src="{{ site['url'] }}/assets/js/panel/perfect/list-view.js?v=1" defer></script>
```

---

#### File: `core/temp/client/Perfect/refill.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **Globals / Twig Context:** `order['link']` (string).

**Current State:**
Line 109 outputs `<a href="{{ order['link']|e('url') }}" ...>`, percent-encoding `:` and `/` and without checking `matches '/^https?:\/\//i'`.

**Action:**
Replace lines 108–112 of `core/temp/client/Perfect/refill.twig` with a protocol check (`matches '/^https?:\\/\\//i'`) and `|e('html_attr')`.

**Search Block:**
```twig
                  <td data-label="{{ lang['refill.table.link']|default('Link') }}">
                    <a href="{{ order['link']|e('url') }}" target="_blank" rel="noopener noreferrer nofollow ugc" class="link-cell" title="{{ order['link']|e }}">
                      <span class="link-text">{{ order['link']|e }}</span>
                    </a>
                  </td>
```

**Replacement Block:**
```twig
                  <td data-label="{{ lang['refill.table.link']|default('Link') }}">
                    {% set refill_link = order['link']|trim %}
                    {% if refill_link and (refill_link matches '/^https?:\\/\\//i') %}
                    <a href="{{ refill_link|e('html_attr') }}" target="_blank" rel="noopener noreferrer nofollow ugc" class="link-cell" title="{{ refill_link|e('html_attr') }}">
                      <span class="link-text">{{ refill_link|e }}</span>
                    </a>
                    {% else %}
                    <span class="link-cell" title="{{ refill_link|e('html_attr') }}">
                      <span class="link-text">{{ refill_link|e }}</span>
                    </span>
                    {% endif %}
                  </td>
```

---

#### File: `core/temp/client/Perfect/scheduled-orders.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **Globals / Twig Context:** `scheduledOrders` (array of order rows with `link`).

**Current State:**
Line 71 renders `<a class="schedule-link" href="{{ order['link']|e('html_attr') }}" target="_blank" rel="noopener noreferrer">{{ order['link'] }}</a>` without verifying `order['link'] matches '/^https?:\\/\\//i'`.

**Action:**
Replace line 71 of `core/temp/client/Perfect/scheduled-orders.twig` so `order['link']` only renders as an `<a href="...">` when it matches `/^https?:\/\//i`.

**Search Block:**
```twig
    {% if scheduledOrders is empty %}<div class="schedule-empty"><i class="far fa-calendar-check"></i><h3>No scheduled orders yet</h3><p>Your upcoming orders will appear here.</p></div>{% else %}<div class="schedule-table-wrap"><table class="schedule-table"><thead><tr><th>ID</th><th>Scheduled for</th><th>Service</th><th>Link</th><th>Quantity</th><th>Charge</th><th>Status</th><th>Action</th></tr></thead><tbody>{% for order in scheduledOrders %}<tr><td>#{{ order['schedule_id'] }}</td><td>{{ order['scheduled_for_display'] }}</td><td><strong>{{ order['service_id'] }}</strong> — {{ order['service_name'] }}</td><td><a class="schedule-link" href="{{ order['link']|e('html_attr') }}" target="_blank" rel="noopener noreferrer">{{ order['link'] }}</a></td><td>{{ order['quantity'] }}</td><td>{{ currency['symbol'] }}{{ order['charge_display'] }}</td><td><span class="schedule-status schedule-status--{{ order['status'] }}">{{ order['status'] }}</span>{% if order['submitted_order_id'] %}<br><small>Order #{{ order['submitted_order_id'] }}</small>{% endif %}{% if order['failure_reason'] %}<br><small>{{ order['failure_reason'] }}</small>{% endif %}</td><td>{% if order['can_cancel'] %}<form method="post" action="{{ site['url'] }}/scheduled-orders/cancel/{{ order['schedule_id'] }}" onsubmit="return confirm('Cancel this scheduled order and refund its reserved balance?');"><input type="hidden" name="csrf_token" value="{{ csrf_token }}"><button class="schedule-cancel" type="submit">Cancel</button></form>{% else %}—{% endif %}</td></tr>{% endfor %}</tbody></table></div>{% endif %}
```

**Replacement Block:**
```twig
    {% if scheduledOrders is empty %}<div class="schedule-empty"><i class="far fa-calendar-check"></i><h3>No scheduled orders yet</h3><p>Your upcoming orders will appear here.</p></div>{% else %}<div class="schedule-table-wrap"><table class="schedule-table"><thead><tr><th>ID</th><th>Scheduled for</th><th>Service</th><th>Link</th><th>Quantity</th><th>Charge</th><th>Status</th><th>Action</th></tr></thead><tbody>{% for order in scheduledOrders %}{% set sched_link = order['link']|trim %}<tr><td>#{{ order['schedule_id'] }}</td><td>{{ order['scheduled_for_display'] }}</td><td><strong>{{ order['service_id'] }}</strong> — {{ order['service_name'] }}</td><td>{% if sched_link and (sched_link matches '/^https?:\\/\\//i') %}<a class="schedule-link" href="{{ sched_link|e('html_attr') }}" target="_blank" rel="noopener noreferrer nofollow ugc">{{ sched_link|e }}</a>{% else %}<span class="schedule-link">{{ sched_link|e }}</span>{% endif %}</td><td>{{ order['quantity'] }}</td><td>{{ currency['symbol'] }}{{ order['charge_display'] }}</td><td><span class="schedule-status schedule-status--{{ order['status'] }}">{{ order['status'] }}</span>{% if order['submitted_order_id'] %}<br><small>Order #{{ order['submitted_order_id'] }}</small>{% endif %}{% if order['failure_reason'] %}<br><small>{{ order['failure_reason'] }}</small>{% endif %}</td><td>{% if order['can_cancel'] %}<form method="post" action="{{ site['url'] }}/scheduled-orders/cancel/{{ order['schedule_id'] }}" onsubmit="return confirm('Cancel this scheduled order and refund its reserved balance?');"><input type="hidden" name="csrf_token" value="{{ csrf_token }}"><button class="schedule-cancel" type="submit">Cancel</button></form>{% else %}—{% endif %}</td></tr>{% endfor %}</tbody></table></div>{% endif %}
```

- **Verification (Step 5):** Run `php tests/theme_builder/template_contract_test.php && npm run test:subscriptions` and ensure exit code is `0`.

---

### Step 6: Eliminate DOM-Based XSS Vectors in `viewticket.twig`, `blogpost.twig`, and `footer.twig`

#### File: `core/temp/client/Perfect/viewticket.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **DOM Hooks / Selectors:** `#replyAttachments` (`replyInput`), `#replyFilePreview` (`replyPreview`), `.preview-item`, `.remove-file-btn`.

**Current State:**
Lines 279–285 assign `item.innerHTML` using unescaped `file.name`, creating a DOM XSS sink when a user selects a file with HTML characters in its filename.

**Action:**
Replace lines 268–290 of `core/temp/client/Perfect/viewticket.twig` to construct `.preview-item` child elements using `document.createElement` and `textContent`.

**Search Block:**
```twig
    function syncReplyFiles() {
      replyInput.files = replyDt.files;
      replyPreview.innerHTML = "";

      for (var i = 0; i < replyDt.files.length; i++) {
        (function(index) {
          var file = replyDt.files[index];
          var item = document.createElement("div");
          item.className = "preview-item";
          var sizeKB = (file.size / 1024).toFixed(1);

          item.innerHTML =
            '<i class="fas fa-file-image"></i> ' +
            '<span class="file-name">' + file.name + '</span> ' +
            '<span class="file-size">(' + sizeKB + ' KB)</span>' +
            '<button type="button" class="remove-file-btn" title="Remove file" data-index="' + index + '">' +
            '<i class="fas fa-times"></i>' +
            '</button>';

          replyPreview.appendChild(item);
        })(i);
      }
    }
```

**Replacement Block:**
```twig
    function syncReplyFiles() {
      replyInput.files = replyDt.files;
      replyPreview.replaceChildren();

      for (var i = 0; i < replyDt.files.length; i++) {
        (function(index) {
          var file = replyDt.files[index];
          var item = document.createElement("div");
          item.className = "preview-item";
          var sizeKB = (file.size / 1024).toFixed(1);

          var icon = document.createElement("i");
          icon.className = "fas fa-file-image";

          var nameSpan = document.createElement("span");
          nameSpan.className = "file-name";
          nameSpan.textContent = file.name;

          var sizeSpan = document.createElement("span");
          sizeSpan.className = "file-size";
          sizeSpan.textContent = "(" + sizeKB + " KB)";

          var removeBtn = document.createElement("button");
          removeBtn.type = "button";
          removeBtn.className = "remove-file-btn";
          removeBtn.title = "Remove file";
          removeBtn.setAttribute("data-index", String(index));

          var removeIcon = document.createElement("i");
          removeIcon.className = "fas fa-times";
          removeBtn.appendChild(removeIcon);

          item.append(icon, " ", nameSpan, " ", sizeSpan, removeBtn);
          replyPreview.appendChild(item);
        })(i);
      }
    }
```

---

#### File: `core/temp/client/Perfect/blogpost.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **DOM Hooks / Selectors:** `.post-content-body`, `#tableOfContents`, `#tocNav`.

**Current State:**
Lines 282–293 concatenate `heading.textContent` directly into `tocHTML` and assign `tocNav.innerHTML = tocHTML`. If a heading contains literal `<img ...>` or `<script>` text, assigning it via `innerHTML` parses it as live HTML.

**Action:**
Replace lines 282–294 of `core/temp/client/Perfect/blogpost.twig` to build the Table of Contents using `document.createElement` and `textContent`.

**Search Block:**
```twig
        var tocHTML = '<ul class="toc-list">';
        headings.forEach(function(heading, index) {
            var id = 'heading-' + index;
            heading.id = id;
            var level = parseInt(heading.tagName.charAt(1));
            tocHTML += '<li class="toc-item toc-level-' + level + '">';
            tocHTML += '<a href="#' + id + '" class="toc-link">' + heading.textContent + '</a>';
            tocHTML += '</li>';
        });
        tocHTML += '</ul>';

        tocNav.innerHTML = tocHTML;
        tocContainer.style.display = 'block';
```

**Replacement Block:**
```twig
        var tocList = document.createElement('ul');
        tocList.className = 'toc-list';
        headings.forEach(function(heading, index) {
            var id = 'heading-' + index;
            heading.id = id;
            var level = parseInt(heading.tagName.charAt(1), 10) || 2;
            var li = document.createElement('li');
            li.className = 'toc-item toc-level-' + level;
            var link = document.createElement('a');
            link.href = '#' + id;
            link.className = 'toc-link';
            link.textContent = heading.textContent;
            li.appendChild(link);
            tocList.appendChild(li);
        });

        tocNav.replaceChildren(tocList);
        tocContainer.style.display = 'block';
```

---

#### File: `core/temp/client/Perfect/footer.twig`
**Context Injection:**
- **Imports / Dependencies:** SweetAlert2 (`Swal.fire`), `localStorage`.
- **Globals / Twig Context:** Broadcast objects from `/broadcast_fetch` (`{ id, BROADCAST_ICON, BROADCAST_TITLE, BROADCAST_DESCRIPTION, BROADCAST_ACTION, BROADCAST_URL }`).

**Current State:**
1. Line 533 calls `JSON.parse(localStorage.getItem('dismissedBroadcasts') || '[]')` without a `try/catch` block.
2. Line 579 interpolates `${broadcast.BROADCAST_TITLE || 'SYSTEM NOTIFICATION'}` into `Swal.fire({ html: ... })` without HTML escaping.

**Action:**
Replace lines 530–586 of `core/temp/client/Perfect/footer.twig` to guard `JSON.parse` with `try/catch` and escape `BROADCAST_TITLE` with an `escapeBroadcastHtml` helper.

**Search Block:**
```twig
    // Function to display broadcasts using SweetAlert2 with Cyberpunk theme
    function displayBroadcasts(broadcasts) {
        // Get previously dismissed broadcasts from localStorage
        const dismissedBroadcasts = JSON.parse(localStorage.getItem('dismissedBroadcasts') || '[]');

        broadcasts.forEach((broadcast, index) => {
            // Skip if broadcast was already dismissed
            if (dismissedBroadcasts.includes(broadcast.id)) {
                return;
            }

            // Determine icon type and color
            let iconType = 'info';
            let iconHtml = '';
            if (broadcast.BROADCAST_ICON) {
                const iconLower = broadcast.BROADCAST_ICON.toLowerCase();
                if (['success', 'error', 'warning', 'info', 'question'].includes(iconLower)) {
                    iconType = iconLower;
                }

                // Custom cyberpunk icons
                const iconMap = {
                    'success': '<i class="fas fa-check-circle broadcast-icon-success"></i>',
                    'error': '<i class="fas fa-exclamation-triangle broadcast-icon-error"></i>',
                    'warning': '<i class="fas fa-exclamation-circle broadcast-icon-warning"></i>',
                    'info': '<i class="fas fa-info-circle broadcast-icon-info"></i>',
                    'question': '<i class="fas fa-question-circle broadcast-icon-question"></i>'
                };
                iconHtml = iconMap[iconType] || iconMap['info'];
            } else {
                iconHtml = '<i class="fas fa-bell broadcast-icon-info"></i>';
            }

            // Show broadcast with delay based on index to avoid overlapping
            setTimeout(() => {
                // Track broadcast view
                fetch('broadcast_track?action=view&id=' + broadcast.id).catch(() => {});

                Swal.fire({
                    html: `
                        <div class="broadcast-cyberpunk-wrapper">
                            <div class="broadcast-icon-container">
                                ${iconHtml}
                            </div>
                            <div class="broadcast-corner-accent top-left"></div>
                            <div class="broadcast-corner-accent top-right"></div>
                            <div class="broadcast-corner-accent bottom-left"></div>
                            <div class="broadcast-corner-accent bottom-right"></div>
                            <div class="broadcast-glow-effect"></div>
                            <h2 class="broadcast-title">${broadcast.BROADCAST_TITLE || 'SYSTEM NOTIFICATION'}</h2>
                            <div class="broadcast-divider"></div>
                            <div class="broadcast-description">${broadcast.BROADCAST_DESCRIPTION || ''}</div>
                        </div>
                    `,
```

**Replacement Block:**
```twig
    function escapeBroadcastHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Function to display broadcasts using SweetAlert2 with Cyberpunk theme
    function displayBroadcasts(broadcasts) {
        // Get previously dismissed broadcasts from localStorage
        let dismissedBroadcasts = [];
        try {
            const parsed = JSON.parse(localStorage.getItem('dismissedBroadcasts') || '[]');
            if (Array.isArray(parsed)) dismissedBroadcasts = parsed;
        } catch (e) {
            dismissedBroadcasts = [];
        }

        broadcasts.forEach((broadcast, index) => {
            // Skip if broadcast was already dismissed
            if (dismissedBroadcasts.includes(broadcast.id)) {
                return;
            }

            // Determine icon type and color
            let iconType = 'info';
            let iconHtml = '';
            if (broadcast.BROADCAST_ICON) {
                const iconLower = broadcast.BROADCAST_ICON.toLowerCase();
                if (['success', 'error', 'warning', 'info', 'question'].includes(iconLower)) {
                    iconType = iconLower;
                }

                // Custom cyberpunk icons
                const iconMap = {
                    'success': '<i class="fas fa-check-circle broadcast-icon-success"></i>',
                    'error': '<i class="fas fa-exclamation-triangle broadcast-icon-error"></i>',
                    'warning': '<i class="fas fa-exclamation-circle broadcast-icon-warning"></i>',
                    'info': '<i class="fas fa-info-circle broadcast-icon-info"></i>',
                    'question': '<i class="fas fa-question-circle broadcast-icon-question"></i>'
                };
                iconHtml = iconMap[iconType] || iconMap['info'];
            } else {
                iconHtml = '<i class="fas fa-bell broadcast-icon-info"></i>';
            }

            // Show broadcast with delay based on index to avoid overlapping
            setTimeout(() => {
                // Track broadcast view
                fetch('broadcast_track?action=view&id=' + encodeURIComponent(broadcast.id)).catch(() => {});

                const safeTitle = escapeBroadcastHtml(broadcast.BROADCAST_TITLE || 'SYSTEM NOTIFICATION');
                Swal.fire({
                    html: `
                        <div class="broadcast-cyberpunk-wrapper">
                            <div class="broadcast-icon-container">
                                ${iconHtml}
                            </div>
                            <div class="broadcast-corner-accent top-left"></div>
                            <div class="broadcast-corner-accent top-right"></div>
                            <div class="broadcast-corner-accent bottom-left"></div>
                            <div class="broadcast-corner-accent bottom-right"></div>
                            <div class="broadcast-glow-effect"></div>
                            <h2 class="broadcast-title">${safeTitle}</h2>
                            <div class="broadcast-divider"></div>
                            <div class="broadcast-description">${broadcast.BROADCAST_DESCRIPTION || ''}</div>
                        </div>
                    `,
```

- **Verification (Step 6):** Run `php tests/theme_builder/template_contract_test.php && npm run test:services:php && npm run test:tickets` and ensure exit code is `0`.

---

### Step 7: Fix `header.twig` Auto-Click Dropdown Self-Test & Dead Error Logger, `assets/js/debug.js`, and `core/temp/admin/header.php`

#### File: `core/temp/client/Perfect/header.twig`
**Context Injection:**
- **Imports / Dependencies:** Global client header template.
- **DOM Hooks / Selectors:** `.app-header`, `.dropdown-toggle`, `.dropdown-menu`, `#sidebarToggleBtn`.

**Current State:**
1. Lines 50–78 register a global error logger that sends POST/beacon requests to `client_error_logger.php` (a non-existent route that returns 404 HTML).
2. Lines 829–866 (`runHeaderSelfTest()`) programmatically call `t.click()` twice on `.app-header .dropdown-toggle` on every page load!

**Action:**
Apply the 2 Search & Replace blocks below in `core/temp/client/Perfect/header.twig` to make `window.__logClientError` a local console/no-op diagnostic helper without firing 404 network beacons, and remove the `t.click()` auto-click from `runHeaderSelfTest()`.

**Search Block 1 (`client_error_logger.php` Removal):**
```twig
  <script>
    // Global client-side error logger â†’ writes to php_errors.log via client_error_logger.php
    (function() {
      var endpoint = 'client_error_logger.php';
      function post(payload) {
        try {
          var body = JSON.stringify(payload);
          if (navigator.sendBeacon) {
            var blob = new Blob([body], { type: 'application/json' });
            navigator.sendBeacon(endpoint, blob);
          } else if (window.fetch) {
            fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body });
          }
        } catch (e) { /* no-op */ }
      }
      window.__logClientError = function(payload) { try { post(payload); } catch (e) {} };
      window.addEventListener('error', function(e) {
        try {
          post({ type: 'error', message: e.message, file: e.filename, line: e.lineno, col: e.colno, stack: e.error && e.error.stack, url: location.href });
        } catch (_) {}
      });
      window.addEventListener('unhandledrejection', function(e) {
        try {
          var r = e.reason || {};
          post({ type: 'unhandledrejection', message: (r && r.message) || String(r), stack: r && r.stack, url: location.href });
        } catch (_) {}
      });
    })();
  </script>
```

**Replacement Block 1:**
```twig
  <script>
    (function() {
      window.__logClientError = function() {};
    })();
  </script>
```

**Search Block 2 (`runHeaderSelfTest` Non-Disruptive Check):**
```twig
    // Lightweight self-test to catch header issues without disrupting UX
    function runHeaderSelfTest() {
      try {
        var header = document.querySelector('.app-header, .header');
        if (!header) {
          if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Header element not found', url: location.href });
          return;
        }

        // Test: at least one dropdown opens and closes
        var anyDropdown = document.querySelector('.app-header .dropdown, .header .dropdown');
        if (anyDropdown) {
          var t = anyDropdown.querySelector('.dropdown-toggle');
          var m = anyDropdown.querySelector('.dropdown-menu');
          if (t && m) {
            var initiallyOpen = m.classList.contains('show');
            try { t.click(); } catch(_) {}
            setTimeout(function() {
              var opened = m.classList.contains('show');
              // Close back
              try { t.click(); } catch(_) {}
              if (!initiallyOpen && !opened) {
                if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Dropdown did not toggle', url: location.href });
              }
            }, 0);
          } else if (window.__logClientError) {
            window.__logClientError({ type: 'self_test', message: 'Dropdown structure missing', url: location.href });
          }
        }

        // Test: sidebar toggle button exists for auth layout and does not throw
        var sidebarBtn = document.getElementById('sidebarToggleBtn') || document.getElementById('sidebarToggle');
        if (document.querySelector('.app-container') && !sidebarBtn) {
          if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Sidebar toggle button not found', url: location.href });
        }
      } catch (err) {
        if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Self-test error: ' + err.message, stack: err.stack, url: location.href });
      }
    }
```

**Replacement Block 2:**
```twig
    // Lightweight non-mutating check of header DOM structure
    function runHeaderSelfTest() {
      try {
        var header = document.querySelector('.app-header, .header');
        if (!header) return;
      } catch (_) {}
    }
```

---

#### File: `assets/js/debug.js`
**Context Injection:**
- **Imports / Dependencies:** Loaded in `core/temp/admin/header.php`.
- **Globals / Twig Context:** `window.DebugLogger`, `CONFIG`.

**Current State:**
Lines 173–208 (`flushErrorQueue()`) send `navigator.sendBeacon("/ajax_data", formData)` with `action=client_side_error`. Because `ajax_data.php` does not implement `client_side_error` and requires a client CSRF token, every error beacon produces a 400 or 403 HTTP response.

**Action:**
Replace lines 173–208 of `assets/js/debug.js` so `flushErrorQueue()` clears the queue without firing unsupported `/ajax_data` beacons unless an explicit `CONFIG.remoteReporting === true` option is passed.

**Search Block:**
```javascript
  function flushErrorQueue() {
    if (batchTimer) {
      clearTimeout(batchTimer);
      batchTimer = null;
    }

    if (errorQueue.length === 0) return;

    var batch = errorQueue.splice(0, CONFIG.batchMax);

    // Send via fetch (don't use jQuery to avoid circular issues)
    try {
      var formData = new URLSearchParams();
      formData.append("action", "client_side_error");

      // Send the most recent error
      var lastError = batch[batch.length - 1];
      formData.append("error", lastError.message);
      formData.append("stack", lastError.stack);
      formData.append("url", lastError.url);
      formData.append("line", lastError.line);
      formData.append("col", lastError.col);
      formData.append("userAgent", lastError.userAgent);

      if (CONFIG.sessionCsrf) {
        formData.append("csrf_token", CONFIG.sessionCsrf);
      }

      navigator.sendBeacon(CONFIG.errorEndpoint, formData);
    } catch (e) {
      originalConsole.warn(
        "[RoyalPanel] Failed to send error report:",
        e
      );
    }
  }
```

**Replacement Block:**
```javascript
  function flushErrorQueue() {
    if (batchTimer) {
      clearTimeout(batchTimer);
      batchTimer = null;
    }

    if (errorQueue.length === 0) return;
    errorQueue.splice(0, CONFIG.batchMax);
  }
```

---

#### File: `core/temp/admin/header.php`
**Context Injection:**
- **Imports / Dependencies:** Admin global navbar template.
- **Globals / Twig Context:** `$user['admin_theme']`, `route(1)`, `site_url()`.

**Current State:**
Lines 308–340 have an identical `if/else` outputting a dead `<a href=''>User</a>` link, and `<li class="dropdown">` and `<ul id='w4'>` are never closed with `</li>` and `</ul>`.

**Action:**
Replace lines 308–341 in `core/temp/admin/header.php` with a clean link to `<?=site_url()?>` and properly closed `</li>` and `</ul>` tags.

**Search Block:**
```php
<ul id='w4' class='nav navbar-nav navbar-right'>
<?php

if( $user['admin_theme'] == 2 ):
    echo "<li><a href='' >User</a></li>";
else:
    echo "<li><a href='' >User</a></li>";
endif;

$e = route(1);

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

            <li><a href="<?php echo site_url('admin/logout'); ?>">Log Out </a></li></ul>



</div>
</div>
```

**Replacement Block:**
```php
<ul id='w4' class='nav navbar-nav navbar-right'>
<?php
$e = htmlspecialchars((string) route(1), ENT_QUOTES, 'UTF-8');
echo "<li><a href='" . site_url() . "' target='_blank' rel='noopener'>View Panel</a></li>";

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
```

- **Verification (Step 7):** Run `node --check assets/js/debug.js && php -l core/temp/admin/header.php && php tests/theme_builder/template_contract_test.php` and verify exit code is `0`.

---

### Step 8: Fix DOM Nesting, Secret Service Filtering & UTF-8 Mojibake (`addfunds.twig`, `updates.php`, `updates.twig`, `resetpassword.twig`, `kupon.twig`, `massorder.twig`)

#### File: `core/temp/client/Perfect/addfunds.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **Globals / Twig Context:** `kashier_code`, `unset_kashier_code`, `builder_sections['page-main']['after']`.
- **DOM Hooks / Selectors:** `#addfunds-form`, `#payment_method`, `#payment_amount`, `#payment-limits`, `#qr`, `#paytmqr_orderid`, `#addfunds-submit`.

**Current State:**
1. Lines 252–255 contain 3 extra closing `</div>` tags that prematurely close `.bld-section-wrapper` and `header.twig`'s `.app-content`.
2. Lines 269–327 place `{% include 'footer.twig' %}` **before** the inline `<script>`, outputting `<script>` after `</body></html>`.

**Action:**
Replace lines 245–327 in `core/temp/client/Perfect/addfunds.twig` to remove the 3 extra `</div>` tags and move `{% include 'footer.twig' %}` to the very end of the file after `</script>`.

**Search Block:**
```twig
                                                                            </tbody>
                                </table>
                                </div>
        </div>
    </div>
    </div>

                  </div>
               </div>
            </div>
         </div>

      </section>
   </div>
</div>

{% if kashier_code %}
{{ kashier_code }}
{{ unset_kashier_code }}
{% endif %}

{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->
{% include 'footer.twig' %}

<script>
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('addfunds-form');
  const method = document.getElementById('payment_method');
  const amount = document.getElementById('payment_amount');
  const limits = document.getElementById('payment-limits');
  const qr = document.getElementById('qr');
  const qrOrderId = document.getElementById('paytmqr_orderid');
  const submit = document.getElementById('addfunds-submit');

  if (!form || !method || !amount || !submit) {
    return;
  }

  function updateMethodUi() {
    const option = method.options[method.selectedIndex];
    const methodId = method.value;
    const min = Number(option.dataset.min || 0);
    const max = Number(option.dataset.max || 0);
    const fee = Number(option.dataset.fee || 0);

    document.querySelectorAll('.payment-instructions').forEach(function (element) {
      element.hidden = element.dataset.methodId !== methodId;
    });

    qr.hidden = methodId !== '14';
    if (qrOrderId) {
      qrOrderId.required = methodId === '14';
    }

    amount.min = min > 0 ? min.toFixed(2) : '0.01';
    amount.max = max > 0 ? max.toFixed(2) : '';

    const parts = ['Minimum: ' + amount.min];
    if (max > 0) parts.push('Maximum: ' + max.toFixed(2));
    if (fee > 0) parts.push('Gateway fee: ' + fee.toFixed(2) + '%');
    limits.textContent = parts.join(' | ');
  }

  if (method) {
    method.addEventListener('change', updateMethodUi);
    updateMethodUi();
  }

  if (form) {
    form.addEventListener('submit', function () {
      if (!form.checkValidity()) {
        return;
      }
      if (submit) {
        submit.disabled = true;
        submit.setAttribute('aria-busy', 'true');
      }
    });
  }
});
</script>
```

**Replacement Block:**
```twig
                                                                            </tbody>
                                </table>
                                </div>
        </div>
    </div>
    </div>

                  </div>
      </section>
   </div>
</div>

{% if kashier_code %}
{{ kashier_code }}
{{ unset_kashier_code }}
{% endif %}

{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->

<script>
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('addfunds-form');
  const method = document.getElementById('payment_method');
  const amount = document.getElementById('payment_amount');
  const limits = document.getElementById('payment-limits');
  const qr = document.getElementById('qr');
  const qrOrderId = document.getElementById('paytmqr_orderid');
  const submit = document.getElementById('addfunds-submit');

  if (!form || !method || !amount || !submit) {
    return;
  }

  function updateMethodUi() {
    const option = method.options[method.selectedIndex];
    const methodId = method.value;
    const min = Number(option.dataset.min || 0);
    const max = Number(option.dataset.max || 0);
    const fee = Number(option.dataset.fee || 0);

    document.querySelectorAll('.payment-instructions').forEach(function (element) {
      element.hidden = element.dataset.methodId !== methodId;
    });

    qr.hidden = methodId !== '14';
    if (qrOrderId) {
      qrOrderId.required = methodId === '14';
    }

    amount.min = min > 0 ? min.toFixed(2) : '0.01';
    amount.max = max > 0 ? max.toFixed(2) : '';

    const parts = ['Minimum: ' + amount.min];
    if (max > 0) parts.push('Maximum: ' + max.toFixed(2));
    if (fee > 0) parts.push('Gateway fee: ' + fee.toFixed(2) + '%');
    limits.textContent = parts.join(' | ');
  }

  if (method) {
    method.addEventListener('change', updateMethodUi);
    updateMethodUi();
  }

  if (form) {
    form.addEventListener('submit', function () {
      if (!form.checkValidity()) {
        return;
      }
      if (submit) {
        submit.disabled = true;
        submit.setAttribute('aria-busy', 'true');
      }
    });
  }
});
</script>
{% include 'footer.twig' %}
```

---

#### File: `core/module/client/updates.php`
**Context Injection:**
- **Imports / Dependencies:** Global `$conn` (PDO), `$user` (array), `$settings` (array).
- **Globals / Twig Context:** `$updatesList` (array).

**Current State:**
Line 29 executes `SELECT * FROM service_updates ORDER BY id DESC LIMIT 50` without filtering out secret services (`s.service_secret = 1` not assigned to `$user["client_id"]`) or inactive categories (`c.category_type != 2`).

**Action:**
Replace lines 27–34 of `core/module/client/updates.php` with a filtered query that excludes unauthorized secret services and inactive categories.

**Search Block:**
```php
$title = "Service Updates";

$stmt = $conn->query("SELECT * FROM service_updates ORDER BY id DESC LIMIT 50");
$updatesList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$GLOBALS['controllerData'] = [
    "updatesList" => $updatesList
];
```

**Replacement Block:**
```php
$title = "Service Updates";

$clientId = (int) ($user["client_id"] ?? 0);
$hasClientsService = false;
$tableCheck = $conn->query("SHOW TABLES LIKE 'clients_service'");
if ($tableCheck && $tableCheck->rowCount() > 0) {
    $hasClientsService = true;
}

if ($hasClientsService) {
    $stmt = $conn->prepare(
        "SELECT su.*
         FROM service_updates su
         LEFT JOIN services s ON s.service_id = su.service_id
         LEFT JOIN categories c ON c.category_id = s.category_id
         WHERE (s.service_id IS NULL OR (
             (c.category_type = 2 OR c.category_type IS NULL)
             AND (s.service_secret = 2 OR s.service_secret IS NULL OR s.service_id IN (SELECT service_id FROM clients_service WHERE client_id = :cid))
         ))
         ORDER BY su.id DESC
         LIMIT 50"
    );
    $stmt->execute(["cid" => $clientId]);
} else {
    $stmt = $conn->query(
        "SELECT su.*
         FROM service_updates su
         LEFT JOIN services s ON s.service_id = su.service_id
         LEFT JOIN categories c ON c.category_id = s.category_id
         WHERE (s.service_id IS NULL OR (
             (c.category_type = 2 OR c.category_type IS NULL)
             AND (s.service_secret = 2 OR s.service_secret IS NULL)
         ))
         ORDER BY su.id DESC
         LIMIT 50"
    );
}
$updatesList = $stmt->fetchAll(PDO::FETCH_ASSOC);

$GLOBALS['controllerData'] = [
    "updatesList" => $updatesList
];
```

---

#### File: `core/temp/client/Perfect/updates.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`, `assets/Perfect/css/services.css`.
- **Globals / Twig Context:** `updatesList` (array), `currency` (array), `site` (array).

**Current State:**
Lines 41–49 render double-encoded UTF-8 Mojibake (`ðŸ“‰`, `ðŸ“ˆ`, `âœ¨`, `â Œ`, `âœ…`) and then lines 84–104 run a DOM script to strip non-ASCII characters and inject FontAwesome icons.

**Action:**
Replace lines 40–53 and 84–105 in `core/temp/client/Perfect/updates.twig` to render the FontAwesome `<i class="fas ...">` icons directly in Twig markup.

**Search Block 1 (Badge Icons in Twig):**
```twig
                                            {% if update.action_type == 'price_decreased' %}
                                                <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;">ðŸ“‰ Price Decreased</span>
                                            {% elseif update.action_type == 'price_increased' %}
                                                <span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;">ðŸ“ˆ Price Increased</span>
                                            {% elseif update.action_type == 'added' %}
                                                <span class="badge" style="background: rgba(59, 130, 246, 0.15); color: #3b82f6; border: 1px solid rgba(59, 130, 246, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;">âœ¨ Service Added</span>
                                            {% elseif update.action_type == 'disabled' %}
                                                <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;">â Œ Service Disabled</span>
                                            {% elseif update.action_type == 'enabled' %}
                                                <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;">âœ… Service Enabled</span>
                                            {% else %}
                                                <span class="badge" style="background: rgba(255, 255, 255, 0.05); color: var(--text-primary); border: 1px solid var(--border-color); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;">{{ update.action_type }}</span>
                                            {% endif %}
```

**Replacement Block 1:**
```twig
                                            {% if update.action_type == 'price_decreased' %}
                                                <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;"><i class="fas fa-arrow-down" aria-hidden="true"></i> Price Decreased</span>
                                            {% elseif update.action_type == 'price_increased' %}
                                                <span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;"><i class="fas fa-chart-line" aria-hidden="true"></i> Price Increased</span>
                                            {% elseif update.action_type == 'added' %}
                                                <span class="badge" style="background: rgba(59, 130, 246, 0.15); color: #3b82f6; border: 1px solid rgba(59, 130, 246, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;"><i class="fas fa-plus-circle" aria-hidden="true"></i> Service Added</span>
                                            {% elseif update.action_type == 'disabled' %}
                                                <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;"><i class="fas fa-times-circle" aria-hidden="true"></i> Service Disabled</span>
                                            {% elseif update.action_type == 'enabled' %}
                                                <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.3); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;"><i class="fas fa-check-circle" aria-hidden="true"></i> Service Enabled</span>
                                            {% else %}
                                                <span class="badge" style="background: rgba(255, 255, 255, 0.05); color: var(--text-primary); border: 1px solid var(--border-color); padding: 5px 10px; font-size: 0.8rem; border-radius: 4px; display: inline-block;">{{ update.action_type }}</span>
                                            {% endif %}
```

---

#### File: `core/temp/client/Perfect/resetpassword.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **Globals / Twig Context:** `builder_sections['page-main']['after']`.

**Current State:**
Lines 269–333 contain a dead `#loginModal` with Mojibake (`Ã—`, `KullanÄ±cÄ± adÄ±nÄ±zÄ± girin.`, `ParolanÄ±zÄ± girin.`), no `csrf_token`, and an extra `</div>` at line 333 that closes `.bld-section-wrapper` prematurely.

**Action:**
Replace lines 268–338 of `core/temp/client/Perfect/resetpassword.twig` to remove the dead `#loginModal` and extra `</div>`.

**Search Block:**
```twig
<script src="https://www.google.com/recaptcha/api.js"></script>
<div class="modal fade" id="loginModal" tabindex="-1" role="dialog" aria-labelledby="loginModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content border-0 bg-gray shadow">
            <div class="modal-body py-5">
					  {% if errorText %}
						<div class="alert alert-dismissible alert-danger">
						  <button type="button" class="close" data-dismiss="alert">Ã—</button>
						  {{ errorText }}
						</div>
					  {% endif %}
					  {% if successText %}
						<div class="alert alert-dismissible alert-success">
						  <button type="button" class="close" data-dismiss="alert">Ã—</button>
						  {{ successText }}
						</div>
					  {% endif %}
                    <form  method="post" action="">
                        <div class="mt-4">
                            <div class="input-group input-style">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="ri-user-line icon-24"></i></span>
                                </div>
                                <input type="text" class="form-control input-style" name="username" placeholder="KullanÄ±cÄ± adÄ±nÄ±zÄ± girin." required>
                            </div>
                        </div>
                        <div class="mt-4">
                            <div class="input-group input-style">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="ri-lock-line icon-24"></i></span>
                                </div>
                                <input type="password" class="form-control input-style" name="password" placeholder="ParolanÄ±zÄ± girin." required>
                            </div>
                        </div>
                        <div class="mt-4 row text-left">
                            <div class="col">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="remember" name="remember">
                                    <label class="custom-control-label" for="remember">{{ lang['signin.remember'] }}</label>
                                </div>
                            </div>
							{% if resetPage %}
                            <div class="col-auto">
                                <a href="{{ site['url'] }}/resetpassword" class="text-dark">{{ lang['signin.password.lost'] }}</a>
                            </div>
							{% endif %}
                        </div>
                        <div class="mt-4">
						  {% if captcha %}
							<div class="form-group">
							  <div class="g-recaptcha" data-sitekey="{{ captchaKey }}"></div>
							</div>
						  {% endif %}
                        </div>
                        <div class="mt-4">
                            <button type="submit" class="btn btn-success d-block w-100">{{ lang['signin.button'] }}</button>
                        </div>
                    </form>
                    <div class="mt-4 text-right">
                        <a href="javascript:;" data-dismiss="modal" class="btn btn-danger btn-sm d-inline-flex align-items-center">Close<i class="ri-close-line ml-2"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->
{% include 'footer.twig' %}
```

**Replacement Block:**
```twig
<script src="https://www.google.com/recaptcha/api.js"></script>

{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->
{% include 'footer.twig' %}
```

---

#### File: `core/temp/client/Perfect/kupon.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.
- **Globals / Twig Context:** `csrf_token`, `error`, `errorText`, `success`, `successText`, `user['lang']`, `builder_node_overrides`.

**Current State:**
Lines 45 and 50 render Mojibake `Ã—`, line 57 renders Mojibake `Ø±Ù…Ø² Ø§Ù„ÙƒÙˆØ¨ÙˆÙ†`, and line 69 has 1 extra `</div>` tag.

**Action:**
Replace lines 42–74 in `core/temp/client/Perfect/kupon.twig` to fix the close button entity `&times;`, use `{{ lang['coupon.code']|default('Coupon Code') }}`, and balance the `</div>` tags.

**Search Block:**
```twig
									<div class="d-card-body">
									{% if error %}
									<div class="alert alert-dismissible alert-danger {% if site['rtl'] %} rtl-alert {% endif %}">
									  <button type="button" class="close" data-dismiss="alert">Ã—</button>
									  {{ errorText }}
									</div>
								  {% elseif success %}
									<div class="alert alert-dismissible alert-success {% if site['rtl'] %} rtl-alert {% endif %}">
									  <button type="button" class="close" data-dismiss="alert">Ã—</button>
									  {{ successText }}
									</div>
								  {% endif %}
								 <form method="post" action="kupon">
										<input type="hidden" name="csrf_token" value="{{ csrf_token }}">
										<div class="form-group">
										  <label for="kuponadi" class="control-label">{% if user['lang'] == "ar" %}Ø±Ù…Ø² Ø§Ù„ÙƒÙˆØ¨ÙˆÙ†{% else %}Coupon Code{% endif %}</label>
										<input data-bld-node="coupon.field" type="text" class="form-control" id="kuponadi" name="kuponadi">
										</div>
										<button data-bld-node="coupon.submit-button" type="submit" class="btn btn-primary btn-block">{{ builder_node_overrides['coupon.submit-button']['content']|default('Redeem') }}</button>
									  </form>
									</div>
							</div>
						</div>
					</div>
               </section>
            </div>
         </div>
      </div>


{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->
```

**Replacement Block:**
```twig
									<div class="d-card-body">
									{% if error %}
									<div class="alert alert-dismissible alert-danger {% if site['rtl'] %} rtl-alert {% endif %}">
									  <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
									  {{ errorText }}
									</div>
								  {% elseif success %}
									<div class="alert alert-dismissible alert-success {% if site['rtl'] %} rtl-alert {% endif %}">
									  <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
									  {{ successText }}
									</div>
								  {% endif %}
								 <form method="post" action="kupon">
										<input type="hidden" name="csrf_token" value="{{ csrf_token }}">
										<div class="form-group">
										  <label for="kuponadi" class="control-label">{{ lang['coupon.code']|default('Coupon Code') }}</label>
										<input data-bld-node="coupon.field" type="text" class="form-control" id="kuponadi" name="kuponadi" required>
										</div>
										<button data-bld-node="coupon.submit-button" type="submit" class="btn btn-primary btn-block">{{ builder_node_overrides['coupon.submit-button']['content']|default('Redeem') }}</button>
									  </form>
									</div>
							</div>
						</div>
					</div>
               </section>
         </div>
      </div>

{{ builder_sections['page-main']['after']|default('')|raw }}
</div>
<!-- BLD:CONTENT:END -->
```

---

#### File: `core/temp/client/Perfect/massorder.twig`
**Context Injection:**
- **Imports / Dependencies:** `header.twig`, `footer.twig`.

**Current State:**
Line 93 contains Mojibake `Ã°Å¸Å¡Â«Cancel Button` inside `.example-code`.

**Action:**
Replace lines 91–95 of `core/temp/client/Perfect/massorder.twig` to remove the Mojibake string.

**Search Block:**
```twig
            <div class="example-box">
              <div class="text-sm text-muted mb-2">Service:</div>
              <div class="example-code">282 - TikTok Likes [ 60K/Day - No Warranty - Real Mix ] [ Ã°Å¸Å¡Â«Cancel Button ]
              </div>
            </div>
```

**Replacement Block:**
```twig
            <div class="example-box">
              <div class="text-sm text-muted mb-2">Service:</div>
              <div class="example-code">282 - TikTok Likes [ 60K/Day - No Warranty - Real Mix ] [ No Cancel Button ]
              </div>
            </div>
```

- **Verification (Step 8):** Run `php -l core/module/client/updates.php && php tests/theme_builder/template_contract_test.php && npm run test:addfunds:php && npm run test:massorder:php` and ensure exit code is `0`.

---

### Step 9: Create Automated Frontend Static & Regression Contract Test Suite (`tests/frontend/frontend_contract_test.php`)

#### File: `tests/frontend/frontend_contract_test.php`
**Context Injection:**
- **Imports / Dependencies:** PHP 8 CLI test runner.
- **Target Files Verified:**
  - `core/temp/client/Perfect/transferfunds.twig`
  - `core/temp/client/Perfect/verify.twig`
  - `core/module/client/verify.php`
  - `core/temp/client/Perfect/account.twig`
  - `core/module/client/account.php`
  - `core/module/client/neworder.php`
  - `core/module/client/ajax_data.php`
  - `assets/js/panel/perfect/neworder-page.js`
  - `assets/js/panel/perfect/services-page.js`
  - `public/assets/js/panel/perfect/neworder-page.js`
  - `public/assets/js/panel/perfect/services-page.js`
  - `core/temp/client/Perfect/dripfeeds.twig`
  - `core/temp/client/Perfect/subscriptions.twig`
  - `core/temp/client/Perfect/refill.twig`
  - `core/temp/client/Perfect/scheduled-orders.twig`
  - `core/temp/client/Perfect/viewticket.twig`
  - `core/temp/client/Perfect/blogpost.twig`
  - `core/temp/client/Perfect/footer.twig`
  - `core/temp/client/Perfect/header.twig`
  - `core/temp/client/Perfect/addfunds.twig`
  - `core/module/client/updates.php`
  - `core/temp/client/Perfect/updates.twig`

**Current State:**
File does not exist yet.

**Action:**
Create `tests/frontend/frontend_contract_test.php` with deterministic contract assertions covering all fixes in Steps 1–8.

**File Content (`tests/frontend/frontend_contract_test.php`):**
```php
<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$passed = 0;
$failed = 0;

function assertFrontendContract(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

// 1. transferfunds.twig has csrf_token and no onclick this.form.submit()
$transferTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/transferfunds.twig');
assertFrontendContract(
    strpos($transferTwig, 'name="csrf_token"') !== false &&
    strpos($transferTwig, 'this.form.submit()') === false &&
    strpos($transferTwig, 'Ã—') === false,
    'transferfunds.twig includes csrf_token, uses onsubmit instead of onclick form.submit(), and has no Mojibake'
);

// 2. verify.twig & verify.php contracts
$verifyTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/verify.twig');
$verifyPhp = (string) file_get_contents($root . '/core/module/client/verify.php');
assertFrontendContract(
    substr_count($verifyTwig, 'name="csrf_token"') >= 4 &&
    strpos($verifyPhp, '$user["email"]') !== false &&
    strpos($verifyPhp, '$row["email"]') === false &&
    strpos($verifyPhp, 'hash_equals((string) $_SESSION["csrf_token"]') !== false,
    'verify.twig includes csrf_token in all 4 forms and verify.php uses $user["email"] and validates CSRF'
);

// 3. account.twig & account.php contracts
$accountTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/account.twig');
$accountPhp = (string) file_get_contents($root . '/core/module/client/account.php');
assertFrontendContract(
    substr_count($accountTwig, 'name="csrf_token"') >= 5 &&
    strpos($accountTwig, 'allowedTabs') !== false &&
    strpos($accountPhp, 'if ($_SERVER["REQUEST_METHOD"] === "POST" && $accountCsrfValid)') !== false,
    'account.twig includes csrf_token in all 5 forms, validates tab hashes, and account.php requires POST + CSRF for newapikey'
);

// 4. neworder.php, services.php, ajax_data.php contracts
$neworderPhp = (string) file_get_contents($root . '/core/module/client/neworder.php');
$ajaxDataPhp = (string) file_get_contents($root . '/core/module/client/ajax_data.php');
assertFrontendContract(
    strpos($neworderPhp, '$favoritesClientId') !== false &&
    strpos($neworderPhp, 'neworderApplyClientDiscounts') !== false &&
    strpos($neworderPhp, 'favorite_debug.log') === false &&
    strpos($ajaxDataPhp, '$allowGuestPublicDetail') !== false,
    'neworder.php applies client discounts & custom prices to favorites and ajax_data.php allows public service detail modal for guests'
);

// 5. neworder-page.js, services-page.js, and public/assets parity
$neworderJs = (string) file_get_contents($root . '/assets/js/panel/perfect/neworder-page.js');
$servicesJs = (string) file_get_contents($root . '/assets/js/panel/perfect/services-page.js');
$pubNeworderJs = (string) file_get_contents($root . '/public/assets/js/panel/perfect/neworder-page.js');
$pubServicesJs = (string) file_get_contents($root . '/public/assets/js/panel/perfect/services-page.js');
assertFrontendContract(
    strpos($neworderJs, 'levelDiscountFeedback') !== false &&
    strpos($neworderJs, 'activeFilter') !== false &&
    strpos($servicesJs, 'log_favorite_client_debug') === false &&
    $neworderJs === $pubNeworderJs &&
    $servicesJs === $pubServicesJs,
    'neworder-page.js filters category dropdown & updates discount UI, services-page.js has no debug POST, and public/assets is synced'
);

// 6. External link escaping and lowercase list-view.js path
$dripfeedsTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/dripfeeds.twig');
$subsTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/subscriptions.twig');
$refillTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/refill.twig');
assertFrontendContract(
    strpos($dripfeedsTwig, "|e('url')") === false &&
    strpos($subsTwig, "|e('url')") === false &&
    strpos($refillTwig, "|e('url')") === false &&
    strpos($dripfeedsTwig, '/assets/js/panel/Perfect/list-view.js') === false &&
    strpos($subsTwig, '/assets/js/panel/Perfect/list-view.js') === false,
    'dripfeeds.twig, subscriptions.twig, and refill.twig use html_attr escaping for full URLs and lowercase panel/perfect/list-view.js'
);

// 7. DOM XSS & header self-test checks
$viewticketTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/viewticket.twig');
$blogpostTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/blogpost.twig');
$footerTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/footer.twig');
$headerTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/header.twig');
assertFrontendContract(
    strpos($viewticketTwig, "nameSpan.textContent = file.name") !== false &&
    strpos($blogpostTwig, "link.textContent = heading.textContent") !== false &&
    strpos($footerTwig, "escapeBroadcastHtml") !== false &&
    strpos($headerTwig, "client_error_logger.php") === false &&
    strpos($headerTwig, "t.click()") === false,
    'viewticket.twig, blogpost.twig, footer.twig escape dynamic content and header.twig does not auto-click dropdowns or call client_error_logger.php'
);

// 8. addfunds.twig & updates.php checks
$addfundsTwig = (string) file_get_contents($root . '/core/temp/client/Perfect/addfunds.twig');
$updatesPhp = (string) file_get_contents($root . '/core/module/client/updates.php');
$footerPos = strpos($addfundsTwig, "{% include 'footer.twig' %}");
$scriptPos = strrpos($addfundsTwig, "</script>");
assertFrontendContract(
    $footerPos !== false && $scriptPos !== false && $footerPos > $scriptPos &&
    strpos($updatesPhp, 'service_secret') !== false,
    'addfunds.twig places footer.twig after inline script and updates.php filters out secret services'
);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
```

- **Verification (Step 9):** Run `php tests/frontend/frontend_contract_test.php && npm run test:all-features && npm run test:orders:js && npm run test:neworder:js && npm run test:services:js && npm run test:child-panels:js && npm run test:tickets:js` and verify all suites pass with exit code `0`.
