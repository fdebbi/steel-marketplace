"""
End-to-end tests of the WhatsApp alerts and codes (sm-core 0.12.0, sm-subscriptions 0.6.0,
theme 0.66.0). The Cloud API of Meta is simulated by tests/fixtures/sm-whatsapp-fake.php
(every call kept in the option sm_wa_fake_log).
Usage: python3 tests/e2e-whatsapp.py http://localhost:8080 /path/to/wp out_dir
"""
import hashlib, hmac, json, os, re, shutil, subprocess, sys, time, urllib.request, urllib.error
from playwright.sync_api import sync_playwright

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8080'
WP = sys.argv[2] if len(sys.argv) > 2 else '/home/claude/wpenv/wp'
OUT = sys.argv[3] if len(sys.argv) > 3 else 'e2e-whatsapp-output'
os.makedirs(OUT, exist_ok=True)
HERE = os.path.dirname(os.path.abspath(__file__))
MU = os.path.join(WP, 'wp-content', 'mu-plugins')
results = []
def check(c, label):
    results.append((bool(c), label)); print(('  ✓ ' if c else '  ✗ ') + label)
def wp(php):
    return subprocess.run(['wp', '--allow-root', '--path=' + WP, 'eval', php], capture_output=True, text=True).stdout.strip()
def log():
    return json.loads(wp('echo wp_json_encode( get_option( "sm_wa_fake_log", array() ) );') or '[]')
def clear():
    wp('delete_option("sm_wa_fake_log");')
def sends(name=None):
    return [c for c in log() if c['url'].endswith('/messages') and (name is None or c['body']['template']['name'] == name)]

stamp = str(int(time.time()))[-6:]
PWD = 'Wa-Test-2026!'
os.makedirs(MU, exist_ok=True)
shutil.copy(os.path.join(HERE, 'fixtures', 'sm-whatsapp-fake.php'), os.path.join(MU, 'sm-whatsapp-fake.php'))
saved = wp('echo wp_json_encode( array( get_option( "sm_whatsapp", null ), get_option( "sm_whatsapp_usage", null ), get_option( "sm_whatsapp_templates", null ) ) );')
wp('delete_option("sm_whatsapp"); delete_option("sm_whatsapp_usage"); delete_option("sm_whatsapp_templates");')
EMAILS = []

print('A. Turned off: nothing on the site')
html = urllib.request.urlopen(BASE + '/inscription/?lang=fr').read().decode()
check('sm-wa__signup' not in html, 'no WhatsApp box at sign-up while it is off')
wp('SM\\Core\\WhatsApp\\WhatsApp::save_settings( array( "on" => 1, "phone_id" => "112233", "waba_id" => "998877", "token" => "EAAtoken-test", "app_secret" => "app-secret-test", "cap" => 50, "code" => 1, "groups" => array( "offer_received" => 1, "offer_accepted" => 1, "visit" => 1, "rfq_offer" => 1, "mission" => 1, "plan" => 1 ) ) );')
check(wp('$s = get_option("sm_whatsapp"); echo false === strpos( wp_json_encode($s), "EAAtoken-test" ) && "EAAtoken-test" === SM\\Core\\WhatsApp\\WhatsApp::secret("token") ? 1 : 0;') == '1', 'token and app secret kept encrypted')

print('B. Administration')
clear()
res = wp('wp_set_current_user(1); $_GET["tab"]="whatsapp"; ob_start(); SM\\Core\\Admin\\Admin::page_settings(); $h = ob_get_clean(); echo substr_count($h,"tab=whatsapp") > 0 && substr_count($h,"nav-tab-active") === 1 ? 1 : 0,"|",substr_count($h,"/sm-whatsapp/webhook/"),"|",substr_count($h,"data-sm-wa-tpl="),"|",strpos($h,"EAAtoken-test")===false?0:1;')
a = res.split('|')
check(len(a) == 4 and a[0] == '1' and a[1] == '1' and a[2] == '21' and a[3] == '0', 'tab « WhatsApp », webhook to copy, 7 templates × 3 languages, token never shown (%s)' % res)
wp('SM\\Core\\WhatsApp\\WhatsApp::submit_templates();')
posts = [c for c in log() if c['method'] == 'POST' and 'message_templates' in c['url']]
check(len(posts) == 1 and posts[0]['body']['name'] == 'rs_visit' and posts[0]['body']['language'] == 'ar', 'templates sent to Meta: only the missing / rejected one (rs_visit in Arabic)')
auth = [c for c in [json.loads(wp('echo wp_json_encode( SM\\Core\\WhatsApp\\WhatsApp::template_payloads()["rs_code|fr"] );'))]][0]
util = json.loads(wp('echo wp_json_encode( SM\\Core\\WhatsApp\\WhatsApp::template_payloads()["rs_offer_received|ar"] );'))
check(auth['category'] == 'AUTHENTICATION' and auth['components'][2]['buttons'][0]['otp_type'] == 'COPY_CODE', 'code template: authentication, « copy code » button')
check(util['category'] == 'UTILITY' and '{{1}}' in util['components'][0]['text'] and util['components'][2]['buttons'][0]['url'] == BASE + '/{{1}}' and 'STOP' in util['components'][1]['text'], 'alert template: utility, {{1}}, link button to the site, STOP in the footer')
clear()
r = wp('$r = SM\\Core\\WhatsApp\\WhatsApp::test("0779 81 62 42"); echo is_wp_error($r) ? $r->get_error_message() : "ok";')
t = sends('rs_code')
check(r == 'ok' and len(t) == 1 and t[0]['body']['to'] == '213779816242' and t[0]['auth'] == 'Bearer EAAtoken-test', 'test message by the administrator to the number given (+213)')
check(wp('echo SM\\Core\\WhatsApp\\WhatsApp::test("021 12 34 56") instanceof WP_Error ? 1 : 0;') == '1', 'test refused for a fixed-line number')

print('C. Sign-up: code on WhatsApp')
clear()
EMAIL = 'e2e-wa-%s@example.test' % stamp; EMAILS.append(EMAIL)
phone = '07 7%s %s %s %s3' % (stamp[0], stamp[1:3], stamp[3:5], stamp[5])
errors = []
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900})
    pg = ctx.new_page(); pg.on('pageerror', lambda e: errors.append(str(e)))
    pg.goto(BASE + '/inscription/?lang=fr')
    box = pg.locator('.sm-wa__signup')
    check(box.count() == 1 and not box.locator('input').is_checked() and 'WhatsApp' in box.inner_text(), 'sign-up: WhatsApp box, not ticked in advance')
    pg.check('input[name="account_class"][value="client"]', force=True)
    pg.fill('#g-name', 'Wa Test'); pg.select_option('#g-wilaya', '28'); pg.fill('#g-phone', phone)
    pg.fill('#g-email', EMAIL); pg.fill('#g-pass', PWD)
    box.locator('input').check(); pg.check('input[name="terms"]')
    pg.click('form[data-sm-register] button[type="submit"]'); pg.wait_for_load_state()
    uid = wp('echo email_exists("%s");' % EMAIL)
    num = '2137' + '7' + stamp[0] + stamp[1:3] + stamp[3:5] + stamp[5] + '3'
    num = '213' + re.sub(r'\D', '', phone)[1:]
    c = sends('rs_code')
    code = wp('echo get_user_meta(%s, "sm_otp_dev", true);' % uid)
    check(len(c) == 1 and c[0]['body']['to'] == num and c[0]['body']['template']['components'][0]['parameters'][0]['text'] == code, 'code sent on WhatsApp to the mobile of the account (%s)' % num)
    check(wp('echo get_user_meta(%s, "sm_wa_optin", true) ? 1 : 0;' % uid) == '1', 'box ticked: WhatsApp chosen')
    pg.goto(BASE + '/compte/verifier/?lang=fr')
    check(pg.locator('.sm-otp__icon--wa').count() == 1 and 'WhatsApp' in pg.locator('.sm-otp .sm-muted').inner_text(), 'verification page: « sent on WhatsApp »')
    pg.screenshot(path=OUT + '/verify.png', full_page=True)
    clear()
    wp('$s = get_user_meta(%s, "sm_otp", true); $s["sent_at"] = 0; update_user_meta(%s, "sm_otp", $s);' % (uid, uid))
    pg.locator('button[name="via"][value="email"]').click(); pg.wait_for_load_state()
    check(not sends() and wp('echo get_user_meta(%s, "sm_otp", true)["channel"];' % uid) == 'email', '« Receive it by e-mail »: the new code goes by e-mail')
    code = wp('echo get_user_meta(%s, "sm_otp_dev", true);' % uid)
    pg.goto(BASE + '/compte/verifier/?lang=fr'); pg.fill('#otp', code); pg.locator('form:has(#otp) button[type="submit"]').click(); pg.wait_for_load_state()
    check(wp('echo SM\\Core\\Accounts\\Companies::for_user(%s)->verification_level;' % uid) == '1', 'code typed: account verified')
    pg.goto(BASE + '/compte/parametres/?lang=fr')
    check(pg.locator('.sm-wa__lock').count() == 1 and pg.locator('input[name="wa_optin"]').count() == 0, 'private buyer (no plan): « Available with the paid plans »')

    print('D. Paid plan: choices and alerts')
    ctx.clear_cookies()
    PRO = 'e2e-wa-pro-%s@example.test' % stamp; EMAILS.append(PRO)
    pro = wp('$u = wp_insert_user(array("user_login"=>"%s","user_email"=>"%s","user_pass"=>"%s","role"=>"sm_member")); update_user_meta($u,"sm_locale","fr"); $c = SM\\Core\\Accounts\\Companies::create(array("account_class"=>"commercial","name"=>"Wa Pro %s","wilaya"=>"28","phone"=>"06 6%s %s %s %s4"), $u, array("supplier")); SM\\Core\\Accounts\\Companies::raise_level($c, 1); SM\\Subscriptions\\Subscriptions::activate($c, "pro", 1); echo $u;' % (PRO, PRO, PWD, stamp, stamp[0], stamp[1:3], stamp[3:5], stamp[5]))
    pnum = wp('echo SM\\Core\\WhatsApp\\WhatsApp::user_phone(%s);' % pro)
    pg.goto(BASE + '/connexion/?lang=fr'); pg.fill('#l-user', PRO); pg.fill('#l-pass', PWD); pg.click('form:has(#l-user) button[type="submit"]'); pg.wait_for_load_state()
    pg.goto(BASE + '/compte/parametres/?lang=fr')
    wa = pg.locator('.sm-wa')
    check(wa.count() == 1 and not pg.locator('input[name="wa_optin"]').is_checked() and pg.locator('input[name="wa_alerts[]"]').count() == 5, 'Pro plan: box not ticked, 5 alerts to choose')
    check('+213 66' in wa.inner_text() and 'essai' not in wa.inner_text().lower() and wa.locator('button').count() == 0, 'number of the company shown; no test button for the users')
    pg.check('input[name="wa_optin"]'); pg.uncheck('input[name="wa_alerts[]"][value="visit"]')
    pg.screenshot(path=OUT + '/settings-pro.png', full_page=True)
    pg.locator('form:has(input[name="wa_optin"]) button[type="submit"]').last.click(); pg.wait_for_load_state()
    pg.screenshot(path=OUT + '/settings-saved.png', full_page=True)
    check(wp('echo get_user_meta(%s,"sm_wa_optin",true) ? 1 : 0, implode(",", (array) get_user_meta(%s,"sm_wa_off",true));' % (pro, pro)) == '1visit', 'saved: WhatsApp on, visits off')
    b.close()

clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "trade.order", array( "deal_id" => 0 ) );' % pro)
s = sends('rs_offer_received')
check(len(s) == 1 and s[0]['body']['to'] == pnum and s[0]['body']['template']['language']['code'] == 'fr', 'new purchase: WhatsApp alert to the seller, in his language')
btn = s[0]['body']['template']['components'][1] if s else {}
check(btn.get('sub_type') == 'url' and btn['parameters'][0]['text'].startswith('compte/'), 'button: link into the account (%s)' % (btn.get('parameters', [{}])[0].get('text') if btn else ''))
clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "visit.requested", array() ); SM\\Core\\Notifications\\Notifications::notify( array( %s ), "product.approved", array() );' % (pro, pro))
check(not sends(), 'alert turned off by the user, and a minor notification: nothing on WhatsApp')
wp('update_user_meta(%s, "sm_locale", "ar");' % pro); clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "rfq.offer_received", array() );' % pro)
s = sends('rs_rfq_offer')
check(len(s) == 1 and s[0]['body']['template']['language']['code'] == 'ar', 'Arabic account: Arabic template')
clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "visit.accepted", array() );' % pro)
wp('update_user_meta(%s, "sm_wa_off", array());' % pro); clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "visit.accepted", array() );' % pro)
s = sends('rs_visit')
check(len(s) == 1 and s[0]['body']['template']['language']['code'] == 'fr', 'template rejected in Arabic: the French one is sent')
clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "trade.order", array( "deal_id" => 0 ) );' % uid)
check(not sends(), 'account without a paid plan: no alert')

print('E. Webhook')
def hook(body, sig=None):
    raw = json.dumps(body).encode()
    sig = sig or 'sha256=' + hmac.new(b'app-secret-test', raw, hashlib.sha256).hexdigest()
    req = urllib.request.Request(BASE + '/sm-whatsapp/webhook/', data=raw, headers={'Content-Type': 'application/json', 'X-Hub-Signature-256': sig})
    try:
        return urllib.request.urlopen(req).status
    except urllib.error.HTTPError as e:
        return e.code
vt = wp('echo SM\\Core\\WhatsApp\\WhatsApp::verify_token();')
ok = urllib.request.urlopen(BASE + '/sm-whatsapp/webhook/?hub.mode=subscribe&hub.verify_token=%s&hub.challenge=12345' % vt).read().decode()
try:
    bad = urllib.request.urlopen(BASE + '/sm-whatsapp/webhook/?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=1').status
except urllib.error.HTTPError as e:
    bad = e.code
check(ok == '12345' and bad == 403, 'Meta check of the webhook: answered with the verify token, refused otherwise')
msg = lambda word: {'entry': [{'changes': [{'value': {'messages': [{'from': pnum, 'type': 'text', 'text': {'body': word}}]}}]}]}
check(hook(msg('STOP'), 'sha256=00') == 403 and not wp('echo get_user_meta(%s,"sm_wa_stop",true);' % pro), 'wrong signature: refused')
check(hook(msg('Stop')) == 200 and wp('echo get_user_meta(%s,"sm_wa_stop",true) ? 1 : 0;' % pro) == '1', '« Stop » received: the alerts stop')
clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "trade.order", array( "deal_id" => 0 ) );' % pro)
check(not sends(), 'after STOP: nothing sent')
f0 = int(wp('echo SM\\Core\\WhatsApp\\WhatsApp::usage()["failed"];'))
hook({'entry': [{'changes': [{'value': {'statuses': [{'id': 'wamid.x', 'status': 'failed'}]}}]}]})
check(int(wp('echo SM\\Core\\WhatsApp\\WhatsApp::usage()["failed"];')) == f0 + 1, 'failed delivery counted')
hook(msg('START'))
check(not wp('echo get_user_meta(%s,"sm_wa_stop",true);' % pro), '« START »: the alerts come back')

print('F. Cap and failures')
wp('$u = SM\\Core\\WhatsApp\\WhatsApp::usage(); $u["alerts"] = 50; update_option("sm_whatsapp_usage", $u, false);'); clear()
wp('SM\\Core\\Notifications\\Notifications::notify( array( %s ), "trade.order", array( "deal_id" => 0 ) );' % pro)
check(not sends() and wp('echo SM\\Core\\Accounts\\PhoneVerification::channel(%s);' % pro) == 'email', 'cap reached: no alert, the codes go by e-mail')
wp('delete_option("sm_whatsapp_usage"); update_option("sm_wa_fake_fail", 1);')
r = wp('wp_set_current_user(%s); delete_user_meta(%s, "sm_otp"); $r = SM\\Core\\Accounts\\PhoneVerification::send_code(%s); echo is_wp_error($r) ? "err" : get_user_meta(%s,"sm_otp",true)["channel"];' % (pro, pro, pro, pro))
check(r == 'email', 'WhatsApp refuses the code: the same code goes by e-mail')
wp('delete_option("sm_wa_fake_fail");')

print('G. Plans and privacy policy')
check(wp('$p = SM\\Subscriptions\\Plans::all(); echo (int) $p["company"]["free"]["whatsapp"], (int) $p["company"]["pro"]["whatsapp"], (int) $p["professional"]["artisan_pro"]["whatsapp"];') == '011', 'plans: « WhatsApp alerts » off for the free plan, on for the paid ones')
wp('SM\\Core\\Legal\\Legal::patch_whatsapp();')
pv = wp('echo SM\\Core\\Legal\\Legal::render("privacy","fr")["html"] ?? "";')
check('WhatsApp (Meta)' in pv and 'STOP' in pv, 'privacy policy: line « WhatsApp (Meta) »')
check(not errors, 'no script error %s' % errors[:2])

for e in EMAILS:
    wp('$u = email_exists("%s"); if ( $u ) { require_once ABSPATH . "wp-admin/includes/user.php"; $c = SM\\Core\\Accounts\\Companies::for_user($u); if ($c) { global $wpdb; $wpdb->delete( $wpdb->prefix . "sm_subscriptions", array("company_id" => $c->id) ); $wpdb->delete( sm_table("companies"), array("id" => $c->id) ); } wp_delete_user($u); }' % e)
sv = json.loads(saved or '[null,null,null]')
for k, v in zip(('sm_whatsapp', 'sm_whatsapp_usage', 'sm_whatsapp_templates'), sv):
    wp(('update_option( "%s", json_decode( %s, true ), false );' % (k, json.dumps(json.dumps(v)))) if v is not None else 'delete_option("%s");' % k)
wp('delete_option("sm_wa_fake_log"); delete_option("sm_wa_fake_fail");')
os.remove(os.path.join(MU, 'sm-whatsapp-fake.php'))
n = sum(1 for ok, _ in results if ok)
print('\n%d/%d passed' % (n, len(results)))
sys.exit(0 if n == len(results) else 1)
