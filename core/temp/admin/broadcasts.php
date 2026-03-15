<?php include 'header.php'; ?>


<div class="container-fluid">
  <div class="row">    
   <div class=" col-md-12">
   <ul class="nav nav-tabs">
   
          <a href="<?php echo site_url("admin/broadcasts/create") ?>" <button type="button" class="btn btn-default" data-toggle="modal" data-target="" data-action="">Create Notifications </button> </a>
   
    
	
	  
   </ul>
<br>
   <div class="row row-xs">

            <div class="col">
                <div class="card dwd-100">
                    <div class="card-body pd-20 table-responsive dof-inherit">
                        <div class="container-fluid pd-t-20 pd-b-20">
                            
                                    
   
   <table class="table order-table">
      <thead>
         <tr>
            <th width="4%">ID</th>
            <th width="15%">Title</th>
            <th width="6%">Priority</th>
            <th width="18%">Action Link</th>
            <th width="8%">All Pages</th>
            <th width="8%">All Users</th>
            <th width="10%">Date Expiry</th>
            <th width="10%">Analytics</th>
            <th width="6%">Status</th>
            <th width="15%">Action</th>
         </tr>
      </thead>
      
        <tbody>
          <?php foreach($notifications as $notification ): 
            $viewCount = $notification['view_count'] ?? 0;
            $clickCount = $notification['click_count'] ?? 0;
            $dismissCount = $notification['dismiss_count'] ?? 0;
            $priorityColors = [
              'low' => '#95a5a6',
              'normal' => '#3498db',
              'high' => '#e67e22',
              'urgent' => '#e74c3c'
            ];
            $priorityIcons = [
              'low' => 'fa-arrow-down',
              'normal' => 'fa-minus',
              'high' => 'fa-arrow-up',
              'urgent' => 'fa-exclamation'
            ];
            $priority = $notification['priority'] ?? 'normal';
          ?>
              <tr>
                
                 <td><?php echo $notification["id"] ?></td>
                 <td>
                   <strong><?php echo $notification["title"] ?></strong>
                   <?php if(isset($notification['start_date']) && $notification['start_date']): ?>
                     <br><small style="color: #7f8c8d;"><i class="fa fa-clock"></i> Starts: <?php echo date('M d, Y H:i', strtotime($notification['start_date'])); ?></small>
                   <?php endif; ?>
                 </td>
                 <td>
                   <span style="display: inline-block; padding: 5px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; background: <?php echo $priorityColors[$priority]; ?>; color: white;">
                     <i class="fa <?php echo $priorityIcons[$priority]; ?>"></i> <?php echo ucfirst($priority); ?>
                   </span>
                 </td>
                 <td><small><?php echo $notification["action_link"] ?></small></td>
                 <td><?php if($notification["isAllPage"]){ echo '<span style="color: #27ae60;"><i class="fa fa-check"></i> Yes</span>';}else{ echo '<span style="color: #e74c3c;"><i class="fa fa-times"></i> No</span>';}   ?></td>
                 <td><?php if($notification["isAllUser"]){ echo '<span style="color: #e74c3c;"><i class="fa fa-times"></i> No</span>';}else{ echo '<span style="color: #27ae60;"><i class="fa fa-check"></i> Yes</span>';}   ?></td>
                 <td><?php echo date('M d, Y', strtotime($notification["expiry_date"])) ?></td>
                 <td>
                   <small style="display: block; margin-bottom: 3px;"><i class="fa fa-eye" style="color: #3498db;"></i> Views: <strong><?php echo $viewCount; ?></strong></small>
                   <small style="display: block; margin-bottom: 3px;"><i class="fa fa-mouse-pointer" style="color: #27ae60;"></i> Clicks: <strong><?php echo $clickCount; ?></strong></small>
                   <small style="display: block;"><i class="fa fa-times-circle" style="color: #e74c3c;"></i> Dismissed: <strong><?php echo $dismissCount; ?></strong></small>
                 </td>
                 <td><?php if($notification["status"] == 1){ echo '<span style="color: #27ae60; font-weight: 600;"><i class="fa fa-check-circle"></i> Active</span>';}else{ echo '<span style="color: #95a5a6; font-weight: 600;"><i class="fa fa-times-circle"></i> Inactive</span>';}   ?></td>
                 <td>
                   <form id="changebulkForm" action="<?php echo site_url("admin/broadcasts/delete") ?>" method="post" onsubmit="return confirm('Do you want to delete it?');">
					   <div class="btn-group">
                     <input type="hidden" name="notification_id" value="<?php echo $notification["id"] ?>">
					   
					   <a href="<?php echo site_url("admin/broadcasts/edit/".$notification["id"]) ?>" class="btn btn-info btn-xs"><i class="fa fa-edit"></i> Edit</a>
					   <button type="submit" class="btn btn-danger btn-xs"><i class="fa fa-trash"></i> Delete</button>
                     
					    </div>
                    </form>
                 </td>
              </tr>
            <?php endforeach; ?>
        </tbody>
        
   </table>
  
</div>
</div>
</div>

<?php

include 'footer.php'; ?>