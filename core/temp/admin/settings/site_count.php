
 
    
<div class="col-md-8">
    
    
     
    
    
  <div class="panel panel-default">
    <div class="panel-body">
<h1>Fake Orders</h1>
 
   
<div class="form-group">
<center><div class="alert alert-info">This feature will skip order IDs by a random amount between Min and Max every time a new order is placed.</div></center>
</div>
<form method="post" action="/admin/settings/site_count">
  <div class="form-group">
    <label class="control-label">ONN/OFF mode</label>
    <select class="form-control" name="fake_order_service_enabled"> 
      <option value="1" <?= $settings["fake_order_service_enabled"] == 1 ? "selected" : null; ?>>Off</option>
      <option value="2" <?= $settings["fake_order_service_enabled"] == 2 ? "selected" : null; ?> >Onn</option>
    </select>
  </div> 
<div class="form-group">
          <label class="control-label">Min</label>

    <input class="form-control" type="number" name="min" value="<?= htmlspecialchars((string)($settings["min"] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
  </div>

  <div class="form-group">
          <label class="control-label">Max</label>

    <input class="form-control" type="number" name="fake_order_max" value="<?= htmlspecialchars((string)($settings["fake_order_max"] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
  </div>

  <div class="form-group">
    <button class="btn btn-primary" type="submit">Submit</button>
  </div>
</form>





</div>
