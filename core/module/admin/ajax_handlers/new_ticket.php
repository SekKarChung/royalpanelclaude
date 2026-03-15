<?php
$return = "<form class=\"form\" action=\"" . site_url("admin/tickets/new") . "\" method=\"post\" data-xhr=\"true\">
        <div class=\"modal-body\">

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Username</label>
            <input type=\"text\" class=\"form-control\" name=\"username\" value=\"\">
          </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Subject</label>
            <input type=\"text\" class=\"form-control\" name=\"subject\" value=\"\">
          </div>

          <div class=\"form-group\">
            <label class=\"form-group__service-name\">Message</label>
            <textarea class=\"form-control\" id=\"new-ticket-message\" name=\"message\" rows=\"4\"></textarea>
          </div>


        </div>

          <div class=\"modal-footer\">
            <button type=\"submit\" class=\"btn btn-primary\">Create new request</button>
            <button type=\"button\" class=\"btn btn-default\" data-dismiss=\"modal\">Close</button>
          </div>
          </form>
<script>
    $(document).ready(function() {
        $('#new-ticket-message').summernote({
            height: 200,
            tooltip: false,
            // Full toolbar configuration
            toolbar: [
                ['style', ['style']],
                ['font', ['bold', 'italic', 'underline', 'strikethrough', 'superscript', 'subscript', 'clear']],
                ['fontname', ['fontname']],
                ['fontsize', ['fontsize']],
                ['color', ['color']],
                ['para', ['ul', 'ol', 'paragraph', 'height', 'blockquote']],
                ['table', ['table']],
                ['insert', ['hr']],
                ['view', ['fullscreen']]
            ]
        });
    });
</script>";
echo json_encode(["content" => $return, "title" => "New support request"]);