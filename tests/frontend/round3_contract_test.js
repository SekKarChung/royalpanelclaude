'use strict';
const fs = require('fs');
let pass = 0, fail = 0;
const t = (name, ok) => { if (ok) { pass++; console.log('PASS: ' + name); } else { fail++; console.log('FAIL: ' + name); } };
const r = (f) => fs.readFileSync(f, 'utf8');

const files = r('core/temp/admin/appearance/files.php');
t('admin files: upload+delete carry _csrf', (files.match(/name="_csrf"/g) || []).length >= 2);
t('admin files: delete is not a GET link', !/<a[^>]*files\/delete\//.test(files));
t('new_news modal carries _csrf', /name="_csrf"/.test(r('core/module/admin/ajax_handlers/new_news.php')));
t('edit_news modal carries _csrf', /name="_csrf"/.test(r('core/module/admin/ajax_handlers/edit_news.php')));
const news = r('core/temp/admin/appearance/news.php');
t('news delete is POST with _csrf', /type: "POST"/.test(news) && /_csrf:/.test(news) && !/type: "GET"/.test(news));

const footer = r('core/temp/client/Perfect/footer.twig');
t('footer: no /track or /bulk links', !/\/(track|bulk)"/.test(footer));
t('footer: no mojibake', !/[\u00D8\u00D9][\u0080-\u00BF\u0152-\u2122]/.test(footer));
t('footer: no missing snow script', !footer.includes('public/snow/'));
t('terms: no mojibake', !/[\u00D8\u00D9][\u0080-\u00BF\u0152-\u2122]/.test(r('core/temp/client/Perfect/terms.twig')));
t('mass-order-formatter: stepper anchors handled', r('core/temp/client/Perfect/mass-order-formatter.twig').includes("a.mof-stepper-item[href^=\"#\"]"));

const header = r('core/temp/client/Perfect/header.twig');
t('header: guest buttons not built with innerHTML', !header.includes('button.innerHTML = (config.icon_class'));
t('header: dropdown handler guards missing .dropdown', header.includes("!toggle.closest('.dropdown')"));

t('services.twig trims row whitespace with supported Twig syntax', r('core/temp/client/Perfect/services.twig').includes("{%- for service in category['services'] -%}") && r('core/temp/client/Perfect/services.twig').includes('{%- endfor -%}'));
t('services_page.php folds search text', r('core/lib/services_page.php').includes('servicesPageSearchFold('));
t('blog.twig images have onerror fallback', (r('core/temp/client/Perfect/blog.twig').match(/onerror=/g) || []).length >= 2);
t('admin general.php escapes notification fields', !/value="<\?=\$settings\["notifications_message"\]\?>"/.test(r('core/temp/admin/settings/general.php')));
t('admin login.php escapes title', /<title><\?= htmlspecialchars/.test(r('core/temp/admin/login.php')));
const depDocPath = [
  'docs/deployment/PRODUCTION_DEPLOYMENT.md',
  '../docs/deployment/PRODUCTION_DEPLOYMENT.md',
  'PRODUCTION_DEPLOYMENT.md',
  '../PRODUCTION_DEPLOYMENT.md',
].find((p) => fs.existsSync(p)) || 'PRODUCTION_DEPLOYMENT.md';
t('deployment doc maps upload dirs', r(depDocPath).includes('Alias /images/'));

console.log('round3_contract_test: ' + pass + ' passed' + (fail ? ', ' + fail + ' FAILED' : ''));
process.exit(fail ? 1 : 0);
