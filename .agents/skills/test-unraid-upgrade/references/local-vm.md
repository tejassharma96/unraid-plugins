# Local Unraid VM

Use a fresh private temporary directory for each guest. The commands below assume Bash, Python 3, curl, jq, unzip, shasum, mtools, OpenSSH and `qemu-system-x86_64`. QEMU's software emulation works on Apple Silicon. Use free loopback ports per VM. Keep verified release ZIPs outside the guest directory if they should be cached.

## Resolve and verify the image

The official [version archive](https://docs.unraid.net/unraid-os/download_list/) loads its data from the catalog below. Set `target` to an exact version for a baseline or named candidate, or leave it empty for latest stable. The query compares numeric components so patch 10 sorts after patch 9.

```bash
set -euo pipefail
target=${target:-}
curl -fsSL 'https://releases.unraid.net/json?includePublic=1' -o catalog.json
jq -e --arg target "$target" '
  map(select(.public == true))
  | if $target == "" then
      map(select(.version | test("^[0-9]+[.][0-9]+[.][0-9]+$")))
      | max_by(.version | split(".") | map(tonumber))
    else map(select(.version == $target)) | first end
  | select(.url and .sha256)
  | {version, url, sha256}
' catalog.json > release.json
cat release.json
# For a cached ZIP, copy it to release.zip and run the same checksum check.
if [[ ! -f release.zip ]]; then
  curl -fL --retry 2 "$(jq -r .url release.json)" -o release.zip
fi
printf '%s  release.zip\n' "$(jq -r .sha256 release.json)" | shasum -a 256 -c -
unzip -q release.zip -d flash
```

If the catalog schema changes, follow the archive to its current source and verify the official checksum. Report unavailable images or checksum mismatches before boot.

## Boot a clean guest

From the guest directory, seed a throwaway admin key so the test driver can copy the manifest and collect results. Generate separate keys for the enrolled user and for rotation. The initial root WebGUI and share-user passwords belong only to this guest.

```bash
ssh-keygen -q -t ed25519 -N '' -f admin
mkdir -p flash/config/ssh/root
cp admin.pub flash/config/ssh/root/authorized_keys
printf '\nUSE_SSH="yes"\n' >> flash/config/ident.cfg
disk_mb=$(( $(du -sm flash | cut -f1) + 512 ))
disk=flash.img
# Size a new ordinary file for FAT32. Run only in this fresh guest directory.
python3 -c 'import sys; open(sys.argv[1], "xb").truncate(int(sys.argv[2]) * 1024**2)' "$disk" "$disk_mb"
mformat -i "$disk" -F -v UNRAID ::
mcopy -s -i "$disk" flash/* ::/
```

Start QEMU from that directory. Run it in a separate terminal or a managed process session so the test driver can reach the guest. Use the serial console for recovery. Keep the same disk for ordinary guest reboots.

```bash
qemu-system-x86_64 -machine q35,accel=tcg -cpu max -m 2304 -smp 2 \
  -display none -monitor none -serial stdio \
  -kernel flash/bzimage -initrd flash/bzroot -append 'console=ttyS0,115200 loglevel=4' \
  -device qemu-xhci -drive file=flash.img,format=raw,if=none,id=stick \
  -device usb-storage,drive=stick,serial=VMTEST123 \
  -netdev user,id=lan,restrict=on,hostfwd=tcp:127.0.0.1:39574-:22,hostfwd=tcp:127.0.0.1:39575-:80 \
  -device e1000,netdev=lan
```

Open the WebGUI on `http://127.0.0.1:39575`. For fixture setup use `ssh -p 39574 -i ./admin -o IdentitiesOnly=yes -o UserKnownHostsFile=./known_hosts -o StrictHostKeyChecking=accept-new root@127.0.0.1`. Copy the exact manifest to guest `/tmp/ssh-access.plg` and run `plugin install /tmp/ssh-access.plg` in the guest. Use the share user's key and a fresh client connection for each login assertion. Use each clean guest's own known_hosts file.

## Carry enrollment across OS versions

Power off the enrolled baseline and wait for QEMU to exit before reading its disk image. In a new candidate guest directory, extract the verified target ZIP. Copy the **entire baseline config directory** out of the powered-off test image with `mcopy -s -i /path/to/baseline/flash.img ::/config .`. Copy its contents over the target's `flash/config/` with `cp -R config/. flash/config/`. This carries the plugin manifest, enrollment, share accounts, host keys and boot settings forward.

Build a new FAT image from that tree and boot using the **target** kernel and initrd from the target ZIP. Skip the admin key and configuration seeding step for this guest. Authenticate with the baseline's test keys. This exercises first boot of the new OS with the old configuration. Report it separately from testing Unraid's OS download/updater UI. Keep the powered-off baseline copy until the candidate and any plugin fix have been verified.
