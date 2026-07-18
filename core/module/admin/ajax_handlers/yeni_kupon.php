<?php
$return = '<form class="form" action="'.site_url("admin/kuponlar/new").'" method="post" data-xhr="true">
<input type="hidden" name="csrf_token" value="'.htmlspecialchars($_SESSION["csrf_token"] ?? '', ENT_QUOTES, 'UTF-8').'">
<div class="modal-body">

  <div class="form-group">
    <label class="form-group__service-name">Coupon Code</label>
    <input type="text" class="form-control" name="kuponadi" value="">
  </div>

  <div class="form-group">
    <label class="form-group__service-name">Piece</label>
    <input type="text" class="form-control" name="adet" value="">
  </div>

  <div class="form-group">
    <label class="form-group__service-name">Amount</label>
    <input type="text" class="form-control" name="tutar" value="">
  </div>


</div>

  <div class="modal-footer">
    <button type="submit" class="btn btn-primary">Create new coupon</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
  </div>
  </form>
  ';
echo json_encode(["content"=>$return,"title"=>"Create new coupon"]);