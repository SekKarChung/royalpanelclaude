
<!DOCTYPE html>
<!-- core/temp/admin/otp.php -->
<html>
  <head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(
        $settings["site_name"] ?? "Admin",
        ENT_QUOTES,
        "UTF-8",
    ) ?></title>

    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/css/bootstrap.min.css">
    <link href="<?= URL ?>/assets/css/admin/custom.css" rel="stylesheet">
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css">
  </head>

  <body>
    <div class="container" style="margin-top:40px">
      <div class="row">
        <div class="col-md-4 col-md-offset-4">
          <div class="alert alert-info">
            <p>Your account is protected with two-factor authentication.</p>
            <p>We’ve sent you an email. Please check your inbox/spam and enter the code below.</p>
            <hr>
            <p id="otpExpiryText" class="text-muted" style="margin:0;">Code expires soon.</p>
          </div>

          <?php if ($success): ?>
            <div class="alert alert-success"><?= $successText ?></div>
          <?php endif; ?>
          <?php if ($error): ?>
            <div class="alert alert-danger"><?= $errorText ?></div>
          <?php endif; ?>

          <div class="panel panel-default">
            <div class="panel-heading">
              <h3 class="panel-title">2FA Verification</h3>
            </div>
            <div class="panel-body">
              <form id="otpForm" action="" method="post" autocomplete="one-time-code">
                <input type="hidden" name="csrf_token" id="csrf_token" value="<?= htmlspecialchars(
                    $_SESSION["otp_csrf_token"] ?? "",
                    ENT_QUOTES,
                    "UTF-8",
                ) ?>">
                <div class="form-group">
                  <label for="otp">OTP code</label>
                  <div class="input-group">
                    <input
                      class="form-control"
                      name="otp"
                      id="otp"
                      type="text"
                      inputmode="numeric"
                      pattern="\d{6}"
                      maxlength="6"
                      placeholder="Enter 6-digit code"
                      autofocus
                      required />
                    <span class="input-group-btn">
                      <button id="sendOTPBtn" class="btn btn-primary" type="button">Resend OTP</button>
                    </span>
                  </div>
                  <p class="help-block" id="resendHint">You can resend in <span id="resendTimer">0</span>s</p>
                </div>

                <button type="submit" name="login" class="btn btn-default btn-block">Login</button>
              </form>
            </div>
          </div>

        </div>
      </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

    <script>
    (function(){
      var resendCooldown = 0;
      var expiresAt = 0;
      var resendTimerId = null;
      var expireTimerId = null;

      var $resendBtn   = $('#sendOTPBtn');
      var $resendTimer = $('#resendTimer');
      var $resendHint  = $('#resendHint');
      var $otpExpiryText = $('#otpExpiryText');
      var $otpInput    = $('#otp');

      function setResendCooldown(sec) {
        resendCooldown = Math.max(0, parseInt(sec || 0, 10));
        updateResendUI();
        if (resendTimerId) clearInterval(resendTimerId);
        if (resendCooldown > 0) {
          resendTimerId = setInterval(function(){
            resendCooldown--;
            updateResendUI();
            if (resendCooldown <= 0) {
              clearInterval(resendTimerId);
            }
          }, 1000);
        }
      }

      function updateResendUI() {
        $resendTimer.text(resendCooldown);
        $resendBtn.prop('disabled', resendCooldown > 0);
        $resendHint.toggle(resendCooldown > 0);
      }

      function startExpiryCountdown(epochSeconds) {
        expiresAt = parseInt(epochSeconds || 0, 10);
        if (expireTimerId) clearInterval(expireTimerId);
        if (!expiresAt) return;

        function fmt(sec) {
          var m = Math.floor(sec / 60);
          var s = sec % 60;
          return (m < 10 ? '0' + m : m) + ':' + (s < 10 ? '0' + s : s);
        }
        expireTimerId = setInterval(function(){
          var now = Math.floor(Date.now() / 1000);
          var left = Math.max(0, expiresAt - now);
          $otpExpiryText.text(left > 0 ? 'Code expires in ' + fmt(left) : 'Code expired. Redirecting...');
          if (left <= 0) {
            clearInterval(expireTimerId);
            window.location.href = '<?= site_url("admin/login") ?>';
          }
        }, 1000);
      }

      var isSubmitting = false;

      $otpInput.on('input', function(){
        this.value = this.value.replace(/\D+/g, '').slice(0, 6);
        if (this.value.length === 6) {
          if (!isSubmitting) {
            isSubmitting = true;
            $('button[type="submit"]').prop('disabled', true);
            $('#otpForm')[0].submit();
          }
        }
      });

      $('#otpForm').on('submit', function(e){
        if (isSubmitting && !e.isTrigger) {
          // If we are already submitting, and this is a real user event (like hitting Enter)
          e.preventDefault();
          return false;
        }
        isSubmitting = true;
        $('button[type="submit"]').prop('disabled', true);
      });

      $resendBtn.on('click', function(){
        if ($resendBtn.prop('disabled')) return;

        $.ajax({
          type: 'POST',
          url: '<?= site_url("otp/send") ?>',
          dataType: 'json',
          data: {
            csrf_token: $('#csrf_token').val()
          },
          success: function(res) {
            if (res.status === 'success') {
              Swal.fire({ icon: 'success', title: 'OTP resent', text: 'Check your email for the new code.' });
              if (res.resend_after) setResendCooldown(res.resend_after);
              if (res.expires_at)   startExpiryCountdown(res.expires_at);
            } else {
              Swal.fire({ icon: 'error', title: 'Error', text: (res.message || 'Failed to resend OTP.') });
              if (typeof res.resend_after !== 'undefined') setResendCooldown(res.resend_after);
            }
          },
          error: function(xhr) {
            var msg = 'Failed to resend OTP. Please try again later.';
            try {
              var r = JSON.parse(xhr.responseText || '{}');
              if (r.message) msg = r.message;
            } catch(e){}
            Swal.fire({ icon: 'error', title: 'Error', text: msg });
          }
        });
      });

      setResendCooldown(0);

      <?php if (isset($otpData["expires_at"])): ?>
      startExpiryCountdown(<?= $otpData["expires_at"] ?>);
      <?php endif; ?>
    })();
    </script>
  </body>
</html>
