<?php
$id = $_POST["id"];
$news = $conn->prepare("SELECT * FROM news WHERE id=:id ");
$news->execute(["id" => $id]);
$news = $news->fetch(PDO::FETCH_ASSOC);

$uid = uniqid();

// Fetch Icons / Emojis / Uploaded files with graceful fallbacks so picker always renders.
$icons = [];
$emojis = [];
$uploadedIcons = [];

try {
    $stmt = $conn->prepare("SELECT icon_class FROM icons ORDER BY display_order ASC");
    $stmt->execute();
    $icons = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (Throwable $e) {
    error_log("[news_icon_picker] Failed to load icons: " . $e->getMessage());
    $icons = [
        'fa-regular fa-face-smile',
        'fa-solid fa-star',
        'fa-solid fa-bullhorn',
        'fa-solid fa-bolt',
    ];
}

try {
    $stmt = $conn->prepare("SELECT name, emoji_char FROM emojis ORDER BY display_order ASC");
    $stmt->execute();
    $emojis = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (Throwable $e) {
    error_log("[news_icon_picker] Failed to load emojis: " . $e->getMessage());
    $emojis = [
        'grinning face' => '😀',
        'star-struck'   => '🤩',
        'fire'          => '🔥',
        'party popper'  => '🎉',
    ];
}

try {
    $stmt = $conn->prepare("SELECT link FROM files ORDER BY `date` DESC LIMIT 60");
    $stmt->execute();
    $uploadedIcons = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (Throwable $e) {
    error_log("[news_icon_picker] Failed to load uploaded icons: " . $e->getMessage());
    $uploadedIcons = [];
}

// Determine existing icon type and preview
$existingIcon = $news["news_icon"] ?? '';
$iconPreviewHtml = ''; // default
if ($existingIcon) {
    if (strpos($existingIcon, '.') !== false) {
        // Likely an image URL
        $iconPreviewHtml = '<img src="' . htmlspecialchars($existingIcon, ENT_QUOTES, 'UTF-8') . '" alt="icon" style="width:28px;height:28px;object-fit:contain;">';
    } else if (mb_strlen($existingIcon) <= 4) { // Simple heuristic for emoji (could be improved)
         $iconPreviewHtml = htmlspecialchars($existingIcon, ENT_QUOTES, 'UTF-8');
    } else {
        // Assume font awesome class
        $iconPreviewHtml = '<i class="' . htmlspecialchars($existingIcon, ENT_QUOTES, 'UTF-8') . '"></i>';
    }
}

$return = '
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
      integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A=="
      crossorigin="anonymous" referrerpolicy="no-referrer" />

<style>
    .icon-picker-button{display:flex;flex-direction:column;align-items:center;justify-content:center;width:80px;height:80px;border:2px dashed #ccc;border-radius:8px;cursor:pointer;background:#f8f9fa;transition:all .2s;margin-right:15px}
    .icon-picker-button:hover{background:#e9ecef;border-color:#adb5bd}
    .icon-picker-button .icon-preview{font-size:28px;color:#6c757d}
    .icon-picker-button span{font-size:12px;color:#6c757d;margin-top:5px}
    .icon-picker-button img {max-width: 100%; max-height: 100%; object-fit: contain;}

    /* Picker dropdown */
    .icon-picker-dropdown{display:none;position:fixed;z-index:2000;width:400px;background:#fff;border-radius:8px;box-shadow:0 5px 15px rgba(0,0,0,.15);border:1px solid #ddd;margin-top:5px}
    .picker-tabs{display:flex;border-bottom:1px solid #eee;padding:5px 15px 0 15px}
    .picker-tab{padding:10px 15px;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-1px;font-size:14px;color:#666}
    .picker-tab.active{border-bottom-color:#007bff;color:#000;font-weight:600}
    .picker-tab i,.picker-tab .emoji-icon{margin-right:8px}
    .picker-content{padding:15px}
    .picker-pane{display:none}
    .picker-pane.active{display:block}
    .picker-search-input{width:100%;padding:8px 12px;border:1px solid #ccc;border-radius:5px;margin-bottom:15px}
    .items-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(45px,1fr));gap:8px;max-height:220px;overflow-y:auto;padding:5px}
    .items-grid .grid-item{font-size:22px;height:45px;display:flex;align-items:center;justify-content:center;border-radius:5px;cursor:pointer;transition:background-color .2s}
    .items-grid .grid-item:hover{background:#e9ecef}
    .upload-pane-content{text-align:center;color:#888;padding:16px 20px}

    .upload-drop{border:2px dashed #cbd5e1;border-radius:8px;padding:16px;transition:.2s}
    .upload-drop.dragover{border-color:#0d6efd;background:#f0f6ff}
    .items-grid img{max-width:24px;max-height:24px;display:block}
</style>

<form class="form" action="' . site_url("admin/appearance/news/edit/" . $id) . '" method="post" enctype="multipart/form-data" data-xhr="true">
<input type="hidden" name="_csrf" value="' . htmlspecialchars((string)($_SESSION["news_csrf_token"] ?? ""), ENT_QUOTES, "UTF-8") . '">
        <div class="modal-body">

     <div class="form-group d-flex align-items-center">
      <div class="icon-picker-container" style="position:relative;">
        <button type="button" class="icon-picker-button" id="openIconPicker_' . $uid . '" aria-haspopup="true" aria-expanded="false">
          <div class="icon-preview">' . $iconPreviewHtml . '</div>
          <span>Change icon</span>
        </button>
        <input type="hidden" name="icon" id="categoryIconInput_' . $uid . '" value="' . htmlspecialchars($existingIcon, ENT_QUOTES, 'UTF-8') . '">
      </div>
      <div style="flex-grow:1">
            <label class="form-group__service-name">Announcement Title</label>
            <input type="text" class="form-control" name="title" value="' . htmlspecialchars($news["news_title"], ENT_QUOTES, 'UTF-8') . '">
      </div>
    </div>

        <div class="form-group">
            <label class="form-group__service-name">Announcement Content</label>
            <textarea class="form-control" id="edit-news-content" name="content" rows="7" >' . htmlspecialchars($news["news_content"], ENT_QUOTES, 'UTF-8') . '</textarea>
          </div>

          <div class="row">
              <div class="col-md-6">
                  <div class="form-group">
                    <label class="form-group__service-name">Button Text (Optional)</label>
                    <input type="text" class="form-control" name="action_text" value="' . (isset($news['action_text']) ? htmlspecialchars($news['action_text'], ENT_QUOTES, 'UTF-8') : '') . '" placeholder="e.g., Learn More">
                  </div>
              </div>
              <div class="col-md-6">
                  <div class="form-group">
                    <label class="form-group__service-name">Button Link (Optional)</label>
                    <input type="text" class="form-control" name="action_link" value="' . (isset($news['action_link']) ? htmlspecialchars($news['action_link'], ENT_QUOTES, 'UTF-8') : '') . '" placeholder="https://...">
                  </div>
              </div>
          </div>

          <div class="form-group">
             <label class="form-group__service-name">Button Style</label>
             <select class="form-control" name="action_style">
                <option value="primary" ' . ((isset($news['action_style']) && $news['action_style'] == 'primary') ? 'selected' : '') . '>Primary (Blue)</option>
                <option value="secondary" ' . ((isset($news['action_style']) && $news['action_style'] == 'secondary') ? 'selected' : '') . '>Secondary (Gray)</option>
                <option value="success" ' . ((isset($news['action_style']) && $news['action_style'] == 'success') ? 'selected' : '') . '>Success (Green)</option>
                <option value="danger" ' . ((isset($news['action_style']) && $news['action_style'] == 'danger') ? 'selected' : '') . '>Danger (Red)</option>
                <option value="warning" ' . ((isset($news['action_style']) && $news['action_style'] == 'warning') ? 'selected' : '') . '>Warning (Yellow)</option>
                <option value="info" ' . ((isset($news['action_style']) && $news['action_style'] == 'info') ? 'selected' : '') . '>Info (Light Blue)</option>
                <option value="dark" ' . ((isset($news['action_style']) && $news['action_style'] == 'dark') ? 'selected' : '') . '>Dark</option>
             </select>
          </div>



        </div>

          <div class="modal-footer">
         <button type="submit" class="btn btn-primary">Update</button>
            <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>

      <a id="delete-row" data-url="' . site_url("admin/appearance/news/delete/" . $news["id"]) . '" class="btn btn-link pull-right deactivate-integration-btn">Delete Announcement</a>

          </div>
          </form>

<!-- Icon Picker Dropdown -->
<div id="iconPickerDropdown_' . $uid . '" class="icon-picker-dropdown" role="dialog" aria-label="Icon picker">
  <div class="picker-tabs">
    <div class="picker-tab active" data-tab="icons"><i class="fa-regular fa-face-smile"></i> Icons</div>
    <div class="picker-tab" data-tab="emoji"><span class="emoji-icon">😀</span> Emoji</div>
    <div class="picker-tab" data-tab="uploaded"><i class="fa-solid fa-arrow-up-from-bracket"></i> Uploaded</div>
  </div>

  <div class="picker-content">
    <input type="text" id="pickerSearchInput_' . $uid . '" class="picker-search-input" placeholder="Search icons or emojis...">

    <div id="icons-pane_' . $uid . '" class="picker-pane active">
      <div class="items-grid">';

// Render icon grid.
foreach ($icons as $icon) {
    $safe = htmlspecialchars($icon, ENT_QUOTES, 'UTF-8');
    $return .= '<div class="grid-item" data-type="icon" data-value="' . $safe . '"><i class="' . $safe . '"></i></div>';
}

$return .= '</div></div>

    <div id="emoji-pane_' . $uid . '" class="picker-pane">
      <div class="items-grid">';

// Render emoji grid.
foreach ($emojis as $name => $emoji) {
    // Emojis are safe as-is, but name needs to be escaped for title/data attribute
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $return .= '<div class="grid-item" data-type="emoji" data-value="' . $emoji . '" data-search="' . $safeName . '" title="' . $safeName . '">' . $emoji . '</div>';
}

$return .= '</div></div>

    <div id="uploaded-pane_' . $uid . '" class="picker-pane">
      <div class="upload-pane-content">
        <div id="uploadDrop_' . $uid . '" class="upload-drop">
          <p style="margin:0 0 8px">Drop an image here or</p>
          <button type="button" id="chooseUploadBtn_' . $uid . '" class="btn btn-sm btn-outline-secondary">Choose file</button>
          <input type="file" id="iconUploadInput_' . $uid . '" accept=".png,.jpg,.jpeg,.gif,.svg" style="display:none">
          <div style="margin-top:8px"><small>SVG/PNG/JPG/GIF, up to 512 KB</small></div>
        </div>
        <div id="uploadedGrid_' . $uid . '" class="items-grid" style="margin-top:12px;">';

foreach ($uploadedIcons as $fileUrl) {
    $safeUrl = htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8');
    $return .= '<div class="grid-item" data-type="uploaded" data-value="' . $safeUrl . '"><img src="' . $safeUrl . '" alt="icon"></div>';
}

$return .= '</div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  const uid = "' . $uid . '";
  const openPickerBtn  = document.getElementById("openIconPicker_" + uid);
  const pickerDropdown = document.getElementById("iconPickerDropdown_" + uid);
  // Scope icon preview to the button to avoid finding old/other instances
  const iconPreview    = openPickerBtn ? openPickerBtn.querySelector(".icon-preview") : null;
  const hiddenIconInput= document.getElementById("categoryIconInput_" + uid);
  const pickerSearch   = document.getElementById("pickerSearchInput_" + uid);
  // Scope selectors to the current dropdown to avoid conflicts with old instances in DOM
  const tabs           = pickerDropdown ? pickerDropdown.querySelectorAll(".picker-tab") : [];
  const panes          = pickerDropdown ? pickerDropdown.querySelectorAll(".picker-pane") : [];
  const itemsGrids     = pickerDropdown ? pickerDropdown.querySelectorAll(".items-grid") : [];

  // Endpoints
  const UPLOAD_URL = "' . htmlspecialchars(site_url("admin/services/upload-category-icon"), ENT_QUOTES, "UTF-8") . '";
  const LIST_URL   = "' . htmlspecialchars(site_url("admin/services/list-category-icons"), ENT_QUOTES, "UTF-8") . '";

  // Ensure dropdown is inside the modal to avoid Bootstrap focus trap issues.
  if (openPickerBtn && pickerDropdown) {
    const modalContainer = openPickerBtn.closest(".modal");
    (modalContainer || document.body).appendChild(pickerDropdown);
  }

  function positionPicker() {
    if (!openPickerBtn || !pickerDropdown) return;
    const rect = openPickerBtn.getBoundingClientRect();
    const vw = Math.max(document.documentElement.clientWidth || 0, window.innerWidth || 0);
    const ph = pickerDropdown.offsetHeight || 0;
    const belowTop = rect.bottom;
    const aboveTop = rect.top - ph;

    // Prefer showing below; if not enough space, show above
    let top = belowTop + 6;
    if (ph && belowTop + ph + 10 > window.innerHeight) {
      top = Math.max(8, aboveTop);
    }

    let left = rect.left;
    const pickerWidth = 400;
    if (left + pickerWidth + 8 > vw) left = Math.max(8, vw - pickerWidth - 8);

    pickerDropdown.style.top  = top + "px";
    pickerDropdown.style.left = left + "px";
  }

  function openPicker() {
    pickerDropdown.style.display = "block";
    openPickerBtn.setAttribute("aria-expanded", "true");
    pickerSearch.value = "";
    filterItems();
    positionPicker();
    setTimeout(() => { try { pickerSearch.focus(); } catch(e){} }, 0);
  }
  function closePicker() {
    pickerDropdown.style.display = "none";
    openPickerBtn.setAttribute("aria-expanded", "false");
  }

  if (openPickerBtn && pickerDropdown) {
    openPickerBtn.addEventListener("click", function(e){
      e.stopPropagation();
      if (pickerDropdown.style.display === "block") closePicker(); else openPicker();
    });

    // Close on outside click
    document.addEventListener("click", function(event){
      if (!pickerDropdown.contains(event.target) && !openPickerBtn.contains(event.target)) {
        closePicker();
      }
    });

    // Reposition on scroll/resize while open
    ["scroll","resize"].forEach(evt => window.addEventListener(evt, () => {
      if (pickerDropdown.style.display === "block") positionPicker();
    }, { passive: true }));
  }

  // Tabs
  tabs.forEach(tab => {
    tab.addEventListener("click", () => {
      tabs.forEach(t => t.classList.remove("active"));
      panes.forEach(p => p.classList.remove("active"));
      tab.classList.add("active");
      // Use uid to find the correct pane
      const pane = document.getElementById(tab.dataset.tab + "-pane_" + uid);
      if (pane) pane.classList.add("active");
      pickerSearch.value = "";
      filterItems();

      // Lazy load uploaded list when switching to "Uploaded"
      if (tab.dataset.tab === "uploaded") {
        pickerSearch.style.display = "none";
        fetchUploadedIcons();
      } else {
        pickerSearch.style.display = "block";
      }
    });
  });

  function setIconPreviewByType(type, value) {
    if (!iconPreview) return;
    if (type === "icon") {
      iconPreview.innerHTML = `<i class="${value}"></i>`;
      hiddenIconInput.value = value;     // store FA class
    } else if (type === "uploaded") {
      iconPreview.innerHTML = `<img src="${value}" alt="icon" style="width:28px;height:28px;object-fit:contain;">`;
      hiddenIconInput.value = value;     // store URL
    } else if (type === "emoji") {
      iconPreview.textContent = value;   // show emoji
      hiddenIconInput.value = value;     // store emoji char(s)
    }
  }

  // Delegate click from each grid container
  itemsGrids.forEach(grid => {
    grid.addEventListener("click", function(e){
      const item = e.target.closest(".grid-item");
      if (!item) return;
      const type  = item.dataset.type;   // "icon" | "emoji" | "uploaded"
      const value = item.dataset.value;  // FA class | emoji | URL
      setIconPreviewByType(type, value);
      closePicker();
    });
  });

  // Search/filter (pane-aware)
  function filterItems() {
    const filter = (pickerSearch.value || "").toLowerCase().trim();
    // Scope query to current dropdown
    const activePane = pickerDropdown.querySelector(".picker-pane.active");
    if (!activePane) return;
    const items = activePane.querySelectorAll(".grid-item");
    items.forEach(item => {
      const value = (item.dataset.value || "").toLowerCase();
      const searchTerm = (item.dataset.search || "").toLowerCase();

      // Show item if filter is empty, or if it matches the value (for icons) or the search term (for emojis)
      const isVisible = !filter || value.includes(filter) || searchTerm.includes(filter);
      item.style.display = isVisible ? "" : "none";
    });
  }
  if (pickerSearch) {
    pickerSearch.addEventListener("input", filterItems);
  }

  // ---- Uploads ----
  const uploadInput   = document.getElementById("iconUploadInput_" + uid);
  const uploadDrop    = document.getElementById("uploadDrop_" + uid);
  const chooseBtn     = document.getElementById("chooseUploadBtn_" + uid);
  const uploadedGrid  = document.getElementById("uploadedGrid_" + uid);

  function addUploadedThumb(url) {
    const div = document.createElement("div");
    div.className = "grid-item";
    div.dataset.type = "uploaded";
    div.dataset.value = url;
    div.innerHTML = `<img src="${url}" alt="icon">`;
    uploadedGrid.prepend(div);
  }

  async function fetchUploadedIcons() {
    try {
      const res = await fetch(LIST_URL, { credentials: "same-origin" });
      if (!res.ok) return;
      const data = await res.json();
      uploadedGrid.innerHTML = "";
      (data.files || []).forEach(url => addUploadedThumb(url));
    } catch (e) { /* ignore */ }
  }

  function validateFile(file) {
    const maxBytes = 512 * 1024;
    if (file.size > maxBytes) return "File too large (max 512 KB).";

    // Try MIME first; some browsers give empty type for SVG
    const okMimes = ["image/png","image/jpeg","image/gif","image/svg+xml"];
    if (file.type && okMimes.includes(file.type)) return null;

    // Fallback by extension
    const name = (file.name || "").toLowerCase();
    if (name.endsWith(".png") || name.endsWith(".jpg") || name.endsWith(".jpeg") || name.endsWith(".gif") || name.endsWith(".svg")) {
      return null;
    }
    return "Only SVG/PNG/JPG/GIF allowed.";
  }

  async function uploadFile(file) {
    const err = validateFile(file);
    if (err) { alert(err); return; }
    const fd = new FormData();
    fd.append("file", file);

    try {
      const res = await fetch(UPLOAD_URL, { method: "POST", body: fd, credentials: "same-origin" });
      const data = await res.json();
      if (res.ok && data && data.ok && data.url) {
        addUploadedThumb(data.url);
        setIconPreviewByType("uploaded", data.url);
        closePicker();
      } else {
        let errorMsg = (data && data.msg) ? data.msg : "Upload failed.";
        if (data && data.debug) {
            errorMsg += "\\n\\n--- DEBUG INFO ---\\n" + JSON.stringify(data.debug, null, 2);
        }
        alert(errorMsg);
      }
    } catch (e) {
      alert("Upload error. Check server logs for details.");
    }
  }

  if (chooseBtn && uploadInput) {
    chooseBtn.addEventListener("click", () => uploadInput.click());
    uploadInput.addEventListener("change", (e) => {
      const file = e.target.files && e.target.files[0];
      if (file) uploadFile(file);
      e.target.value = "";
    });
  }

  if (uploadDrop) {
    ["dragenter","dragover"].forEach(evt =>
      uploadDrop.addEventListener(evt, e => {
        e.preventDefault(); e.stopPropagation();
        uploadDrop.classList.add("dragover");
      })
    );
    ["dragleave","drop"].forEach(evt =>
      uploadDrop.addEventListener(evt, e => {
        e.preventDefault(); e.stopPropagation();
        uploadDrop.classList.remove("dragover");
      })
    );
    uploadDrop.addEventListener("drop", e => {
      const file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (file) uploadFile(file);
    });
  }
          $(document).ready(function() {
            $("#edit-news-content").summernote({
                height: 200,
                tooltip: false,
                toolbar: [
                    ["style", ["style"]],
                    ["font", ["bold", "italic", "underline", "clear"]],
                    ["para", ["ul", "ol", "paragraph"]],
                    ["insert", ["link", "picture"]],
                    ["view", ["fullscreen", "codeview"]]
                ]
            });
          });
          $("#delete-row").click(function(){
            var action = $(this).attr("data-url");
            swal({
              title: "Are you sure you want to delete?",
              text: "If you confirm, this content will be deleted, it may not be possible to restore it.",
              icon: "warning",
              buttons: true,
              dangerMode: true,
              buttons: ["Close", "Yes, I am sure!"],
            })
            .then((willDelete) => {
              if (willDelete) {
                $.ajax({
                  url:  action,
                  type: "GET",
                  dataType: "json",
                  cache: false,
                  contentType: false,
                  processData: false
                })
                .done(function(result){
                  if( result.s == "error" ){
                    var heading = "Unsuccessful";
                  }else{
                    var heading = "Successful";
                  }
                    $.toast({
                        heading: heading,
                        text: result.m,
                        icon: result.s,
                        loader: true,
                        loaderBg: "#9EC600"
                    });
                    if (result.r!=null) {
                      if( result.time ==null ){ result.time = 3; }
                      setTimeout(function(){
                        window.location.href  = result.r;
                      },result.time*1000);
                    }
                })
                .fail(function(){
                  $.toast({
                      heading: "Unsuccessful",
                      text: "The request could not be fulfilled",
                      icon: "error",
                      loader: true,
                      loaderBg: "#9EC600"
                  });
                });
                /* Content deletion confirmed */
              } else {
                $.toast({
                    heading: "Unsuccessful",
                    text: "Deletion request denied",
                    icon: "error",
                    loader: true,
                    loaderBg: "#9EC600"
                });
              }
            });
          });
})();
</script>
';
echo json_encode(["content" => $return, "title" => "Edit Announcement"]);
