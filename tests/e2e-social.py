"""
End-to-end tests of the sign-up and sign-in with Google or Facebook (sm-core 0.11.0,
theme 0.65.0, sm-engineering 0.8.2). The providers are simulated: the browser pages
of Google and Facebook are answered by Playwright, the calls of the server by
tests/fixtures/sm-social-fake.php (ID tokens really signed with a test key).
Usage: python3 tests/e2e-social.py http://localhost:8080 /path/to/wp out_dir
"""
import base64, json, os, re, shutil, subprocess, sys, time
from urllib.parse import urlparse, parse_qs, urlencode
from playwright.sync_api import sync_playwright

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8080'
WP = sys.argv[2] if len(sys.argv) > 2 else '/home/claude/wpenv/wp'
OUT = sys.argv[3] if len(sys.argv) > 3 else 'e2e-social-output'
os.makedirs(OUT, exist_ok=True)
HERE = os.path.dirname(os.path.abspath(__file__))
MU = os.path.join(WP, 'wp-content', 'mu-plugins')
results = []
def check(c, label):
    results.append((bool(c), label)); print(('  ✓ ' if c else '  ✗ ') + label)
def wp(php):
    return subprocess.run(['wp', '--allow-root', '--path=' + WP, 'eval', php], capture_output=True, text=True).stdout.strip()
def b64u(d):
    return base64.urlsafe_b64encode(json.dumps(d).encode()).decode().rstrip('=')

stamp = str(int(time.time()))[-6:]
os.makedirs(MU, exist_ok=True)
shutil.copy(os.path.join(HERE, 'fixtures', 'sm-social-fake.php'), os.path.join(MU, 'sm-social-fake.php'))
saved = wp('echo wp_json_encode( get_option( "sm_social", null ) );')
wp('delete_transient("sm_social_google_jwks"); SM\\Core\\Accounts\\Social::save_settings( array( "google" => array( "on" => 1, "id" => "test-client.apps.googleusercontent.com", "secret" => "g-secret-test" ), "facebook" => array( "on" => 1, "id" => "1234567890", "secret" => "fb-secret-test" ) ) );')
wp('SM\\Core\\Legal\\Legal::patch_social();')

ident = {}
EMAILS = []
def back_from_provider(url):
    """Answer of the fake page of Google / Facebook: back at once with a code (or an error)."""
    q = {k: v[0] for k, v in parse_qs(urlparse(url).query).items()}
    if ident.get('cancel'):
        return q['redirect_uri'] + '?' + urlencode({'error': 'access_denied', 'state': q['state']})
    return q['redirect_uri'] + '?' + urlencode({'code': b64u(dict(ident, nonce=q.get('nonce', ''))), 'state': q['state']})

def start(route):
    """/sm-auth/…/?go=1: the server answers with the provider address; the browser goes back at once."""
    r = route.fetch(max_redirects=0)
    loc = r.headers.get('location', '')
    if re.match(r'https://(accounts\.google\.com|www\.facebook\.com)/', loc):
        headers = {}  # the cookie of the state is kept by the context (route.fetch shares it)
        headers['Location'] = back_from_provider(loc)
        route.fulfill(status=302, headers=headers)
    else:
        route.fulfill(response=r)

errors = []
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900})
    ctx.route(re.compile(r'.*/sm-auth/(google|facebook)/\?go=1.*'), start)
    pg = ctx.new_page(); pg.on('pageerror', lambda e: errors.append(str(e)))

    print('A. Buttons')
    pg.goto(BASE + '/connexion/?lang=fr')
    btn = pg.locator('.sm-social__btn')
    check(btn.count() == 2 and btn.nth(0).inner_text().strip() == 'Continuer avec Google' and btn.nth(1).inner_text().strip() == 'Continuer avec Facebook', 'sign-in page: Google then Facebook')
    check(pg.locator('.sm-social__or').inner_text().strip() == 'ou avec votre e-mail', 'separator « ou avec votre e-mail »')
    check(btn.nth(0).get_attribute('href').startswith(BASE + '/sm-auth/google/?go=1&ctx=login'), 'button goes to /sm-auth/google/')
    pg.goto(BASE + '/inscription/?lang=fr')
    check(pg.locator('.sm-social__btn').count() == 2 and 'ctx=register' in pg.locator('.sm-social__btn').first.get_attribute('href'), 'sign-up page: two buttons')
    pg.goto(BASE + '/devenir-ingenieur-partenaire/?lang=fr')
    check(pg.locator('.sm-social__btn').count() == 2 and 'ctx=engineer' in pg.locator('.sm-social__btn').first.get_attribute('href'), 'partner engineer page: two buttons')
    wp('$s = get_option("sm_social"); $s["facebook"]["on"] = false; update_option("sm_social", $s, false);')
    pg.goto(BASE + '/connexion/?lang=fr')
    check(pg.locator('.sm-social__btn').count() == 1, 'Facebook turned off: hidden')
    wp('$s = get_option("sm_social"); $s["facebook"]["on"] = true; $s["facebook"]["secret"] = ""; update_option("sm_social", $s, false);')
    pg.goto(BASE + '/connexion/?lang=fr')
    check(pg.locator('.sm-social__btn').count() == 1, 'Facebook on without its secret: hidden')
    wp('SM\\Core\\Accounts\\Social::save_settings( array( "google" => array( "on" => 1, "id" => "test-client.apps.googleusercontent.com" ), "facebook" => array( "on" => 1, "id" => "1234567890", "secret" => "fb-secret-test" ) ) );')
    check(wp('$s = get_option("sm_social"); echo 0 === strpos($s["google"]["secret"], "s1:") || 0 === strpos($s["google"]["secret"], "o1:") ? "enc" : "plain";') == 'enc' and wp('echo SM\\Core\\Accounts\\Social::secret("google");') == 'g-secret-test', 'secrets kept encrypted, an empty field keeps the saved one')

    print('B. New account with Google')
    e1 = 'g-new-%s@example.test' % stamp; EMAILS.append(e1)
    ident.clear(); ident.update(sub='g-%s' % stamp, email=e1, name='Karim Benali', first='Karim', last='Benali')
    pg.goto(BASE + '/inscription/?lang=fr')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    check('/inscription/' in pg.url and pg.locator('.sm-auth__title').inner_text() == 'Complétez votre compte', 'back from Google: « Complétez votre compte »')
    who = pg.locator('.sm-social__who')
    check(e1 in who.inner_text() and 'Adresse vérifiée par Google' in who.inner_text(), 'identity: e-mail verified by Google')
    check(pg.locator('#g-email').count() == 0 and pg.locator('#g-pass').count() == 0, 'no e-mail and no password to type')
    check(pg.locator('#g-name').input_value() == 'Karim Benali', 'name filled in')
    check(pg.locator('input[name="social_photo"]').is_checked(), 'photo proposed (ticked)')
    check(pg.locator('.sm-social__btn').count() == 0, 'no buttons any more')
    pg.screenshot(path=OUT + '/complete-fr.png', full_page=True)
    pg.check('input[name="account_class"][value="client"]', force=True)
    pg.select_option('#g-wilaya', '28')
    pg.fill('#g-phone', '07 7%s %s %s %s1' % (stamp[0], stamp[1:3], stamp[3:5], stamp[5]))
    pg.check('input[name="terms"]')
    pg.click('form[data-sm-register] button[type="submit"]'); pg.wait_for_load_state()
    uid = wp('echo email_exists("%s");' % e1)
    check(uid and '/compte' in pg.url, 'account created, dashboard open')
    st = wp('$u=%s; $c=SM\\Core\\Accounts\\Companies::for_user($u); echo get_user_meta($u,"sm_social_google",true),"|",get_user_meta($u,"sm_contact_verified",true),"|",(int)$c->verification_level,"|",(int)$c->logo_id > 0 ? 1 : 0,"|",(int)get_user_meta($u,"sm_social_nopass",true),"|",get_user_meta($u,"sm_otp",true) ? 1 : 0;' % (uid or 0))
    check(st == 'g-%s|google|1|1|1|0' % stamp, 'linked, verified (level 1) without code, photo of Google, no password yet (%s)' % st)
    check('sm_social_pending' not in [c['name'] for c in ctx.cookies()], 'waiting identity forgotten')

    print('C. Sign-in with Google, then an existing account')
    ctx.clear_cookies()
    pg.goto(BASE + '/connexion/?lang=fr')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    check('/compte' in pg.url and wp('echo count( get_users( array( "search" => "%s" ) ) );' % e1) == '1', 'same Google account: signed in at once, no second account')
    ctx.clear_cookies()
    e2 = 'g-old-%s@example.test' % stamp; EMAILS.append(e2)
    old = wp('$u = wp_insert_user( array( "user_login" => "%s", "user_email" => "%s", "user_pass" => "Old-Pass-2026!", "role" => "sm_member" ) ); echo $u;' % (e2, e2))
    ident.clear(); ident.update(sub='g-old-%s' % stamp, email=e2, name='Old User')
    pg.goto(BASE + '/connexion/?lang=fr')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    check('/compte' in pg.url and wp('echo get_user_meta(%s,"sm_social_google",true);' % old) == 'g-old-%s' % stamp, 'account with the same confirmed e-mail: signed in and linked')
    ctx.clear_cookies()
    ident.update(verified=False, sub='g-unverified-%s' % stamp)
    pg.goto(BASE + '/connexion/?lang=fr')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    check('/compte' not in pg.url and 'adresse e-mail confirmée' in pg.content(), 'address not confirmed by Google: never linked to the existing account')

    print('D. Errors')
    ctx.clear_cookies(); ident.clear(); ident.update(cancel=True)
    pg.goto(BASE + '/connexion/?lang=fr')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    check('/connexion/' in pg.url and 'a été annulée' in pg.content(), 'cancelled at Google: back with a message')
    ident.clear(); ident.update(sub='bad', email='bad-%s@example.test' % stamp, name='Bad', badsig=True)
    pg.goto(BASE + '/connexion/?lang=fr')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    check('/compte' not in pg.url and "n'a pas fonctionné" in pg.content().replace('&#039;', "'").replace('’', "'"), 'wrong signature of the ID token: refused')
    pg.goto(BASE + '/sm-auth/google/?code=abc&state=forged')
    check('/connexion/' in pg.url and 'expiré' in pg.content(), 'state not started in this browser: refused')

    print('E. Facebook, Arabic, « Not you? »')
    ctx.clear_cookies()
    e3 = 'f-new-%s@example.test' % stamp; EMAILS.append(e3)
    ident.clear(); ident.update(sub='77%s' % stamp, email=e3, name='سارة منصوري', first='سارة', last='منصوري')
    ph = ctx.new_page(); ph.set_viewport_size({'width': 390, 'height': 844}); ph.on('pageerror', lambda e: errors.append(str(e)))
    ph.goto(BASE + '/ar/inscription/')
    ph.locator('.sm-social__btn--facebook').click(); ph.wait_for_load_state()
    check('/ar/inscription/' in ph.url and ph.locator('.sm-auth__title').inner_text() == 'أكمل حسابك' and 'Facebook' in ph.locator('.sm-social__ok').inner_text(), 'Facebook: Arabic page « أكمل حسابك »')
    check(ph.evaluate('document.documentElement.scrollWidth') <= 390, 'phone: no horizontal scroll')
    ph.screenshot(path=OUT + '/complete-ar-phone.png', full_page=True)
    ph.locator('.sm-social__other').click(); ph.wait_for_load_state()
    check(ph.locator('#g-email').count() == 1 and ph.locator('.sm-social__who').count() == 0 and ph.locator('.sm-social__btn').count() == 2, '« Not you? »: normal form again')
    ph.close()

    print('F. Partner engineer')
    ctx.clear_cookies()
    e4 = 'g-eng-%s@example.test' % stamp; EMAILS.append(e4)
    ident.clear(); ident.update(sub='g-eng-%s' % stamp, email=e4, name='Yacine Haddad', first='Yacine', last='Haddad')
    pg.goto(BASE + '/devenir-ingenieur-partenaire/?lang=fr')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    check('/devenir-ingenieur-partenaire/' in pg.url and e4 in pg.locator('.sm-social__who').inner_text(), 'back on the application with the identity')
    check(pg.locator('#w-first').input_value() == 'Yacine' and pg.locator('#w-last').input_value() == 'Haddad' and pg.locator('#w-email').get_attribute('readonly') is not None, 'first name, last name and e-mail filled in')
    check(pg.locator('#w-pass').count() == 0 and pg.locator('[data-wz-boxes]').count() == 0, 'no password and no e-mail code')
    pg.screenshot(path=OUT + '/engineer.png', full_page=True)
    ctx.clear_cookies()

    print('G. First password of an account made with Google')
    pg.goto(BASE + '/connexion/?lang=fr')
    ident.clear(); ident.update(sub='g-%s' % stamp, email=e1, name='Karim Benali')
    pg.locator('.sm-social__btn--google').click(); pg.wait_for_load_state()
    pg.goto(BASE + '/compte/parametres/?lang=fr')
    check(pg.locator('#s-cur').count() == 0 and 'Créer un mot de passe' in pg.content(), 'settings: « Créer un mot de passe » without the current one')
    pg.fill('#s-new', 'New-Pass-2026!')
    pg.locator('form:has(#s-new) button[type="submit"]').click(); pg.wait_for_load_state()
    check(wp('echo wp_check_password("New-Pass-2026!", get_userdata(%s)->user_pass, %s) ? 1 : 0, (int) get_user_meta(%s,"sm_social_nopass",true);' % (uid, uid, uid)) == '10', 'password created; the next change asks for it')
    b.close()

print('H. Administration and privacy policy')
adm = wp('wp_set_current_user(1); $_GET["tab"]="social"; ob_start(); SM\\Core\\Admin\\Admin::page_settings(); $h = ob_get_clean(); echo substr_count($h,"nav-tab"),"|",substr_count($h,"/sm-auth/google/"),"|",substr_count($h,"/sm-auth/facebook/"),"|",strpos($h,"g-secret-test")===false?0:1,"|",substr_count($h,"Test the keys") + substr_count($h,"Tester les cl");')
a = adm.split('|')
check(len(a) == 5 and int(a[0]) >= 2 and int(a[1]) >= 1 and int(a[2]) >= 1 and a[4] == '2', 'SM → Settings: tab « Google / Facebook », return addresses to copy, a test button each (%s)' % adm)
check(adm.split('|')[3] == '0', 'the secret is never printed')
pv = wp('echo SM\\Core\\Legal\\Legal::render("privacy","fr")["html"] ?? "";')
check('Connexion avec Google ou Facebook' in pv and 'leurs propres politiques' in pv, 'privacy policy: the two lines about Google / Facebook')
check(not errors, 'no script error %s' % errors[:2])

for e in EMAILS:
    wp('$u = email_exists("%s"); if ( $u ) { require_once ABSPATH . "wp-admin/includes/user.php"; $c = SM\\Core\\Accounts\\Companies::for_user($u); if ($c) { if ($c->logo_id) { wp_delete_attachment($c->logo_id, true); } global $wpdb; $wpdb->delete( sm_table("companies"), array("id" => $c->id) ); } wp_delete_user($u); }' % e)
if saved and saved != 'null':
    wp('update_option( "sm_social", json_decode( %s, true ), false );' % json.dumps(saved))
else:
    wp('delete_option("sm_social");')
os.remove(os.path.join(MU, 'sm-social-fake.php'))
n = sum(1 for ok, _ in results if ok)
print('\n%d/%d passed' % (n, len(results)))
sys.exit(0 if n == len(results) else 1)
