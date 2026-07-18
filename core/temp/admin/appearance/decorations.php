<div class="col-md-9">
  <div class="decorations-container">

    <!-- Page Header Banner -->
    <div class="decorations-header-banner">
      <div class="banner-content">
        <h3 class="banner-title"><i class="fa-solid fa-wand-magic-sparkles"></i> Site Decorations</h3>
        <p class="banner-subtitle">Transform your client interface with festive visual effects, music, and interactive elements.</p>
      </div>
    </div>

    <form action="" method="post" enctype="multipart/form-data" class="decorations-form">
      <input type="hidden" name="_csrf" value="<?php echo $decorationsCsrfToken; ?>">

      <!-- Master Switch Card -->
      <div class="decoration-card master-card">
        <div class="row align-items-center">
          <div class="col-md-8">
            <h4 class="master-title"><i class="fa-solid fa-power-off"></i> Master Switch</h4>
            <p class="master-desc">Toggle all active decoration effects and background music on the client side at once.</p>
          </div>
          <div class="col-md-4 text-right">
            <div class="switch-toggle-wrapper">
              <label class="switch">
                <input type="checkbox" name="is_active" value="1" <?php if($decoration["is_active"] == 1) echo 'checked'; ?>>
                <span class="slider-toggle round"></span>
              </label>
              <span class="switch-status-label"><?php echo ($decoration["is_active"] == 1) ? 'ACTIVE' : 'INACTIVE'; ?></span>
            </div>
          </div>
        </div>
      </div>

      <!-- General Effects Row -->
      <div class="row">
        <!-- Snow Settings -->
        <div class="col-md-4">
          <div class="decoration-card effect-card">
            <div class="card-header-premium">
              <div class="header-icon-title">
                <i class="fa-regular fa-snowflake icon-snow"></i>
                <h5>Snow Effect</h5>
              </div>
              <label class="switch-sm">
                <input type="checkbox" name="snow_fall" value="true" <?php if($decoration["snow_fall"] == 'true') echo 'checked'; ?>>
                <span class="slider-toggle round"></span>
              </label>
            </div>
            <div class="card-body-premium">
              <div class="form-group-premium">
                <label>Quantity <span class="range-val" id="snowflakes-val"><?=htmlspecialchars((string)$decoration["snowflakes"], ENT_QUOTES, 'UTF-8')?></span></label>
                <input type="range" min="10" max="200" class="premium-range" name="snowflakes" value="<?=htmlspecialchars((string)$decoration["snowflakes"], ENT_QUOTES, 'UTF-8')?>" oninput="document.getElementById('snowflakes-val').innerText = this.value">
              </div>
              <div class="form-group-premium">
                <label>Speed <span class="range-val" id="snow-speed-val"><?=htmlspecialchars((string)$decoration["snow_speed"], ENT_QUOTES, 'UTF-8')?></span></label>
                <input type="range" min="1" max="20" class="premium-range" name="snow_speed" value="<?=htmlspecialchars((string)$decoration["snow_speed"], ENT_QUOTES, 'UTF-8')?>" oninput="document.getElementById('snow-speed-val').innerText = this.value">
              </div>
            </div>
          </div>
        </div>

        <!-- Fireworks Settings -->
        <div class="col-md-4">
          <div class="decoration-card effect-card">
            <div class="card-header-premium">
              <div class="header-icon-title">
                <i class="fa-solid fa-fireworks icon-fireworks"></i>
                <h5>Fireworks</h5>
              </div>
              <label class="switch-sm">
                <input type="checkbox" name="fire_works" value="true" <?php if($decoration["fire_works"] == 'true') echo 'checked'; ?>>
                <span class="slider-toggle round"></span>
              </label>
            </div>
            <div class="card-body-premium">
              <div class="form-group-premium">
                <label>Intensity</label>
                <select class="premium-select" name="fire_speed">
                  <option value="slow" <?php if($decoration["fire_speed"] == 'slow') echo 'selected'; ?>>Low Intensity</option>
                  <option value="medium" <?php if($decoration["fire_speed"] == 'medium') echo 'selected'; ?>>Medium Intensity</option>
                  <option value="fast" <?php if($decoration["fire_speed"] == 'fast') echo 'selected'; ?>>High Intensity</option>
                </select>
              </div>
              <div class="form-group-premium">
                <label>Particle Size</label>
                <input type="text" class="premium-input" name="fire_size" value="<?=htmlspecialchars((string)($decoration["fire_size"] ?? ''), ENT_QUOTES, 'UTF-8')?>" placeholder="e.g., 1.5">
              </div>
            </div>
          </div>
        </div>

        <!-- Confetti Settings -->
        <div class="col-md-4">
          <div class="decoration-card effect-card">
            <div class="card-header-premium">
              <div class="header-icon-title">
                <i class="fa-solid fa-sparkles icon-confetti"></i>
                <h5>Confetti Burst</h5>
              </div>
              <label class="switch-sm">
                <input type="checkbox" name="confetti" value="true" <?php if($decoration["confetti"] == 'true') echo 'checked'; ?>>
                <span class="slider-toggle round"></span>
              </label>
            </div>
            <div class="card-body-premium card-body-desc">
              <p class="desc-text">Launches a celebration burst of colorful confetti fragments when the page first loads.</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Second Row: Balloons & Cursor -->
      <div class="row">
        <!-- Balloons Settings -->
        <div class="col-md-6">
          <div class="decoration-card effect-card">
            <div class="card-header-premium">
              <div class="header-icon-title">
                <i class="fa-solid fa-balloon icon-balloons"></i>
                <h5>Celebration Balloons</h5>
              </div>
              <label class="switch-sm">
                <input type="checkbox" name="balloons" value="true" <?php if($decoration["balloons"] == 'true') echo 'checked'; ?>>
                <span class="slider-toggle round"></span>
              </label>
            </div>
            <div class="card-body-premium card-body-desc">
              <p class="desc-text">Releases colourful helium balloons rising continuously from the bottom of the client screen.</p>
            </div>
          </div>
        </div>

        <!-- Cursor Trail Settings -->
        <div class="col-md-6">
          <div class="decoration-card effect-card">
            <div class="card-header-premium">
              <div class="header-icon-title">
                <i class="fa-solid fa-arrow-pointer icon-cursor"></i>
                <h5>Magic Cursor Trail</h5>
              </div>
              <label class="switch-sm">
                <input type="checkbox" name="cursor_trail" value="true" <?php if($decoration["cursor_trail"] == 'true') echo 'checked'; ?>>
                <span class="slider-toggle round"></span>
              </label>
            </div>
            <div class="card-body-premium card-body-desc">
              <p class="desc-text">Attaches a sparkling trailing path of colorful magic dust that follows the user's cursor pointer.</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Festive Lights Settings -->
      <div class="decoration-card row-card">
        <div class="card-header-premium">
          <div class="header-icon-title">
            <i class="fa-regular fa-lightbulb icon-lights"></i>
            <h5>Festive Hanging Lights</h5>
          </div>
          <label class="switch-sm">
            <input type="checkbox" name="garlands" value="true" <?php if($decoration["garlands"] == 'true') echo 'checked'; ?>>
            <span class="slider-toggle round"></span>
          </label>
        </div>
        <div class="card-body-premium pt-3">
          <div class="row">
            <div class="col-md-6">
              <div class="form-group-premium">
                <label>Color Theme Style</label>
                <select class="premium-select" name="gar_style">
                  <option value="classic" <?php if($decoration["gar_style"] == 'classic') echo 'selected'; ?>>Classic Multi-color</option>
                  <option value="warm" <?php if($decoration["gar_style"] == 'warm') echo 'selected'; ?>>Warm White Glow</option>
                  <option value="cool" <?php if($decoration["gar_style"] == 'cool') echo 'selected'; ?>>Cool Blue Ice</option>
                </select>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group-premium">
                <label>Bulb Geometry Shape</label>
                <select class="premium-select" name="gar_shape">
                  <option value="round" <?php if($decoration["gar_shape"] == 'round') echo 'selected'; ?>>Round Spheres</option>
                  <option value="star" <?php if($decoration["gar_shape"] == 'star') echo 'selected'; ?>>Sparkling Stars</option>
                </select>
              </div>
            </div>
          </div>
          <p class="info-footer-text"><i class="fa-solid fa-info-circle"></i> Glowing festive garlands will hang dynamically from the very top of the client viewport.</p>
        </div>
      </div>

      <!-- Background Music Settings -->
      <div class="decoration-card row-card">
        <div class="card-header-premium">
          <div class="header-icon-title">
            <i class="fa-solid fa-music icon-music"></i>
            <h5>Atmosphere Background Music</h5>
          </div>
        </div>
        <div class="card-body-premium pt-3">
          <div class="row align-items-center">
            <div class="col-md-6">
              <div class="form-group-premium">
                <label>Upload Audio File (.mp3, .wav)</label>
                <div class="audio-upload-wrapper">
                  <input type="file" id="music_upload" name="music_upload" class="audio-input-hidden" style="display: none !important; opacity: 0 !important; width: 0 !important; height: 0 !important; position: absolute !important;" accept="audio/*">
                  <label for="music_upload" class="audio-upload-btn">
                    <i class="fa-solid fa-cloud-arrow-up"></i> Choose Audio File
                  </label>
                  <span id="audio-file-name" class="audio-file-name">
                    <?=htmlspecialchars(basename((string)($decoration["music_file"] ?? '')), ENT_QUOTES, 'UTF-8')?>
                  </span>
                </div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-group-premium">
                <label>Playback Volume <span class="range-val" id="music-vol-val"><?=htmlspecialchars((string)($decoration["music_volume"] ?? '50'), ENT_QUOTES, 'UTF-8')?>%</span></label>
                <input type="range" min="0" max="100" class="premium-range" name="music_volume" value="<?=htmlspecialchars((string)($decoration["music_volume"] ?? '50'), ENT_QUOTES, 'UTF-8')?>" oninput="document.getElementById('music-vol-val').innerText = this.value + '%'">
              </div>
            </div>
          </div>
          <?php if(!empty($decoration["music_file"])): ?>
            <div class="audio-preview-player">
              <audio controls class="w-100" style="height: 36px; border-radius: 8px;">
                <source src="<?= $decoration["music_file"] ?>" type="audio/mpeg">
                Your browser does not support the audio element.
              </audio>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Floating 3D Toys Settings -->
      <div class="decoration-card row-card mb-4">
        <div class="card-header-premium">
          <div class="header-icon-title">
            <i class="fa-solid fa-gift icon-toys"></i>
            <h5>Floating 3D Toys Effect</h5>
          </div>
          <label class="switch-sm">
            <input type="checkbox" name="toys" value="true" <?php if($decoration["toys"] == 'true') echo 'checked'; ?>>
            <span class="slider-toggle round"></span>
          </label>
        </div>
        <div class="card-body-premium pt-3">
          <div class="row">
            <div class="col-md-4">
              <div class="form-group-premium">
                <label>Toy Scale Size (pixels)</label>
                <input type="number" class="premium-input" name="toy_size" value="<?=htmlspecialchars((string)($decoration["toy_size"] ?? ''), ENT_QUOTES, 'UTF-8')?>" placeholder="e.g. 50">
              </div>
            </div>
            <div class="col-md-4">
              <div class="form-group-premium">
                <label>Rising Speed Factor</label>
                <input type="number" class="premium-input" name="toy_speed" value="<?=htmlspecialchars((string)($decoration["toy_speed"] ?? ''), ENT_QUOTES, 'UTF-8')?>" placeholder="e.g. 3">
              </div>
            </div>
            <div class="col-md-4">
              <div class="form-group-premium">
                <label>Launch Animation Mode</label>
                <select class="premium-select" name="toy_launch">
                  <option value="infinite" <?php if($decoration["toy_launch"] == 'infinite') echo 'selected'; ?>>Continuous Loop</option>
                  <option value="1" <?php if($decoration["toy_launch"] == '1') echo 'selected'; ?>>Burst Once on Load</option>
                </select>
              </div>
            </div>
          </div>

          <hr class="premium-divider">

          <div class="toy-selection-header">
            <h5>Select Active Objects</h5>
            <p class="desc-text text-left">Select which high-quality floating shapes will rise up the screen.</p>
          </div>

          <div class="toy-grid-premium">
            <?php
            $toys_list = ['a','b','c','d','e','f','g','h','i','j','k','l'];
            $toy_names = [
                'a' => 'Present', 'b' => 'Santa Claus', 'c' => 'Xmas Tree',
                'd' => 'Snowman', 'e' => 'Gold Star', 'f' => 'Jingle Bell',
                'g' => 'Stocking', 'h' => 'Reindeer', 'i' => 'Candy Cane',
                'j' => 'Snowglobe', 'k' => 'Ribbon Wreath', 'l' => 'Gingerbread'
            ];
            $emojis = [
                'a' => '🎁', 'b' => '🎅', 'c' => '🎄',
                'd' => '⛄', 'e' => '🌟', 'f' => '🔔',
                'g' => '🧦', 'h' => '🦌', 'i' => '🍬',
                'j' => '🔮', 'k' => '🎀', 'l' => '🍪'
            ];
            foreach($toys_list as $t):
            ?>
            <div class="toy-item-premium">
              <input type="checkbox" id="toy_<?=$t?>" name="toy_<?=$t?>" value="1" <?php if($decoration["toy_".$t] == 1) echo 'checked'; ?>>
              <label for="toy_<?=$t?>" class="toy-label">
                <div class="toy-indicator-badge"><i class="fa-solid fa-check"></i></div>
                <div class="toy-preview-emoji">
                  <span><?=$emojis[$t]?></span>
                </div>
                <span class="toy-name-text"><?=$toy_names[$t]?></span>
              </label>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Action Panel -->
      <div class="action-footer-panel">
        <button type="submit" class="btn-premium-action"><i class="fa-solid fa-floppy-disk"></i> Apply Settings</button>
      </div>
    </form>
  </div>
</div>

<style>
/* ==========================================================================
   PREMIUM CUSTOM STYLING FOR SITE DECORATIONS DASHBOARD
   ========================================================================== */

.decorations-container {
    background: #f8fafc;
    border-radius: 16px;
    padding: 8px;
    box-shadow: 0 4px 25px rgba(0, 0, 0, 0.02);
}

/* Header Banner */
.decorations-header-banner {
    background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 50%, #c084fc 100%);
    border-radius: 14px;
    padding: 28px 24px;
    margin-bottom: 24px;
    color: #ffffff;
    box-shadow: 0 8px 20px rgba(79, 70, 229, 0.15);
    position: relative;
    overflow: hidden;
}
.decorations-header-banner::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -20%;
    width: 300px;
    height: 300px;
    background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, transparent 70%);
    border-radius: 50%;
}
.banner-title {
    margin: 0 0 6px 0;
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.5px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.banner-subtitle {
    margin: 0;
    font-size: 14px;
    opacity: 0.9;
    font-weight: 400;
}

/* Base Decoration Cards */
.decoration-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.02), 0 4px 6px -2px rgba(0, 0, 0, 0.01);
    transition: transform 0.3s, box-shadow 0.3s;
}
.decoration-card:hover {
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.03), 0 10px 10px -5px rgba(0, 0, 0, 0.02);
}

/* Master Card Highlight */
.master-card {
    background: linear-gradient(to right, #ffffff, #fcfdff);
    border-left: 5px solid #4f46e5;
}
.master-title {
    margin: 0 0 4px 0;
    font-size: 18px;
    font-weight: 700;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 8px;
}
.master-desc {
    margin: 0;
    color: #64748b;
    font-size: 13.5px;
}

/* Card Header & Body */
.card-header-premium {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #f1f5f9;
    padding-bottom: 14px;
    margin-bottom: 16px;
}
.header-icon-title {
    display: flex;
    align-items: center;
    gap: 10px;
}
.header-icon-title i {
    font-size: 18px;
    padding: 8px;
    border-radius: 8px;
    background: #f8fafc;
}
.header-icon-title h5 {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
    color: #1e293b;
}

/* Icon specific theme colors */
.icon-snow { color: #38bdf8; background: #f0f9ff !important; }
.icon-fireworks { color: #f43f5e; background: #fff1f2 !important; }
.icon-confetti { color: #eab308; background: #fef9c3 !important; }
.icon-balloons { color: #ec4899; background: #fdf2f8 !important; }
.icon-cursor { color: #a855f7; background: #faf5ff !important; }
.icon-lights { color: #f97316; background: #fff7ed !important; }
.icon-toys { color: #10b981; background: #ecfdf5 !important; }
.icon-music { color: #6366f1; background: #e0e7ff !important; }

/* Switch Style Toggle Switches */
.switch-toggle-wrapper {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
}
.switch-status-label {
    font-size: 12px;
    font-weight: 800;
    color: #4f46e5;
    letter-spacing: 1px;
}
.switch {
    position: relative;
    display: inline-block;
    width: 60px;
    height: 32px;
}
.switch input {
    opacity: 0;
    width: 0;
    height: 0;
}
.slider-toggle {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #cbd5e1;
    transition: .4s;
    border-radius: 34px;
}
.slider-toggle:before {
    position: absolute;
    content: "";
    height: 24px;
    width: 24px;
    left: 4px;
    bottom: 4px;
    background-color: white;
    transition: .4s;
    border-radius: 50%;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
input:checked + .slider-toggle {
    background-color: #4f46e5;
}
input:focus + .slider-toggle {
    box-shadow: 0 0 1px #4f46e5;
}
input:checked + .slider-toggle:before {
    transform: translateX(28px);
}

/* Smaller Switch */
.switch-sm {
    position: relative;
    display: inline-block;
    width: 48px;
    height: 26px;
}
.switch-sm input {
    opacity: 0;
    width: 0;
    height: 0;
}
.switch-sm .slider-toggle:before {
    height: 18px;
    width: 18px;
    left: 4px;
    bottom: 4px;
}
.switch-sm input:checked + .slider-toggle:before {
    transform: translateX(22px);
}

/* Premium Inputs and Select Fields */
.premium-select, .premium-input {
    width: 100%;
    height: 44px;
    padding: 10px 14px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    font-size: 13.5px;
    color: #334155;
    font-weight: 500;
    transition: border-color 0.2s, box-shadow 0.2s;
    outline: none;
}
.premium-select:focus, .premium-input:focus {
    border-color: #4f46e5;
    box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
}

/* Premium Range Sliders */
.form-group-premium {
    margin-bottom: 16px;
}
.form-group-premium label {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    font-weight: 600;
    color: #475569;
    margin-bottom: 8px;
}
.range-val {
    color: #4f46e5;
    font-weight: 700;
}
.premium-range {
    -webkit-appearance: none;
    width: 100%;
    height: 6px;
    border-radius: 4px;
    background: #e2e8f0;
    outline: none;
    transition: background 450ms ease-in;
}
.premium-range::-webkit-slider-thumb {
    -webkit-appearance: none;
    appearance: none;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #4f46e5;
    cursor: pointer;
    box-shadow: 0 1px 4px rgba(79, 70, 229, 0.4);
    transition: transform 0.1s;
}
.premium-range::-webkit-slider-thumb:hover {
    transform: scale(1.2);
}

/* Card Descriptions */
.card-body-desc {
    display: flex;
    align-items: center;
    min-height: 80px;
}
.desc-text {
    margin: 0;
    font-size: 13px;
    color: #64748b;
    line-height: 1.6;
}
.info-footer-text {
    font-size: 12px;
    color: #64748b;
    margin-top: 14px;
    margin-bottom: 0;
}

/* Custom Audio Upload */
.audio-upload-wrapper {
    display: flex;
    align-items: center;
    gap: 12px;
}
.audio-input-hidden {
    display: none !important;
    opacity: 0 !important;
    width: 0 !important;
    height: 0 !important;
    position: absolute !important;
    pointer-events: none !important;
}
.audio-upload-btn {
    display: inline-block;
    padding: 10px 18px;
    background: #f1f5f9;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    color: #334155;
    transition: background 0.2s, border-color 0.2s;
    margin: 0;
    white-space: nowrap;
    flex-shrink: 0;
}
.audio-upload-btn:hover {
    background: #e2e8f0;
    border-color: #94a3b8;
}
.audio-file-name {
    font-size: 12.5px;
    color: #475569;
    font-weight: 500;
    word-break: break-all;
    flex: 1;
    min-width: 0;
}
.audio-preview-player {
    margin-top: 14px;
    padding: 10px;
    background: #f8fafc;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
}

/* Premium Dividers */
.premium-divider {
    border-top: 1px solid #f1f5f9;
    margin: 20px 0;
}

/* Premium Toy Selection Grid */
.toy-selection-header {
    margin-bottom: 16px;
}
.toy-selection-header h5 {
    margin: 0 0 4px 0;
    font-size: 14px;
    font-weight: 700;
    color: #1e293b;
}
.toy-grid-premium {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
    gap: 12px;
}
.toy-item-premium input[type="checkbox"] {
    display: none;
}
.toy-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    cursor: pointer;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px 10px;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    background: #ffffff;
    position: relative;
    margin: 0;
    user-select: none;
}
.toy-label:hover {
    border-color: #cbd5e1;
    transform: translateY(-4px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.04);
}
.toy-preview-emoji {
    font-size: 38px;
    line-height: 1;
    margin-bottom: 8px;
    transition: transform 0.3s;
}
.toy-label:hover .toy-preview-emoji {
    transform: scale(1.15) rotate(5deg);
}
.toy-name-text {
    font-size: 12px;
    font-weight: 700;
    color: #475569;
    text-align: center;
}
.toy-indicator-badge {
    position: absolute;
    top: 6px;
    right: 6px;
    width: 16px;
    height: 16px;
    background: #e2e8f0;
    color: #ffffff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 9px;
    transition: background 0.2s, transform 0.2s;
}

/* Checked Toy State Styling */
.toy-item-premium input[type="checkbox"]:checked + .toy-label {
    border-color: #4f46e5;
    background: #f5f3ff;
    box-shadow: 0 8px 20px rgba(79, 70, 229, 0.08);
}
.toy-item-premium input[type="checkbox"]:checked + .toy-label .toy-indicator-badge {
    background: #4f46e5;
    transform: scale(1.1);
}
.toy-item-premium input[type="checkbox"]:checked + .toy-label .toy-name-text {
    color: #4f46e5;
}

/* Action Footer Panel */
.action-footer-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 16px;
    display: flex;
    justify-content: flex-end;
    margin-top: 8px;
}
.btn-premium-action {
    background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
    color: #ffffff;
    border: none;
    border-radius: 10px;
    padding: 12px 30px;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 4px 14px rgba(79, 70, 229, 0.3);
    transition: transform 0.2s, box-shadow 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.btn-premium-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(79, 70, 229, 0.45);
}
.btn-premium-action:active {
    transform: translateY(0);
}
</style>

<script>
document.getElementById('music_upload').addEventListener('change', function() {
    var fileName = this.files[0] ? this.files[0].name : 'No audio file uploaded';
    document.getElementById('audio-file-name').innerText = fileName;
});
</script>
