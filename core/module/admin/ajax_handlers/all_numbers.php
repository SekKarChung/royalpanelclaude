<?php
$rows = $conn->prepare("SELECT client_id, username, email, telephone, first_name, last_name FROM clients ORDER BY client_id ASC");
$rows->execute([]);
$rows = $rows->fetchAll(PDO::FETCH_ASSOC);

$totalClients = count($rows);
$withPhone = 0;
$withEmail = 0;
$contactList = [];

foreach ($rows as $row) {
    $hasPhone = !empty($row["telephone"]);
    $hasEmail = !empty($row["email"]);
    if ($hasPhone) $withPhone++;
    if ($hasEmail) $withEmail++;

    $contactList[] = [
        'id' => $row['client_id'],
        'username' => htmlspecialchars($row['username']),
        'name' => htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
        'email' => htmlspecialchars($row['email']),
        'telephone' => htmlspecialchars($row['telephone']),
        'has_phone' => $hasPhone,
        'has_email' => $hasEmail,
        'phone_digits' => $hasPhone ? preg_replace('/[^0-9]/', '', $row['telephone']) : ''
    ];
}

$styles = '<style>
.contact-modal { padding: 0; display: flex; flex-direction: column; flex: 1; min-height: 0; overflow: hidden; }
.contact-modal .modal-content { overflow: hidden; }
.contact-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; padding: 20px; background: #ffffff; border-bottom: 1px solid #e9ecef; flex-shrink: 0; }
.contact-stat-card { background: #f8f9fa; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; text-align: center; color: #2d3748; transition: transform 0.2s; }
.contact-stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
.contact-stat-card__number { font-size: 28px; font-weight: 700; color: #4a5568; margin-bottom: 4px; }
.contact-stat-card__label { font-size: 12px; font-weight: 600; text-transform: uppercase; color: #718096; letter-spacing: 0.5px; }
.contact-toolbar { padding: 12px 20px; background: #f8f9fa; border-bottom: 1px solid #e9ecef; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; flex-shrink: 0; }
.contact-toolbar__search { flex: 1; min-width: 200px; position: relative; }
.contact-toolbar__search input { width: 100%; padding: 7px 12px 7px 32px; border: 1px solid #dee2e6; border-radius: 5px; font-size: 13px; }
.contact-toolbar__search i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: #6c757d; font-size: 13px; }
.contact-toolbar__actions { display: flex; gap: 8px; }
.contact-toolbar__actions .btn { padding: 8px 14px; font-size: 13px; font-weight: 500; border-radius: 6px; display: inline-flex; align-items: center; gap: 6px; }
.contact-toolbar__actions .btn-default { background: #fff; border-color: #cbd5e0; color: #4a5568; }
.contact-toolbar__actions .btn-default:hover { background: #f7fafc; border-color: #a0aec0; color: #2d3748; }
.contact-list { flex: 1; overflow-y: auto; overflow-x: hidden; min-height: 250px; max-height: 50vh; border-bottom: 1px solid #e9ecef; }
.contact-list::-webkit-scrollbar { width: 6px; }
.contact-list::-webkit-scrollbar-track { background: #f8f9fa; }
.contact-list::-webkit-scrollbar-thumb { background: #cbd5e0; border-radius: 10px; }
.contact-list::-webkit-scrollbar-thumb:hover { background: #a0aec0; }
.contact-item { display: grid; grid-template-columns: 50px 1fr 1.2fr 100px; gap: 12px; padding: 12px 20px; border-bottom: 1px solid #f0f0f0; transition: background 0.15s; align-items: center; }
.contact-item:hover { background: #f8f9fa; }
.contact-item:last-child { border-bottom: none; }
.contact-avatar { width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 14px; }
.contact-info__name { font-weight: 600; color: #2d3748; margin-bottom: 3px; font-size: 13px; }
.contact-info__username { font-size: 11px; color: #718096; }
.contact-email { display: flex; align-items: center; gap: 6px; }
.contact-email__icon { color: #667eea; font-size: 13px; }
.contact-email__address { color: #4a5568; font-size: 12px; word-break: break-all; }
.contact-email__address a { color: #667eea; text-decoration: none; }
.contact-email__address a:hover { text-decoration: underline; }
.contact-phone { display: flex; align-items: center; gap: 6px; }
.contact-phone__icon { color: #25D366; font-size: 14px; }
.contact-phone__number { color: #4a5568; font-size: 12px; }
.contact-phone__number a { color: #25D366; text-decoration: none; font-weight: 500; }
.contact-phone__number a:hover { text-decoration: underline; }
.contact-empty { text-align: center; padding: 40px 20px; color: #718096; }
.contact-empty i { font-size: 36px; margin-bottom: 10px; opacity: 0.4; display: block; }
.contact-empty p { margin: 0; font-size: 13px; }
.modal-footer { padding: 10px 20px; border-top: 1px solid #e9ecef; background: #f8f9fa; display: flex; justify-content: flex-end; gap: 8px; }
.modal-footer .btn { padding: 7px 16px; font-size: 13px; }
@media (max-width: 768px) {
  .contact-item { grid-template-columns: 1fr; gap: 8px; padding: 12px 15px; }
  .contact-avatar { display: none; }
  .contact-stats { grid-template-columns: repeat(3, 1fr); gap: 8px; padding: 12px 15px; }
  .contact-stat-card { padding: 10px 8px; }
  .contact-stat-card__number { font-size: 20px; }
  .contact-stat-card__label { font-size: 10px; }
  .contact-toolbar { padding: 10px 15px; }
}
</style>';

$js = '<script>
// Fix body scroll when modal is open
$("body").addClass("modal-open").css("overflow", "hidden");
$("#modalDiv").on("hidden.bs.modal", function() {
  $("body").removeClass("modal-open").css("overflow", "");
});

// Resize modal for contact information
(function(){
  var $modal = $("#modalDiv");
  var $dialog = $("#modalSize");
  $dialog.removeClass("modal-md modal-sm").addClass("modal-lg");
  $modal.find(".modal-content").css({"border-radius":"10px", "margin-top": "5vh", "max-height": "90vh", "overflow": "hidden", "display": "flex", "flex-direction": "column", "box-shadow": "0 10px 25px rgba(0,0,0,0.1)"});
  $modal.find(".modal-body").css({"overflow": "hidden", "display": "flex", "flex-direction": "column", "flex": "1", "min-height": "0", "padding": "0"});
})();

var contactPage = 1;

function filterContacts() {
  contactPage = 1;
  renderContacts();
}

function renderContacts() {
  var searchTerm = $.trim($("#contactSearch").val().toLowerCase());
  var items = $(".contact-item");
  var visible = items.filter(function() {
    return $(this).text().toLowerCase().indexOf(searchTerm) > -1;
  });

  items.hide();
  visible.show();

  var limit = parseInt($("#contactPerPage").val(), 10) || 0;
  var pages = limit ? Math.max(1, Math.ceil(visible.length / limit)) : 1;
  if (contactPage > pages) contactPage = pages;
  if (contactPage < 1) contactPage = 1;
  if (limit) {
    visible.not(visible.slice((contactPage - 1) * limit, contactPage * limit)).hide();
  }

  $(".contact-count").text(visible.length + " of " + items.length + " contacts");
  $("#contactPageInfo").text(pages > 1 ? ("page " + contactPage + " of " + pages) : "");
  $("#contactPrev, #contactNext").prop("disabled", pages <= 1);
  $(".contact-empty").toggle(visible.length === 0);
}

function copyAllEmails() {
  var emails = [];
  $(".contact-item:visible .contact-email__address").each(function() {
    var email = $(this).text().trim();
    if (email && email !== "-") emails.push(email);
  });

  if (emails.length > 0) {
    var text = emails.join("\n");
    copyToClipboard(text, emails.length + " emails copied!");
  } else {
    alert("No visible emails to copy");
  }
}

function copyAllPhones() {
  var phones = [];
  $(".contact-item:visible .contact-phone__number").each(function() {
    var phone = $(this).text().trim();
    if (phone && phone !== "-") phones.push(phone);
  });

  if (phones.length > 0) {
    var text = phones.join("\n");
    copyToClipboard(text, phones.length + " phone numbers copied!");
  } else {
    alert("No visible phone numbers to copy");
  }
}

function copyToClipboard(text, successMessage) {
  var textarea = document.createElement("textarea");
  textarea.value = text;
  document.body.appendChild(textarea);
  textarea.select();
  document.execCommand("copy");
  document.body.removeChild(textarea);

  if (typeof toastr !== "undefined") {
    toastr.success(successMessage);
  } else {
    alert(successMessage);
  }
}

$(document).ready(function() {
  $("#contactSearch").on("input keyup", filterContacts);
  $("#contactPerPage").on("change", function() { contactPage = 1; renderContacts(); });
  $("#contactPrev").on("click", function() { contactPage -= 1; renderContacts(); });
  $("#contactNext").on("click", function() { contactPage += 1; renderContacts(); });
  $("#copyEmailsBtn").on("click", copyAllEmails);
  $("#copyPhonesBtn").on("click", copyAllPhones);
  renderContacts();
});
</script>';

ob_start();
?>

<div class="contact-modal">
  <div class="contact-stats">
    <div class="contact-stat-card">
      <div class="contact-stat-card__number"><?php echo $totalClients; ?></div>
      <div class="contact-stat-card__label">Total Clients</div>
    </div>
    <div class="contact-stat-card">
      <div class="contact-stat-card__number"><?php echo $withEmail; ?></div>
      <div class="contact-stat-card__label">With Email</div>
    </div>
    <div class="contact-stat-card">
      <div class="contact-stat-card__number"><?php echo $withPhone; ?></div>
      <div class="contact-stat-card__label">With Phone</div>
    </div>
  </div>

  <div class="contact-toolbar">
    <div class="contact-toolbar__search">
      <i class="fa fa-search"></i>
      <input type="text" id="contactSearch" placeholder="Search by name, username, email, or phone...">
    </div>
    <div class="contact-toolbar__actions">
      <button type="button" class="btn btn-default btn-sm" id="copyEmailsBtn" title="Copy the emails currently shown">
        <i class="fa fa-envelope"></i> Copy Emails
      </button>
      <button type="button" class="btn btn-default btn-sm" id="copyPhonesBtn" title="Copy the phone numbers currently shown">
        <i class="fa fa-phone"></i> Copy Phones
      </button>
    </div>
    <div class="contact-toolbar__actions">
      <span class="contact-count" style="font-size:12px;color:#718096;align-self:center;margin-right:6px;"></span>
      <select id="contactPerPage" class="form-control input-sm" style="width:auto" title="Rows per page">
        <option value="50">50 / page</option>
        <option value="100" selected>100 / page</option>
        <option value="250">250 / page</option>
        <option value="0">All</option>
      </select>
      <button type="button" class="btn btn-default btn-sm" id="contactPrev" title="Previous page">&lsaquo;</button>
      <span id="contactPageInfo" style="font-size:12px;color:#718096;align-self:center;"></span>
      <button type="button" class="btn btn-default btn-sm" id="contactNext" title="Next page">&rsaquo;</button>
    </div>
  </div>

  <div class="contact-list">
    <?php if (empty($contactList)): ?>
      <div class="contact-empty">
        <i class="fa fa-users"></i>
        <p>No contacts found</p>
      </div>
    <?php else: ?>
      <?php foreach ($contactList as $contact): ?>
        <div class="contact-item">
          <div class="contact-avatar">
            <?php echo strtoupper(substr($contact['username'], 0, 1)); ?>
          </div>

          <div class="contact-info">
            <div class="contact-info__name"><?php echo $contact['name'] ?: $contact['username']; ?></div>
            <div class="contact-info__username">@<?php echo $contact['username']; ?> • ID: <?php echo $contact['id']; ?></div>
          </div>

          <div class="contact-email">
            <i class="fa fa-envelope contact-email__icon"></i>
            <div class="contact-email__address">
              <?php if ($contact['has_email']): ?>
                <a href="mailto:<?php echo $contact['email']; ?>"><?php echo $contact['email']; ?></a>
              <?php else: ?>
                <span style="color: #a0aec0;">-</span>
              <?php endif; ?>
            </div>
          </div>

          <div class="contact-phone">
            <?php if ($contact['has_phone']): ?>
              <i class="fa-brands fa-whatsapp contact-phone__icon"></i>
              <div class="contact-phone__number">
                <a href="https://wa.me/<?php echo $contact['phone_digits']; ?>" target="_blank" title="Open WhatsApp">
                  <?php echo $contact['telephone']; ?>
                </a>
              </div>
            <?php else: ?>
              <i class="fa fa-phone contact-phone__icon" style="color: #a0aec0;"></i>
              <div class="contact-phone__number" style="color: #a0aec0;">-</div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<div class="modal-footer">
  <button type="button" class="btn btn-default" data-dismiss="modal">
    <i class="fa fa-times"></i> Close
  </button>
</div>

<?php
$html = ob_get_clean();

echo json_encode(["content" => $styles . $html . $js, "title" => "Contact Information"]);
