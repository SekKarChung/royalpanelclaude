<div class="col-md-9">
  <div class="panel panel-default">
    <div class="panel-heading">
        <h3 class="panel-title"><i class="fa fa-magic"></i> Site Decorations</h3>
    </div>
    <div class="panel-body">
      <form action="" method="post" enctype="multipart/form-data">

        <div class="decoration-card master-switch">
            <div class="row align-items-center">
                <div class="col-md-9">
                    <h4><i class="fa fa-power-off"></i> Master Switch</h4>
                    <p class="text-muted mb-0">Enable or disable all decoration effects on the client side.</p>
                </div>
                <div class="col-md-3 text-right">
                    <select class="form-control input-lg" name="is_active" style="font-weight:bold; color: #333;">
                        <option value="1" <?php if($decoration["is_active"] == 1) echo 'selected'; ?>>✅ ENABLED</option>
                        <option value="0" <?php if($decoration["is_active"] == 0) echo 'selected'; ?>>❌ DISABLED</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Snow Settings -->
            <div class="col-md-4">
                <div class="decoration-card">
                    <div class="card-header">
                        <h4><i class="fa fa-snowflake-o"></i> Snow Effect</h4>
                        <select class="form-control input-sm pull-right" name="snow_fall" style="width: 100px;">
                            <option value="true" <?php if($decoration["snow_fall"] == 'true') echo 'selected'; ?>>On</option>
                            <option value="false" <?php if($decoration["snow_fall"] == 'false') echo 'selected'; ?>>Off</option>
                        </select>
                    </div>
                    <div class="card-body">
                        <div class="form-group">
                            <label>Quantity</label>
                            <input type="range" min="10" max="200" class="form-control-range" name="snowflakes" value="<?=$decoration["snowflakes"]?>" oninput="this.nextElementSibling.value = this.value">
                            <output><?=$decoration["snowflakes"]?></output> flakes
                        </div>
                        <div class="form-group">
                            <label>Speed</label>
                            <input type="range" min="1" max="20" class="form-control-range" name="snow_speed" value="<?=$decoration["snow_speed"]?>" oninput="this.nextElementSibling.value = this.value">
                            <output><?=$decoration["snow_speed"]?></output>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Fireworks Settings -->
            <div class="col-md-4">
                <div class="decoration-card">
                    <div class="card-header">
                        <h4><i class="fa fa-star"></i> Fireworks</h4>
                        <select class="form-control input-sm pull-right" name="fire_works" style="width: 100px;">
                            <option value="true" <?php if($decoration["fire_works"] == 'true') echo 'selected'; ?>>On</option>
                            <option value="false" <?php if($decoration["fire_works"] == 'false') echo 'selected'; ?>>Off</option>
                        </select>
                    </div>
                    <div class="card-body">
                         <div class="form-group">
                            <label>Intensity</label>
                            <select class="form-control" name="fire_speed">
                                <option value="slow" <?php if($decoration["fire_speed"] == 'slow') echo 'selected'; ?>>Low</option>
                                <option value="medium" <?php if($decoration["fire_speed"] == 'medium') echo 'selected'; ?>>Medium</option>
                                <option value="fast" <?php if($decoration["fire_speed"] == 'fast') echo 'selected'; ?>>High</option>
                            </select>
                        </div>
                        <div class="form-group">
                             <label>Particle Size</label>
                             <input type="text" class="form-control" name="fire_size" value="<?=$decoration["fire_size"]?>">
                        </div>
                    </div>
                </div>
            </div>

             <!-- Confetti Settings -->
             <div class="col-md-4">
                <div class="decoration-card">
                    <div class="card-header">
                        <h4><i class="fa fa-glass"></i> Confetti</h4>
                        <select class="form-control input-sm pull-right" name="confetti" style="width: 100px;">
                            <option value="true" <?php if($decoration["confetti"] == 'true') echo 'selected'; ?>>On</option>
                            <option value="false" <?php if($decoration["confetti"] == 'false') echo 'selected'; ?>>Off</option>
                        </select>
                    </div>
                    <div class="card-body">
                        <p class="text-muted">Colorful paper burst effect on page load.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-4">
             <!-- Balloons Settings -->
             <div class="col-md-6">
                <div class="decoration-card">
                    <div class="card-header">
                        <h4><i class="fa fa-birthday-cake"></i> Celebration Balloons</h4>
                        <select class="form-control input-sm pull-right" name="balloons" style="width: 100px;">
                            <option value="true" <?php if($decoration["balloons"] == 'true') echo 'selected'; ?>>On</option>
                            <option value="false" <?php if($decoration["balloons"] == 'false') echo 'selected'; ?>>Off</option>
                        </select>
                    </div>
                    <div class="card-body">
                        <p class="text-muted">Colorful balloons rising from the bottom of the screen.</p>
                    </div>
                </div>
            </div>

             <!-- Cursor Trail Settings -->
             <div class="col-md-6">
                <div class="decoration-card">
                    <div class="card-header">
                        <h4><i class="fa fa-magic"></i> Magic Cursor</h4>
                        <select class="form-control input-sm pull-right" name="cursor_trail" style="width: 100px;">
                            <option value="true" <?php if($decoration["cursor_trail"] == 'true') echo 'selected'; ?>>On</option>
                            <option value="false" <?php if($decoration["cursor_trail"] == 'false') echo 'selected'; ?>>Off</option>
                        </select>
                    </div>
                    <div class="card-body">
                        <p class="text-muted">Add a sparkling trail that follows the user's mouse cursor.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lights Settings -->
        <div class="decoration-card mt-4">
             <div class="card-header">
                 <h4><i class="fa fa-lightbulb-o"></i> Festive Lights</h4>
                 <select class="form-control input-sm pull-right" name="garlands" style="width: 100px;">
                     <option value="true" <?php if($decoration["garlands"] == 'true') echo 'selected'; ?>>On</option>
                     <option value="false" <?php if($decoration["garlands"] == 'false') echo 'selected'; ?>>Off</option>
                 </select>
             </div>
             <div class="card-body">
                 <div class="row">
                     <div class="col-md-6">
                         <div class="form-group">
                             <label>Light Style</label>
                             <select class="form-control" name="gar_style">
                                 <option value="classic" <?php if($decoration["gar_style"] == 'classic') echo 'selected'; ?>>Classic Multi-color</option>
                                 <option value="warm" <?php if($decoration["gar_style"] == 'warm') echo 'selected'; ?>>Warm White</option>
                                 <option value="cool" <?php if($decoration["gar_style"] == 'cool') echo 'selected'; ?>>Cool Blue</option>
                             </select>
                         </div>
                     </div>
                     <div class="col-md-6">
                         <div class="form-group">
                             <label>Bulb Shape</label>
                             <select class="form-control" name="gar_shape">
                                 <option value="round" <?php if($decoration["gar_shape"] == 'round') echo 'selected'; ?>>Round</option>
                                 <option value="star" <?php if($decoration["gar_shape"] == 'star') echo 'selected'; ?>>Star</option>
                             </select>
                         </div>
                     </div>
                 </div>
                 <p class="text-muted"><i class="fa fa-info-circle"></i> Lights will hang from the top of the screen.</p>
             </div>
         </div>

        <!-- Toys Settings -->
        <div class="decoration-card mt-4">
             <div class="card-header">
                <h4><i class="fa fa-gift"></i> Floating 3D Toys</h4>
                <select class="form-control input-sm pull-right" name="toys" style="width: 100px;">
                    <option value="true" <?php if($decoration["toys"] == 'true') echo 'selected'; ?>>On</option>
                    <option value="false" <?php if($decoration["toys"] == 'false') echo 'selected'; ?>>Off</option>
                </select>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Size (px)</label>
                            <input type="number" class="form-control" name="toy_size" value="<?=$decoration["toy_size"]?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                         <div class="form-group">
                            <label>Animation Speed</label>
                            <input type="number" class="form-control" name="toy_speed" value="<?=$decoration["toy_speed"]?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                         <div class="form-group">
                            <label>Launch Mode</label>
                             <select class="form-control" name="toy_launch">
                                <option value="infinite" <?php if($decoration["toy_launch"] == 'infinite') echo 'selected'; ?>>Infinite Loop</option>
                                <option value="1" <?php if($decoration["toy_launch"] == '1') echo 'selected'; ?>>Once on Load</option>
                             </select>
                        </div>
                    </div>
                </div>

                <hr>
                <h5>Select Active Toys</h5>
                <p class="text-muted">Select the high-quality 3D toys you want to display.</p>
                <div class="toy-grid">
                    <?php 
                    $toys_list = ['a','b','c','d','e','f','g','h','i','j','k','l'];
                    // Placeholder images for now - in real usage these should be paths to actual PNGs
                    $toy_names = [
                        'a' => 'Present', 'b' => 'Santa', 'c' => 'Tree', 
                        'd' => 'Snowman', 'e' => 'Star', 'f' => 'Bell',
                        'g' => 'Sock', 'h' => 'Reindeer', 'i' => 'Candy',
                        'j' => 'Ball', 'k' => 'Wreath', 'l' => 'Gingerbread'
                    ];
                    foreach($toys_list as $t): 
                    ?>
                    <div class="toy-item">
                        <input type="checkbox" id="toy_<?=$t?>" name="toy_<?=$t?>" value="1" <?php if($decoration["toy_".$t] == 1) echo 'checked'; ?>>
                        <label for="toy_<?=$t?>">
                            <div class="toy-preview">
                                <!-- Using colorful emoji as placeholders for 3D feel until images uploaded -->
                                <span style="font-size: 40px;">
                                <?php 
                                    $emojis = [
                                        'a' => '🎁', 'b' => '🎅', 'c' => '🎄', 
                                        'd' => '⛄', 'e' => '🌟', 'f' => '🔔',
                                        'g' => '🧦', 'h' => '🦌', 'i' => '🍬',
                                        'j' => '🔮', 'k' => '🎀', 'l' => '🍪'
                                    ];
                                    echo $emojis[$t];
                                ?>
                                </span>
                            </div>
                            <span><?=$toy_names[$t]?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <hr>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><i class="fa fa-save"></i> Save Decoration Settings</button>
      </form>
    </div>
  </div>
</div>

<style>
.decoration-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
    height: 100%;
}
.master-switch {
    background: #f8f9fa;
    border-left: 5px solid #337ab7;
    height: auto;
}
.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #eee;
    padding-bottom: 15px;
    margin-bottom: 15px;
}
.card-header h4 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: #555;
}
.toy-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
}
.toy-item {
    flex: 0 0 calc(16.666% - 15px);
    text-align: center;
}
.toy-item input[type="checkbox"] {
    display: none;
}
.toy-item label {
    display: block;
    cursor: pointer;
    border: 2px solid transparent;
    border-radius: 8px;
    padding: 10px;
    transition: all 0.2s;
    background: #fafafa;
}
.toy-item input[type="checkbox"]:checked + label {
    background: #e3f2fd;
    border-color: #2196f3;
    transform: scale(1.05);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}
.toy-preview {
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 5px;
}
</style>
