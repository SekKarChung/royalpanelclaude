<div class="col-md-8">

<style>
/* Integration icons - make them display consistently at 32x32 */
.settings-emails__row-img {
  width: 40px;           /* keeps the column width consistent */
  min-width: 40px;       /* prevents table from squishing this column */
  text-align: center;
}

.settings-emails__row-img .settings-icon {
  width: 32px;
  height: 32px;
  aspect-ratio: 1 / 1;   /* keeps it square if something overrides */
  object-fit: contain;   /* use 'cover' to crop-fill if preferred */
  object-position: center;
  display: block;        /* avoids baseline gaps */
  margin: 0 auto;
  max-width: none;       /* defeats global img { max-width:100%; } */
  /* optional cosmetics */
  /* border-radius: 6px; background:#fff; */
}

.settings-icon.icon-error {
  opacity: 0.5;
  filter: grayscale(100%);
}

/* Icon preview in modals */
.integration-icon-preview {
  width: 48px;
  height: 48px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #f8f9fa;
  border: 1px solid #dee2e6;
  border-radius: 8px;
  margin-bottom: 16px;
}

.integration-icon-preview img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}

/* Status badge */
.integration-status {
  display: inline-block;
  padding: 4px 8px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
}

.integration-status.active {
  background: #d4edda;
  color: #155724;
}

.integration-status.inactive {
  background: #f8d7da;
  color: #721c24;
}
</style>

<?php if(empty($active) && empty($other)): ?>
   <div class="alert alert-info">
      <i class="fa fa-info-circle"></i> No integrations configured. Install an integration by adding its code to your site.
   </div>
<?php endif; ?>

<?php if($active){ ?>
<!-- Aktif başlangıç -->
   <div class="settings-emails__block">
      <div class="settings-emails__block-title">
      Active (<?php echo count($active); ?>)
      </div>
      <div class="settings-emails__block-body">
         <table>
            <thead>
               <tr>
                  <th></th>
                  <th class="settings-emails__th-name"></th>
                  <th class="settings-emails__th-actions"></th>
               </tr>
            </thead>
            <tbody>
        <!-- foreach başlangıç -->
        <?php foreach ($active as $int) { ?>
          <tr class="settings-emails__row">
            <td class="settings-emails__row-img">
              <img
                class="settings-icon"
                src="<?=htmlspecialchars($int['icon_url'] ?? '', ENT_QUOTES, 'UTF-8')?>"
                alt="<?=htmlspecialchars($int['name'] ?? 'Integration', ENT_QUOTES, 'UTF-8')?>"
                width="32"
                height="32"
                loading="lazy"
                decoding="async"
                onerror="this.onerror=null; this.src='data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27%23999%27%3E%3Crect width=%2724%27 height=%2724%27/%3E%3Ctext x=%2712%27 y=%2716%27 text-anchor=%27middle%27 font-size=%2712%27 fill=%27white%27%3E?%3C/text%3E%3C/svg%3E'; this.classList.add('icon-error');">
            </td>
            <td>
              <div class="settings-emails__row-name"><?=$int['name']?></div>
              <div class="settings-emails__row-description"><?=$int['description']?></div>
            </td>
            <td class="settings-emails__td-actions">
              <?php if ($int["id"] == 13) { ?>
                <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#modalDiv" data-action="edit_google">Edit</button>
              <?php } elseif ($int["id"] == 14) { ?>
                <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#modalDiv" data-action="edit_seo">Edit</button>
              <?php } elseif ($int["id"] == 32) { ?>
                <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#modalDiv" data-action="edit_code" data-id="<?=$int['id']?>">Edit</button>
              <?php } elseif ($int["id"] == 33) { ?>
                <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#modalDiv" data-action="edit_code" data-id="<?=$int['id']?>">Edit</button>
              <?php } else { ?>
                <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#modalDiv" data-action="edit_code" data-id="<?=$int['id']?>">Edit</button>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
            <!-- foreach bitiş -->
            </tbody>
         </table>
      </div>
    </div>
<!-- Aktif bitiş -->
              <?php } ?>

<?php if($other){ ?>
<!-- Pasif başlangıç -->
<div class="settings-emails__block">
      <div class="settings-emails__block-title">
      Other (<?php echo count($other); ?>)
      </div>
      <div class="settings-emails__block-body">
         <table>
            <thead>
               <tr>
                  <th></th>
                  <th class="settings-emails__th-name"></th>
                  <th class="settings-emails__th-actions"></th>
               </tr>
            </thead>
            <tbody>
            <!-- foreach başlangıç -->
        <?php foreach ($other as $int) { ?>
          <tr class="settings-emails__row settings-emails__row-disable">
            <td class="settings-emails__row-img">
              <img
                class="settings-icon"
                src="<?=htmlspecialchars($int['icon_url'] ?? '', ENT_QUOTES, 'UTF-8')?>"
                alt="<?=htmlspecialchars($int['name'] ?? 'Integration', ENT_QUOTES, 'UTF-8')?>"
                width="32"
                height="32"
                loading="lazy"
                decoding="async"
                onerror="this.onerror=null; this.src='data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 24 24%27 fill=%27%23999%27%3E%3Crect width=%2724%27 height=%2724%27/%3E%3Ctext x=%2712%27 y=%2716%27 text-anchor=%27middle%27 font-size=%2712%27 fill=%27white%27%3E?%3C/text%3E%3C/svg%3E'; this.classList.add('icon-error');">
            </td>
            <td>
              <div class="settings-emails__row-name"><?=$int['name']?></div>
              <div class="settings-emails__row-description"><?=$int['description']?></div>
            </td>
            <td class="settings-emails__td-actions">
              <form method="post" action="/admin/settings/integrations/enabled/<?=(int)$int['id']?>" style="display:inline">
                <input type="hidden" name="csrf_token" value="<?=htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8')?>">
                <button type="submit" class="btn btn-xs btn-default activate-integration">Activate</button>
              </form>
            </td>
          </tr>
        <?php } ?>
            <!-- foreach bitiş -->
            </tbody>
         </table>
      </div>
    </div>
<!-- Pasif bitiş -->
<?php } ?>


   </div>