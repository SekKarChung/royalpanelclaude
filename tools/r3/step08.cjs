const esc = (expr) => `htmlspecialchars((string)${expr}, ENT_QUOTES, 'UTF-8')`;
module.exports = [
  { file: 'core/temp/admin/settings/general.php', find: `value="<?=$settings["notifications_message"]?>"`,  replace: `value="<?=${esc('$settings["notifications_message"]')}?>"` },
  { file: 'core/temp/admin/settings/general.php', find: `value="<?=$settings["notifications_url"]?>"`,      replace: `value="<?=${esc('$settings["notifications_url"]')}?>"` },
  { file: 'core/temp/admin/settings/general.php', find: `value="<?=$settings["notifications_url_text"]?>"`, replace: `value="<?=${esc('$settings["notifications_url_text"]')}?>"` },
  { file: 'core/temp/admin/login.php', find: `<title><?= $settings["site_name"] ?></title>`, replace: `<title><?= ${esc('$settings["site_name"]')} ?></title>` },
];