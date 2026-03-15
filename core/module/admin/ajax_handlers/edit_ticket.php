<?php
$id = $_POST["id"];
$tickets = $conn->prepare("SELECT * FROM ticket_reply WHERE id=:id");
$tickets->execute(["id" => $id]);
$tickets = $tickets->fetch(PDO::FETCH_ASSOC);
$return = "<form class=\"form\" action=\"" . site_url("admin/tickets/edit/" . $id) . "\" method=\"post\" data-xhr=\"true\">\r\n            \r\n                    <div class=\"modal-body\">\r\n        <div class=\"form-group\">\r\n          <label class=\"control-label\">Message Content</label>\r\n          <textarea class=\"form-control\" rows=\"5\" name=\"description\">" . $tickets["message"] . "</textarea>\r\n        </div>\r\n                    </div>\r\n                      <div class=\"modal-footer\">            \r\n                      <button type=\"submit\" class=\"btn btn-primary\">Update</button>\r\n                        <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>\r\n                      </div>\r\n                  </form>  ";
echo json_encode(["content" => $return, "title" => "Edit support message"]);
