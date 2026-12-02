#!/bin/bash
# Expone el calendario compartido en el calendar-home de cada usuario (iOS).
# Respaldo previo. No imprime contraseñas ni tokens.
set -euo pipefail
export PATH=/usr/local/sbin:/usr/sbin:/usr/bin:/bin
export TZ=America/Monterrey
KIT=/root/fasim-calendario-kit
STAMP=$(date +%Y%m%d-%H%M)
RB=/root/fasim-respaldo-${STAMP}-caldav-homes
COLROOT=/var/lib/radicale/collections/collection-root

[ "$(id -u)" = 0 ]
mkdir -p "$RB/etc" "$RB/bin" "$RB/collections" && chmod 700 "$RB"
cp -a /usr/local/sbin/fasim-caldav-ctl "$RB/bin/"
cp -a /etc/fasim-caldav/rights "$RB/etc/"
cp -a /etc/fasim-caldav/config "$RB/etc/" 2>/dev/null || true
# Colecciones (incluye eventos y homes de usuario). Sin htpasswd ni secrets.
if [ -d "$COLROOT" ]; then
  cp -a "$COLROOT" "$RB/collections/collection-root"
fi
echo "respaldo: $RB"

install -m 755 "$KIT/bin/fasim-caldav-ctl" /usr/local/sbin/fasim-caldav-ctl
bash -n /usr/local/sbin/fasim-caldav-ctl
fasim-caldav-ctl ensure-homes

echo "== rights: home rules antes de propio =="
python3 - <<'PY'
from pathlib import Path
t = Path("/etc/fasim-caldav/rights").read_text(encoding="utf-8")
i_home = t.find("[cal-federacion-home-edit]")
i_propio = t.find("[propio]")
i_shared = t.find("shared/federacion")
print("has_home_edit", i_home!=-1, "has_propio", i_propio!=-1, "home_before_propio", 0<=i_home<i_propio if i_home!=-1 and i_propio!=-1 else False)
print("still_has_shared_path", i_shared!=-1)
assert i_home != -1 and i_propio != -1 and i_home < i_propio
PY

echo "== enlaces en homes =="
python3 - <<'PY'
import os, json
root="/var/lib/radicale/collections/collection-root"
users=["prueba","ejemplo"]
for u in users:
    link=os.path.join(root,u,"federacion")
    print(u, "home_exists", os.path.isdir(os.path.join(root,u)),
          "islink", os.path.islink(link),
          "target", (os.readlink(link) if os.path.islink(link) else None),
          "isdir", os.path.isdir(link))
    assert os.path.islink(link), u
    assert os.path.isdir(link), u
    # no borramos calendarios personales de iOS
print("ejemplo_home", sorted(os.listdir(os.path.join(root,"ejemplo"))) if os.path.isdir(os.path.join(root,"ejemplo")) else [])
PY

echo "== perfil: PrincipalURL ahora es /caldav/<usuario>/ =="
fasim-caldav-ctl mobileconfig prueba > /tmp/mc-prueba.mobileconfig
python3 - <<'PY'
import plistlib, pathlib, re
data=plistlib.loads(pathlib.Path("/tmp/mc-prueba.mobileconfig").read_bytes())
acc=data["PayloadContent"][0]
url=acc.get("CalDAVPrincipalURL")
print("PrincipalURL", url)
assert url=="https://fasim.com.mx/caldav/prueba/"
assert acc.get("CalDAVHostName")=="fasim.com.mx"
assert acc.get("CalDAVPort")==443
pw=acc.get("CalDAVPassword") or ""
print("perfil_ok principal=/caldav/prueba/ pass_len=%d" % len(pw))
pathlib.Path("/tmp/mc-prueba.mobileconfig").unlink()
PY

echo "== discovery tipo iOS (sin imprimir secretos) =="
python3 - <<'PY'
import os, re, json, ssl, urllib.request, xml.etree.ElementTree as ET

NS = {
    "D": "DAV:",
    "C": "urn:ietf:params:xml:ns:caldav",
    "CS": "http://calendarserver.org/ns/",
}

def hrefs(xml, tag):
    out=[]
    try:
        root=ET.fromstring(xml)
    except ET.ParseError:
        return out
    # find all tag href children
    for el in root.iter():
        # strip ns
        local=el.tag.split("}",1)[-1]
        if local==tag.split("}")[-1] or el.tag.endswith(tag):
            for h in list(el) + list(el.iter()):
                if h.tag.split("}",1)[-1]=="href" and (h.text or "").strip():
                    out.append(h.text.strip())
    return out

def all_hrefs(xml):
    try:
        root=ET.fromstring(xml)
    except ET.ParseError:
        return []
    return [h.text.strip() for h in root.iter() if h.tag.split("}",1)[-1]=="href" and (h.text or "").strip()]

def displaynames(xml):
    try:
        root=ET.fromstring(xml)
    except ET.ParseError:
        return []
    rows=[]
    for resp in root.iter():
        if resp.tag.split("}",1)[-1]!="response":
            continue
        href=""
        name=""
        rtypes=[]
        for el in resp.iter():
            loc=el.tag.split("}",1)[-1]
            if loc=="href" and el.text and not href:
                href=el.text.strip()
            if loc=="displayname" and el.text:
                name=el.text.strip()
            if loc=="calendar":
                rtypes.append("calendar")
        if href:
            rows.append((href, name, rtypes))
    return rows

def summaries(ics):
    return re.findall(r"(?m)^SUMMARY(?:;.*?)?:(.*)$", ics)

class Client:
    def __init__(self, user, password):
        self.user=user
        self.ctx=ssl.create_default_context()
        self.pm=urllib.request.HTTPPasswordMgrWithDefaultRealm()
        self.pm.add_password(None, "https://fasim.com.mx/", user, password)
        # also add /caldav
        self.pm.add_password(None, "https://fasim.com.mx/caldav/", user, password)
        handlers=[urllib.request.HTTPBasicAuthHandler(self.pm), urllib.request.HTTPSHandler(context=self.ctx)]
        self.opener=urllib.request.build_opener(*handlers)

    def req(self, method, url, data=None, headers=None, allow_error=False):
        h=dict(headers or {})
        if data is not None and isinstance(data, str):
            data=data.encode("utf-8")
            h.setdefault("Content-Type", "application/xml; charset=utf-8")
        r=urllib.request.Request(url, data=data, headers=h, method=method)
        try:
            with self.opener.open(r, timeout=30) as resp:
                body=resp.read()
                return resp.status, dict(resp.headers), body, resp.geturl()
        except urllib.error.HTTPError as e:
            body=e.read()
            if allow_error:
                return e.code, dict(e.headers), body, url
            raise

def load_pw(user):
    return open("/etc/fasim-caldav/secrets/"+user, encoding="utf-8").read().rstrip("\r\n")

# ---- well-known (sin auth primero, luego con auth) ----
# Use a no-auth opener for 301 check
ctx=ssl.create_default_context()
opener=urllib.request.build_opener(urllib.request.HTTPSHandler(context=ctx))
req=urllib.request.Request("https://fasim.com.mx/.well-known/caldav", method="GET")
try:
    with opener.open(req, timeout=20) as resp:
        wk_status, wk_url = resp.status, resp.geturl()
except urllib.error.HTTPError as e:
    wk_status, wk_url = e.code, e.geturl() if hasattr(e,"geturl") else ""
print("well_known_follow status=%s final=%s" % (wk_status, wk_url))

user="prueba"
c=Client(user, load_pw(user))

prop_principal = '''<?xml version="1.0" encoding="UTF-8"?>
<D:propfind xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">
  <D:prop>
    <D:current-user-principal/>
    <C:calendar-home-set/>
    <D:principal-URL/>
  </D:prop>
</D:propfind>
'''
# iOS: PROPFIND /.well-known/caldav then /caldav/
st, hdr, body, final = c.req("PROPFIND", "https://fasim.com.mx/caldav/", data=prop_principal, headers={"Depth":"0", "Content-Type":"application/xml; charset=utf-8"})
xml=body.decode("utf-8", "replace")
prin=hrefs(xml, "current-user-principal")
home=hrefs(xml, "calendar-home-set")
print("PROPFIND /caldav/ status=%s current-user-principal=%s calendar-home-set=%s" % (st, prin, home))
assert st in (207,200), st
assert any("/caldav/%s/" % user in x or x.endswith("/%s/"%user) for x in prin), prin
# calendar-home-set is only returned on the principal itself in Radicale
# so may be empty at /caldav/. That's ok; iOS then goes to the principal.

# principal
purl = "https://fasim.com.mx/caldav/%s/" % user
st, hdr, body, final = c.req("PROPFIND", purl, data=prop_principal, headers={"Depth":"0", "Content-Type":"application/xml; charset=utf-8"})
xml=body.decode("utf-8", "replace")
prin=hrefs(xml, "current-user-principal")
home=hrefs(xml, "calendar-home-set")
print("PROPFIND principal status=%s current-user-principal=%s calendar-home-set=%s" % (st, prin, home))
assert st in (207,200), st
assert any("/caldav/%s/" % user in x for x in prin), prin
assert any("/caldav/%s/" % user in x for x in home), home
assert not any("/shared/" in x for x in prin+home), (prin, home)

prop_cals = '''<?xml version="1.0" encoding="UTF-8"?>
<D:propfind xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav" xmlns:ICAL="http://apple.com/ns/ical/">
  <D:prop>
    <D:displayname/>
    <D:resourcetype/>
    <C:supported-calendar-component-set/>
    <ICAL:calendar-color/>
  </D:prop>
</D:propfind>
'''
st, hdr, body, final = c.req("PROPFIND", purl, data=prop_cals, headers={"Depth":"1", "Content-Type":"application/xml; charset=utf-8"})
xml=body.decode("utf-8", "replace")
rows=displaynames(xml)
print("PROPFIND home depth1 status=%s collections=" % st)
fed=None
for href,name,rtypes in rows:
    print("  ", href, "name=%r" % name, "types=%s" % rtypes)
    if href.rstrip("/").endswith("/federacion") or name=="Federación FASIM":
        fed=href
assert st in (207,200)
assert fed, "no apareció Federación FASIM en el calendar-home"
# should not be the only empty personal ones
assert "/federacion" in fed

# events via calendar-query or GET report
report = '''<?xml version="1.0" encoding="UTF-8"?>
<C:calendar-query xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">
  <D:prop>
    <D:getetag/>
    <C:calendar-data/>
  </D:prop>
  <C:filter>
    <C:comp-filter name="VCALENDAR">
      <C:comp-filter name="VEVENT"/>
    </C:comp-filter>
  </C:filter>
</C:calendar-query>
'''
if not fed.startswith("http"):
    fedurl="https://fasim.com.mx"+fed
else:
    fedurl=fed
if not fedurl.endswith("/"):
    fedurl += "/"
st, hdr, body, final = c.req("REPORT", fedurl, data=report, headers={"Depth":"1", "Content-Type":"application/xml; charset=utf-8"})
ics=body.decode("utf-8", "replace")
sums=summaries(ics)
print("REPORT federacion status=%s events=%s" % (st, sums))
assert st in (207,200)
assert any("Prueba de sincronización" in s or "sincronizaci" in s.lower() for s in sums), sums

# Confirm iOS empty calendar still there (not deleted)
assert any("2D8DA39C-489E-45E6-B0F4-9450ABC0139B" in h or "FA4E749B-26AA-489B-9848-F4F9F190C495" in h or name=="Calendario" for h,name,rt in rows)
print("discovery_ok user=%s federacion=%s eventos=%d" % (user, fed, len(sums)))
PY

echo "== python caldav si se puede instalar =="
if python3 -c "import caldav" 2>/dev/null; then
  echo "caldav already installed"
else
  python3 -m pip install --quiet --disable-pip-version-check --no-cache-dir --target /tmp/caldav-lib caldav 2>/tmp/caldav-pip.err || true
fi
PYTHONPATH=/tmp/caldav-lib${PYTHONPATH:+:$PYTHONPATH} python3 - <<'PY' || echo "caldav_lib_skip"
import os, sys
sys.path.insert(0, "/tmp/caldav-lib")
try:
    import caldav
except Exception as e:
    print("caldav_unavailable", type(e).__name__)
    sys.exit(0)
user="prueba"
pw=open("/etc/fasim-caldav/secrets/"+user, encoding="utf-8").read().rstrip("\r\n")
client=caldav.DAVClient(url="https://fasim.com.mx/caldav/", username=user, password=pw)
principal=client.principal()
purl=str(principal.url)
print("caldav_lib principal", purl)
assert "/caldav/%s" % user in purl
cals=principal.calendars()
names=[]
found=None
for cal in cals:
    nm = str(cal.name or "")
    url=str(cal.url)
    names.append((nm, url))
    if "federacion" in url or "Federación" in nm or "Federacion" in nm:
        found=cal
print("caldav_lib calendars", [(n, u) for n,u in names])
assert found, names
evs=found.events()
sums=[]
for ev in evs:
    data=ev.data or ""
    for line in data.splitlines():
        if line.startswith("SUMMARY"):
            sums.append(line.split(":",1)[-1])
print("caldav_lib events", sums)
assert any("sincronizaci" in s.lower() or "Prueba" in s for s in sums), sums
print("caldav_lib_ok")
PY

echo "== servicios =="
systemctl is-active --quiet nginx radicale fasim-bot
curl -s -o /dev/null -w "bot %{http_code}\n" http://127.0.0.1:8091/health
rm -f /tmp/caldav-pip.err /tmp/mc-prueba.mobileconfig
echo "DEPLOY_OK respaldo=$RB"
