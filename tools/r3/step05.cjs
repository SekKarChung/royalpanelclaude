module.exports = [
  {
    file: 'core/temp/client/Perfect/header.twig',
    find: `button.setAttribute('href', config.url);`,
    replace: `button.setAttribute('href', /^\\s*(javascript|data|vbscript):/i.test(String(config.url || '')) ? '#' : String(config.url || '#'));`,
  },
  {
    file: 'core/temp/client/Perfect/header.twig',
    find: `button.innerHTML = (config.icon_class ? '<i class="' + config.icon_class + '" style="margin-right:6px;"></i>' : '') + config.name;`,
    replace: `button.textContent = '';
        if (config.icon_class) {
          const guestIcon = document.createElement('i');
          guestIcon.className = String(config.icon_class);
          guestIcon.style.marginRight = '6px';
          button.appendChild(guestIcon);
        }
        button.appendChild(document.createTextNode(String(config.name || '')));`,
  },
  {
    file: 'core/temp/client/Perfect/header.twig',
    find: `if (!toggle || toggle.matches('[data-order-dropdown-toggle]')) return;`,
    replace: `if (!toggle || toggle.matches('[data-order-dropdown-toggle]') || !toggle.closest('.dropdown')) return;`,
  },
];