module.exports = [
  {
    file: 'core/temp/client/Perfect/mass-order-formatter.twig',
    find: `{% include 'footer.twig' %}`,
    replace: `<script>
(function () {
  // <base href> makes plain "#id" links navigate to the site root; scroll in place instead.
  document.querySelectorAll('a.mof-stepper-item[href^="#"]').forEach(function (link) {
    link.addEventListener('click', function (event) {
      var hash = link.getAttribute('href');
      var target = document.getElementById(hash.slice(1));
      if (!target) { return; }
      event.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', window.location.pathname + window.location.search + hash);
      }
    });
  });
})();
</script>
{% include 'footer.twig' %}`,
  },
];