"""
End-to-end tests of SM → Accounts (sm-core 0.15.0, sm-subscriptions 0.7.0): one tab per type of
account, column and filter « Plan », change of plan on the page of an account, message of the
platform team (notification on the site, sender never the administrator).
Admin login: admin / Admin-2026-test! (env SM_ADMIN="user:password").
Usage: python3 tests/e2e-accounts.py URL WP_PATH OUT
"""
import os, sys, time, json, subprocess
from playwright.sync_api import sync_playwright

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8080'
WP = sys.argv[2] if len(sys.argv) > 2 else '.'
OUT = sys.argv[3] if len(sys.argv) > 3 else 'e2e-accounts-output'
os.makedirs(OUT, exist_ok=True)
ADMIN = os.environ.get('SM_ADMIN', 'admin:Admin-2026-test!').split(':', 1)
TAG = 'A%d' % (int(time.time()) % 100000)
PASS = 'Acier-2026-test!'
results = []
def check(c, label):
    results.append((bool(c), label)); print(('  ✓ ' if c else '  ✗ ') + label)
def wp(code):
    return subprocess.run(['wp', '--allow-root', '--path=' + WP, 'eval', code], capture_output=True, text=True).stdout.strip()

def account(kind, cls, act):
    email = 'e2e-acc-%s-%s@example.test' % (kind, TAG.lower())
    uid = wp('use SM\\Core\\Accounts\\Companies; $u=wp_insert_user(array("user_login"=>"%s","user_email"=>"%s","user_pass"=>"%s","role"=>"sm_member","display_name"=>"E2E %s")); $c=Companies::create(array("account_class"=>"%s","name"=>"E2E acc %s %s","wilaya"=>"28","email"=>"%s"),$u,%s); echo $u.":".$c;' % (email, email, PASS, kind, cls, kind, TAG, email, act))
    u, c = (uid or '0:0').split(':')
    return email, int(u), int(c)

co_mail, co_user, co_id = account('co', 'company', 'Companies::activities("company", true) ? array(Companies::activities("company", true)[0]) : array()')
pro_mail, pro_user, pro_id = account('pro', 'professional', 'array(Companies::activities("professional")[0])')
check(co_id and pro_id, 'a company and a professional ready')

# The administration in French for the test (put back at the end).
admin_locale = wp('$u=get_user_by("login","%s"); echo $u->ID.":".get_user_meta($u->ID,"locale",true);' % ADMIN[0])
admin_id, old_locale = (admin_locale + ':').split(':')[:2]
wp('update_user_meta(%s,"locale","fr_FR");' % admin_id)

errors = []
with sync_playwright() as p:
    b = p.chromium.launch()
    a = b.new_context(viewport={'width': 1280, 'height': 900}, locale='fr-FR').new_page()
    a.on('pageerror', lambda e: errors.append(str(e)))
    a.goto(BASE + '/wp-login.php'); a.fill('#user_login', ADMIN[0]); a.fill('#user_pass', ADMIN[1]); a.click('#wp-submit'); a.wait_for_load_state()

    print('\nA. List « Comptes »')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies')
    tabs = a.locator('.sm-account-tabs .nav-tab')
    check(tabs.count() == 4, 'four tabs: %s' % ' | '.join(t.strip() for t in tabs.all_inner_texts()))
    check('Entreprises' in tabs.nth(0).inner_text() and 'nav-tab-active' in (tabs.nth(0).get_attribute('class') or ''), 'companies tab open by default')
    check(a.locator('#adminmenu a[href="admin.php?page=sm-companies"]').inner_text().strip() == 'Comptes', 'menu named « Comptes »')
    a.fill('input[name="s"]', 'E2E acc'); a.click('.search-box button')
    body = a.locator('table.widefat').inner_text()
    check('E2E acc co' in body and 'E2E acc pro' not in body, 'the professional is not in the companies tab')
    check("Formule d’abonnement" in a.locator('table.widefat thead').inner_text() and 'Découverte (gratuite)' in body, 'column « Formule d’abonnement »: Découverte (gratuite)')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies&class=professional&s=E2E+acc')
    body = a.locator('table.widefat').inner_text()
    check('E2E acc pro' in body and 'E2E acc co' not in body and 'Gratuit' in body and '(gratuite)' not in body, 'tab « Professionnels »: the professional, plan « Gratuit »')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies&class=engineer')
    check("Formule d’abonnement" not in a.locator('table.widefat thead').inner_text() and a.locator('select[name="plan"]').count() == 0, 'partner engineers: no plan column, no plan filter')

    print('\nB. Change the plan on the page of the account')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies&company=%d' % co_id)
    check(a.locator('.sm-crumb a').inner_text().strip() == '← Entreprises', 'link back to the companies tab')
    a.select_option('form[data-smsub-change] select[name="plan"]', 'business')
    a.select_option('form[data-smsub-change] select[name="months"]', '6')
    a.fill('form[data-smsub-change] input[name="note"]', 'Salon E2E')
    check(a.locator('form[data-smsub-change] input[name="notify"]').is_checked(), '« Prévenir le membre » ticked by default')
    a.screenshot(path=OUT + '/fiche-avant.png', full_page=True)
    a.click('form[data-smsub-change] button'); a.wait_for_load_state()
    box = a.locator('#sm-plan + .sm-box').inner_text()
    check('Formule changée' in box and 'Business' in box and 'Salon E2E' in box, 'plan Business in force, note in the history')
    sub = json.loads(wp('$p=SM\\Subscriptions\\Subscriptions::plan_of(%d); echo wp_json_encode(array($p["code"], $p["sub"]->ends_at));' % co_id))
    check(sub[0] == 'business', 'saved in the database (until %s)' % sub[1])
    notif = wp('echo wp_json_encode(wp_list_pluck(SM\\Core\\Notifications\\Notifications::for_user(%d,5),"type"));' % co_user)
    check('sub.changed' in notif, 'the member is told « Votre formule a changé »')
    a.select_option('form[data-smsub-change] select[name="plan"]', 'free')
    check(a.locator('form[data-smsub-change] select[name="months"]').is_disabled(), 'free plan: the length is greyed')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies&class=company&plan=business&s=E2E+acc')
    check('E2E acc co' in a.locator('table.widefat').inner_text() and 'Business' in a.locator('table.widefat').inner_text(), 'filter « Business »: the account with its end date')
    a.screenshot(path=OUT + '/liste-comptes.png', full_page=True)
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies&class=company&plan=free&s=E2E+acc')
    check('E2E acc co' not in a.locator('table.widefat').inner_text(), 'filter « Découverte »: the account is not there any more')

    print('\nC. Message to the member')
    a.goto(BASE + '/wp-admin/admin.php?page=sm-companies&company=%d' % pro_id)
    check(a.locator('#sm-plan').count() == 1 and 'Artisan Pro' in a.locator('form[data-smsub-change] select[name="plan"]').inner_text(), 'professional: plans of the professionals')
    a.fill('#sm-msg-subject', 'Bienvenue E2E'); a.fill('#sm-msg-text', 'Bonjour,\nVotre compte est prêt.')
    a.locator('#sm-message + form button[type="submit"], #sm-message ~ form [type="submit"]').first.click(); a.wait_for_load_state()
    check('Message envoyé' in a.content(), '« Message envoyé. »')
    check('Message de l’équipe de la plateforme : « Bienvenue E2E »' in a.content(), 'kept in the recent activity')
    a.screenshot(path=OUT + '/fiche-message.png', full_page=True)
    m = b.new_context(viewport={'width': 390, 'height': 844}, is_mobile=True).new_page()
    m.goto(BASE + '/connexion/?lang=fr'); m.fill('#l-user', pro_mail); m.fill('#l-pass', PASS)
    m.click('form:has(#l-user) button[type="submit"]'); m.wait_for_load_state()
    m.goto(BASE + '/compte/?view=notifications&lang=fr')
    txt = m.locator('#sm-notifications').inner_text()
    check('Bienvenue E2E' in txt and 'Votre compte est prêt' in txt, 'the member sees the message in his notifications')
    check(ADMIN[0] not in txt and 'admin@' not in txt, 'the name / e-mail of the administrator never shown')
    m.screenshot(path=OUT + '/membre-notification.png', full_page=True)
    check(not errors, 'no JavaScript errors %s' % (errors[:2] if errors else ''))
    b.close()

# Clean-up.
wp('update_user_meta(%s,"locale","%s");' % (admin_id, old_locale))
wp('''global $wpdb; require_once ABSPATH."wp-admin/includes/user.php"; foreach (array(%d,%d) as $c) { $wpdb->delete($wpdb->prefix."sm_subscriptions",array("company_id"=>$c)); foreach (SM\\Core\\Accounts\\Companies::member_ids($c) as $u) { $wpdb->delete($wpdb->prefix."sm_notifications",array("user_id"=>$u)); wp_delete_user($u); } $wpdb->delete($wpdb->prefix."sm_company_members",array("company_id"=>$c)); $wpdb->delete($wpdb->prefix."sm_company_activities",array("company_id"=>$c)); $wpdb->delete($wpdb->prefix."sm_companies",array("id"=>$c)); }''' % (co_id, pro_id))

ok = sum(1 for r in results if r[0])
print('\n%d/%d checks passed' % (ok, len(results)))
sys.exit(0 if ok == len(results) else 1)
