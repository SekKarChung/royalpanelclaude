<?php

function admin_controller($controllerName){
  $controllerName = strtolower($controllerName);
  return PATH.'/core/module/admin/'.$controllerName.'.php';
}

function admin_view($viewName){
  $viewName = strtolower($viewName);
  return PATH.'/core/temp/admin/'.$viewName.'.php';
}
function controller($controllerName){
  $controllerName = strtolower($controllerName);
  return PATH.'/core/module/client/'.$controllerName.'.php';
}

function view($viewName){
  $viewName = strtolower($viewName);
  return PATH.'/core/temp/client/'.$viewName;
}

function route($index){
  global $route;
  if( isset($route[$index]) ){
    return $route[$index];
  }else{
    return false;
  }
}

function site_url($url = false) {
    // No argument: return base URL with trailing slash (required for <base href>)
    if ($url === false || $url === null || $url === '') {
        return URL . '/';
    }
    // Only rewrite if $url STARTS WITH 'admin/' (not contains 'admin/' anywhere)
    // strlen('admin/') = 6; substr removes the 'admin/' prefix, preserving the rest
    if (strpos($url, 'admin/') === 0) {
        $rest = substr($url, strlen('admin/'));   // e.g. 'appearance/themes' (no leading slash)
        return URL . '/' . ADMIN_URL . '/' . $rest;
    }
    return URL . '/' . $url;
}
function GetIP(){
  // SECURITY: proxy headers are honoured only when REMOTE_ADDR is a trusted proxy
  // (see royalpanel_is_trusted_proxy() in int/int.php); otherwise REMOTE_ADDR is used.
  if (function_exists('royalpanel_get_client_ip')) {
    return royalpanel_get_client_ip();
  }
  if (isset($_SERVER['REMOTE_ADDR']) && $_SERVER['REMOTE_ADDR'] && strcasecmp($_SERVER['REMOTE_ADDR'], "unknown")) {
    return $_SERVER['REMOTE_ADDR'];
  }
  return "unknown";
}


function themeExtras($which)
{
    global $conn;

    $statement = $conn->prepare(
        "SELECT theme_extras FROM themes WHERE theme_dirname = :dir LIMIT 1"
    );
    $statement->execute(["dir" => THEME]);
    $theme = $statement->fetch(PDO::FETCH_ASSOC);

    $extras = json_decode($theme["theme_extras"] ?? "{}", true);
    if (!is_array($extras)) {
        return ["stylesheets" => [], "scripts" => []];
    }

    $scripts = is_array($extras["scripts"] ?? null)
        ? $extras["scripts"]
        : [];
    $normalizedScripts = [];

    foreach ($scripts as $script) {
        $script = trim((string) $script);
        if ($script === "") {
            continue;
        }

        // header.twig is the single owner of jQuery and Bootstrap.
        if (
            preg_match('~(?:^|/)jquery(?:-\d+(?:\.\d+)*)?(?:\.min)?\.js(?:\?.*)?$~i', $script) ||
            preg_match('~(?:^|/)bootstrap(?:\.bundle)?(?:\.min)?\.js(?:\?.*)?$~i', $script)
        ) {
            continue;
        }

        $isExternal =
            preg_match('~^(?:https?:)?//~i', $script) === 1 ||
            strpos($script, "data:") === 0;

        if (!$isExternal && strpos($script, "js/") === 0) {
            $script = "assets/" . $script;
        }

        $perfectLegacyScripts = [
            "assets/js/panel/azamzing/script.js",
            "assets/js/main.js",
            "assets/js/panel/azamzing/main.js",
        ];

        if (
            THEME === "Perfect" &&
            in_array($script, $perfectLegacyScripts, true)
        ) {
            continue;
        }

        if (!$isExternal && !is_file(PATH . "/" . $script)) {
            continue;
        }

        if (!in_array($script, $normalizedScripts, true)) {
            $normalizedScripts[] = $script;
        }
    }

    $extras["stylesheets"] = is_array($extras["stylesheets"] ?? null)
        ? array_values($extras["stylesheets"])
        : [];
    $extras["scripts"] = array_values($normalizedScripts);

    return $extras;
}

$stylesheet = themeExtras('stylesheets');

function servicePackageType($type){
  switch ($type) {
    case '1':
      return "Default";
    case '2':
      return "Package";
    case '3':
      return "Special comments";
    case '4':
      return "Package comments";
    case '5':
      return "Mentions";
    case '6':
      return "Mentions with hashtags";
    case '7':
      return "Mentions custom list";
    case '8':
      return "Mentions user likers";
    case '9':
      return "Mentions user followers";
    case '10':
      return "Mentions media likers";
    case '11':
      return "Subscriptions";
    case '12':
      return "Subscriptions";
    case '13':
      return "Subscriptions";
    case '14':
      return "Subscriptions";
    case '15':
      return "Subscriptions";
    case '16':
      return "Subscriptions";
    case '17':
      return "Subscriptions";
    case '18':
      return "Subscriptions";
    case '19':
      return "Subscriptions";
    case '':
      return "N/A";
    default:
      return "Subscriptions";
  }
}