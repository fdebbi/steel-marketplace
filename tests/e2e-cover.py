"""
End-to-end tests of the cover photo (sm-core 0.16.0, sm-subscriptions 0.8.0, theme 0.69.0):
ReuSteel cover by type, field locked in the free plan, photo of the member with a paid plan
(part to keep), kept but hidden when the plan ends, removed by the administrator, default
covers in SM → Settings, line in the plan cards.
Admin login: admin / Admin-2026-test! (env SM_ADMIN="user:password").
Usage: python3 tests/e2e-cover.py URL WP_PATH OUT
"""
import os, sys, time, json, subprocess
from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8080'
WP = sys.argv[2] if len(sys.argv) > 2 else '.'
OUT = sys.argv[3] if len(sys.argv) > 3 else 'e2e-cover-output'
os.makedirs(OUT, exist_ok=True)
ADMIN = os.environ.get('SM_ADMIN', 'admin:Admin-2026-test!').split(':', 1)
TAG = 'C%d' % (int(time.time()) % 100000)
PASS = 'Acier-2026-test!'
results = []
def check(c, label):
    results.append((bool(c), label)); print(('  ✓ ' if c else '  ✗ ') + label)
def wp(code):
    return subprocess.run(['wp', '--allow-root', '--path=' + WP, 'eval', code], capture_output=True, text=True).stdout.strip()

# A wide test photo (stripes, so the part kept is visible).
photo = os.path.join(OUT, 'cover-test.jpg')
im = Image.new('RGB', (1600, 400), (120, 140, 160)); d = ImageDraw.Draw(im)
for i in range(0, 1600, 80):
    d.rectangle([i, 120, i + 40, 380], fill=(70, 78, 86))
im.save(photo, quality=85)

email = 'e2e-cover-%s@example.test' % TAG.lower()
uc = wp('use SM\\Core\\Accounts\\Companies; $u=wp_insert_user(array("user_login"=>"%s","user_email"=>"%s","user_pass"=>"%s","role"=>"sm_member","display_name"=>"E2E cover")); $c=Companies::create(array("account_class"=>"company","name"=>"E2E Couverture %s","wilaya"=>"16","email"=>"%s"),$u,array(Companies::activities("company", true)[0])); echo $u.":".$c.":".Companies::get($c)->slug;' % (email, email, PASS, TAG, email))
uid, cid, slug = uc.split(':')
page = wp('echo SM\\Core\\Routing\\Routes::url("company", array("c"=>"%s"));' % slug)
check(int(cid) > 0, 'company ready (free plan)')

def head_style(pg):
    return pg.evaluate("(()=>{const h=document.querySelector('.smc-head');return h.className+' | '+h.getAttribute('style')})()")

errors = []
with sync_playwright() as p:
    b = p.chromium.launch()
    v = b.new_page(viewport={'width': 1280, 'height': 900}); v.on('pageerror', lambda e: errors.append(str(e)))
    print('\nA. Free plan')
    v.goto(page + '?lang=fr')
    h = head_style(v)
    check('smc-head--cover' in h and 'covers/company.svg' in h, 'public page: ReuSteel cover of the companies')
    m = b.new_page(viewport={'width': 1280, 'height': 1000}); m.on('pageerror', lambda e: errors.append(str(e)))
    m.goto(BASE + '/connexion/?lang=fr'); m.fill('#l-user', email); m.fill('#l-pass', PASS)
    m.click('form:has(#l-user) button[type="submit"]'); m.wait_for_load_state()
    m.goto(BASE + '/compte/?view=company&lang=fr')
    box = m.locator('[data-sm-cover]')
    check(box.count() == 1 and 'is-locked' in box.get_attribute('class') and 'Disponible avec une formule payante' in box.inner_text(), 'profile: field locked, « Disponible avec une formule payante »')
    check(m.locator('[data-sm-cover] a[href*="abonnement"], [data-sm-cover] a[href*="view=plan"]').count() == 1 and m.locator('input[name="cover[]"]').count() == 0, '« Voir les formules », no file field')
    box.screenshot(path=OUT + '/profil-gratuit.png')

    print('\nB. Paid plan: the photo of the member')
    wp('SM\\Subscriptions\\Admin\\Accounts::change(SM\\Core\\Accounts\\Companies::get(%s),"pro",12,"",false);' % cid)
    m.goto(BASE + '/compte/?view=company&lang=fr')
    check('Incluse dans votre formule Pro' in m.locator('[data-sm-cover]').inner_text(), 'profile: « Incluse dans votre formule Pro »')
    m.set_input_files('input[name="cover[]"]', photo)
    m.wait_for_timeout(400)
    check('data:image' in (m.locator('[data-sm-cover-preview]').get_attribute('style') or ''), 'preview of the chosen photo before saving')
    m.locator('label:has(input[name="cover_pos"][value="bottom"])').click()
    check('center bottom' in (m.locator('[data-sm-cover-preview]').get_attribute('style') or ''), 'preview follows « Bas »')
    m.locator('[data-sm-cover]').screenshot(path=OUT + '/profil-payant.png')
    m.locator('form:has([data-sm-cover]) button[type="submit"]').last.click(); m.wait_for_load_state()
    row = json.loads(wp('$c=SM\\Core\\Accounts\\Companies::get(%s); echo wp_json_encode(array((int)$c->cover_id,$c->cover_pos));' % cid))
    check(row[0] > 0 and row[1] == 'bottom', 'saved: photo and part « bottom »')
    v.goto(page + '?lang=fr')
    h = head_style(v)
    check('uploads' in h and 'center bottom' in h, 'public page: the photo of the member, bottom part')
    v.screenshot(path=OUT + '/page-photo-membre.png', clip={'x': 0, 'y': 0, 'width': 1280, 'height': 640})
    ph = b.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True, device_scale_factor=2).new_page()
    ph.goto(page.replace(BASE, BASE + '/ar'))
    check('uploads' in head_style(ph) and ph.evaluate('document.documentElement.dir') == 'rtl', 'phone, Arabic: the photo is there')
    ph.screenshot(path=OUT + '/telephone-arabe.png', clip={'x': 0, 'y': 0, 'width': 390, 'height': 700})

    print('\nC. End of the plan, back again')
    wp('SM\\Subscriptions\\Admin\\Accounts::change(SM\\Core\\Accounts\\Companies::get(%s),"free",12,"",false);' % cid)
    v.goto(page + '?lang=fr')
    kept = int(wp('echo (int) SM\\Core\\Accounts\\Companies::get(%s)->cover_id;' % cid))
    check('covers/company.svg' in head_style(v) and kept == row[0], 'plan ended: ReuSteel cover shown, photo kept')
    wp('SM\\Subscriptions\\Admin\\Accounts::change(SM\\Core\\Accounts\\Companies::get(%s),"business",1,"",false);' % cid)
    v.goto(page + '?lang=fr')
    check('uploads' in head_style(v), 'paid plan again: the photo comes back')

    print('\nD. Administrator')
    wp('$u=get_user_by("login","%s"); update_user_meta($u->ID,"sm_e2e_locale",get_user_meta($u->ID,"locale",true)); update_user_meta($u->ID,"locale","fr_FR");' % ADMIN[0])
    a = b.new_page(viewport={'width': 1280, 'height': 900}); a.on('pageerror', lambda e: errors.append(str(e)))
    a.goto(BASE + '/wp-login.php'); a.fill('#user_login', ADMIN[0]); a.fill('#user_pass', ADMIN[1]); a.click('#wp-submit'); a.wait_for_load_state()
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies&company=%s' % cid)
    check(a.locator('#sm-cover').count() == 1 and a.locator('#sm-cover + .sm-box img').count() == 1, 'account page: the cover of the member')
    a.locator('#sm-cover + .sm-box button').click()
    a.wait_for_timeout(800)
    ok_btn = a.locator('.sm-dlg__btn:not(.sm-dlg__btn--ghost)')
    if ok_btn.count() and ok_btn.first.is_visible():  # Test sites may confirm at once (sm_dialog_auto).
        ok_btn.first.click()
    a.wait_for_load_state(); a.wait_for_timeout(500)
    gone = int(wp('echo (int) SM\\Core\\Accounts\\Companies::get(%s)->cover_id;' % cid))
    file_gone = wp('echo get_post(%d) ? "no" : "yes";' % row[0])
    check(gone == 0 and file_gone == 'yes', '« Retirer la couverture »: photo deleted')
    check(a.locator('#sm-msg-subject').input_value() == 'Votre photo de couverture a été retirée', 'message ready: « Votre photo de couverture a été retirée »')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-settings')
    check(a.locator('input[name="default_cover_company"]').count() == 1 and a.locator('input[name="default_cover_professional"]').count() == 1, 'SM → Réglages: a default cover for each type')
    a.locator('input[name="default_cover_company"]').locator('xpath=ancestor::tr').screenshot(path=OUT + '/admin-reglages.png')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-subscriptions&tab=plans')
    check('Photo de couverture personnalisée' in a.content(), 'SM → Abonnements → Formules: line « Photo de couverture personnalisée »')
    pr = wp('echo SM\\Core\\Routing\\Routes::url("pricing");')
    v.goto(pr + ('&' if '?' in pr else '?') + 'lang=fr')
    check(v.locator('.sm-plan__limits li:has-text("Photo de couverture personnalisée")').count() >= 3, 'pricing page: the line in the plan cards')
    check(not errors, 'no JavaScript errors %s' % (errors[:2] if errors else ''))
    b.close()

wp('$u=get_user_by("login","%s"); update_user_meta($u->ID,"locale",get_user_meta($u->ID,"sm_e2e_locale",true)); delete_user_meta($u->ID,"sm_e2e_locale");' % ADMIN[0])
wp('''global $wpdb; require_once ABSPATH."wp-admin/includes/user.php"; $c=%s; SM\\Core\\Accounts\\Companies::remove_cover($c); $wpdb->delete($wpdb->prefix."sm_subscriptions",array("company_id"=>$c)); foreach (SM\\Core\\Accounts\\Companies::member_ids($c) as $u) { $wpdb->delete($wpdb->prefix."sm_notifications",array("user_id"=>$u)); wp_delete_user($u); } $wpdb->delete($wpdb->prefix."sm_company_members",array("company_id"=>$c)); $wpdb->delete($wpdb->prefix."sm_company_activities",array("company_id"=>$c)); $wpdb->delete($wpdb->prefix."sm_companies",array("id"=>$c));''' % cid)

ok = sum(1 for r in results if r[0])
print('\n%d/%d checks passed' % (ok, len(results)))
sys.exit(0 if ok == len(results) else 1)
