<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>FurniTrack</title>
<style>html,body,iframe{width:100%;height:100%;margin:0;border:0;display:block}body{background:#101116}@media print{html,body,iframe{height:auto}}</style>
</head><body>
<iframe id="workspace" title="FurniTrack showroom"></iframe>
<script>
const workspace = document.getElementById('workspace');
const initial = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;
function localView(value) {
    if (typeof value !== 'string') return null;
    const url = new URL(value, location.origin);
    if (url.origin !== location.origin || !/^\/(?:index|login|superadmin_login|(?:owner|staff|superadmin)\/[a-z_]+)\.php$/.test(url.pathname)) return null;
    for (const key of url.searchParams.keys()) {
        if (/token|delete|remove|action|logout/i.test(key)) return null;
    }
    return url.pathname + url.search;
}
const start = (location.pathname === '/' && localView(history.state?.view)) || initial;
history.replaceState({view: localView(start)}, '', '/');
workspace.addEventListener('load', () => {
    const page = workspace.contentDocument;
    if (!page || page.URL === 'about:blank') return;
    const view = localView(page.URL);
    if (view) history.replaceState({view}, '', '/');
    document.title = page.title || 'FurniTrack';
});
workspace.src = start;
</script>
<noscript><style>#workspace{display:none}</style><iframe title="FurniTrack showroom" src="<?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>"></iframe></noscript>
</body></html>
