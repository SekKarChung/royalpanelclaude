<div class="col-md-9">

  <?php if( isset($success) && $success == 1 ): ?>
    <div class="alert alert-success">
      <?php echo htmlspecialchars($successText); ?>
    </div>
  <?php endif; ?>
  <?php if( isset($error) && $error == 1 ): ?>
    <div class="alert alert-danger">
      <?php echo htmlspecialchars($errorText); ?>
    </div>
  <?php endif; ?>

  <div class="panel">
    <div class="panel-heading">
      File Upload
    </div>
    <div class="panel-body">
      <form action="<?php echo site_url('admin/appearance/files'); ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)($_SESSION['files_csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
        <div class="form-group">
          <label class="control-label">Image Name (Optional)</label>
          <input type="text" name="image_name" class="form-control" placeholder="Enter image name">
        </div>
        <div class="form-group">
          <label class="control-label">Select Image File (jpeg, jpg, png, gif)</label>
          <input type="file" name="logo" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary">Upload File</button>
      </form>
    </div>
  </div>

  <div class="panel">
    <div class="panel-heading">
      Uploaded Files
    </div>
    <div class="panel-body">
      <?php if (empty($fileList)): ?>
        <p>No files have been uploaded yet.</p>
      <?php else: ?>
        <div class="row">
          <?php foreach($fileList as $file): ?>
            <div class="col-md-3 col-sm-4 col-xs-6">
              <div class="thumbnail">
                <div style="height:150px; display:flex; align-items:center; justify-content:center; overflow:hidden;">
                  <img src="<?php echo $file['link']; ?>" alt="Uploaded file" style="max-height:100%; max-width:100%; object-fit:contain;">
                </div>
                <div class="caption text-center">
                  <?php if(!empty($file['name'])): ?>
                    <p><strong><?php echo htmlspecialchars($file['name']); ?></strong></p>
                  <?php endif; ?>
                  <p><small><?php echo date("Y-m-d H:i", strtotime($file['date'])); ?></small></p>
                  <p>
                    <button class="btn btn-default btn-xs" onclick="copyToClipboard(<?php echo htmlspecialchars(json_encode((string)$file['link']), ENT_QUOTES, 'UTF-8'); ?>, this)">Copy Link</button>
                    <form method="post" action="<?php echo site_url('admin/appearance/files/delete/' . (int)$file['id']); ?>" style="display:inline" onsubmit="return confirm('Are you sure you want to delete this file?');">
                      <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars((string)($_SESSION['files_csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                      <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                    </form>
                  </p>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
function copyToClipboard(text, button) {
  var textarea = document.createElement("textarea");
  textarea.textContent = text;
  textarea.style.position = "fixed";
  document.body.appendChild(textarea);
  textarea.select();
  try {
    document.execCommand("copy");
    button.textContent = 'Copied!';
    setTimeout(function(){ button.textContent = 'Copy Link'; }, 2000);
  } catch (ex) {
    console.warn("Copy to clipboard failed.", ex);
    button.textContent = 'Error';
  } finally {
    document.body.removeChild(textarea);
  }
}
</script>
