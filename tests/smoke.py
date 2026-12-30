"""smoke.py BLUDIT_FOLDER : fills a fresh Bludit with one mistake of each kind, opens the page in the admin panel
as an administrator does, and checks that each mistake is named, that a mended site has nothing to mend, and that nothing was written.
PHP=path of php (default: php)."""
import glob, hashlib, http.cookiejar, json, os, re, shutil, subprocess, sys, tempfile, time, urllib.error, urllib.parse, urllib.request
S = os.path.abspath(sys.argv[1]); HERE = os.path.dirname(os.path.abspath(__file__)); PHP = os.environ.get('PHP', 'php')
B = 'http://127.0.0.1:8099'; HEAD = "<?php defined('BLUDIT') or die('Bludit CMS.'); ?>\n"
open('/tmp/byl-router-%d.php' % os.getuid(), 'w').write(
    "<?php $p=urldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)); if($p!=='/' && is_file($_SERVER['DOCUMENT_ROOT'].$p)) return false;"
    "chdir($_SERVER['DOCUMENT_ROOT']); $_SERVER['SCRIPT_NAME']='/index.php'; require $_SERVER['DOCUMENT_ROOT'].'/index.php';")
shutil.rmtree(S + '/bl-plugins/before-you-launch', ignore_errors=True)
shutil.copytree(HERE + '/../before-you-launch', S + '/bl-plugins/before-you-launch')
server = subprocess.Popen([PHP, '-d', 'session.save_path=' + tempfile.mkdtemp(), '-S', '127.0.0.1:8099', '-t', S, '/tmp/byl-router-%d.php' % os.getuid()], stdout=subprocess.DEVNULL, stderr=open('/tmp/byl-err.txt', 'w'))
jar = http.cookiejar.CookieJar(http.cookiejar.DefaultCookiePolicy(secure_protocols=('http', 'https'))); web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)); web.addheaders = [('Accept-Language', 'en')]

def get(path, **form):
    r = web.open(B + path, urllib.parse.urlencode(form).encode() if form else None, timeout=30)
    return r.read().decode()

class Stay(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a): return None

def login():
    t = re.search(r'tokenCSRF"[^>]*value="([^"]+)"', get('/admin/login')).group(1)
    get('/admin/login', tokenCSRF=t, username='admin', password='demo123', save='')

def db(name): return json.loads(open(f'{S}/bl-content/databases/{name}.php').read().split('\n', 1)[1])
def put(name, d): open(f'{S}/bl-content/databases/{name}.php', 'w').write(HEAD + json.dumps(d))

def page(key, title, text, **more):
    d = db('pages')
    row = dict(next(iter(d.values()))); row.update(title=title, type='published', uuid=hashlib.md5(key.encode()).hexdigest(), coverImage='', noindex=False, category=''); row.update(more)
    d[key] = row; put('pages', d)
    os.makedirs(f'{S}/bl-content/pages/{key}', exist_ok=True); open(f'{S}/bl-content/pages/{key}/index.txt', 'w').write(text)

def read():
    h = get('/admin/plugin/pluginBeforeYouLaunch')
    if 'id="byl"' not in h: sys.exit('no list on the page:\n' + h[-1500:])
    rows = []
    for level, body in re.findall(r'<tr class="byl-(\w+)">(.*?)</tr>', h, re.S):
        rows.append((level, re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', body)).strip()))
    return h, rows

def state(): 
    return {f: hashlib.md5(open(f, 'rb').read()).hexdigest() for f in glob.glob(S + '/bl-content/**', recursive=True) if os.path.isfile(f) and 'visits-stats' not in f and 'syslog' not in f and 'users.php' not in f}

def shot():
    from playwright.sync_api import sync_playwright
    with sync_playwright() as p:
        b = p.chromium.launch(); os.makedirs('shots', exist_ok=True)
        for name, w, h in (('list', 1200, 900), ('phone', 390, 844)):
            c = b.new_context(viewport={'width': w, 'height': h}); t = c.new_page()
            t.set_extra_http_headers({'Cookie': '; '.join(f'{x.name}={x.value}' for x in jar)})
            def answer(r):
                u = r.request.url
                if u.startswith(B): return r.continue_()
                if not u.startswith('https://harbour.org/'): return r.abort()
                try:
                    x = web.open(u.replace('https://harbour.org', B), timeout=10); r.fulfill(status=200, body=x.read(), content_type=x.headers.get('Content-Type'), headers={'Access-Control-Allow-Origin': '*'})
                except OSError: r.abort()
            t.route('**/*', answer)
            t.goto(B + '/admin/plugin/pluginBeforeYouLaunch'); t.wait_for_timeout(800)
            t.screenshot(path=f'shots/{name}.png'); t.screenshot(path=f'shots/{name}-whole.png', full_page=True)
        b.close()

bad = 0
def want(rows, level, words, there=True):
    global bad
    ok = any(l == level and words in t for l, t in rows) == there
    bad += not ok; print('ok  ' if ok else 'FAIL', level, words if there else 'NOT: ' + words)

try:
    for _ in range(50):
        try: get('/install.php?demo=true'); break
        except OSError: time.sleep(.2)
    login()
    page_ = get('/admin/plugins')
    assert 'pluginBeforeYouLaunch' in page_, 'plugin not in the list of plugins'
    get('/admin/install-plugin/pluginBeforeYouLaunch')
    assert os.path.exists(S + '/bl-content/databases/plugins/before-you-launch/db.php'), 'not switched on'
    print('--- a site as the installer left it'); h, rows = read()
    want(rows, 'mend', 'site title: BLUDIT'); want(rows, 'mend', 'site slogan'); want(rows, 'mend', 'site description')
    want(rows, 'mend', 'your twitter link leads to the makers of Bludit'); want(rows, 'mend', 'an example page, never changed'); want(rows, 'mend', 'Plugin About')
    want(rows, 'mend', 'Site address'); want(rows, 'mend', 'Sender of mails'); want(rows, 'look', 'Administrators without a mail address'); want(rows, 'look', 'Sitemap')

    print('--- one mistake of each kind')
    s = db('site'); s.update(title='Harbour &amp; Sons', slogan='Boats', description='We mend boats', url='https://harbour.org', emailFrom='post@harbour.org', twitter='', facebook='', github='', homepage='secret', pageNotFound=''); put('site', s)
    d = db('pages'); put('pages', {k: v for k, v in list(d.items())[:1]}); first = next(iter(d)); page(first, 'Start', '<p>Welcome</p>')
    u = f'{S}/bl-content/uploads/pages/x'; os.makedirs(u, exist_ok=True); open(u + '/there.jpg', 'w').write('x')
    page('secret', 'Winter &amp; storage', 'x', type='draft'); page('later', 'Summer fair', 'x', type='scheduled', date='2031-01-01 10:00:00')
    page('boats', 'Boats', '<p>ok</p>'); page('boats/red', 'Red', '<p>ok</p>', parent='boats')
    page('links', 'Our workshop', '''<p><a href="/secret">a</a> <a href="https://harbour.org/gone">b</a> <a href="later">c</a> <a href="/boats/">d</a>
 <a href="/category/none">e</a> <a href="/tag/none">f</a> <a href="/category/videos">h</a> <a href="http://localhost:8000/boats">g</a>
 <a href="/boats">fine</a> <a href="/boats/red">fine</a> <a href="https://www.harbour.org/boats#top">fine</a> <a href="/category/music">fine</a> <a href="mailto:a@b.org">fine</a>
 <a href="#x">fine</a> <a href="https://elsewhere.org/none">fine</a> <a href="/rss.xml">fine</a> <a href="/">fine</a> <a href="tel:1">fine</a></p>''')
    page('pics', 'The yard in pictures', '<p><img src="/bl-content/uploads/pages/x/gone.jpg" alt="a"> <img src="/bl-content/uploads/pages/x/there.jpg"> <img src="http://pics.org/a.jpg" alt="b"></p>', coverImage='cover.jpg')
    page('words', 'Opening hours', '<p>Lorem ipsum dolor sit amet</p>'); page('nothing', 'Contact', '<p> </p>'); page('same1', 'Prices', 'a'); page('same2', 'prices', 'b'); page('hidden', 'Tide table', 'c', noindex=True)
    c = db('categories'); c['music']['list'] = ['boats']; put('categories', c)
    print('--- does Bludit itself see these addresses as we do?'); stranger = urllib.request.build_opener(Stay)
    for path, code in (('/secret', 404), ('/gone', 404), ('/later', 404), ('/boats/', 301), ('/category/none', 404), ('/tag/none', 404), ('/boats', 200), ('/boats/red', 200), ('/category/videos', 404), ('/category/music', 200)):
        try: got = stranger.open(B + path).status
        except urllib.error.HTTPError as x: got = x.code
        ok = got == code or code == 404 and got == 500; bad += not ok; print('ok  ' if ok else 'FAIL', path, got)  # Bludit 3.20 answers 500 for a draft
    os.makedirs(S + '/bl-plugins/asker/languages', exist_ok=True); shutil.copy(S + '/bl-plugins/version/metadata.json', S + '/bl-plugins/asker/')
    open(S + '/bl-plugins/asker/languages/en.json', 'w').write('{"plugin-data":{"name":"Asker","description":""}}')
    open(S + '/bl-plugins/asker/plugin.php', 'w').write("<?php class pluginAsker extends Plugin { function beforeAll() { if ($this->webhook('write-us')) { exit('hello'); } } }")
    page('asks', 'Asks', '<a href="/write-us">fine, a plugin answers there</a>')
    login(); get('/admin/install-plugin/pluginAsker'); get('/admin/install-plugin/pluginMaintenanceMode')  # on https Bludit names its cookie differently
    for name, row in (('maintenance-mode', {'enable': True, 'message': 'x', 'position': 1}), ('robots', {'robotstxt': 'User-agent: *\nDisallow: /', 'position': 1}), ('about', {'label': 'About', 'text': 'We mend boats', 'position': 1})):
        os.makedirs(f'{S}/bl-content/databases/plugins/{name}', exist_ok=True); put('plugins/' + name + '/db', row)
    before = state(); h, rows = read(); after = state()
    for w in ('leads to a draft, &quot;Winter &amp; storage&quot; (/secret)', 'leads to a page that is not there (https://harbour.org/gone)', 'leads to a page that is not published yet, &quot;Summer fair&quot; (later)',  'a category that is not there', 'a tag that is not there', 'a category without pages', 'http://localhost:8000/boats', 'picture or file /bl-content/uploads/pages/x/gone.jpg', 'cover picture', 'Filler text', 'Empty pages', 'Home page : is not published', 'Maintenance mode', 'robots.txt'):
        want(rows, 'mend', w)
    for w in ('Same title', 'Hidden from search engines', '1 picture', 'http://pics.org/a.jpg', 'Page for wrong addresses'): want(rows, 'look', w)
    links = ' '.join(t for l, t in rows if t.startswith('Mend Links')); n = links.count('leads to')
    bad += n != 6; print('ok  ' if n == 6 else 'FAIL', 'six wrong links and none of the right ones:', n)
    want(rows, 'mend', 'write-us', False); want(rows, 'mend', 'there.jpg', False); want(rows, 'mend', 'Left by the installer', False); want(rows, 'mend', 'Site address', False)
    same = before == after; bad += not same; print('ok  ' if same else 'FAIL', 'nothing written while reading')
    if os.environ.get('SHOT'): shot()

    print('--- the same site, mended')
    put('pages', {k: v for k, v in db('pages').items() if k in (first, 'boats', 'boats/red', 'same1')}); s = db('site'); s['homepage'] = ''; put('site', s)
    put('plugins/robots/db', {'robotstxt': 'User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nDisallow: /private', 'position': 1}); get('/admin/uninstall-plugin/pluginMaintenanceMode')
    h, rows = read(); left = [t for l, t in rows if l == 'mend']; bad += bool(left); print('ok  ' if not left else 'FAIL', 'nothing to mend', left)

    s = db('site'); s['uriPage'] = '/post/'; put('site', s); page('links2', 'L', '<a href="/post/boats">fine</a> <a href="/post/none">x</a>')
    h, rows = read(); want(rows, 'mend', '(/post/none)'); want(rows, 'mend', '(/post/boats)', False)
    web2 = urllib.request.build_opener(); out = web2.open(B + '/admin/plugin/pluginBeforeYouLaunch').read().decode(); ok = 'id="byl"' not in out; bad += not ok; print('ok  ' if ok else 'FAIL', 'a stranger sees nothing of it')
    e = [l for l in open('/tmp/byl-err.txt') if re.search('Fatal|Warning|Deprecated|Notice', l) and 'before-you-launch' in l]; bad += bool(e); print('ok  ' if not e else 'FAIL', 'no PHP warnings of ours', e[:4])
finally:
    server.kill()
print('all right' if not bad else f'{bad} wrong'); sys.exit(bool(bad))
