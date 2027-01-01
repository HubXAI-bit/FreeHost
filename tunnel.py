# Tunnel internet lewat agen playit.gg (tunnel dibuat pengguna di situs playit)
import os, re, json, time, array, urllib.request, urllib.error, fcntl, socket, struct, subprocess, threading

CFG = '/data/tunnel.json'
STATE = {'on': False, 'status': 'Mati', 'link': None, 'addr': {}}
BIN = 'playit'          # agen terbaru
CLAIM = 'playit-claim'  # CLI lama, hanya untuk klaim akun

def load():
    try:
        with open(CFG) as f: return json.load(f)
    except Exception: return {}

def save(c):
    with open(CFG, 'w') as f: json.dump(c, f)

def switch(on):
    c = load(); c['on'] = bool(on); save(c); STATE['on'] = bool(on)

def lan_ips():
    s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    buf = array.array('B', bytes(4096))
    n = struct.unpack('iL', fcntl.ioctl(s.fileno(), 0x8912, struct.pack('iL', 4096, buf.buffer_info()[0])))[0]
    s.close()
    raw, out = buf.tobytes(), []
    for o in range(0, n, 40):
        name = raw[o:o+16].split(b'\0')[0].decode()
        if not name.startswith(('lo', 'rmnet', 'ccmni', 'tun', 'dummy', 'docker')):
            out.append(socket.inet_ntoa(raw[o+20:o+24]))
    return out

def claim():
    out = subprocess.check_output([CLAIM, 'claim', 'generate']).decode()
    code = re.findall(r'[0-9a-f]{10}', out)[-1]
    STATE.update(link='https://playit.gg/claim/' + code, status='Buka link lalu setujui (Add Agent)')
    with open('/data/claim.log', 'w+') as log:
        p = subprocess.Popen([CLAIM, '-s', 'claim', 'exchange', code, '--wait', '600'], stdout=log, stderr=log)
        while p.poll() is None and load().get('on'): time.sleep(2)
        if p.poll() is None: p.kill(); return
        log.seek(0); found = re.findall(r'\b[0-9a-f]{40,}\b', log.read())
    if p.returncode or not found: raise ValueError('Klaim gagal atau kedaluwarsa, coba lagi')
    c = load(); c['secret'] = found[-1]; save(c)
    STATE['link'] = None

def rundata(secret):
    req = urllib.request.Request('https://api.playit.gg/v1/agents/rundata', b'{}',
        {'Authorization': 'Agent-Key ' + secret, 'Content-Type': 'application/json', 'User-Agent': 'FreeHost'})
    return json.loads(urllib.request.urlopen(req, timeout=20).read().decode())['data']

def match(data, port):
    for t in data.get('tunnels', []):
        f = {a['name']: a['value'] for a in t.get('agent_config', {}).get('fields', [])}
        if f.get('local_port') == str(port) and not t.get('disabled_reason'): return t['display_address']

def loop(running):
    agent = None
    while True:
        try:
            c = load(); STATE['on'] = bool(c.get('on'))
            if not c.get('on'):
                if agent and agent.poll() is None: agent.kill(); agent.wait()
                agent = None; STATE.update(status='Mati', link=None, addr={})
            elif not c.get('secret'): claim()
            else:
                if not agent or agent.poll() is not None:
                    with open('/data/tunnel.log', 'w') as log:
                        agent = subprocess.Popen([BIN, '--secret', c['secret'], '--socket-path', '/tmp/playit.sock'], stdout=log, stderr=log)
                data, ports = rundata(c['secret']), running()
                found = {i: match(data, 19131 + i) for i in ports}
                STATE['addr'] = {i: a for i, a in found.items() if a}
                missing = [19131 + i for i, a in found.items() if not a]
                if not ports: STATE.update(status='Start dulu servernya', link=None)
                elif missing: STATE.update(link='https://playit.gg/account/tunnels',
                    status='Di playit.gg buat tunnel: Add Tunnel > Minecraft Bedrock, local port %d' % missing[0])
                else: STATE.update(status='Aktif', link=None)
                time.sleep(7)
        except urllib.error.HTTPError as e:
            if e.code == 401:
                c = load(); c.pop('secret', None); save(c)
                if agent and agent.poll() is None: agent.kill(); agent.wait()
                agent = None
            STATE['status'] = 'Gagal: playit menjawab %d' % e.code; time.sleep(15)
        except Exception as e:
            STATE['status'] = 'Gagal: %s' % str(e)[:200]; time.sleep(15)
        time.sleep(3)

def start(running):
    threading.Thread(target=loop, args=(running,), daemon=True).start()
