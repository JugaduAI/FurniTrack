"""Run only on the CI runner with the throwaway local database."""
import http.cookiejar
import os
import re
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request

assert os.environ.get("GITHUB_ACTIONS") == "true"
assert os.environ["PGDATABASE"] == "furnitrack_test"
assert os.environ["PGHOST"] == "127.0.0.1"
base = "http://127.0.0.1:8080"
class Browser:
    def __init__(self):
        self.client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def visit(self, path, data=None, expected=200):
        body = None if data is None else urllib.parse.urlencode(data).encode()
        try:
            response = self.client.open(base+path, body, timeout=12)
        except urllib.error.HTTPError as error:
            response = error
        assert response.status == expected, (path, response.status)
        self.path = urllib.parse.urlparse(response.geturl()).path
        self.html = response.read().decode()
        return self.html

    def submit(self, path, **values):
        html = self.visit(path)
        match = re.search(r'name="csrf_token"\s+value="([^"]+)"', html)
        assert match, path
        return self.visit(path, dict(csrf_token=match.group(1), **values))

schema = open('app/database/schema.sql', encoding='utf-8').read()
subprocess.run(['psql','-X','-v','ON_ERROR_STOP=1'],input='BEGIN;\n'+schema+'\nCOMMIT;', text=True, check=True)
admin = Browser()
assert 'FurniTrack' in admin.visit('/')
assert admin.path == '/login.php' and 'Sign-in is unavailable' not in admin.html
admin.visit('/owner/dashboard.php')
assert admin.path == '/login.php'
for path in ['/app/login.php','/config/database.php','/app/database/schema.sql','/reset_super_admin.php']:
    admin.visit(path,expected=404)
admin.visit('/setup.php', expected=404)
pw = secrets.token_urlsafe(22)
hashed = subprocess.check_output(['php', '-r', 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);'], input=pw, text=True)
subprocess.run(['psql', '-X', '-v', 'ON_ERROR_STOP=1', '-v', 'hashed=' + hashed],
               input="INSERT INTO furnitrack.super_admins (name,username,password) VALUES ('Test Admin','admin',:'hashed');", text=True, check=True)
admin.submit('/superadmin_login.php', username='admin',password=pw)
assert admin.path == '/superadmin/dashboard.php'
for role in ('owner','staff'):
    admin.submit(f'/superadmin/add_{role}.php', name='Test '+role, username=role, password=pw,confirm_password=pw)
    user = Browser()
    user.submit('/login.php',username=role,password=pw)
    assert user.path == f'/{role}/dashboard.php', role
    print(role, 'login and dashboard passed')
    pages = ['inventory','customers','billing','bills','stock_history']
    if role == 'owner':
        pages += ['audit_logs','categories','products','purchase_history','purchases','settings','staff','suppliers','stock_adjustment','reports']
    for page in pages:
        path = f'/{role}/{page}.php'
        user.visit(path)
        assert user.path == path and len(user.html)>500, path
    user.visit('/logout.php')
    user.visit(f'/{role}/dashboard.php')
    assert user.path == '/login.php'
print("Routing, account creation, role dashboards and logout passed.")

import json
from decimal import Decimal

def scalar(sql):
    return subprocess.check_output(['psql','-XAtc',sql],text=True).strip()

owner = Browser()
owner.submit('/login.php', username='owner', password=pw)
owner.submit('/owner/products.php', action='create_product', name='Test chair', purchase_price='20.00', selling_price='100.00', quantity='3', low_stock_limit='1')
pid = int(scalar("SELECT id FROM furnitrack.products WHERE name='Test chair'"))
customer=json.loads(owner.submit('/owner/billing.php',action='add_customer',name='Test buyer',phone='',address=''))
assert customer['success'] and customer['id']>0, customer
cid=customer['id']
owner.submit('/owner/purchases.php',action='add_supplier',supplier_name='Test supplier',supplier_phone='',supplier_address='')
sid=int(scalar("SELECT id FROM furnitrack.suppliers WHERE name='Test supplier'"))
owner.submit('/owner/purchases.php', action='save_purchase',supplier_id=sid,purchase_date='2026-12-13',**{'product_id[]':pid,'quantity[]':2,'purchase_price[]':'20.00'})
assert Decimal(scalar('SELECT quantity FROM furnitrack.products'))==5
owner.submit('/owner/billing.php',customer_id=cid,discount='10.00',received='20.00',payment_mode='cash',**{'product_id[]':pid,'quantity[]':2})
assert owner.path=='/owner/bill_details.php', owner.path
bid=int(scalar('SELECT id FROM furnitrack.bills'))
assert Decimal(scalar('SELECT balance FROM furnitrack.bills'))==170
token=re.search(r'name="csrf_token"\s+value="([^"]+)"',owner.html).group(1)
owner.visit('/owner/collect_payment.php',{'bill_id':bid,'amount':'170.00','payment_mode':'upi','csrf_token':token})
assert scalar('SELECT status FROM furnitrack.bills')=='settled'
assert Decimal(scalar('SELECT sum(amount) FROM furnitrack.payments'))==190
staff=Browser()
staff.submit('/login.php',username='staff',password=pw)
staff.submit('/staff/billing.php',action='create_bill',customer_id=cid,initial_payment='100.00',payment_mode='cash',**{'product_id[]':pid,'quantity[]':1})
assert staff.path=='/staff/bill_details.php',staff.path
assert Decimal(scalar('SELECT quantity FROM furnitrack.products'))==2
assert scalar('SELECT count(*) FROM furnitrack.bills')=='2'
print("Owner and staff invoicing, purchases, stock deduction and payment reconciliation passed.")
def change(sql):
    subprocess.run(['psql','-Xq','-v','ON_ERROR_STOP=1','-c',sql], check=True)

change("INSERT INTO furnitrack.settings(setting_key,setting_value) VALUES ('gst_enabled','1'),('gst_rate','18') ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value")
totals={}
for label, actor in [('owner',owner),('staff',staff)]:
    fields={'customer_id':cid,'product_id[]':pid,'quantity[]':1,'discount':'0','payment_mode':'cash'}
    if label=='staff': fields['action']='create_bill'
    actor.submit('/'+label+'/billing.php',**fields)
    assert actor.path=='/'+label+'/bill_details.php', (label,actor.path)
    totals[label]=Decimal(scalar("SELECT settlement_amount FROM furnitrack.bills ORDER BY id DESC LIMIT 1"))
print("GST case: item INR 100, rate 18%, owner total",totals['owner'],"staff total",totals['staff'],flush=True)

prior=int(scalar("SELECT count(*) FROM furnitrack.bills"))
owner.submit('/owner/billing.php',customer_id=cid,**{'product_id[]':pid,'quantity[]':1})
assert int(scalar("SELECT count(*) FROM furnitrack.bills"))==prior
assert Decimal(scalar("SELECT quantity FROM furnitrack.products"))==0
staff.visit('/owner/dashboard.php',expected=403)
print("Oversell prevention and staff access restriction passed.", flush=True)

def call_print(path,payload):
    req=urllib.request.Request(base+'/print_queue/'+path,data=json.dumps(payload).encode(),headers={'Content-Type':'application/json'})
    return json.loads(owner.client.open(req,timeout=12).read())

page=owner.visit('/owner/bill_details.php?id='+str(bid))
csrf_match=re.search(r'name="csrf_token"\s+value="([^"]+)"',page)
if not csrf_match:
    csrf_match=re.search(r'const\s+csrfToken\s*=\s*["\']([^"\']+)', page)
if not csrf_match:
    page=owner.visit('/owner/products.php')
    csrf_match=re.search(r'name="csrf_token"\s+value="([^"]+)"',page)
job=call_print('enqueue.php',dict(bill_id=bid,csrf_token=csrf_match.group(1),paper_width='80mm'))
assert job['success'],job['message']
claimed=call_print('poll.php',dict(agent_key=os.environ['PRINT_AGENT_KEY']))
assert claimed['success'] and claimed['job']['queue_id']==job['queue_id']
done=call_print('complete.php',dict(agent_key=os.environ['PRINT_AGENT_KEY'],queue_id=job['queue_id'],claim_token=claimed['job']['claim_token'],status='printed'))
assert done['success']
assert scalar("SELECT status FROM furnitrack.print_queue")=='printed'
print("Queue, claim and print acknowledgement passed with a simulated printer.", flush=True)
assert totals['owner']==totals['staff']==Decimal('118'),totals
staff.visit('/owner/reports.php',expected=403)
owner.visit('/owner/reports.php?from=2026-02-31&to=2026-04-01',expected=422)
assert 'No invoices' in owner.visit('/owner/reports.php?from=1999-01-01&to=1999-01-01')
last_id=int(scalar("SELECT max(id) FROM furnitrack.bills"))
change("UPDATE furnitrack.settings SET setting_value='5' WHERE setting_key='gst_rate'")
edit='/owner/bill_edit.php?id='+str(last_id)
owner.submit(edit, bill_id=last_id,customer_id=cid,bill_date='2026-12-13T10:00',discount='0.00',**{'product_id[]':pid,'quantity[]':1,'selling_price[]':'100.00'})
assert owner.path == '/owner/bill_details.php' and Decimal(scalar(f'SELECT settlement_amount FROM furnitrack.bills WHERE id={last_id}')) == 118
owner.submit(edit, bill_id=last_id,customer_id=cid,bill_date='2026-12-13T10:00',discount='10.00',**{'product_id[]':pid,'quantity[]':1,'selling_price[]':'100.00'})
assert owner.path == '/owner/bill_details.php',owner.path
amounts=scalar(f'SELECT taxable_amount,gst_rate,gst_amount,settlement_amount,balance FROM furnitrack.bills WHERE id={last_id}').split('|')
assert list(map(Decimal,amounts))==list(map(Decimal,['90','18','16.20','106.20','106.20'])),amounts
receipt=staff.visit('/staff/bill_details.php?id='+str(last_id))
assert 'GST (' in receipt and '16.20' in receipt and '106.20' in receipt
report=owner.visit('/owner/reports.php?from=2000-01-01&to=2099-12-31')
assert '<h1>Business Reports</h1>' in report
for label,value in [('Invoices issued','4'),('Billed including GST','₹514.20'),('GST on these invoices','₹34.20'),('Payments collected in period','₹290.00'),('Still due on these invoices','₹224.20'),('Purchases in period','₹40.00')]:
    assert f'<span>{label}</span><strong>{value}</strong>' in report,(label,value)
print("Historical GST after discount, staff receipt and six report totals passed.",flush=True)
if os.environ.get('FT_NAV_TEST'):
    subprocess.run(['node',os.environ['FT_NAV_TEST']],env=dict(os.environ,FT_OWNER_PASSWORD=pw),check=True)
    if os.environ.get('FT_BENCH_TEST'):
        subprocess.run(['node',os.environ['FT_BENCH_TEST']],env=dict(os.environ,FT_OWNER_PASSWORD=pw),check=True)
