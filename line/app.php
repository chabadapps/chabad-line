<?php
/** Chabad Line: the page of the app, its install file and the small offline page. The screens: messages.js, messages.css. */
if ( ! defined( 'ABSPATH' ) ) exit;

function cbs_host_now() { return (string) parse_url( cbl( 'url' ), PHP_URL_HOST ); }
function cbs_on_host() { return true; }
function cbs_url( $rel = '' ) { return cbl( 'url/' ) . $rel; }
function cbs_icon( $n ) { return plugins_url( "icons/msg-$n.png", __FILE__ ) . '?v=2'; }

function cbs_app( $extra ) {
	$u = plugin_dir_url( __FILE__ ); $d = plugin_dir_path( __FILE__ );
	$c = $extra + array( 'num' => cbl( 'num' ), 'owner' => cbl( 'owner' ), 'org' => cbl( 'org' ), 'host' => cbl( 'host' ), 'setup' => admin_url( 'setup.php' ), 'root' => cbs_url( 'wp-json/cbmail/v1/' ), 'icon' => cbs_icon( 96 ), 'me' => cbs_icon( 192 ), 'unread' => cbs_unread(), 'vm' => cbs_vm(), 'book' => cbs_me() ? 1 : count( cbm_sms_book() ), 'line' => cbs_me() ? cbs_staff_state() : cbm_line_state(), 'voice' => plugins_url( 'twilio-voice-2.19.2.min.js', __FILE__ ) );
	?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow"><title>Chabad Line</title>
<link rel="icon" href="<?php echo esc_url( cbs_icon( 192 ) ); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url( cbs_icon( 180 ) ); ?>">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#efeff1" media="(prefers-color-scheme: light)"><meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)">
<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Chabad Line">
<link rel="stylesheet" href="<?php echo esc_url( $u . 'messages-font.css?ver=1' ); ?>"><link rel="stylesheet" href="<?php echo esc_url( $u . 'messages.css?ver=' . filemtime( $d . 'messages.css' ) ); ?>">
</head><body><div id="cbs-app" class="cbs"></div>
<script>var CBS = <?php echo wp_json_encode( $c ); ?>;
window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); window.cbsInstall = e; });
if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});</script>
<script src="<?php echo esc_url( $u . 'messages.js?ver=' . filemtime( $d . 'messages.js' ) ); ?>"></script>
</body></html>
<?php
}

function cbs_manifest() {
	header( 'Content-Type: application/manifest+json; charset=utf-8' );
	$i = function ( $n, $size, $p ) { return array( 'src' => cbs_icon( $n ), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $p ); };
	echo wp_json_encode( array( 'id' => '/', 'name' => 'Chabad Line', 'short_name' => 'Chabad Line', 'description' => ( 'Calls and text messages.' ), 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'background_color' => '#f0f4f9', 'theme_color' => '#f0f4f9',
		'icons' => array( $i( '192', 192, 'any' ), $i( '512', 512, 'any' ), $i( 'maskable-512', 512, 'maskable' ) ),
		'shortcuts' => array( array( 'name' => 'Start chat', 'url' => '/#new', 'icons' => array( $i( '96', 96, 'any' ) ) ) ) ), JSON_UNESCAPED_SLASHES );
	exit;
}

function cbs_sw() {
	header( 'Content-Type: application/javascript; charset=utf-8' );
	$icon = cbs_icon( 192 ); $badge = cbs_icon( 'badge-96' );
	echo <<<JS
// Chabad Line service worker v1. No message is stored here; only a small offline page is kept.
const OFF = 'cbs-offline-1', HOME = '/';
const PAGE = '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Chabad Line</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;text-align:center;font:16px/1.5 Roboto,Arial,sans-serif;background:#f0f4f9;color:#1f1f1f}b{display:block;font-size:20px}button{margin-top:18px;height:44px;padding:0 22px;border:0;border-radius:22px;background:#0b57d0;color:#fff;font:inherit}</style><div><b>You’re offline</b>Chabad Line needs an internet connection.<br><button onclick="location.reload()">Try again</button></div>';
self.addEventListener('install', e => { self.skipWaiting(); e.waitUntil(caches.open(OFF).then(c => c.put(HOME + 'offline', new Response(PAGE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } })))); });
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => { if (e.request.mode === 'navigate') e.respondWith(fetch(e.request).catch(() => caches.match(HOME + 'offline'))); });
// The text comes inside the push, encrypted for this phone. If a push comes empty, ask the server with this device's own push address.
const ask = () => self.registration.pushManager.getSubscription().then(s => s ? fetch('/m/n/ep', { method: 'POST', cache: 'no-store', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(s) }).then(r => r.json()) : null).catch(() => null);
const show = (t, o) => self.registration.showNotification(t, Object.assign({ icon: '{$icon}', badge: '{$badge}', renotify: true }, o));
self.addEventListener('push', e => {
  let d = null; try { d = e.data ? e.data.json() : null; } catch (x) {}
  e.waitUntil((d && d.items && d.items.length ? Promise.resolve(d) : ask()).then(d => {
    const it = (d && d.items) || [];
    return it.length ? Promise.all(it.map(x => show(x.title, { body: x.body, tag: x.tag, data: { url: x.url } }))) : show('Chabad Line', { body: 'You have a new text message.', tag: 'cbs', data: { url: HOME } });
  }));
});
self.addEventListener('notificationclick', e => {
  e.notification.close(); const url = (e.notification.data && e.notification.data.url) || HOME;
  e.waitUntil(clients.matchAll({ type: 'window' }).then(cs => { const c = cs.find(w => new URL(w.url).pathname === HOME); return c ? c.focus().then(w => w.navigate(url)) : clients.openWindow(url); }));
});
JS;
	exit;
}
