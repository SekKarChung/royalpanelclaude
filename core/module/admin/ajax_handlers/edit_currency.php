<?php
 $id         = $_POST["id"];
 $provider   = $conn->prepare("SELECT * FROM currency WHERE id=:id ");
 $provider   ->execute(array("id"=>$id));
 $provider   = $provider->fetch(PDO::FETCH_ASSOC);
 $cur=$provider["name"];
 if($provider["rate"]==2){
                   $provider["value"]=liverate($cur);  
 }else{
                        $provider["value"]=$provider["value"];  

 }
                     
            
 $return = '<form class="form" action="'.site_url("admin/settings/currency/edit/".$id).'" method="post" data-xhr="true">

     <div class="modal-body">

       <div class="form-group">
         <label class="form-group__service-name">Currency Name</label>
         <input type="text" class="form-control" name="name" value="'.$provider["name"].'">
       </div>
       <div class="form-group">
         <label class="form-group__service-name">Currency Symbol</label>
         <input type="text" class="form-control" name="symbol" value="'.$provider["symbol"].'">
       </div>
<div class="form-group">
         <label class="form-group__service-name">Exchange Rates</label>
         <input type="text" class="form-control" name="currencyvalue" value="'.$provider["value"].'">
       </div> 


<div class="service-mode__block">
             <div class="form-group">
             <label>Currency Status</label>
               <select class="form-control" name="status">
                   <option value="1"'; if( $provider["status"] == 1 ): $return.='selected'; endif; $return.='>Enabled</option>
                   <option value="2"'; if( $provider["status"] == 2 ): $return.='selected'; endif; $return.='>Disabled</option>
               </select>
             </div>
           </div>


       </div>
       
       

       <div class="modal-footer">
         <button type="submit" class="btn btn-primary">Save Changes</button>
         <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>

      </form>';  
 echo json_encode(["content"=>$return,"title"=>"Edit currency (".$provider["name"].") "]);

