"""Exercise real local HTTP login, CSRF, admin/user pages and logout.

Only the fixed loopback v2 rehearsal and its generated local accounts are used.
No passwords, cookies or tokens are printed. Optional previews remain private.
"""
import argparse
import http.cookiejar
import re
import urllib.parse
import urllib.request
from pathlib import Path


def smoke(previews=False):
    root = Path(__file__).resolve().parents[1]
    private = root/'storage/app/private'
    access = (private/'AKUN_LOKAL.txt').read_text(encoding='utf-8')
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}),
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    base = 'http://127.0.0.1:8012'
    output = private/'ui-review'
    if previews:
        output.mkdir(exist_ok=True)
    for role, paths in [
        ('ADMIN', ['/admin', '/admin/prices', '/admin/forecasting', '/admin/models/evaluation',
                   '/admin/recommendations', '/admin/users', '/admin/accounts', '/admin/audit', '/admin/profile']),
        ('USER', ['/dashboard', '/rekomendasi', '/komoditas/CABAI_RAWIT_MERAH', '/komoditas/CABAI_RAWIT_MERAH/prakiraan', '/profil'])]:
        credentials = re.search(role+r'\nEmail: ([^\n]+)\nPassword: ([^\n]+)', access)
        html = opener.open(base+'/login', timeout=15).read().decode()
        token = re.search(r'name="_token" value="([^"]+)"', html).group(1)
        result = opener.open(base+'/login', urllib.parse.urlencode({'_token': token,
            'identity': credentials[1], 'password': credentials[2]}).encode(), timeout=20)
        assert urllib.parse.urlsplit(result.url).path == ('/admin' if role == 'ADMIN' else '/dashboard')
        for path in paths:
            response = opener.open(base+path, timeout=20)
            html = response.read().decode()
            assert response.status == 200 and urllib.parse.urlsplit(response.url).path == path
            if path in ['/admin', '/admin/recommendations', '/dashboard', '/rekomendasi']:
                assert 'REPLAY HISTORIS' in html
            if previews:
                # Invalidate these session tokens by logging out below. Disable forms in
                # the preview so it remains a read-only rendering, not another app URL.
                preview = re.sub(r'<form\b[^>]*>', '<div>', html, flags=re.I)
                preview = re.sub(r'</form>', '</div>', preview, flags=re.I)
                preview = re.sub(r'<input\b[^>]*name="_token"[^>]*>', '', preview, flags=re.I)
                preview = preview.replace('<body>', '<body><p style="padding:12px;background:#fff3df;margin:0">Salinan tampilan untuk pemeriksaan. Buka aplikasi lokal untuk memakai fitur.</p>', 1)
                (output/(path.strip('/').replace('/', '-')+'.html')).write_text(preview, encoding='utf-8')
            print(role, path, response.status)
        token = re.search(r'name="_token" value="([^"]+)"', html).group(1)
        opener.open(base+'/logout', urllib.parse.urlencode({'_token': token}).encode(), timeout=15).read()
        denied = opener.open(base+paths[0], timeout=15)
        assert urllib.parse.urlsplit(denied.url).path == '/login'
        print(role, 'logout verified')
    print('Actual local HTTP sessions, CSRF and role pages verified. Credentials not printed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--save-previews', action='store_true')
    smoke(parser.parse_args().save_previews)
