<!DOCTYPE html>
<html lang="tr">
  <head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars((string)$settings["site_name"], ENT_QUOTES, 'UTF-8') ?></title>
    <link href="<?= URL ?>/assets/css/admin/custom.css" rel="stylesheet">
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/css/bootstrap.min.css">
    <!-- The Font Awesome kit answered its own asset fetch with a failure and the
         Font Awesome 4.7 sheet above already covers every class used on this page. -->
  </head>
  <body style="padding-top: 40px;">
    <div class="container">
      <div class="container container-fluid" role="main">
        <div class="col-sm-offset-4 col-sm-4 m-t">
          <?php if ($success): ?>
            <div class="alert alert-success">
              <i class="fa fa-check-circle"></i> <?php echo htmlspecialchars(
                  $successText,
                  ENT_QUOTES,
                  "UTF-8",
              ); ?>
            </div>
          <?php endif; ?>
          <?php if ($error): ?>
            <div class="alert alert-danger">
              <i class="fa fa-exclamation-circle"></i> <?php echo htmlspecialchars(
                  $errorText,
                  ENT_QUOTES,
                  "UTF-8",
              ); ?>
            </div>
          <?php endif; ?>
          <div class="panel panel-default">
            <div class="panel-heading">
              <h3 class="panel-title"><i class="fa fa-lock"></i> Administrator Login</h3>
            </div>
            <div class="panel-body">
              <form id="loginForm" action="" method="post" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(
                    $_SESSION["login_csrf_token"] ?? "",
                    ENT_QUOTES,
                    "UTF-8",
                ); ?>">

                <div class="form-group">
                  <label for="username" class="control-label">
                    <i class="fa fa-user"></i> Username or Email
                  </label>
                  <div class="input-group">
                    <span class="input-group-addon"><i class="fa fa-user"></i></span>
                    <input class="form-control" name="username" id="username" type="text"
                           maxlength="300" placeholder="Enter your username"
                           value="<?php echo htmlspecialchars(
                               $_POST["username"] ?? "",
                               ENT_QUOTES,
                               "UTF-8",
                           ); ?>"
                           required autofocus>
                  </div>
                  <p class="help-block">Enter your administrator username</p>
                </div>

                <div class="form-group">
                  <label for="password" class="control-label">
                    <i class="fa fa-key"></i> Password
                  </label>
                  <div class="input-group">
                    <span class="input-group-addon"><i class="fa fa-key"></i></span>
                    <input class="form-control" name="password" id="password" type="password"
                           maxlength="300" placeholder="Enter your password"
                           required>
                  </div>
                  <p class="help-block">Enter your administrator password</p>
                </div>

                <?php if (
                    ($settings["recaptcha"] ?? 1) == 2 &&
                    !empty($settings["recaptcha_key"])
                ): ?>
                  <div class="form-group">
                    <label class="control-label">
                      <i class="fa fa-shield"></i> Security Verification
                    </label>
                    <div class="g-recaptcha" data-sitekey="<?php echo htmlspecialchars(
                        $settings["recaptcha_key"],
                        ENT_QUOTES,
                        "UTF-8",
                    ); ?>"></div>
                    <p class="help-block">Please verify you are not a robot</p>
                  </div>
                <?php endif; ?>

                <div class="form-group">
                  <div class="checkbox">
                    <label>
                      <input type="checkbox" name="remember" value="1" <?php echo isset(
                          $_POST["remember"],
                      ) && $_POST["remember"] == 1
                          ? "checked"
                          : ""; ?>>
                      <i class="fa fa-remember"></i> Remember me for 7 days
                    </label>
                  </div>
                </div>

                <div class="form-group">
                  <button type="submit" name="login" class="btn btn-primary btn-block">
                    <i class="fa fa-sign-in"></i> Sign In
                  </button>
                </div>

                <div class="text-center">
                  <p class="text-muted">
                    <small>
                      <i class="fa fa-info-circle"></i> For security reasons, please log out after your session.
                    </small>
                  </p>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>

    <?php if (($settings["recaptcha"] ?? 1) == 2 && !empty($settings["recaptcha_key"])): ?>
      <script src='https://www.google.com/recaptcha/api.js?hl=en'></script>
    <?php endif; ?>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
    $(document).ready(function() {
      // Auto-focus username field
      $('#username').focus();

      // Form submission handling
      $('#loginForm').on('submit', function() {
        var submitBtn = $(this).find('button[type="submit"]');
        submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Signing In...');
      });

      // Show/hide password toggle (optional enhancement)
      var togglePassword = '<span class="input-group-btn"><button class="btn btn-default" type="button" id="togglePassword"><i class="fa fa-eye"></i></button></span>';
      $('#password').parent().append(togglePassword);

      $('#togglePassword').on('click', function() {
        var passwordField = $('#password');
        var type = passwordField.attr('type') === 'password' ? 'text' : 'password';
        passwordField.attr('type', type);
        $(this).find('i').toggleClass('fa-eye fa-eye-slash');
      });
    });
    </script>
  </body>
</html>
