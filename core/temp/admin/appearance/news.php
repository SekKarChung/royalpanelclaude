<div class="col-md-8">

<ul class="nav nav-tabs">
    <li class="p-b">
<button type="button" class="btn btn-default" data-toggle="modal" data-target="#modalDiv" data-action="new_news">Add New Announcement</button>
 </li>
  </ul>

   <div class="table-responsive">
   <table class="table report-table">
      <thead>
         <tr>
            <th><div style="float:left;">Announcement Icon</div></th>
            <th>Announcement Title</th>
            <th>Action Button</th>
            <th>Announcement Date</th>
            <th class="text-right">Manage</th>
         </tr>
      </thead>
      <tbody>
         <?php foreach($newsList as $new): ?>
         <tr>
<td><div style="float:left; font-size: 32px; text-align: center;">
    <?php
        $icon = $new["news_icon"];
        if (strpos($icon, '.') !== false || strpos($icon, '/') !== false) {
            // Image path or URL
            echo '<img src="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '" width="32" height="32" style="object-fit:contain;">';
        } elseif (strpos($icon, 'fa-') === 0) {
            // FontAwesome Icon
            echo '<i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '"></i>';
        } elseif (preg_match('/^[a-z0-9]+$/i', $icon) && strlen($icon) > 4) {
            // Likely a legacy icon name (e.g. 'instagram', 'twitter') -> fallback to img/icons/
            echo '<img src="assets/images/icons/' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '.png" width="32" height="32" style="object-fit:contain;">';
        } else {
            // Assume Emoji or unknown
            echo htmlspecialchars($icon, ENT_QUOTES, 'UTF-8');
        }
    ?>
</div></td>
     <td><?php echo htmlspecialchars($new["news_title"], ENT_QUOTES, 'UTF-8'); ?></td>

     <td>
        <?php if(!empty($new['action_text'])): ?>
            <span class="label label-<?php echo htmlspecialchars($new['action_style'] ?: 'default', ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo htmlspecialchars($new['action_text'], ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <br><small><a href="<?php echo htmlspecialchars($new['action_link'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">Link <i class="fa fa-external-link"></i></a></small>
        <?php else: ?>
            <span class="text-muted">-</span>
        <?php endif; ?>
     </td>

  <td><?php echo date("M d, Y H:i", strtotime($new["news_date"])); ?></td>

            <td class="text-right col-md-2">
              <div class="pull-right btn-group">
                 <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#modalDiv" data-action="edit_news" data-id="<?php echo (int)$new['id']; ?>">Edit</button>
                 <button type="button" class="btn btn-danger btn-xs delete-news-btn" data-url="<?php echo site_url('admin/appearance/news/delete/' . $new['id']); ?>">Delete</button>
              </div>
            </td>
         </tr>
         <?php endforeach; ?>
      </tbody>
   </table>
</div>
</div>

<script>
$(document).ready(function(){
  $(".delete-news-btn").click(function(e){
    e.preventDefault();
    var action = $(this).attr("data-url");
    swal({
      title: "Are you sure you want to delete?",
      text: "If you confirm, this content will be deleted, it may not be possible to restore it.",
      icon: "warning",
      buttons: true,
      dangerMode: true,
      buttons: ["Close", "Yes, I am sure!"],
    })
    .then((willDelete) => {
      if (willDelete) {
        $.ajax({
          url:  action,
          type: "POST",
          data: { _csrf: <?php echo json_encode((string)($_SESSION["news_csrf_token"] ?? "")); ?> },
          dataType: "json",
          cache: false,
          contentType: "application/x-www-form-urlencoded; charset=UTF-8",
          processData: true
        })
        .done(function(result){
          if( result.s == "error" ){
            var heading = "Unsuccessful";
          }else{
            var heading = "Successful";
          }
            $.toast({
                heading: heading,
                text: result.m,
                icon: result.s,
                loader: true,
                loaderBg: "#9EC600"
            });
            if (result.r!=null) {
              if( result.time ==null ){ result.time = 3; }
              setTimeout(function(){
                window.location.href  = result.r;
              },result.time*1000);
            }
        })
        .fail(function(){
          $.toast({
              heading: "Unsuccessful",
              text: "The request could not be fulfilled",
              icon: "error",
              loader: true,
              loaderBg: "#9EC600"
          });
        });
      }
    });
  });
});
</script>