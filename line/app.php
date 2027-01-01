<?php
/** Chabad Line: the page of the app, its install file and the small offline page. The screens: messages.js, messages.css. */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Changes whenever a file of the app changes: an app that stayed open for days sees it and loads itself again (messages.js, renew). */
function cbs_stamp() { $t = 0; foreach ( (array) glob( __DIR__ . '/*.{js,css}', GLOB_BRACE ) as $f ) $t = max( $t, (int) filemtime( $f ) ); return $t; }
function cbs_host_now() { return (string) parse_url( cbl( 'url' ), PHP_URL_HOST ); }
function cbs_on_host() { return true; }
define( 'CBS_VER', preg_replace( '/\.0$/', '', CBL_VER ) ); // on the opening screen and in Settings
function cbs_url( $rel = '' ) { return cbl( 'url/' ) . $rel; }
function cbs_icon( $n ) { return plugins_url( "icons/msg-$n.png", __FILE__ ) . '?v=4'; }

function cbs_app( $extra ) {
	$u = preg_replace( '#^https?://[^/]+#', '', plugin_dir_url( __FILE__ ) ); $d = plugin_dir_path( __FILE__ ); // from the app's own address, so chat.js may read the styles (light or dark by hand)
	$c = $extra + array( 'ver' => CBS_VER, 'st' => cbs_stamp(), 'emoji' => $u . 'emoji.js?ver=' . filemtime( $d . 'emoji.js' ), 'crm' => cbm_crm_word(), 'up' => cbm_up_max(), 'mail' => function_exists( 'cbm_app_live' ) && cbm_app_live() ? 'https://' . CBM_APP_HOST : '', 'num' => cbl( 'num' ), 'owner' => cbl( 'owner' ), 'org' => cbl( 'org' ), 'host' => cbl( 'host' ), 'setup' => admin_url( 'setup.php' ), 'root' => cbs_url( 'wp-json/cbmail/v1/' ), 'icon' => cbs_icon( 96 ), 'me' => cbs_icon( 192 ), 'unread' => cbs_unread(), 'vm' => cbs_vm(), 'vmn' => cbm_ph_fresh(), 'book' => cbs_me() ? 1 : count( cbm_sms_book() ), 'line' => cbs_me() ? cbs_staff_state() : cbm_line_state(), 'voice' => plugins_url( 'twilio-voice-2.19.2.min.js', __FILE__ ) );
	try { $q = new WP_REST_Request( 'GET', '/cbmail/v1/sms' ); $q->set_param( 'boot', 1 ); $c['boot'] = cbs_r_list( $q ); } catch ( Throwable $e ) {} // speed: the first list comes with the page
	?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><?php /* never viewport-fit=cover: the installed app then runs under the phone's own buttons and the bottom bar is cut off */ ?>
<meta name="robots" content="noindex, nofollow"><title>Chabad Line</title>
<link rel="icon" href="<?php echo esc_url( cbs_icon( 192 ) ); ?>"><link rel="apple-touch-icon" href="<?php echo esc_url( cbs_icon( 180 ) ); ?>">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#efeff1" media="(prefers-color-scheme: light)"><meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)">
<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Chabad Line">
<link rel="preload" as="script" href="<?php echo esc_url( $u . 'messages.js?ver=' . filemtime( $d . 'messages.js' ) ); ?>"><link rel="stylesheet" href="<?php echo esc_url( $u . 'messages-font.css?ver=1' ); ?>"><link rel="stylesheet" href="<?php echo esc_url( $u . 'messages.css?ver=' . filemtime( $d . 'messages.css' ) ); ?>"><script src="<?php echo esc_url( $u . 'display.js?ver=' . filemtime( $d . 'display.js' ) ); ?>"></script>
</head><body>
<?php /* opening screen: goes away when the first list is there */ ?>
<style>
#cbs-splash{zoom:var(--unz,1);position:fixed;inset:0;z-index:2147483000;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center;background:#f0f4f9;color:#3c1f2a;font:15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;transition:opacity .25s}
#cbs-splash.out{opacity:0;pointer-events:none}
#cbs-splash img{width:64px;height:64px;border-radius:15px;box-shadow:0 6px 18px rgba(20,40,80,.18)}
#cbs-splash b{font-size:23px;font-weight:600;margin-top:14px;letter-spacing:-.2px}
#cbs-splash span{color:#6f6468;margin-top:4px}
#cbs-splash i{display:block;position:relative;width:170px;height:4px;border-radius:2px;background:#dfe0e6;margin-top:22px;overflow:hidden}
#cbs-splash i::after{content:"";position:absolute;top:0;bottom:0;left:-40%;width:40%;border-radius:2px;background:#8a1538;animation:cbs-splashk 1.1s ease-in-out infinite}
@keyframes cbs-splashk{to{left:100%}}
#cbs-splash small{position:absolute;left:0;right:0;bottom:18px;color:#6f6468;font-size:12px;opacity:.8}
</style>
<div id="cbs-splash" role="status"><img src="<?php echo esc_url( cbs_icon( 192 ) ); ?>" alt=""><b>Chabad Line</b><span>Opening your calls and texts…</span><i></i><small><?php echo esc_html( cbl( 'org' ) ); ?><br>Version <?php echo esc_html( CBS_VER ); ?></small></div>
<script>(function(){var s=document.getElementById('cbs-splash'),t0=Date.now();var iv=setInterval(function(){var a=document.getElementById('cbs-app'),n=a&&a.querySelector('.sms-none');if((a&&a.firstChild&&!(n&&/^Loading/.test(n.textContent)))||Date.now()-t0>10000){clearInterval(iv);s.className='out';setTimeout(function(){s.remove();},300);}},80);})();</script>
<div id="cbs-app" class="cbs"></div>
<script>var CBS = <?php echo wp_json_encode( $c, JSON_HEX_TAG ); ?>;
window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); window.cbsInstall = e; });
if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});</script>
<?php if ( ! cbs_me() ) : ?><script src="<?php echo esc_url( $u . 'devices.js?ver=' . filemtime( $d . 'devices.js' ) ); ?>"></script><script src="<?php echo esc_url( $u . 'menu.js?ver=' . filemtime( $d . 'menu.js' ) ); ?>"></script><script src="<?php echo esc_url( $u . 'home.js?ver=' . filemtime( $d . 'home.js' ) ); ?>"></script>
<?php endif; ?><script src="<?php echo esc_url( $u . 'community.js?ver=' . filemtime( $d . 'community.js' ) ); ?>"></script><script src="<?php echo esc_url( $u . 'chat.js?ver=' . filemtime( $d . 'chat.js' ) ); ?>"></script><script src="<?php echo esc_url( $u . 'messages.js?ver=' . filemtime( $d . 'messages.js' ) ); ?>"></script>
<?php if ( is_file( $d . 'tour.js' ) ) : ?><script src="<?php echo esc_url( $u . 'tour.js?ver=' . filemtime( $d . 'tour.js' ) ); ?>"></script><?php endif; ?>
</body></html>
<?php
}

function cbs_manifest() {
	header( 'Content-Type: application/manifest+json; charset=utf-8' );
	$i = function ( $n, $size, $p ) { return array( 'src' => cbs_icon( $n ), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $p ); };
	echo wp_json_encode( array( 'id' => '/', 'name' => 'Chabad Line', 'short_name' => 'Chabad Line', 'description' => ( 'Calls and text messages.' ), 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'background_color' => '#f0f4f9', 'theme_color' => '#f0f4f9',
		'icons' => array( $i( '192', 192, 'any' ), $i( '512', 512, 'any' ), $i( 'maskable-432', 432, 'maskable' ), $i( 'maskable-1024', 1024, 'maskable' ) ),
		'shortcuts' => array( array( 'name' => 'New message', 'url' => '/#new', 'icons' => array( $i( '96', 96, 'any' ) ) ) ) ), JSON_UNESCAPED_SLASHES );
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
self.addEventListener('activate', e => e.waitUntil(Promise.all([self.clients.claim(), self.registration.navigationPreload ? self.registration.navigationPreload.enable() : 0])));
self.addEventListener('fetch', e => { if (e.request.mode === 'navigate') e.respondWith(Promise.resolve(e.preloadResponse).then(r => r || fetch(e.request)).catch(() => caches.match(HOME + 'offline'))); });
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
// One question to an open window; no answer in time = null.
const say = (c, q, ms) => new Promise(ok => { const m = new MessageChannel(), t = setTimeout(() => ok(null), ms); m.port1.onmessage = x => { clearTimeout(t); ok(x.data); }; c.postMessage(q, [m.port2]); });
// A tapped notification belongs in the installed app, not in a browser tab that happens to be open. A tab is used only when the app is not installed here (the app leaves a mark in the cache).
const open1 = async url => {
  const cs = (await clients.matchAll({ type: 'window' })).filter(w => new URL(w.url).pathname === HOME), who = await Promise.all(cs.map(c => say(c, { cbsWho: 1 }, 500)));
  let c = cs[who.indexOf('app')];
  if (!c && who.every(w => w === 'tab') && await caches.match(HOME + 'installed').catch(() => null)) return clients.openWindow(url);
  c = c || cs[0]; if (!c) return clients.openWindow(url);
  const w = await c.focus().catch(() => c) || c; // the open app goes there by itself; only when it does not answer is the page opened again
  return await say(w, { cbsGo: url }, 1200) || c.navigate(url);
};
self.addEventListener('notificationclick', e => {
  e.notification.close(); const url = (e.notification.data && e.notification.data.url) || HOME;
  e.waitUntil(open1(url));
});
JS;
	exit;
}
