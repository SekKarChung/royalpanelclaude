const TOKEN = `<?php echo htmlspecialchars((string)($_SESSION['files_csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>`;
module.exports = [
  {
    file: 'core/temp/admin/appearance/files.php',
    find: `<form action="<?php echo site_url('admin/appearance/files'); ?>" method="post" enctype="multipart/form-data">`,
    replace: `<form action="<?php echo site_url('admin/appearance/files'); ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="${TOKEN}">`,
  },
  {
    file: 'core/temp/admin/appearance/files.php',
    find: `<a href="<?php echo site_url('admin/appearance/files/delete/'.$file['id']); ?>" class="btn btn-danger btn-xs" onclick="return confirm('Are you sure you want to delete this file?');">Delete</a>`,
    replace: `<form method="post" action="<?php echo site_url('admin/appearance/files/delete/' . (int)$file['id']); ?>" style="display:inline" onsubmit="return confirm('Are you sure you want to delete this file?');">
                      <input type="hidden" name="_csrf" value="${TOKEN}">
                      <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                    </form>`,
  },
  {
    file: 'core/temp/admin/appearance/files.php',
    find: `onclick="copyToClipboard('<?php echo $file['link']; ?>', this)"`,
    replace: `onclick="copyToClipboard(<?php echo htmlspecialchars(json_encode((string)$file['link']), ENT_QUOTES, 'UTF-8'); ?>, this)"`,
  },
];