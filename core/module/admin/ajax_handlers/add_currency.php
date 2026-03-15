<?php
$currency_code = abcus("id", $settings["site_currency"], "name");

// Build quick-select options dynamically from DB for currencies not yet added (nouse = '1')
$options = '<option value="">Select a currency…</option>';
try {
  $stmt = $conn->prepare("SELECT name, symbol FROM currency WHERE nouse = :nouse ORDER BY name ASC");
  $stmt->execute(["nouse" => '1']);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  foreach ($rows as $row) {
    $code = isset($row['name']) ? $row['name'] : '';
    $symbol = isset($row['symbol']) ? $row['symbol'] : '';
    if ($code === '') { continue; }
    $label = $code; // We only have ISO code; could be expanded if a label column exists
    $options .= '<option value="'.htmlspecialchars($code).'" data-symbol="'.htmlspecialchars($symbol).'">'.htmlspecialchars($label).'</option>';
  }
} catch (Exception $e) {
  // Fallback: no options
}

$baseCodeJs = json_encode(strtolower($currency_code));

$return = '<form class="form" action="'.site_url("admin/settings/currency/add").'" method="post" data-xhr="true">

    <div class="modal-body">

      <div class="form-group">
        <label class="form-group__service-name">Quick select</label>
        <select class="form-control" id="currency_quick_select">
          '.$options.'
        </select>
      </div>

      <div class="form-group">
        <label class="form-group__service-name">Currency symbol</label>
        <input type="text" class="form-control" name="symbol" id="currency_symbol" value="" readonly>
      </div>

      <div class="form-group">
        <label class="form-group__service-name">Currency Name (ISO code)</label>
        <input type="text" class="form-control" name="name" id="currency_name" value="" readonly>
      </div>

      <div class="form-group">
        <label class="form-group__service-name">1 '.$currency_code.' = </label>
        <input type="text" class="form-control" name="value" id="currency_value" value="">
      </div>
   
      <div class="modal-footer">
        <button type="submit" class="btn btn-primary">Add Currency</button>
        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
      </div>

      <script>
      (function(){
        var baseCode = '.$baseCodeJs.';
        var apiUrl = "https://www.floatrates.com/daily/" + baseCode + ".json";
        var cache = null;
        function ensureRates(next){
          if (cache) { next(cache); return; }
          $.getJSON(apiUrl).done(function(d){ cache = d; next(cache); }).fail(function(){ next(null); });
        }
        $("#currency_quick_select").on("change", function(){
          var code = $(this).val(); if (!code) return;
          var symbol = $(this).find(":selected").data("symbol") || "";
          $("#currency_symbol").val(symbol);
          $("#currency_name").val(code);
          ensureRates(function(d){
            if (d && d[code.toLowerCase()] && d[code.toLowerCase()].rate){
              $("#currency_value").val(parseFloat(d[code.toLowerCase()].rate).toFixed(3));
            } else if (code.toLowerCase() === baseCode) {
              $("#currency_value").val("1.000");
            }
          });
        });
      })();
      </script>

      </div>
      </form>';
echo json_encode(["content"=>$return,"title"=>"Add Currency"]);

