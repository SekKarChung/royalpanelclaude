document.addEventListener('DOMContentLoaded', function() {
    // Initialize mobile sidebar functionality
    initializeMobileSidebar();

    // Initialize all functionality after DOM is loaded
    initializeSidebarFunctionality();
    initializeDropdowns();
    initializeMobileMenuFunctionality();
    initializeResponsiveBehavior();
    initializeBrandNameCollapse();

    // Mobile Sidebar for Non-Auth Users
    function initializeMobileSidebar() {
      const mobileToggle = document.getElementById('mobileMenuToggle');
      const mobileSidebar = document.getElementById('mobileSidebarNonauth');
      const sidebarOverlay = document.getElementById('mobileSidebarOverlay');
      const closeButton = document.getElementById('mobileSidebarClose');

      if (!mobileToggle || !mobileSidebar || !sidebarOverlay || !closeButton) {
        return;
      }

      const openClasses = ['active'];

      function openMobileSidebar() {
        mobileSidebar.classList.add(...openClasses);
        sidebarOverlay.classList.add(...openClasses);
        mobileToggle.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
      }

      function closeMobileSidebar() {
        mobileSidebar.classList.remove(...openClasses);
        sidebarOverlay.classList.remove(...openClasses);
        mobileToggle.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
      }

      mobileToggle.addEventListener('click', (e) => {
        e.stopPropagation();
        if (mobileSidebar.classList.contains('active')) {
          closeMobileSidebar();
        } else {
          openMobileSidebar();
        }
      });

      closeButton.addEventListener('click', (e) => {
        e.stopPropagation();
        closeMobileSidebar();
      });

      sidebarOverlay.addEventListener('click', (e) => {
        e.stopPropagation();
        closeMobileSidebar();
      });

      // Close on ESC key
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && mobileSidebar.classList.contains('active')) {
          closeMobileSidebar();
        }
      });

      // Close sidebar when clicking on navigation links
      const mobileNavLinks = document.querySelectorAll('.nonauth-sidebar__nav-link');
      mobileNavLinks.forEach(link => {
        link.addEventListener('click', () => {
          closeMobileSidebar();
        });
      });
    }

    // Initialize brand name collapse functionality
    function initializeBrandNameCollapse() {
      const brandLink = document.querySelector('.app-sidebar .sidebar-header .app-sb-content a:not(:has(img))');
      if (brandLink) {
        const brandText = brandLink.textContent.trim();
        const firstChar = brandText.charAt(0).toUpperCase();
        brandLink.setAttribute('data-first-char', firstChar);

        // Add title attribute for tooltip on hover
        brandLink.setAttribute('title', brandText);

        // Add aria-label for accessibility
        brandLink.setAttribute('aria-label', brandText);

        // Add a special class to indicate it's ready
        brandLink.classList.add('brand-initial-ready');
      }
    }

    // Sidebar functionality for authenticated users
    function initializeSidebarFunctionality() {
      if (!document.querySelector('.app-container')) return;

      const sidebarToggleBtn = document.getElementById('sidebarToggleBtn');
      const appContainer = document.getElementById('appContainer');
      const closeSidebarBtn = document.getElementById('closeSidebarBtn');
      const dashBtn = document.getElementById('dashMenuBtn') || document.querySelector('.dash-menu-btn');

      // Mobile sidebar toggle
      if (sidebarToggleBtn && !sidebarToggleBtn.dataset.bound) {
        sidebarToggleBtn.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          toggleSidebar();
        });
        sidebarToggleBtn.dataset.bound = '1';
      }

      // Close sidebar button
      if (closeSidebarBtn) {
        closeSidebarBtn.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          if (appContainer) {
            appContainer.classList.remove('sidebar-open');
          }
        });
      }

      // Desktop sidebar collapse/expand (guard to avoid duplicate listeners)
      if (dashBtn && !dashBtn.dataset.bound) {
        dashBtn.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          collapseSidebar();
        });
        dashBtn.dataset.bound = '1';
      }

      // Make collapseSidebar globally available
      window.collapseSidebar = collapseSidebar;


      // Close sidebar when clicking outside on mobile
      document.addEventListener('click', function(event) {
        if (window.innerWidth < 992 && appContainer && appContainer.classList.contains('sidebar-open')) {
          const sidebar = appContainer.querySelector('.app-sidebar');
          if (sidebar && !sidebar.contains(event.target) &&
              sidebarToggleBtn && !sidebarToggleBtn.contains(event.target)) {
            appContainer.classList.remove('sidebar-open');
          }
        }
      });
    }

    // Initialize dropdown functionality
    function initializeDropdowns() {
      if (window.__dropdownsInitialized) return;

      // Remove any existing event handlers to prevent duplicates
      document.removeEventListener('click', handleDropdownClick);
      document.removeEventListener('click', handleOutsideClick);

      // Add event handlers
      document.addEventListener('click', handleDropdownClick);
      document.addEventListener('click', handleOutsideClick);
      window.__dropdownsInitialized = true;
    }

    // Handle dropdown toggle clicks
    function handleDropdownClick(e) {
      const toggle = e.target.closest('.dropdown-toggle');
      if (!toggle) return;

      e.preventDefault();
      e.stopPropagation();

      const dropdown = toggle.closest('.dropdown');
      const menu = dropdown.querySelector('.dropdown-menu');

      if (!menu) return;

      const isOpen = menu.classList.contains('show');

      // Close all other dropdowns
      document.querySelectorAll('.dropdown-menu.show').forEach(openMenu => {
        if (openMenu !== menu) {
          openMenu.classList.remove('show');
          const openToggle = openMenu.closest('.dropdown').querySelector('.dropdown-toggle');
          if (openToggle) openToggle.setAttribute('aria-expanded', 'false');
        }
      });

      // Toggle current dropdown
      if (isOpen) {
        menu.classList.remove('show');
        toggle.setAttribute('aria-expanded', 'false');
      } else {
        menu.classList.add('show');
        toggle.setAttribute('aria-expanded', 'true');

        // Position dropdown to prevent overflow
        positionDropdown(dropdown, menu);
      }
    }

    // Lightweight self-test to catch header issues without disrupting UX
    function runHeaderSelfTest() {
      try {
        var header = document.querySelector('.app-header, .header');
        if (!header) {
          if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Header element not found', url: location.href });
          return;
        }

        // Test: at least one dropdown opens and closes
        var anyDropdown = document.querySelector('.app-header .dropdown, .header .dropdown');
        if (anyDropdown) {
          var t = anyDropdown.querySelector('.dropdown-toggle');
          var m = anyDropdown.querySelector('.dropdown-menu');
          if (t && m) {
            var initiallyOpen = m.classList.contains('show');
            try { t.click(); } catch(_) {}
            setTimeout(function() {
              var opened = m.classList.contains('show');
              // Close back
              try { t.click(); } catch(_) {}
              if (!initiallyOpen && !opened) {
                if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Dropdown did not toggle', url: location.href });
              }
            }, 0);
          } else if (window.__logClientError) {
            window.__logClientError({ type: 'self_test', message: 'Dropdown structure missing', url: location.href });
          }
        }

        // Test: sidebar toggle button exists for auth layout and does not throw
        var sidebarBtn = document.getElementById('sidebarToggleBtn') || document.getElementById('sidebarToggle');
        if (document.querySelector('.app-container') && !sidebarBtn) {
          if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Sidebar toggle button not found', url: location.href });
        }
      } catch (err) {
        if (window.__logClientError) window.__logClientError({ type: 'self_test', message: 'Self-test error: ' + err.message, stack: err.stack, url: location.href });
      }
    }

    // Handle clicks outside dropdowns
    function handleOutsideClick(e) {
      if (!e.target.closest('.dropdown')) {
        document.querySelectorAll('.dropdown-menu.show').forEach(menu => {
          menu.classList.remove('show');
          const toggle = menu.closest('.dropdown').querySelector('.dropdown-toggle');
          if (toggle) toggle.setAttribute('aria-expanded', 'false');
        });
      }
    }

    // Position dropdown to prevent viewport overflow
    function positionDropdown(dropdown, menu) {
      const rect = dropdown.getBoundingClientRect();
      const menuRect = menu.getBoundingClientRect();
      const viewportWidth = window.innerWidth;
      const viewportHeight = window.innerHeight;

      // Reset positioning
      menu.style.left = '';
      menu.style.right = '';
      menu.style.top = '';
      menu.style.bottom = '';

      // Check horizontal overflow
      if (rect.left + menuRect.width > viewportWidth) {
        menu.classList.add('dropdown-menu-right');
      } else {
        menu.classList.remove('dropdown-menu-right');
      }

      // Check vertical overflow
      if (rect.bottom + menuRect.height > viewportHeight) {
        menu.style.bottom = '100%';
        menu.style.top = 'auto';
      }
    }

    // Helper functions for sidebar toggle
    function toggleSidebar() {
      const appContainer = document.getElementById('appContainer');
      if (!appContainer) {
        return;
      }

      const isMobile = window.innerWidth < 992;

      if (isMobile) {
        // Mobile: toggle sidebar visibility
        const wasOpen = appContainer.classList.contains('sidebar-open');
        appContainer.classList.toggle('sidebar-open');
        const isNowOpen = appContainer.classList.contains('sidebar-open');

        // Save mobile state
        localStorage.setItem('mobileSidebarState', isNowOpen ? 'open' : 'closed');
      } else {
        // Desktop: toggle sidebar collapse
        const wasCollapsed = document.documentElement.classList.contains('sidebar-collapsed-html');
        document.documentElement.classList.toggle('sidebar-collapsed-html');
        const isNowCollapsed = document.documentElement.classList.contains('sidebar-collapsed-html');

        // Save desktop state
        localStorage.setItem('sidebarState', isNowCollapsed ? 'collapsed' : 'expanded');
      }
    }

    // Force collapsed layout via inline styles (overrides any CSS)
    function setCollapsedInline(on) {
      const sidebar = document.querySelector('.app-sidebar');
      const wrapper = document.querySelector('.sidebar-safe-wrapper');
      const header = document.querySelector('.app-header');
      if (!sidebar || !wrapper || !header) return;
      if (on) {
        sidebar.style.setProperty('width', '72px', 'important');
        sidebar.style.setProperty('min-width', '72px', 'important');
        sidebar.style.setProperty('max-width', '72px', 'important');
        wrapper.style.setProperty('margin-left', '72px', 'important');
        wrapper.style.setProperty('width', 'calc(100% - 72px)', 'important');
        header.style.setProperty('left', '72px', 'important');
        header.style.setProperty('width', 'calc(100% - 72px)', 'important');
      } else {
        sidebar.style.removeProperty('width');
        sidebar.style.removeProperty('min-width');
        sidebar.style.removeProperty('max-width');
        wrapper.style.removeProperty('margin-left');
        wrapper.style.removeProperty('width');
        header.style.removeProperty('left');
        header.style.removeProperty('width');
      }
    }

    function collapseSidebar() {
      if (window.innerWidth < 992) {
        toggleSidebar();
        return;
      }

      const appContainer = document.getElementById('appContainer');
      if (!appContainer) {
        return;
      }

      const isCollapsed = appContainer.classList.contains('sidebar-collapsed');

      if (isCollapsed) {
        appContainer.classList.remove('sidebar-collapsed');
        localStorage.setItem('sidebarState', 'expanded');
        setCollapsedInline(false);
      } else {
        appContainer.classList.add('sidebar-collapsed');
        localStorage.setItem('sidebarState', 'collapsed');
        setCollapsedInline(true);
      }
    }

    // Custom dropdown functionality (kept for compatibility)
    function initializeDropdownFunctionality() {
      // This function is kept for compatibility but functionality moved to initializeDropdowns
    }

    // Mobile menu functionality for non-authenticated users
    function initializeMobileMenuFunctionality() {
      const homeMenuBtn = document.getElementById('homeMenuBtn');
      const headerMenu = document.querySelector('.header-nav-container');

      if (homeMenuBtn && headerMenu) {
        homeMenuBtn.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();

          const isOpen = headerMenu.classList.contains('show-menu');
          headerMenu.classList.toggle('show-menu');
          homeMenuBtn.classList.toggle('menu-open');

          // Update ARIA attributes
          homeMenuBtn.setAttribute('aria-expanded', !isOpen);

          // Focus management
          if (!isOpen) {
            // Menu opened - focus first menu item
            setTimeout(() => {
              const firstMenuItem = headerMenu.querySelector('.header-nav-link');
              if (firstMenuItem) firstMenuItem.focus();
            }, 100);
          }
        });

        // Close menu when clicking outside
        document.addEventListener('click', function(event) {
          if (!homeMenuBtn.contains(event.target) && !headerMenu.contains(event.target)) {
            headerMenu.classList.remove('show-menu');
            homeMenuBtn.classList.remove('menu-open');
            homeMenuBtn.setAttribute('aria-expanded', 'false');
          }
        });

        // Close menu on Escape key
        document.addEventListener('keydown', function(event) {
          if (event.key === 'Escape' && headerMenu.classList.contains('show-menu')) {
            headerMenu.classList.remove('show-menu');
            homeMenuBtn.classList.remove('menu-open');
            homeMenuBtn.setAttribute('aria-expanded', 'false');
            homeMenuBtn.focus();
          }
        });

        // Handle keyboard navigation within menu
        headerMenu.addEventListener('keydown', function(event) {
          if (event.key === 'Tab') {
            const menuItems = headerMenu.querySelectorAll('a, button');
            const firstItem = menuItems[0];
            const lastItem = menuItems[menuItems.length - 1];

            if (event.shiftKey && document.activeElement === firstItem) {
              event.preventDefault();
              lastItem.focus();
            } else if (!event.shiftKey && document.activeElement === lastItem) {
              event.preventDefault();
              firstItem.focus();
            }
          }
        });
      }
    }

    // Handle window resize for responsive behavior
    function initializeResponsiveBehavior() {
      let resizeTimer;

      window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
          const isMobile = window.innerWidth < 992;
          const appContainer = document.getElementById('appContainer');
          const headerMenu = document.querySelector('.header-menu');
          const homeMenuBtn = document.getElementById('homeMenuBtn');

          if (!isMobile) {
            // Close mobile menus on desktop
            if (headerMenu) {
              headerMenu.classList.remove('show-menu');
            }
            if (homeMenuBtn) {
              homeMenuBtn.classList.remove('menu-open');
            }

            // Close mobile sidebar
            if (appContainer) {
              appContainer.classList.remove('sidebar-open');
            }

            // Close all dropdowns
            document.querySelectorAll('.dropdown-menu.show').forEach(function(menu) {
              menu.classList.remove('show');
              const toggle = menu.closest('.dropdown').querySelector('.dropdown-toggle');
              if (toggle) toggle.setAttribute('aria-expanded', 'false');
            });
          }
        }, 250);
      });
    }

    // Google Translate widget positioning
    function moveTranslateWidget() {
      const el = document.getElementById('google_translate_element');
      // For Perfect theme, we want the widget in the sidebar on desktop too
      const desktopContainer = document.querySelector('.sidebar-language-selector');
      const sidebarContainer = document.getElementById('sidebar_lang_container');

      if (!el) return;

      if (window.innerWidth < 992) {
        if (sidebarContainer && sidebarContainer !== el.parentElement) {
          sidebarContainer.appendChild(el);
        }
      } else {
        if (desktopContainer && desktopContainer !== el.parentElement) {
          desktopContainer.appendChild(el);
        }
      }
    }

    // Initialize translate widget positioning
    moveTranslateWidget();
    window.addEventListener('resize', function() {
      window.requestAnimationFrame(moveTranslateWidget);
    });

    // Handle Bootstrap conflicts - disable Bootstrap dropdowns
    if (typeof bootstrap !== 'undefined' || typeof $ !== 'undefined') {
      // Prevent Bootstrap from handling our dropdowns
      document.addEventListener('click', function(e) {
        if (e.target.matches('[data-bs-toggle="dropdown"]') || e.target.closest('[data-bs-toggle="dropdown"]')) {
          e.preventDefault();
          e.stopPropagation();
        }
      }, true); // Use capture phase to intercept early
    }

    // Set initial state (desktop) and apply inline styles accordingly
    const appContainer = document.getElementById('appContainer');
    if (appContainer && window.innerWidth >= 992) {
        const savedState = localStorage.getItem('sidebarState');
        if (savedState === 'collapsed') {
          appContainer.classList.add('sidebar-collapsed');
          setCollapsedInline(true);
        } else {
          appContainer.classList.remove('sidebar-collapsed');
          setCollapsedInline(false);
      }
    }

    // Run self-test at the end
    runHeaderSelfTest();
  });
