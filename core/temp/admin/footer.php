
<div class="modal fade" id="managerModal" data-backdrop="static" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
<div class="modal-dialog modal-lg" role="document">
    <div class="modal-content" >
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal">&times;</button>
        <h4 class="modal-title"></h4>
      </div>
      <div class="modal-body" style="padding: 0px;">
<iframe src="<?php echo site_url("admin/manager");  ?>" style="width:100%;height: 700px;border:none;overflow:hidden;"></iframe>
      </div>

    </div>

  </div>
</div>

<div class="modal fade" id="modalDiv" data-backdrop="static" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
<div class="modal-dialog" role="document" id="modalSize">
<div class="modal-content">
<div class="modal-header">
<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">×</span></button>
<h4 class="modal-title" id="modalTitle"></h4>
</div>
<div id="modalContent">
</div>
</div>
</div>
</div>

<!-- Subscription Expiry Modal -->
<div class="modal fade" id="subsDiv" data-backdrop="static" tabindex="-1" role="dialog" aria-labelledby="subsTitle" aria-hidden="true">
<div class="modal-dialog" role="document" id="subsSize">
<div class="modal-content">
<div class="modal-header">
<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">×</span></button>
<h4 class="modal-title" id="subsTitle"></h4>
</div>
<div id="subsContent">
</div>
</div>
</div>
</div>


<?php if(route(2)== "providers"){ ?>

<script>
$(function(){
$.ajax({
url:"<?=site_url("api_balance.php?q=1")?>",
type:'GET',
success:function(result){
$('.balance').html(result);
}
});
});

$(".providers").html('<div class="balance"></div>');

$(function(){
$.ajax({
url:"<?=site_url("api_balance.php")?>",
type:'GET',
success:function(result){
$('.providers').html(result);
}
});
});
</script>
<?php } ?>

<!-- The Font Awesome kit used to be requested here; it answered 403 and added
     nothing. header.php loads Font Awesome 4.7 and 6.5.2 from cdnjs, which is
     what actually renders the admin icons. -->
<script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.20.1/moment.min.js"></script>
<script type="text/javascript" src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
<script src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>
<link href="https://gitcdn.github.io/bootstrap-toggle/2.2.2/css/bootstrap-toggle.min.css" rel="stylesheet">
<script src="https://gitcdn.github.io/bootstrap-toggle/2.2.2/js/bootstrap-toggle.min.js"></script>

  <link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote.min.js"></script>
<script src="/assets/js/admin/bootstrap-select.js"></script>
<script type="text/javascript" src="/assets/js/datepicker/js/bootstrap-datepicker.min.js"></script>
<script src="/assets/js/admin/toastDemo.js"></script>
<script src="/assets/js/admin/script.js"></script>
<script src="/assets/js/admin/script-2.js"></script>
<script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>
<script src="/assets/js/admin/jquery.tinytoggle.min.js"></script>
<script type="text/javascript">

$(document).ready(function(){

var site_url  = $('head base').attr('href');
<?php if( route(2) == "new-service" || route(2) == "new-subscriptions" ): echo '$(document).ready(function(){
getProviderServices($("#provider").val(),site_url);
});'; endif; ?>

$('#summernote').summernote({
height: 300,
tabsize: 2,
tooltip: false // Disable default tooltips that are displaying incorrectly
});

$("#modalDiv").on('shown.bs.modal', function() {
  $('#custom-payment-content').summernote({
height: 300,
tabsize: 2,
tooltip: false // Also disable tooltips in the modal
});
});

$(".service-sortable").sortable({
    handle: '.handle',
    placeholder: 'service-sortable-placeholder',
    axis: 'y',
    revert: 150,
    tolerance: 'pointer',
    cursor: 'move',
    forcePlaceholderSize: true,
    appendTo: 'body',
    helper: function(e, tr) {
        var $originals = tr.children();
        var $helper = tr.clone();
        var totalWidth = 0;
        $helper.children().each(function(index) {
            var originEl = $originals.eq(index)[0];
            var w = originEl ? originEl.getBoundingClientRect().width : $originals.eq(index).outerWidth();
            totalWidth += w;
            $(this).css({
                'box-sizing': 'border-box',
                'width': w + 'px',
                'min-width': w + 'px',
                'max-width': w + 'px'
            });
        });
        var $table = $('<table class="service-block__packages ui-sortable-helper-table" style="table-layout:fixed;width:' + totalWidth + 'px;position:absolute;z-index:9999;"><tbody></tbody></table>');
        $table.find('tbody').append($helper);
        return $table;
    },
    update: function(event, ui) {
        var array = [];
        $(this).find('tr').each(function(i) {
            $(this).attr('data-line',i+1);
            var params = {};
            params['id']   = $(this).attr('data-id');
            params['line'] = $(this).attr('data-line');
            array.push(params);
        });
        $.post(site_url+'<?php echo ADMIN_URL ?>/ajax_data',{action:'service-sortable',services:array});
    }
});

$(".methods-sortable").sortable({handle: '.handle',
update: function(event, ui) {
var array = [];
$(this).find('tr').each(function(i) {
$(this).attr('data-line',i+1);
var params = {};
params['id']   = $(this).attr('data-id');
params['line'] = $(this).attr('data-line');
array.push(params);
});
$.post(site_url+'<?php echo ADMIN_URL ?>/ajax_data',{action:'paymentmethod-sortable',methods:array});
}
});

$(".category-sortable").sortable({
    handle: '.handle',
    placeholder: 'category-sortable-placeholder',
    axis: 'y',
    revert: 150,
    tolerance: 'pointer',
    cursor: 'move',
    forcePlaceholderSize: true,
    opacity: 0.8,
    scroll: true,
    scrollSensitivity: 150,
    scrollSpeed: 50,
    update: function(event, ui) {
        var array = [];
        $(this).find('.categories').each(function(i) {
            $(this).attr('data-line',i+1);
            var params = {};
            params['id']   = $(this).attr('data-id');
            params['line'] = $(this).attr('data-line');
            array.push(params);
        });
        $.post(site_url+'<?php echo ADMIN_URL ?>/ajax_data',{action:'category-sortable',categories:array});
    }
});

});
$(function () {
$('[data-toggle="tooltip"]').each(function (index) {
  var $trigger = $(this);
  var tooltipId = 'admin-tooltip-' + index;
  var isSettingsPage = <?=json_encode(route(1) === 'settings')?>;
  var tooltipText = $trigger.attr('title') || $trigger.attr('data-original-title') || '';

  // Prevent a previously initialized tooltip and the settings dialog from
  // rendering at the same time after a partial page refresh.
  if ($trigger.data('bs.tooltip')) {
    $trigger.tooltip('destroy');
  }
  if ($trigger.data('bs.popover')) {
    $trigger.popover('destroy');
  }
  $trigger.removeAttr('title').removeAttr('data-original-title');

  $trigger.attr({
    'aria-label': tooltipText,
    'aria-describedby': tooltipId,
    'role': 'img',
    'tabindex': '0'
  });

  if (isSettingsPage) {
    $trigger.popover({
      title: 'Info',
      content: tooltipText,
      html: false,
      container: 'body',
      placement: 'top',
      trigger: 'hover focus',
      template: '<div class="popover settings-info-dialog" id="' + tooltipId + '" role="dialog"><div class="arrow"></div><h3 class="popover-title"></h3><div class="popover-content"></div></div>'
    });
  } else {
    $trigger.tooltip({
      html: true,
      container: 'body',
      placement: 'auto',
      delay: { show: 250, hide: 120 },
      template: '<div class="tooltip" id="' + tooltipId + '" role="tooltip"><div class="tooltip-arrow"></div><div class="tooltip-inner"></div></div>'
    });
  }
});
});
<?php if( route(2) == "themes" && route(3) ): ?>
(function () {
var codeMirroSetting = {},
codeType = '<?=$codeType;?>';

switch (codeType){
case 'twig':
codeMirroSetting = {
mode : "text/html",
lineNumbers : true,
profile: 'xhtml',
lineWrapping: true,
extraKeys: {"Ctrl-Q": function(cm){ cm.foldCode(cm.getCursor()); }},
foldGutter: true,
gutters: ["CodeMirror-linenumbers", "CodeMirror-foldgutter"],
onKeyEvent: function(i, e) {
// Hook into F11
if ((e.keyCode == 122 || e.keyCode == 27) && e.type == 'keydown') {
e.stop();
return toggleFullscreenEditing();
}
},
};
break;
case 'css':
codeMirroSetting = {
mode : "text/css",
lineNumbers : true,
lineWrapping: true,
extraKeys: {"Ctrl-Q": function(cm){ cm.foldCode(cm.getCursor()); }},
foldGutter: true,
gutters: ["CodeMirror-linenumbers", "CodeMirror-foldgutter"],
onKeyEvent: function(i, e) {
// Hook into F11
if ((e.keyCode == 122 || e.keyCode == 27) && e.type == 'keydown') {
e.stop();
return toggleFullscreenEditing();
}
},
};
break;
case 'js':
codeMirroSetting = {
mode : "text/javascript",
lineNumbers : true,
lineWrapping: true,
extraKeys: {"Ctrl-Q": function(cm){ cm.foldCode(cm.getCursor()); }},
foldGutter: true,
gutters: ["CodeMirror-linenumbers", "CodeMirror-foldgutter"],
onKeyEvent: function(i, e) {
// Hook into F11
if ((e.keyCode == 122 || e.keyCode == 27) && e.type == 'keydown') {
e.stop();
return toggleFullscreenEditing();
}
},
};
break;
default:
codeMirroSetting = {
lineNumbers : true,
lineWrapping: true,
foldGutter: true,
gutters: ["CodeMirror-linenumbers", "CodeMirror-foldgutter"],
onKeyEvent: function(i, e) {
// Hook into F11
if ((e.keyCode == 122 || e.keyCode == 27) && e.type == 'keydown') {
e.stop();
return toggleFullscreenEditing();
}
},
};
break;
}

CodeMirror.fromTextArea(document.getElementById("code"), codeMirroSetting);

function toggleFullscreenEditing()
{
var editorDiv = $('.CodeMirror-scroll');
if (!editorDiv.hasClass('fullscreen')) {
toggleFullscreenEditing.beforeFullscreen = { height: editorDiv.height(), width: editorDiv.width() }
editorDiv.addClass('fullscreen');
editorDiv.height('100%');
editorDiv.width('100%');
editor.refresh();
editorDiv.append('<div class="fullscreen-blockFull"><a href="#" class="btn btn-sm btn-default fullScreenButtonOff"><span class="fa fa-compress" style="font-size: 18px; position: absolute; left: 6px; top: 4px;"></span></a> </div>')
}
else {
editorDiv.removeClass('fullscreen');
editorDiv.height(toggleFullscreenEditing.beforeFullscreen.height);
editorDiv.width(toggleFullscreenEditing.beforeFullscreen.width);
editor.refresh();
$('.fullscreen-blockFull').remove();
}
}

$(document).on('click', '.fullScreenButton', function (e) {
toggleFullscreenEditing();
});
$(document).on('click', '.fullScreenButtonOff', function (e) {
toggleFullscreenEditing();
});
$(document).keyup(function(e) {
if (e.keyCode == 27 && $('.fullscreen').length >= 1) {
toggleFullscreenEditing();
}
});
})();
<?php endif; ?>


<?php if (!empty($_SESSION['demo_error'])){  ?>
 $.toast({
                          heading: "Unsuccessful",
                          text: "Operation failed  in demo mode",
                          icon: "error",
                          loader: true,
                          loaderBg: "#9EC600"
                      });



                      <?php   $_SESSION['demo_error'] = false;  }   ?>

</script>


</body>
</html>
