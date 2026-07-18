<?php
$id     = $_POST["id"];
$row    = $conn->prepare("SELECT * FROM clients WHERE client_id=:id ");
$row ->execute(array("id"=>$id));
$row    = $row->fetch(PDO::FETCH_ASSOC);

$return = '<form class="form" action="'.site_url("admin/clients/set_discount/".$id).'" method="post" data-xhr="true"><input type="hidden" name="csrf_token" value="'.htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8').'">
    <div class="modal-body">

      <div class="service-mode__block">
        <div class="form-group">
        <label>Discount Percentage (%)</label>
          <input class="form-control" name="coustm_rate" placeholder="25"   value="'.$row["coustm_rate"].'"    >
        </div>
      </div>

    </div>

      <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Save</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
      </div>
      </form>';
echo json_encode(["content"=>$return,"title"=>"Bulk Discount (For: ".$row["username"].") "]);
