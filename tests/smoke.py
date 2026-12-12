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
