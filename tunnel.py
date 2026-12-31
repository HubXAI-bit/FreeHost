# Tunnel internet lewat agen playit.gg (UDP gratis, maks. 4 tunnel)
import os, re, json, time, array, fcntl, socket, struct, subprocess, threading

CFG = '/data/tunnel.json'
STATE = {'on': False, 'status': 'Mati', 'link': None, 'addr': {}}
BIN = 'playit'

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

def find(o, key):
    if isinstance(o, dict):
        if o.get(key): return o[key]
        o = list(o.values())
    if isinstance(o, list):
        for v in o:
            r = find(v, key)
            if r: return r

def cli(secret, *a):
    r = subprocess.run([BIN, '--secret', secret] + list(a), stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=60)
    out = r.stdout.decode('utf-8', 'replace')
    if r.returncode: raise ValueError(out.strip()[-300:])
    return out

def claim():
    out = subprocess.check_output([BIN, 'claim', 'generate']).decode()
    code = re.findall(r'[0-9a-f]{10}', out)[-1]
    STATE.update(link='https://playit.gg/claim/' + code, status='Buka link lalu setujui (Add Agent)')
    with open('/data/claim.log', 'w+') as log:
        p = subprocess.Popen([BIN, '-s', 'claim', 'exchange', code, '--wait', '600'], stdout=log, stderr=log)
        while p.poll() is None and load().get('on'): time.sleep(2)
        if p.poll() is None: p.kill(); return
        log.seek(0); found = re.findall(r'\b[0-9a-f]{40,}\b', log.read())
    if p.returncode or not found: raise ValueError('Klaim gagal atau kedaluwarsa, coba lagi')
    c = load(); c['secret'] = found[-1]; save(c)
    STATE['link'] = None

def loop(running):
    agent, current = None, None
    def halt():
        if agent and agent.poll() is None: agent.kill(); agent.wait()
    while True:
        try:
            c = load(); STATE['on'] = bool(c.get('on'))
            if not c.get('on'):
                halt(); agent = current = None
                STATE.update(status='Mati', link=None, addr={})
            elif not c.get('secret'): claim()
            else:
                ports = running()[:4]
                if ports != current or (ports and (not agent or agent.poll() is not None)):
                    halt(); agent = None; STATE['addr'] = {}
                    if not ports: STATE['status'] = 'Start dulu servernya'; current = ports
                    else:
                        STATE['status'] = 'Menyiapkan alamat...'
                        ids = {i: re.findall(r'[0-9a-f-]{36}', cli(c['secret'], 'tunnels', 'prepare', '--type', 'minecraft-bedrock',
                               '--name', 'freehost-%d' % i, '--exact', 'udp', '1'))[-1] for i in ports}
                        time.sleep(5)
                        out = cli(c['secret'], 'tunnels', 'list')
                        data = json.JSONDecoder().raw_decode(out[re.search(r'^\{', out, re.M).start():])[0]
                        for i, tid in ids.items():
                            t = next((t for t in data.get('tunnels', []) if t.get('id') == tid), None)
                            host = find(t, 'custom_domain') or find(t, 'assigned_domain')
                            port = find(t, 'port_start') or find(t, 'from')
                            if not host or not port: raise ValueError('Alamat belum siap, dicoba lagi')
                            STATE['addr'][i] = '%s  port %s' % (host, port)
                        with open('/data/tunnel.log', 'w') as log:
                            agent = subprocess.Popen([BIN, '-s', '--secret', c['secret'], 'run'] +
                                ['%s=127.0.0.1:%d' % (tid, 19131 + i) for i, tid in ids.items()], stdout=log, stderr=log)
                        STATE['status'] = 'Aktif'; current = ports
        except Exception as e:
            STATE['status'] = 'Gagal: %s' % e; current = None; time.sleep(15)
        time.sleep(3)

def start(running):
    threading.Thread(target=loop, args=(running,), daemon=True).start()
