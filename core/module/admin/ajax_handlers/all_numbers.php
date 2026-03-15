<?php
 $rows = $conn->prepare("SELECT * FROM clients");
 $rows->execute([]);
     $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
     $numbers = "";
     $emails = "";
         foreach ($rows as $row) {
     if ($row["telephone"]) {
         $numbers .= $row["telephone"] . "\n";
             }
     $emails .= $row["email"] . "\n";
             }
     $return = "<form>\r\n        <div class=\"modal-body\">\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Member Phone Numbers</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>" . $numbers . "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Member E-mail Addresses</label>\r\n              <textarea class=\"form-control\" rows=\"8\" readonly>" . $emails . "</textarea>\r\n            </div>\r\n          </div>\r\n\r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
     echo json_encode(["content" => $return, "title" => "User information"]);