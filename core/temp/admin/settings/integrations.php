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
</style>

<?php if($active){ ?>
<!-- Aktif başlangıç -->
   <div class="settings-emails__block">
      <div class="settings-emails__block-title">
      Active 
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
                src="<?=$int['icon_url']?>"
                alt="<?=$int['name']?>"
                width="32"
                height="32"
                loading="lazy"
                decoding="async">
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
      Other 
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
                src="<?=$int['icon_url']?>"
                alt="<?=$int['name']?>"
                width="32"
                height="32"
                loading="lazy"
                decoding="async">
            </td>
            <td>
              <div class="settings-emails__row-name"><?=$int['name']?></div>
              <div class="settings-emails__row-description"><?=$int['description']?></div>
            </td>
            <td class="settings-emails__td-actions">
              <a class="btn btn-xs btn-default activate-integration" href="/admin/settings/integrations/enabled/<?=$int['id']?>">
                Activate
              </a>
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