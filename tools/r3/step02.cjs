const HIDDEN = `
<input type="hidden" name="_csrf" value="' . htmlspecialchars((string)($_SESSION["news_csrf_token"] ?? ""), ENT_QUOTES, "UTF-8") . '">`;
const FORM_TAIL = `method="post" enctype="multipart/form-data" data-xhr="true">`;
module.exports = [
  { file: 'core/module/admin/ajax_handlers/new_news.php',  find: FORM_TAIL, replace: FORM_TAIL + HIDDEN },
  { file: 'core/module/admin/ajax_handlers/edit_news.php', find: FORM_TAIL, replace: FORM_TAIL + HIDDEN },
  { file: 'core/temp/admin/appearance/news.php', find: `type: "GET",`,
    replace: `type: "POST",
          data: { _csrf: <?php echo json_encode((string)($_SESSION["news_csrf_token"] ?? "")); ?> },` },
  { file: 'core/temp/admin/appearance/news.php', find: `contentType: false,`,
    replace: `contentType: "application/x-www-form-urlencoded; charset=UTF-8",` },
  { file: 'core/temp/admin/appearance/news.php', find: `processData: false`, replace: `processData: true` },
];