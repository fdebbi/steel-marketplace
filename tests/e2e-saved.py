"""
End-to-end tests of the saved listings (sm-core 0.14.0, sm-products 0.25.0, theme 0.68.0):
a visitor's ♥ kept in the browser and added to the account at sign-in, the page
« Saved listings » (filters, sold listing greyed, « Remove »), and the ♥ counter of the seller.
Usage: python3 tests/e2e-saved.py URL WP_PATH OUT
"""
import os, sys, time, json
from playwright.sync_api import sync_playwright

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8080'
WP = sys.argv[2] if len(sys.argv) > 2 else '.'
OUT = sys.argv[3] if len(sys.argv) > 3 else 'e2e-saved-output'
os.makedirs(OUT, exist_ok=True)
TAG = 'S%d' % (int(time.time()) % 100000)
PASS = 'Acier-2026-test!'
results = []
def check(c, label):
    results.append((bool(c), label)); print(('  ✓ ' if c else '  ✗ ') + label)
def wp(code):
    import subprocess
    return subprocess.run(['wp', '--allow-root', '--path=' + WP, 'eval', code], capture_output=True, text=True).stdout.strip()

def account(kind):
    email = 'e2e-saved-%s-%s@example.test' % (kind, TAG.lower())
    cls, act = ('client', 'Companies::activities("client", true)') if kind == 'buyer' else ('professional', 'array(Companies::activities("professional")[0])')
    uid = wp('use SM\\Core\\Accounts\\Companies; $u=wp_insert_user(array("user_login"=>"%s","user_email"=>"%s","user_pass"=>"%s","role"=>"sm_member","display_name"=>"E2E %s")); $c=Companies::create(array("account_class"=>"%s","name"=>"E2E saved %s %s","wilaya"=>"28","email"=>"%s"),$u,%s); Companies::set_admin_fields($c,array("verification_level"=>1)); echo $u;' % (email, email, PASS, kind, cls, kind, TAG, email, act))
    return email, int(uid or 0)

buyer, buyer_id = account('buyer')
seller, seller_id = account('seller')
# Three published listings of the seller (a copy of existing products, moved to his company).
lids = json.loads(wp('''
global $wpdb; $t=$wpdb->prefix."sm_products"; $cid=SM\\Core\\Accounts\\Companies::for_user(%d)->id; $out=array();
foreach ($wpdb->get_results("SELECT * FROM $t WHERE status='published' AND listing_id>0 AND market='products' ORDER BY id DESC LIMIT 3", ARRAY_A) as $r) {
  unset($r["id"]); $r["listing_id"]=0; $r["company_id"]=$cid; $r["user_id"]=%d; $r["views"]=0; $wpdb->insert($t,$r); $pid=(int)$wpdb->insert_id;
  $lid=SM\\Core\\Listings\\Index::sync("products",$pid,array("company_id"=>$cid,"status"=>"published","designation"=>$r["designation"],"wilaya"=>$r["wilaya"]));
  $wpdb->update($t,array("listing_id"=>$lid),array("id"=>$pid)); $out[]=$lid; }
echo wp_json_encode($out);''' % (seller_id, seller_id)) or '[]')
check(len(lids) == 3, 'three listings of the seller ready (%s)' % lids)

def login(pg, user):
    pg.goto(BASE + '/connexion/?lang=fr'); pg.fill('#l-user', user); pg.fill('#l-pass', PASS)
    pg.click('form:has(#l-user) button[type="submit"]'); pg.wait_for_load_state()

def heart(pg, lid):
    return pg.locator('[data-sm-save="%s"]' % lid).first

errors = []
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900})
    pg = ctx.new_page(); pg.on('pageerror', lambda e: errors.append(str(e)))

    print('\nA. Visitor')
    pg.goto(BASE + '/annonce/%s/?lang=fr' % lids[0]); heart(pg, lids[0]).click()
    pg.goto(BASE + '/annonce/%s/?lang=fr' % lids[1]); heart(pg, lids[1]).click()
    local = pg.evaluate("localStorage.getItem('sm_saved')") or '[]'
    check(json.loads(local) == [str(lids[0]), str(lids[1])], 'visitor: ♥ kept in the browser')
    check('true' == heart(pg, lids[1]).get_attribute('aria-pressed'), 'visitor: ♥ shown as saved')

    print('\nB. Sign-in: the list goes into the account')
    login(pg, buyer)
    pg.goto(BASE + '/annonce/%s/?lang=fr' % lids[2]); pg.wait_for_timeout(1500)
    check(pg.evaluate("localStorage.getItem('sm_saved')") is None, 'browser list emptied after sign-in')
    ids = json.loads(wp('echo wp_json_encode(SM\\Core\\Listings\\Saved::ids(%d));' % buyer_id))
    check(ids == [lids[1], lids[0]], 'both listings saved in the account, the last saved first')
    heart(pg, lids[2]).click(); pg.wait_for_timeout(1200)
    ids = json.loads(wp('echo wp_json_encode(SM\\Core\\Listings\\Saved::ids(%d));' % buyer_id))
    check(ids and ids[0] == lids[2] and len(ids) == 3, 'member: ♥ saved in the account at once')
    other = b.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True).new_page()
    login(other, buyer); other.goto(BASE + '/annonce/%s/?lang=fr' % lids[0]); other.wait_for_timeout(1500)
    check('true' == heart(other, lids[0]).get_attribute('aria-pressed'), 'another device (phone): the ♥ is there')

    print('\nC. Page « Annonces enregistrées »')
    wp('global $wpdb; $wpdb->update($wpdb->prefix."sm_products",array("status"=>"sold"),array("listing_id"=>%d)); SM\\Core\\Listings\\Index::sync("products",(int)$wpdb->get_var("SELECT id FROM {$wpdb->prefix}sm_products WHERE listing_id=%d"),array("status"=>"sold"));' % (lids[0], lids[0]))
    pg.goto(BASE + '/compte/?view=saved&lang=fr'); pg.wait_for_timeout(800)
    check(pg.locator('.sm-empty').count() == 0 and pg.locator('.sm-savedl').count() == 3, 'three cards, no « comes with its extension » message')
    flt = pg.locator('.smp-filter').inner_text()
    check('Toutes (3)' in flt and 'Disponibles (2)' in flt and 'Plus disponibles (1)' in flt, 'filters with their numbers: %s' % flt.replace('\n', ' · '))
    gone = pg.locator('.sm-savedl.is-gone')
    check(gone.count() == 1 and 'Vendue\n' in gone.inner_text() + '\n' and 'Vendues' not in gone.inner_text() and 'Voir des annonces semblables' in gone.inner_text(), 'sold listing greyed, « Vendue », link to similar listings')
    check('Enregistrée le' in pg.locator('.sm-savedl__date').first.inner_text(), 'date of the save shown')
    check(pg.locator('.sm-savedl [data-sm-save][aria-pressed="true"]').count() == 3, 'the ♥ of the cards are filled')
    pg.screenshot(path=OUT + '/saved-desktop.png', full_page=True)
    pg.goto(BASE + '/compte/?view=saved&show=gone&lang=fr')
    check(pg.locator('.sm-savedl').count() == 1, 'filter « Plus disponibles »: the sold one only')
    pg.goto(BASE + '/compte/?view=saved&lang=fr')
    pg.locator('[data-sm-saved-item="%s"] .sm-savedl__remove button' % lids[0]).click(); pg.wait_for_load_state()
    check(pg.locator('.sm-savedl').count() == 2 and 'Retirée des annonces enregistrées' in pg.content(), '« Retirer »: card gone, message shown')
    pg.locator('[data-sm-saved-item="%s"] [data-sm-save]' % lids[1]).click(); pg.wait_for_timeout(1200)
    check(pg.locator('[data-sm-saved-item="%s"].is-removed' % lids[1]).count() == 1 and lids[1] not in json.loads(wp('echo wp_json_encode(SM\\Core\\Listings\\Saved::ids(%d));' % buyer_id)), '♥ on the page: removed from the account, card faded')
    other.goto(BASE + '/ar/compte/?view=saved'); other.wait_for_timeout(500)
    check('rtl' == other.evaluate('document.documentElement.dir') and 'الإعلانات المحفوظة' in other.content() and 'حُفظ في' in other.content(), 'Arabic page, right to left')
    other.screenshot(path=OUT + '/saved-phone-ar.png', full_page=True)

    print('\nD. Seller: ♥ counter, never who')
    sp = b.new_context(viewport={'width': 1280, 'height': 900}).new_page()
    login(sp, seller); sp.goto(BASE + '/compte/?view=listings&lang=fr')
    row = sp.locator('.smp-row:has(a[href*="%s"])' % lids[2])
    check(row.locator('.smp-saved').count() == 1 and '1' in row.locator('.smp-saved').inner_text(), '♥ 1 on the listing saved once')
    check('E2E buyer' not in sp.content() and buyer not in sp.content(), 'the name of the member is never shown')
    sp.screenshot(path=OUT + '/seller-listings.png', full_page=True)

    print('\nE. Empty page')
    wp('SM\\Core\\Listings\\Saved::forget_user(%d);' % buyer_id)
    pg.goto(BASE + '/compte/?view=saved&lang=fr')
    check('Aucune annonce enregistrée' in pg.locator('.sm-empty').inner_text() and 'Parcourir les annonces' in pg.locator('.sm-empty').inner_text(), 'nothing saved: « Aucune annonce enregistrée » and « Parcourir les annonces »')
    check(not errors, 'no JavaScript errors %s' % (errors[:2] if errors else ''))
    b.close()

# Clean-up.
wp('''global $wpdb; foreach (%s as $l) { $pid=(int)$wpdb->get_var("SELECT id FROM {$wpdb->prefix}sm_products WHERE listing_id=".(int)$l); $wpdb->delete($wpdb->prefix."sm_products",array("id"=>$pid)); SM\\Core\\Listings\\Index::remove("products",$pid); }
require_once ABSPATH."wp-admin/includes/user.php"; foreach (array(%d,%d) as $u) { $c=SM\\Core\\Accounts\\Companies::for_user($u); if ($c) { $wpdb->delete($wpdb->prefix."sm_company_members",array("company_id"=>$c->id)); $wpdb->delete($wpdb->prefix."sm_company_activities",array("company_id"=>$c->id)); $wpdb->delete($wpdb->prefix."sm_companies",array("id"=>$c->id)); } wp_delete_user($u); }''' % (json.dumps(lids), buyer_id, seller_id))

ok = sum(1 for r in results if r[0])
print('\n%d/%d checks passed' % (ok, len(results)))
sys.exit(0 if ok == len(results) else 1)
