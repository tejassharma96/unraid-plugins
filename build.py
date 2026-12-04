#!/usr/bin/env python3
"""Build an offline Unraid plugin. Only the Python standard library is needed."""
import argparse
import base64
import gzip
import hashlib
import io
import os
import re
import tarfile
from pathlib import Path
from textwrap import wrap
from xml.etree import ElementTree as ET

ROOT = Path(__file__).resolve().parent
NAME = "ssh-access"
LIB = f"/usr/local/lib/{NAME}"
CLI = f"/usr/local/sbin/{NAME}"
WEB = f"/usr/local/emhttp/plugins/{NAME}"
REPOSITORY = os.environ.get("GITHUB_REPOSITORY", "tejassharma96/unraid-plugins")
RELEASES = f"https://github.com/{REPOSITORY}/releases"
URL = f"{RELEASES}/latest/download/{NAME}.plg"


def digest(data):
    return hashlib.sha256(data).hexdigest()


def build(version):
    buf = io.BytesIO()
    with gzip.GzipFile(fileobj=buf, mode="wb", mtime=0) as gz:
        with tarfile.open(fileobj=gz, mode="w|", format=tarfile.USTAR_FORMAT) as tar:
            for name in [NAME, "SSHAccess.page", "save.php", "dotfile-io.php"]:
                data = (ROOT / "src" / name).read_bytes()
                entry = tarfile.TarInfo(name)
                entry.size = len(data)
                entry.mode = 0o755 if name == NAME else 0o644
                tar.addfile(entry, io.BytesIO(data))
    payload = buf.getvalue()
    output = ROOT / "dist"
    output.mkdir(exist_ok=True)
    (output / f"{NAME}-{version}.tar.gz").write_bytes(payload)

    manifest = ET.Element("PLUGIN", name=NAME, author="tejassharma96", version=version,
                          min="7.4.0", launch="Settings/SSHAccess", pluginURL=URL)
    ET.SubElement(manifest, "CHANGES").text = f"\n### {version}\n[Release notes]({RELEASES})\n"
    archive = f"{LIB}/{NAME}-{version}.tar.gz"
    file = ET.SubElement(manifest, "FILE", Name=archive, Type="base64")
    ET.SubElement(file, "INLINE").text = "\n" + "\n".join(wrap(base64.b64encode(payload).decode(), 76)) + "\n"
    ET.SubElement(file, "SHA256").text = digest(payload)

    def script(name, method, body):
        file = ET.SubElement(manifest, "FILE", Name=f"{LIB}/{name}", Method=method, Run="/bin/bash", Mode="0700")
        script_text = "#!/bin/bash\nset -eu\n" + body.strip() + "\n"
        ET.SubElement(file, "INLINE").text = "\n" + script_text
        ET.SubElement(file, "SHA256").text = digest(script_text.encode())

    script("install", "install", f"""
grep -Eq '^version="7\\.4\\.[0-9]+"' /etc/unraid-version || {{ echo 'Requires Unraid 7.4.x stable'; exit 1; }}
if [[ -e /boot/config/plugins/ssh-compose.plg || -e /boot/config/plugins/ssh-compose/enrollment.json ]]; then
  echo 'Remove the old ssh-compose plugin before installing SSH Access.'
  exit 1
fi
echo '{digest(payload)}  {archive}' | sha256sum -c -
tmp=$(mktemp -d /usr/local/sbin/.ssh-access.XXXXXXXX)
trap 'rm -rf -- "$tmp"' EXIT
tar xzf {archive} -C "$tmp"
php -l "$tmp/save.php"
php -l "$tmp/ssh-access"
php -l "$tmp/dotfile-io.php"
# The share user executes the staging copy of the dotfile helper during an upgrade.
chmod 0755 "$tmp"
# Validate and reconcile with the new program before replacing the installed CLI.
"$tmp/ssh-access" apply
install -d -m 0755 {WEB}
install -m 0644 "$tmp/SSHAccess.page" "$tmp/save.php" {WEB}/
install -m 0644 "$tmp/dotfile-io.php" {LIB}/dotfile-io.php
chmod o+x {LIB}
mv -f "$tmp/ssh-access" {CLI}
# At boot the plugin manager registers the manifest after this install script.
# Refresh its cron entry once emhttp starts and the plugin is registered.
install -d -m 0755 {WEB}/event
printf '#!/bin/sh\\nif [ -f /boot/config/plugins/ssh-access/dotfiles.cron ]; then exec /bin/bash /usr/local/sbin/update_cron; fi\\n' > "$tmp/startup"
install -m 0755 "$tmp/startup" {WEB}/event/startup
if [[ -f /boot/config/plugins/ssh-access/dotfiles.cron ]]; then /bin/bash /usr/local/sbin/update_cron; fi
printf '#!/bin/sh\\nexec {CLI} sync-dotfiles\\n' > "$tmp/shutdown"
for level in 0 6; do
  hooks=/etc/rc.d/rc$level.d
  [[ -d "$hooks" ]] || install -d -m 0755 "$hooks"
  install -m 0755 "$tmp/shutdown" "$hooks/K10ssh-access-dotfiles"
done
""")
    script("uninstall", "remove", f"""
if [[ -x {CLI} ]]; then
  {CLI} revoke
elif [[ -e /boot/config/plugins/ssh-access/enrollment.json ]]; then
  echo 'Restore the CLI before removing an enrolled plugin.'
  exit 1
fi
rm -f /etc/rc.d/rc{{0,6}}.d/K10ssh-access-dotfiles
rm -f {CLI} {LIB}/install {LIB}/uninstall {LIB}/ssh-access-*.gz {LIB}/dotfile-io.php
rm -f {WEB}/SSHAccess.page {WEB}/save.php {WEB}/event/startup
rmdir {LIB} {WEB}/event {WEB}
""")
    ET.indent(manifest)
    (output / f"{NAME}.plg").write_bytes(ET.tostring(manifest, encoding="utf-8", xml_declaration=True) + b"\n")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--version", default="2026.12.04.000", help="plugin version (YYYY.MM.DD.N)")
    args = parser.parse_args()
    if not re.fullmatch(r"[0-9]{4}\.[0-9]{2}\.[0-9]{2}\.[0-9]+", args.version):
        parser.error("--version must use YYYY.MM.DD.N")
    build(args.version)
