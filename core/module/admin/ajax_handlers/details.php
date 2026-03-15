<?php
$toplamkullanici = $conn->prepare("SELECT * FROM clients");
$toplamkullanici->execute();
$toplamkullanici = $toplamkullanici->rowCount();
$query = $conn->query("SELECT sum(balance) as toplambakiye FROM clients")->fetch(PDO::FETCH_ASSOC);
$query2 = $conn->query("SELECT sum(order_charge) as order_charge FROM orders")->fetch(PDO::FETCH_ASSOC);
$negatifbakiye = $conn->prepare("SELECT * FROM clients where balance < 0");
$negatifbakiye->execute();
$negatifbakiye = $negatifbakiye->rowCount();
$bakiyesiz = $conn->prepare("SELECT * FROM clients where balance = 0");
$bakiyesiz->execute();
$bakiyesiz = $bakiyesiz->rowCount();
$return = "<form>\r\n        <div class=\"modal-body\">\r\n\t\t\r\n          <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Total Users : " . $toplamkullanici . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Total Available Balance : " . $query["toplambakiye"] . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>Total Balance Spent : " . $query2["order_charge"] . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>User with Negative Balance : " . $negatifbakiye . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\t\t  <div class=\"service-mode__block\">\r\n            <div class=\"form-group\">\r\n            <label>User with Zero Balance : " . $bakiyesiz . "</label>\r\n            </div>\r\n          </div>\r\n\t\t  \r\n\r\n        </div>\r\n\r\n          <div class=\"modal-footer\">\r\n            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n          </div>\r\n          </form>";
echo json_encode(["content" => $return, "title" => "Detail"]);

