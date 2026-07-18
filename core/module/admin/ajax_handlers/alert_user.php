<?php
$return = "<form class=\"form\" action=\"" . site_url("admin/clients/alert") . "\" method=\"post\" data-xhr=\"true\"><input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') . "\">

<div class=\"modal-body\">

  <div class=\"service-mode__block\">

    <div class=\"form-group\">

    <label>Member to Notify</label>

      <select class=\"form-control\" id=\"user_type\" name=\"user_type\">

            <option value=\"all\">All members</option>

            <option value=\"secret\">Exclusive</option>

        </select>

    </div>

  </div>

  <div class=\"form-group\" id=\"usernameRow\" style=\"display:none\">

    <label>Username</label>

    <input type=\"text\" name=\"username\" class=\"form-control\" value=\"\">

  </div>

  <div class=\"service-mode__block\">

    <div class=\"form-group\">

    <label>Notification Type</label>

      <select class=\"form-control\" id=\"alert_type\" name=\"alert_type\">

            <option value=\"email\">E-mail</option>

            <option value=\"sms\">SMS</option>

        </select>

    </div>

  </div>



  <div id=\"emailSection\">

    <div class=\"form-group\">

      <label>Email Header</label>

      <input type=\"text\" name=\"subject\" class=\"form-control\" value=\"\">

    </div>

  </div>



  <div class=\"form-group\" id=\"message_block\">

    <label>Notification Message</label>

    <textarea name=\"message\" class=\"form-control\" rows=\"5\"></textarea>

  </div>

</div>

<script type=\"text/javascript\">
  function syncUsernameRow(){
    var type = $('#user_type').val();
    if (type === 'secret') { $('#usernameRow').show(); } else { $('#usernameRow').hide(); }
  }
  function syncEmailSection(){
    var t = $('#alert_type').val();
    if (t === 'email') { $('#emailSection').show(); } else { $('#emailSection').hide(); }
  }
  $(document).on('change', '#user_type', syncUsernameRow);
  $(document).on('change', '#alert_type', syncEmailSection);
  $(function(){ syncUsernameRow(); syncEmailSection(); });
</script>
  <div class=\"modal-footer\">
    <button type=\"submit\" class=\"btn btn-primary\">Notify users</button>
    <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
  </div>
  </form>";
                            echo json_encode(["content" => $return, "title" => "Notification to users"]);