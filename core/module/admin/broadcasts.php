<?php

  if( (empty($user["access"]["broadcasts"]) || !$user["access"]["broadcasts"]) && empty($user["access"]["admins"]) ):
    header("Location:".site_url("admin"));
    exit();
  endif;

  require_once __DIR__ . '/../../lib/broadcast_helpers.php';

  $action = route(2);
  if (!$action || is_numeric($action)) {
      $action = '';
  }

  // Generate CSRF token if not exists
  if (!isset($_SESSION["csrf_token"])) {
      $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
  }

  $broadcastRedirect = static function (string $path = 'admin/broadcasts'): void {
      header("Location:" . site_url($path));
      exit();
  };

  $broadcastCsrfOk = static function (): bool {
      return isset($_POST["csrf_token"], $_SESSION["csrf_token"])
          && is_string($_POST["csrf_token"])
          && hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"]);
  };

  $broadcastLoadPages = static function () use ($conn): array {
      $stmt = $conn->prepare("SELECT page_get, page_name FROM pages ORDER BY page_name ASC");
      $stmt->execute();
      return $stmt->fetchAll(PDO::FETCH_ASSOC);
  };

  $broadcastFind = static function (int $id) use ($conn): ?array {
      if ($id <= 0) {
          return null;
      }
      $stmt = $conn->prepare("SELECT * FROM notifications_popup WHERE id = :id LIMIT 1");
      $stmt->execute(["id" => $id]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);
      return $row ?: null;
  };

  // Any state-changing action must be a POST with a valid token.
  $mutating = ['new', 'delete', 'toggle', 'duplicate', 'reset-stats', 'bulk'];
  if (in_array($action, $mutating, true) || ($action === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST')) {
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
          $broadcastRedirect();
      }
      if (!$broadcastCsrfOk()) {
          broadcast_flash('error', 'Your session token expired. Please try again.');
          $broadcastRedirect();
      }
  }

  if ($action === ''):

    $notifications = $conn->prepare("SELECT * FROM notifications_popup ORDER BY id DESC");
    $notifications->execute();
    $notifications = $notifications->fetchAll(PDO::FETCH_ASSOC);
    $pageNames = [];
    foreach ($broadcastLoadPages() as $pageRow) {
        $pageNames[(string) $pageRow['page_get']] = (string) $pageRow['page_name'];
    }
    $broadcastFlash = broadcast_take_flash();

    require admin_view('broadcasts');

  elseif ($action === 'create'):

    $pages = $broadcastLoadPages();
    $broadcastFlash = broadcast_take_flash();
    $broadcastOld = $_SESSION['broadcast_old_input'] ?? null;
    unset($_SESSION['broadcast_old_input']);
    require admin_view('createbroadcasts');

  elseif ($action === 'new'):

    $pages = $broadcastLoadPages();
    [$data, $errors] = broadcast_collect_input($_POST, array_map('strval', array_column($pages, 'page_get')));
    if ($errors) {
        $_SESSION['broadcast_old_input'] = $data;
        broadcast_flash('error', implode(' ', $errors));
        $broadcastRedirect('admin/broadcasts/create');
    }

    $sql = "INSERT INTO notifications_popup (title, description, action_link, action_text, expiry_date, isAllUser, isAllPage, allPages, icon, priority, start_date, display_duration, position, animation, sound_alert, backdrop_style, status)
            VALUES (:title, :description, :action_link, :action_text, :expiry_date, :isAllUser, :isAllPage, :allPages, :icon, :priority, :start_date, :display_duration, :position, :animation, :sound_alert, :backdrop_style, :status)";
    try {
        $conn->prepare($sql)->execute($data);
        broadcast_flash('success', $data['status'] === '1' ? 'Broadcast "' . $data['title'] . '" published.' : 'Broadcast "' . $data['title'] . '" saved as a draft.');
    } catch (Throwable $e) {
        error_log('Broadcast create failed: ' . $e->getMessage());
        $_SESSION['broadcast_old_input'] = $data;
        broadcast_flash('error', 'The broadcast could not be saved. Please try again.');
        $broadcastRedirect('admin/broadcasts/create');
    }
    $broadcastRedirect();

  elseif ($action === 'edit'):

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nId = (int) ($_POST['id'] ?? 0);
        if (!$broadcastFind($nId)) {
            broadcast_flash('error', 'That broadcast no longer exists.');
            $broadcastRedirect();
        }
        $pages = $broadcastLoadPages();
        [$data, $errors] = broadcast_collect_input($_POST, array_map('strval', array_column($pages, 'page_get')));
        if ($errors) {
            $_SESSION['broadcast_old_input'] = $data + ['id' => $nId];
            broadcast_flash('error', implode(' ', $errors));
            $broadcastRedirect('admin/broadcasts/edit/' . $nId);
        }
        $data['id'] = $nId;
        try {
            $conn->prepare("UPDATE notifications_popup SET title=:title, description=:description, isAllPage=:isAllPage, allPages=:allPages, action_link=:action_link, action_text=:action_text, expiry_date=:expiry_date, isAllUser=:isAllUser, status=:status, icon=:icon, priority=:priority, start_date=:start_date, display_duration=:display_duration, position=:position, animation=:animation, sound_alert=:sound_alert, backdrop_style=:backdrop_style WHERE id=:id")
                 ->execute($data);
            broadcast_flash('success', 'Broadcast "' . $data['title'] . '" updated.');
        } catch (Throwable $e) {
            error_log('Broadcast update failed: ' . $e->getMessage());
            broadcast_flash('error', 'The broadcast could not be updated. Please try again.');
            $broadcastRedirect('admin/broadcasts/edit/' . $nId);
        }
        $broadcastRedirect();
    }

    $nId = (int) route(3);
    $notifData = $broadcastFind($nId);
    if (!$notifData) {
        broadcast_flash('error', 'Broadcast #' . $nId . ' was not found.');
        $broadcastRedirect();
    }
    // After a failed save, show what the admin typed instead of the stored row.
    $old = $_SESSION['broadcast_old_input'] ?? null;
    unset($_SESSION['broadcast_old_input']);
    if (is_array($old) && (int) ($old['id'] ?? 0) === $nId) {
        $notifData = array_merge($notifData, $old);
    }
    $pages = $broadcastLoadPages();
    $broadcastFlash = broadcast_take_flash();
    require admin_view('editbroadcasts');

  elseif ($action === 'delete'):

    $id = (int) ($_POST['notification_id'] ?? 0);
    $delete = $conn->prepare("DELETE FROM notifications_popup WHERE id = :id");
    $delete->execute(["id" => $id]);
    broadcast_flash($delete->rowCount() > 0 ? 'success' : 'error', $delete->rowCount() > 0 ? 'Broadcast #' . $id . ' deleted.' : 'Broadcast #' . $id . ' was not found.');
    $broadcastRedirect();

  elseif ($action === 'toggle'):

    $id = (int) ($_POST['notification_id'] ?? 0);
    $row = $broadcastFind($id);
    if (!$row) {
        broadcast_flash('error', 'Broadcast #' . $id . ' was not found.');
        $broadcastRedirect();
    }
    $newStatus = ((string) $row['status'] === '1') ? '0' : '1';
    if ($newStatus === '1' && (string) $row['expiry_date'] < date('Y-m-d')) {
        broadcast_flash('error', 'Broadcast #' . $id . ' has expired. Edit it and choose a new expiry date before activating it.');
        $broadcastRedirect();
    }
    $conn->prepare("UPDATE notifications_popup SET status = :status WHERE id = :id")->execute(['status' => $newStatus, 'id' => $id]);
    broadcast_flash('success', 'Broadcast "' . $row['title'] . '" ' . ($newStatus === '1' ? 'activated.' : 'paused.'));
    $broadcastRedirect();

  elseif ($action === 'duplicate'):

    $id = (int) ($_POST['notification_id'] ?? 0);
    $row = $broadcastFind($id);
    if (!$row) {
        broadcast_flash('error', 'Broadcast #' . $id . ' was not found.');
        $broadcastRedirect();
    }
    $copyTitle = mb_substr('Copy of ' . $row['title'], 0, BROADCAST_TITLE_MAX);
    $expiry = (string) $row['expiry_date'] < date('Y-m-d') ? date('Y-m-d', strtotime('+7 days')) : $row['expiry_date'];
    $conn->prepare("INSERT INTO notifications_popup (title, description, action_link, action_text, expiry_date, isAllUser, isAllPage, allPages, icon, priority, start_date, display_duration, position, animation, sound_alert, backdrop_style, status)
                    VALUES (:title, :description, :action_link, :action_text, :expiry_date, :isAllUser, :isAllPage, :allPages, :icon, :priority, NULL, :display_duration, :position, :animation, :sound_alert, :backdrop_style, '0')")
         ->execute([
             'title' => $copyTitle, 'description' => $row['description'], 'action_link' => $row['action_link'],
             'action_text' => $row['action_text'], 'expiry_date' => $expiry, 'isAllUser' => $row['isAllUser'],
             'isAllPage' => $row['isAllPage'], 'allPages' => $row['allPages'], 'icon' => $row['icon'],
             'priority' => $row['priority'] ?? 'normal', 'display_duration' => (int) ($row['display_duration'] ?? 0),
             'position' => $row['position'] ?? 'center', 'animation' => $row['animation'] ?? 'fade',
             'sound_alert' => (int) ($row['sound_alert'] ?? 0), 'backdrop_style' => $row['backdrop_style'] ?? 'dimmed',
         ]);
    $newId = (int) $conn->lastInsertId();
    broadcast_flash('success', 'Duplicated as a draft. Review it and publish when ready.');
    $broadcastRedirect($newId > 0 ? 'admin/broadcasts/edit/' . $newId : 'admin/broadcasts');

  elseif ($action === 'reset-stats'):

    $id = (int) ($_POST['notification_id'] ?? 0);
    $stmt = $conn->prepare("UPDATE notifications_popup SET view_count = 0, click_count = 0, dismiss_count = 0 WHERE id = :id");
    $stmt->execute(['id' => $id]);
    broadcast_flash('success', 'Statistics for broadcast #' . $id . ' were reset.');
    $broadcastRedirect();

  elseif ($action === 'bulk'):

    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn (int $v): bool => $v > 0)));
    $op = (string) ($_POST['bulk_action'] ?? '');
    if (!$ids || !in_array($op, ['activate', 'deactivate', 'delete'], true)) {
        broadcast_flash('error', 'Select at least one broadcast and an action.');
        $broadcastRedirect();
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    if ($op === 'delete') {
        $stmt = $conn->prepare("DELETE FROM notifications_popup WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        broadcast_flash('success', $stmt->rowCount() . ' broadcast(s) deleted.');
    } elseif ($op === 'activate') {
        // Expired rows cannot go live, so they are skipped.
        $stmt = $conn->prepare("UPDATE notifications_popup SET status = '1' WHERE id IN ($placeholders) AND expiry_date >= ?");
        $stmt->execute(array_merge($ids, [date('Y-m-d')]));
        $skipped = count($ids) - $stmt->rowCount();
        broadcast_flash('success', $stmt->rowCount() . ' broadcast(s) activated.' . ($skipped > 0 ? ' ' . $skipped . ' skipped (already active or expired).' : ''));
    } else {
        $stmt = $conn->prepare("UPDATE notifications_popup SET status = '0' WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        broadcast_flash('success', $stmt->rowCount() . ' broadcast(s) paused.');
    }
    $broadcastRedirect();

  else:

    $broadcastRedirect();

  endif;
