<style>
  .dd-row{display:flex;align-items:center;gap:10px;padding:8px 0}
  .dd-row .drag-handle{cursor:move;color:#a0aec0;font-size:16px;padding:0 8px;transition:color .2s}
  .dd-row:hover .drag-handle{color:#2d3748}
  .dd-row .dd-handle-text{flex:1;font-weight:500}
  .dd-list{list-style:none;padding:0;margin:0}
  .dd-item{background-color:#fff;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:8px;padding:0 15px;transition:background-color .2s,box-shadow .2s}
  .dd-item:hover{background-color:#f7fafc}
  .ui-sortable-helper{box-shadow:0 5px 15px rgba(0,0,0,.15);border:1px solid #d2d6dc}
  .ui-sortable-placeholder{height:54px;margin-bottom:8px;background-color:#edf2f7;border:2px dashed #cbd5e0;border-radius:6px}
  .settings-menu__action{display:flex;align-items:center;gap:8px}
  .settings-menu__action .fa-magic{color:#805ad5}
  /* Toggle — robust knob centering + bigger hit area */
  .toggle-switch {
    position: relative;
    display: inline-block;
    width: 50px;
    height: 24px;
    vertical-align: middle;
  }

  /* Make the whole switch clickable and focusable */
  .toggle-switch input{
    position: absolute;
    inset: 0;         /* expands to fill the switch */
    margin: 0;
    opacity: 0;       /* visually hidden but still interactive */
  }

  /* Track */
  .toggle-switch label{
    position: absolute;
    inset: 0;
    cursor: pointer;
    background-color: #ccc;
    border-radius: 9999px;
    transition: background-color .25s ease, box-shadow .25s ease;
    overflow: hidden;           /* keeps the knob clipped inside the track */
    box-sizing: border-box;
  }

  /* Knob (centered vertically, no reliance on bottom:) */
  .toggle-switch label:before{
    content: "";
    position: absolute;
    width: 16px;
    height: 16px;
    left: 4px;                  /* start padding */
    top: 50%;                   /* vertical center */
    transform: translateY(-50%);/* vertical center */
    background-color: #fff;
    border-radius: 50%;
    box-shadow: 0 1px 3px rgba(0,0,0,.25);
    transition: transform .25s ease;
  }

  /* On */
  .toggle-switch input:checked + label{
    background-color: #2196F3;
  }

  .toggle-switch input:checked + label:before{
    /* 50px track width - (left/right padding 8px) = 42px travel zone
       42px - knob 16px = 26px horizontal travel */
    transform: translate(26px, -50%);
  }

  /* Nice keyboard focus ring */
  .toggle-switch input:focus + label{
    box-shadow: 0 0 0 3px rgba(33,150,243,.25);
  }
</style>

<?php if( !route(4) ): ?>

<div class="col-md-12">
<a href="/admin/settings/modules" class="details_backButton btn btn-link"><span>‹</span> Back</a>

                      <?php if( $success ): ?>
          <div class="alert alert-success "><?php echo htmlspecialchars($successText ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
           <?php if( $error ): ?>
          <div class="alert alert-danger "><?php echo htmlspecialchars($errorText ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
            <div class="panel panel-default">
                <div class="panel-body">
                    <div class="row settings-menu__row">
                        <div class="col-md-3">
                            <div class="settings-menu__title">Titles</div>
                            <div class="settings-menu__description">Support request options.</div>
                        </div>
                        <div class="col-md-9">
                            <div class="dd">
                                <ol class="dd-list ui-sortable" id="subject-sortable-list">
                                       <?php foreach($subjectList as $subject): ?>
                                        <li class="dd-item ui-sortable-handle" data-id="<?php echo (int)$subject['subject_id']; ?>">
                                            <div class="dd-row">
                                                <span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span>
                                                <div class="dd-handle-text"><?php echo htmlspecialchars($subject["subject"]) ?></div>
                                                <div class="settings-menu__action">
                                                    <?php if($subject["auto_reply"] == 1):
                                                    echo'<i class="fas fa-magic"></i> ';
                                                    endif; ?>
                                                    <a href="<?php echo site_url('admin/settings/subject/edit/'.$subject["subject_id"].'') ?>" class="btn btn-default btn-xs edit-modal-menu">Edit</a>
                                                </div>
                                            </div>
                                        </li>
                                        <?php endforeach; ?>
                                </ol>
                                <button type="button" id="saveOrderBtn" class="btn btn-primary" style="margin-top:10px;">Save Order</button>
                                <div id="saveOrderMsg" style="margin-top:10px; display:none;"></div>
                            </div>
                            <a href="javascript:;" onclick="showMe('gizlebeni');" class="btn btn-default m-b add-modal-menu">Create New Title</a>
                        </div>
                    </div>

                </div>
            </div>


         <div class="panel panel-default" id="gizlebeni" style="display: none;">
    <div class="panel-body">

         <form action="<?php echo site_url('admin/settings/subject') ?>" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">

                     <div class="form-group relative">

          <label for="" class="control-label">Support Title <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The title/category name for support tickets. Users select this when creating a new support request"></span></label>
          <input type="text" class="form-control" name="subject">
        </div>

<div class="form-group">
               <label class="control-label">Auto Answer <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Automatically send a reply when a ticket is created under this subject. You can add multiple auto-replies and one will be randomly selected"></span></label>
<div class="toggle-switch">
  <input type="checkbox" id="auto_reply_toggle_create" class="auto_reply_toggle" data-target="autoReplyMessageBlock_create" name="auto_reply" value="1">
  <label for="auto_reply_toggle_create"></label>
</div>
</div>

            <div id="autoReplyMessageBlock_create">
              <div class="form-group">
                 <label class="control-label">Message to Auto Reply <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The message(s) automatically sent when a new ticket is created under this subject. One reply is randomly selected. Use variables like {username}, {ticket_id}, {subject}, {date}"></span></label>
                 <div id="autoReplyContainer_create">
                   <div class="auto-reply-row">
                     <textarea class="form-control auto-reply-input" rows="3" name="content[]" placeholder="Write an auto-reply... You can use variables like {username}, {ticket_id}, {subject}, {date}"></textarea>
                     <button type="button" class="btn btn-link text-danger remove-auto-reply" style="display:none;">Remove</button>
                   </div>
                 </div>
                 <button type="button" class="btn btn-default" id="addAutoReply_create">Add another auto-reply</button>
                 <p style="margin-top:8px;">One auto-reply will be randomly selected. Available variables: {username}, {ticket_id}, {subject}, {date}</p>
              </div>
            </div>

            <div class="form-group">
               <label class="control-label">Active <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable this support subject. Inactive subjects are hidden from users"></span></label>
<select class="form-control" name="is_active">
    <option value="1" selected>Yes</option>
    <option value="0">No</option>
</select>            </div>

           <p>Automatic reply when a new support request is created under this topic.</p>
            <hr>

            <button type="submit" class="btn btn-primary">Create</button>
         </form>

</div> </div>



</div>

<script type="text/javascript">
function showMe(blockId) {
     if ( document.getElementById(blockId).style.display == 'none' ) {
          document.getElementById(blockId).style.display = ''; }
else if ( document.getElementById(blockId).style.display == '' ) {
          document.getElementById(blockId).style.display = 'none'; }
}
// Drag & drop ordering and save
document.addEventListener('DOMContentLoaded', function(){
  var list = document.getElementById('subject-sortable-list');
  if (list && window.jQuery && typeof jQuery.fn.sortable === 'function') {
    jQuery(list).sortable({
      handle: '.drag-handle',
      placeholder: 'dd-placeholder'
    });
  }
  var btn = document.getElementById('saveOrderBtn');
  if (btn) {
    btn.addEventListener('click', function(){
      var ids = [];
      var items = document.querySelectorAll('#subject-sortable-list .dd-item');
      for (var i=0;i<items.length;i++){ ids.push(items[i].getAttribute('data-id')); }
      var csrfToken = document.querySelector('input[name="csrf_token"]') ? document.querySelector('input[name="csrf_token"]').value : '';
      fetch('<?php echo site_url('admin/settings/subject/save_order'); ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-CSRF-TOKEN': csrfToken
        },
        body: 'order=' + encodeURIComponent(JSON.stringify(ids))
      }).then(function(r){ return r.json(); }).then(function(data){
        var msg = document.getElementById('saveOrderMsg');
        if (!msg) return;
        msg.style.display='block';
        msg.className = data.success ? 'text-success' : 'text-danger';
        msg.textContent = data.message || (data.success ? 'Saved' : 'Failed');
        setTimeout(function(){ msg.style.display='none'; }, 3000);
      }).catch(function(){
        var msg = document.getElementById('saveOrderMsg');
        if (!msg) return; msg.style.display='block'; msg.className='text-danger'; msg.textContent='Request failed';
        setTimeout(function(){ msg.style.display='none'; }, 3000);
      });
    });
  }

  // Multiple auto-reply UI (create)
  function bindAutoReply(containerId, addBtnId){
    var container = document.getElementById(containerId);
    if (!container) return;
    container.addEventListener('click', function(e){
      if (e.target && e.target.classList.contains('remove-auto-reply')){
        var row = e.target.closest('.auto-reply-row');
        if (row) { row.parentNode.removeChild(row); }
        var remaining = container.querySelectorAll('.auto-reply-row').length;
        if (remaining <= 1) {
          var btns = container.querySelectorAll('.remove-auto-reply');
          for (var i=0;i<btns.length;i++){ btns[i].style.display='none'; }
        }
      }
    });
    var addBtn = document.getElementById(addBtnId);
    if (addBtn) {
      addBtn.addEventListener('click', function(){
        var row = document.createElement('div');
        row.className = 'auto-reply-row';
        row.innerHTML = '<textarea class="form-control auto-reply-input" rows="3" name="content[]" placeholder="Write an auto-reply... You can use variables like {username}, {ticket_id}, {subject}, {date}"></textarea>'+
                        '<button type="button" class="btn btn-link text-danger remove-auto-reply">Remove</button>';
        container.appendChild(row);
        var btns = container.querySelectorAll('.remove-auto-reply');
        for (var i=0;i<btns.length;i++){ btns[i].style.display=''; }
      });
    }
  }
  bindAutoReply('autoReplyContainer_create','addAutoReply_create');

  function setupAutoReplyToggle() {
    document.querySelectorAll('.auto_reply_toggle').forEach(function(toggle) {
        var targetId = toggle.getAttribute('data-target');
        var targetBlock = document.getElementById(targetId);
        if (!targetBlock) return;
        function updateVisibility() {
            if (toggle.checked) {
                targetBlock.style.display = '';
            } else {
                targetBlock.style.display = 'none';
            }
        }
        toggle.addEventListener('change', updateVisibility);
        updateVisibility(); // Initial state
    });
  }
  setupAutoReplyToggle();

});
</script>


<?php elseif( route(3) == "edit" ): ?>
<div class="col-md-12">
    <a href="/admin/settings/modules" class="details_backButton btn btn-link"><span>‹</span> Back</a>

            <?php if( $success ): ?>
          <div class="alert alert-success "><?php echo htmlspecialchars($successText ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
           <?php if( $error ): ?>
          <div class="alert alert-danger "><?php echo htmlspecialchars($errorText ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>


         <div class="panel panel-default">
    <div class="panel-body">

         <form action="<?php echo site_url('admin/settings/subject/edit/'.route(4)) ?>" method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">

                     <div class="form-group relative">

          <label for="" class="control-label">Support Title <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Edit the title/category name for this support ticket subject"></span></label>
          <input type="text" class="form-control" name="subject" value="<?php echo isset($post["subject"]) ? htmlspecialchars($post["subject"]) : ''; ?>">
        </div>

<div class="form-group">
               <label class="control-label">Auto Answer <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Automatically send a reply when a ticket is created under this subject. Multiple auto-replies are randomly selected"></span></label>
<div class="toggle-switch">
  <input type="checkbox" id="auto_reply_toggle_edit" class="auto_reply_toggle" data-target="autoReplyMessageBlock_edit" name="auto_reply" value="1" <?=(isset($post["auto_reply"]) && $post["auto_reply"] == 1 ? 'checked' : '')?>>
  <label for="auto_reply_toggle_edit"></label>
</div>
</div>

            <div id="autoReplyMessageBlock_edit">
              <div class="form-group">
                 <label class="control-label">Message to Auto Reply <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="The message(s) automatically sent when a ticket is created. One reply is randomly selected. Use variables like {username}, {ticket_id}, {subject}, {date}"></span></label>
                 <?php
                   $contentValues = [];
                   if (isset($post["content"]) && $post["content"] !== "") {
                      $decoded = json_decode($post["content"], true);
                      if (is_array($decoded)) { $contentValues = $decoded; } else { $contentValues = [$post["content"]]; }
                   }
                   if (empty($contentValues)) { $contentValues = [""]; }
                 ?>
                 <div id="autoReplyContainer_edit">
                   <?php foreach($contentValues as $idx => $val): ?>
                   <div class="auto-reply-row">
                     <textarea class="form-control auto-reply-input" rows="3" name="content[]" placeholder="Write an auto-reply... You can use variables like {username}, {ticket_id}, {subject}, {date}"><?=htmlspecialchars($val)?></textarea>
                     <button type="button" class="btn btn-link text-danger remove-auto-reply" <?=(count($contentValues)>1?"":"style=\"display:none;\"")?>>Remove</button>
                   </div>
                   <?php endforeach; ?>
                 </div>
                 <button type="button" class="btn btn-default" id="addAutoReply_edit">Add another auto-reply</button>
                 <p style="margin-top:8px;">One auto-reply will be randomly selected. Available variables: {username}, {ticket_id}, {subject}, {date}</p>
              </div>
            </div>

            <div class="form-group">
               <label class="control-label">Active <span class="fa fa-info-circle" data-toggle="tooltip" data-placement="top" title="Enable or disable this support ticket subject. Inactive subjects are hidden from users"></span></label>
<select class="form-control" name="is_active">
    <option value="1" <?php echo (isset($post["is_active"]) ? ($post["is_active"] == 1 ? 'selected' : '') : 'selected'); ?>>Yes</option>
    <option value="0" <?php echo (isset($post["is_active"]) && $post["is_active"] == 0 ? 'selected' : ''); ?>>No</option>
</select>            </div>

           <p>Reply to be sent automatically when a new support request is created under this topic.</p>
            <hr>

            <button type="submit" class="btn btn-primary">Update</button>

            <button type="submit" formaction="<?php echo site_url('admin/settings/subject/delete/'.(isset($post["subject_id"]) ? $post["subject_id"] : '')) ?>" class="btn btn-link pull-right deactivate-integration-btn" onclick="return confirm('Delete this subject?');">
                                delete
                            </button>

         </form>

</div> </div>


</div> </div> </div>

<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function(){
  // Bind for edit page too
  function bindAutoReply(containerId, addBtnId){
    var container = document.getElementById(containerId);
    if (!container) return;
    container.addEventListener('click', function(e){
      if (e.target && e.target.classList.contains('remove-auto-reply')){
        var row = e.target.closest('.auto-reply-row');
        if (row) { row.parentNode.removeChild(row); }
        var remaining = container.querySelectorAll('.auto-reply-row').length;
        if (remaining <= 1) {
          var btns = container.querySelectorAll('.remove-auto-reply');
          for (var i=0;i<btns.length;i++){ btns[i].style.display='none'; }
        }
      }
    });
    var addBtn = document.getElementById(addBtnId);
    if (addBtn) {
      addBtn.addEventListener('click', function(){
        var row = document.createElement('div');
        row.className = 'auto-reply-row';
        row.innerHTML = '<textarea class="form-control auto-reply-input" rows="3" name="content[]" placeholder="Write an auto-reply... You can use variables like {username}, {ticket_id}, {subject}, {date}"></textarea>'+
                        '<button type="button" class="btn btn-link text-danger remove-auto-reply">Remove</button>';
        container.appendChild(row);
        var btns = container.querySelectorAll('.remove-auto-reply');
        for (var i=0;i<btns.length;i++){ btns[i].style.display=''; }
      });
    }
  }
  bindAutoReply('autoReplyContainer_edit','addAutoReply_edit');

  function setupAutoReplyToggle() {
    document.querySelectorAll('.auto_reply_toggle').forEach(function(toggle) {
        var targetId = toggle.getAttribute('data-target');
        var targetBlock = document.getElementById(targetId);
        if (!targetBlock) return;
        function updateVisibility() {
            if (toggle.checked) {
                targetBlock.style.display = '';
            } else {
                targetBlock.style.display = 'none';
            }
        }
        toggle.addEventListener('change', updateVisibility);
        updateVisibility(); // Initial state
    });
  }
  setupAutoReplyToggle();
});
</script>

<?php endif; ?>
