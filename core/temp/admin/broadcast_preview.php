        <div class="bf-preview-card">
          <div class="preview-card-banner">
            <div>
              <h5><i class="fa-solid fa-display"></i> Live preview</h5>
              <p>Updates as you type. This is how the popup looks to users.</p>
            </div>
            <div class="bf-preview-tools">
              <div class="bf-device-toggle" role="group" aria-label="Preview device">
                <button type="button" class="is-active" data-device="desktop" aria-pressed="true" title="Desktop"><i class="fa-solid fa-desktop"></i></button>
                <button type="button" data-device="mobile" aria-pressed="false" title="Mobile"><i class="fa-solid fa-mobile-screen"></i></button>
              </div>
              <button type="button" class="bf-replay" id="bfReplay" title="Replay entrance animation"><i class="fa-solid fa-rotate-right"></i> Replay</button>
            </div>
          </div>

          <!-- Simulated Screen Viewport -->
          <div class="simulated-viewport-backdrop sim-backdrop-dimmed" id="viewport-backdrop">
            <div class="bf-fake-page" aria-hidden="true">
              <span></span><span></span><span></span><span></span>
            </div>

            <!-- Popup replica of the client-side SweetAlert2 broadcast -->
            <div class="preview-cyberpunk-popup pos-center" id="preview-popup">
              <div class="preview-cyberpunk-wrapper">
                <div class="preview-corner-accent top-left"></div>
                <div class="preview-corner-accent top-right"></div>
                <div class="preview-corner-accent bottom-left"></div>
                <div class="preview-corner-accent bottom-right"></div>
                <div class="preview-glow-effect"></div>

                <div class="preview-icon-container" id="preview-icon-box">
                  <i class="fa-solid fa-circle-info preview-icon-info" id="preview-icon-graphic"></i>
                </div>

                <h2 class="preview-title" id="preview-title-text">ANNOUNCEMENT</h2>
                <div class="preview-divider"></div>
                <div class="preview-description" id="preview-desc-body">
                  Enter your message in the editor to see it render here.
                </div>

                <div class="preview-actions">
                  <button type="button" class="preview-btn-confirm" id="preview-confirm-btn-el">PROCEED</button>
                  <button type="button" class="preview-btn-cancel" id="preview-cancel-btn-el">DISMISS</button>
                </div>
                <div class="bf-timer" id="bfTimer" hidden><span></span></div>
              </div>
            </div>
          </div>
        </div>

        <div class="bf-summary-card">
          <h5><i class="fa-solid fa-list-check"></i> At a glance</h5>
          <ul class="bf-summary" id="bfSummary">
            <li data-key="audience"><i class="fa-solid fa-users"></i><span>Everyone</span></li>
            <li data-key="pages"><i class="fa-solid fa-globe"></i><span>All pages</span></li>
            <li data-key="start"><i class="fa-solid fa-play"></i><span>Goes live when saved</span></li>
            <li data-key="expiry"><i class="fa-regular fa-calendar-xmark"></i><span>No expiry set</span></li>
            <li data-key="behaviour"><i class="fa-solid fa-hand-pointer"></i><span>Closed by the user</span></li>
          </ul>
          <div class="bf-checklist" id="bfChecklist" aria-live="polite"></div>
        </div>
