{{flutter_js}}
{{flutter_build_config}}

// Mount into the server shell's <div id="app"> when it exists (Laravel SEO
// pages); otherwise take the whole page (dev server, web/index.html).
const host = document.getElementById('app');
if (host) {
  host.style.position = 'fixed';
  host.style.inset = '0';
}
_flutter.loader.load({
  config: { hostElement: host || undefined },
});
