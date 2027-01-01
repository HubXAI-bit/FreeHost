import socket, gzip, struct, tunnel, html, urllib.parse, urllib.request, os, json, base64, shutil, subprocess, threading, time, tempfile, glob, re, signal, sys
from http.server import HTTPServer, BaseHTTPRequestHandler
from socketserver import ThreadingMixIn
from urllib.parse import urlparse, parse_qs

DATA, APP, VERSIONS = '/data', '/app', ('0.14.3', '0.15.10')
PASSWORD = os.environ.get('PANEL_PASSWORD', '')
LOCK = threading.RLock()
PROCS, STARTED = {}, {}
DEFAULTS = {'server-name':'FreeHost Server','motd':'FreeHost Server','max-players':'20','gamemode':'0',
 'force-gamemode':'off','difficulty':'1','hardcore':'off','pvp':'on','white-list':'off','spawn-protection':'16',
 'view-distance':'8','level-name':'world','level-type':'DEFAULT','level-seed':'','generate-structures':'on',
 'spawn-animals':'on','spawn-mobs':'on','allow-flight':'off','announce-player-achievements':'on','auto-save':'on',
 'enable-query':'on','enable-rcon':'off'}

def path(i, *p): return os.path.join(DATA, str(i), *p)
def meta(i):
    with open(path(i,'meta.json')) as f: return json.load(f)
def save_meta(i, m):
    with open(path(i,'meta.json'),'w') as f: json.dump(m, f)
def ids(): return [i for i in range(1,6) if os.path.exists(path(i,'meta.json'))]
def props(i):
    out = dict(DEFAULTS)
    if os.path.exists(path(i,'server.properties')):
        with open(path(i,'server.properties')) as f:
            out.update(l.rstrip('\n').split('=',1) for l in f if '=' in l and not l.startswith('#'))
    return out
def shown_props(i): return dict(props(i), **meta(i).get('pending', {}))
def write_props(i, new):
    if alive(i):
        # core menulis ulang server.properties saat dimatikan: simpan dulu, terapkan saat start
        m = meta(i); m.setdefault('pending', {}).update({k: str(v) for k,v in new.items() if k in DEFAULTS}); save_meta(i, m); return
    p = props(i)
    p.update({k: str(v).replace('\n',' ').replace('\r',' ') for k,v in new.items() if k in DEFAULTS})
    p['server-port'] = str(19131+i)
    with open(path(i,'server.properties'),'w') as f: f.write(''.join('%s=%s\n'%kv for kv in p.items()))
def alive(i): return i in PROCS and PROCS[i].poll() is None

IPS = {}
def host_ip():
    if not os.environ.get('FREEHOST_STDIN'):
        try:
            ip = urllib.request.urlopen('http://api.ipify.org', timeout=5).read().decode().strip()
            if re.match(r'^\d+(\.\d+){3}$', ip): return ip
        except Exception: pass
    s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    try:
        s.connect(('8.8.8.8', 80)); return s.getsockname()[0]
    except OSError: return '127.0.0.1'
    finally: s.close()

def start(i):
    if alive(i): return
    for n in ('FreeHost.php','CoordDay.php'): shutil.copy(APP+'/'+n, path(i,'plugins'))
    m = meta(i); pending = m.pop('pending', {}); save_meta(i, m)
    write_props(i, pending)
    log = path(i,'console.log')
    if os.path.exists(log) and os.path.getsize(log) > 5e6: os.remove(log)
    core = '/opt/core/' + meta(i)['version']
    IPS['ip'] = host_ip()
    with open(log,'ab') as out:
        out.write(('\n[FreeHost] IP: %s  PORT: %d (UDP)\n' % (IPS['ip'], 19131+i)).encode()); out.flush()
        PROCS[i] = subprocess.Popen(['php', core+'/src/pocketmine/PocketMine.php', '--data='+path(i),
            '--plugins='+path(i,'plugins')+'/', '--no-wizard', '--disable-readline', '--disable-ansi'],
            cwd=core, stdin=subprocess.PIPE, stdout=out, stderr=out)
    STARTED[i] = time.time()

def send(i, cmd):
    if alive(i):
        PROCS[i].stdin.write((cmd.replace('\n',' ')+'\n').encode()); PROCS[i].stdin.flush()

def stop(i):
    if not alive(i): return
    send(i, 'stop')
    try: PROCS[i].wait(30)
    except subprocess.TimeoutExpired: PROCS[i].kill()

def watchdog():
    while True:
        with LOCK:
            for i in ids():
                if meta(i).get('wanted') and not alive(i): start(i)
        time.sleep(5)

def check_map(d):
    with open(os.path.join(d,'level.dat'),'rb') as f: raw = f.read()
    if os.path.isdir(os.path.join(d,'db')):
        if b'lastOpenedWithVersion' in raw or b'MinimumCompatibleClientVersion' in raw:
            raise ValueError('Map ini dari Minecraft Bedrock versi baru (1.x). Server 0.14/0.15 hanya bisa map 0.14/0.15 atau Java sebelum 1.13')
        return
    try: data = gzip.decompress(raw)
    except OSError: data = raw
    at = data.find(b'\x03\x00\x0bDataVersion')
    if at >= 0 and struct.unpack('>i', data[at+14:at+18])[0] >= 1451: raise ValueError('Map Java 1.13 ke atas tidak didukung. Pakai map Java sebelum 1.13 atau map MCPE 0.14/0.15')
    if not os.path.isdir(os.path.join(d,'region')): raise ValueError('Map tidak lengkap: folder region atau db tidak ada')

def install(i, src, name):
    tmp = tempfile.mkdtemp()
    try:
        ext = os.path.splitext(name)[1].lower()
        mods = path(i,'mods'); os.makedirs(mods, exist_ok=True)
        safe = re.sub(r'[^\w.+-]','_', name)
        if ext in ('.js','.modpkg'):
            shutil.move(src, os.path.join(mods,safe)); os.chmod(os.path.join(mods,safe), 0o644)
            return 'mod '+safe+' (dipasang pemain lewat BlockLauncher)'
        if ext in ('.php','.phar'): shutil.move(src, os.path.join(tmp,name))
        else: subprocess.call(['unar','-q','-f','-o',tmp,src])
        for d,dirs,files in os.walk(tmp):
            for n in dirs+files:
                if os.path.islink(os.path.join(d,n)): os.remove(os.path.join(d,n))
        base = re.sub(r'[^A-Za-z0-9_-]','_', os.path.splitext(name)[0])[:40] or 'upload'
        for z in glob.glob(glob.escape(tmp)+'/**/*.mcworld', recursive=True):
            subprocess.call(['unar','-q','-f','-d','-o',os.path.dirname(z),z])
        done = []
        for d,dirs,files in os.walk(tmp):
            if 'level.dat' in files:
                check_map(d)
                world, n = base, 2
                while os.path.exists(path(i,'worlds',world)): world, n = '%s_%d' % (base,n), n+1
                shutil.copytree(d, path(i,'worlds',world)); write_props(i, {'level-name':world}); done.append('map '+world+' (jadi map utama)'); dirs[:] = []
            elif 'plugin.yml' in files:
                out = path(i,'plugins',base+str(len(done))+'.phar')
                if os.path.exists(out): os.remove(out)
                subprocess.check_call(['php','-d','phar.readonly=0','-r','$p=new Phar($argv[1]);$p->buildFromDirectory($argv[2]);',out,d])
                done.append('plugin '+os.path.basename(out)); dirs[:] = []
            elif 'script' in dirs and glob.glob(os.path.join(glob.escape(d),'script','*.js')):
                shutil.copy(src, os.path.join(mods,base+'.modpkg')); done.append('mod '+base+'.modpkg'); dirs[:] = []
            else:
                for n in files:
                    if n.lower().endswith(('.js','.modpkg')):
                        out = re.sub(r'[^\w.+-]','_', n)
                        shutil.copy(os.path.join(d,n), os.path.join(mods,out)); done.append('mod '+out)
                    if n.lower().endswith(('.php','.phar')):
                        shutil.copy(os.path.join(d,n), path(i,'plugins',n)); done.append('plugin '+n)
        if not done and glob.glob(glob.escape(tmp)+'/**/*.mc[ar]', recursive=True): raise ValueError('Map tidak lengkap: file level.dat tidak ada di dalam zip')
        if not done:
            # format lain (tekstur, mcpack, dll.) disimpan apa adanya untuk diunduh pemain
            shutil.copy(src, os.path.join(mods,safe)); os.chmod(os.path.join(mods,safe), 0o644)
            done.append('file unduhan pemain '+safe)
        return ', '.join(done)
    finally: shutil.rmtree(tmp, ignore_errors=True)

class H(BaseHTTPRequestHandler):
    def log_message(self,*a): pass
    def reply(self, code, body, kind='application/json'):
        if kind == 'application/json': body = json.dumps(body).encode()
        self.send_response(code); self.send_header('Content-Type', kind)
        if code == 401: self.send_header('WWW-Authenticate','Basic realm="FreeHost"')
        self.send_header('Content-Length', str(len(body))); self.end_headers(); self.wfile.write(body)
    def authed(self):
        ok = 'Basic '+base64.b64encode(('admin:'+PASSWORD).encode()).decode()
        if self.headers.get('Authorization') == ok: return True
        time.sleep(1); self.reply(401, {'error':'login'}); return False
    def do_GET(self):
        if not self.authed(): return
        u = urlparse(self.path); q = parse_qs(u.query)
        if u.path == '/':
            with open(APP+'/index.html','rb') as f: return self.reply(200, f.read(), 'text/html; charset=utf-8')
        with LOCK:
            if u.path == '/api/list':
                return self.reply(200, [dict(meta(i), id=i, port=19131+i, lan=tunnel.lan_ips() if os.environ.get('FREEHOST_STDIN') else [], public=tunnel.STATE['addr'].get(i), ip=IPS.get('ip') or IPS.setdefault('ip', host_ip()), running=alive(i),
                    uptime=int(time.time()-STARTED[i]) if alive(i) else 0, props=shown_props(i),
                    plugins=[n for n in os.listdir(path(i,'plugins')) if n.endswith(('.php','.phar'))],
                    worlds=os.listdir(path(i,'worlds')), mods=mod_list(i)) for i in ids()])
            if u.path == '/api/tunnel': return self.reply(200, {k: tunnel.STATE[k] for k in ('on','status','link')})
            i = int(q.get('id',['0'])[0])
            if u.path == '/api/log' and i in ids():
                text = b''
                if os.path.exists(path(i,'console.log')):
                    with open(path(i,'console.log'),'rb') as f:
                        f.seek(max(0, os.path.getsize(path(i,'console.log'))-12000)); text = f.read()
                return self.reply(200, {'log': text.decode('utf-8','replace')})
        self.reply(404, {'error':'Tidak ditemukan'})
    def do_POST(self):
        if not self.authed(): return
        if self.headers.get('X-FH') != '1': return self.reply(403, {'error':'Ditolak'})
        u = urlparse(self.path); size = int(self.headers.get('Content-Length',0))
        try:
            if u.path == '/api/upload':
                q = parse_qs(u.query); i = int(q['id'][0])
                if i not in ids() or size > 200*1024*1024: raise ValueError('Server tidak ada atau file di atas 200 MB')
                name = os.path.basename(q['name'][0])
                with tempfile.NamedTemporaryFile(suffix=os.path.splitext(name)[1], delete=False) as f:
                    left = size
                    while left:
                        c = self.rfile.read(min(left,65536))
                        if not c: raise ValueError('Upload terputus')
                        f.write(c); left -= len(c)
                try:
                    with LOCK: msg = install(i, f.name, name)
                finally:
                    if os.path.exists(f.name): os.remove(f.name)
                return self.reply(200, {'ok':'Terpasang: '+msg+'. Restart server.'})
            b = json.loads(self.rfile.read(size).decode())
            with LOCK:
                if u.path == '/api/create':
                    free = [n for n in range(1,6) if n not in ids()]
                    if not free: raise ValueError('Maksimal 5 server')
                    if b['version'] not in VERSIONS: raise ValueError('Versi tidak didukung')
                    i = free[0]
                    for d in ('plugins','worlds','mods'): os.makedirs(path(i,d), exist_ok=True)
                    save_meta(i, {'name':str(b['name'])[:40] or 'Server %d'%i, 'version':b['version'], 'wanted':False})
                    write_props(i, {'server-name':b['name'], 'motd':b['name']})
                    return self.reply(200, {'ok':'Server dibuat', 'id':i})
                if u.path == '/api/tunnel':
                    tunnel.switch(b['on']); return self.reply(200, {'ok':'Berhasil'})
                i = int(b['id'])
                if i not in ids(): raise ValueError('Server tidak ada')
                if u.path == '/api/cmd': send(i, b['cmd'])
                elif u.path == '/api/props': write_props(i, b['props'])
                elif u.path == '/api/action':
                    a = b['act']; m = meta(i)
                    if a in ('stop','restart','delete'): stop(i)
                    if a == 'delete': shutil.rmtree(path(i)); PROCS.pop(i,None)
                    else:
                        m['wanted'] = a != 'stop'; save_meta(i,m)
                        if m['wanted']: start(i)
                else: raise ValueError('Tidak dikenal')
            self.reply(200, {'ok':'Berhasil'})
        except Exception as e: self.reply(400, {'error':str(e)})

class S(ThreadingMixIn, HTTPServer): daemon_threads = True

def mod_list(i): return sorted(os.listdir(path(i,'mods'))) if os.path.isdir(path(i,'mods')) else []

class Mods(BaseHTTPRequestHandler):
    # halaman unduh mod untuk pemain: hanya membaca folder mods, tanpa login
    def log_message(self,*a): pass
    def do_GET(self):
        want = urllib.parse.unquote(urlparse(self.path).path).strip('/')
        found = {'%d/%s' % (i,n): path(i,'mods',n) for i in ids() for n in mod_list(i)}
        if want in found:
            with open(found[want],'rb') as f: body = f.read()
            kind = 'application/octet-stream'
        elif not want:
            body = ('<meta name="viewport" content="width=device-width"><h1>Mod server</h1>' + ''.join(
                '<p><a href="/%s">%s</a></p>' % (urllib.parse.quote(k), html.escape(k)) for k in sorted(found))).encode()
            kind = 'text/html; charset=utf-8'
        else: return self.send_error(404)
        self.send_response(200); self.send_header('Content-Type', kind)
        self.send_header('Content-Length', str(len(body))); self.end_headers(); self.wfile.write(body)

def shutdown(*a):
    for i in list(PROCS): stop(i)
    sys.exit(0)

if len(PASSWORD) < 8: sys.exit('PANEL_PASSWORD minimal 8 karakter')
signal.signal(signal.SIGTERM, shutdown)
threading.Thread(target=watchdog, daemon=True).start()
def parent():
    sys.stdin.read()
    for i in list(PROCS): stop(i)
    os._exit(0)
if os.environ.get('FREEHOST_STDIN'): threading.Thread(target=parent, daemon=True).start()
threading.Thread(target=S(('0.0.0.0',8081), Mods).serve_forever, daemon=True).start()
tunnel.start(lambda: [i for i in ids() if alive(i)])
S((os.environ.get('PANEL_BIND','0.0.0.0'),8080), H).serve_forever()
