const FALLBACK = ` onerror="this.onerror=null;this.style.visibility='hidden';"`;
module.exports = [
  { file: 'core/temp/client/Perfect/blog.twig', find: `src="{{ post['blog_image'] }}"`,     replace: `src="{{ post['blog_image'] }}"` + FALLBACK },
  { file: 'core/temp/client/Perfect/blog.twig', find: `src="{{ featured['blog_image'] }}"`, replace: `src="{{ featured['blog_image'] }}"` + FALLBACK },
];