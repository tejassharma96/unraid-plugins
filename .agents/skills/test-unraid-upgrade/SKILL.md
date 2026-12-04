---
name: test-unraid-upgrade
description: Test the SSH Access plugin before a NAS upgrade using the latest stable or a named Unraid release in a disposable local VM. Diagnose incompatibilities, fix the plugin when needed, and verify existing enrollments survive the upgrade.
---

# Test SSH Access before an Unraid upgrade

Run the checks on a local x86-64 guest with its own virtual USB boot device. Use generated keys, disposable share accounts, and loopback-only connections. The NAS, its flash backup, license, passwords and private keys are outside this workflow.

## Select the versions

Resolve the newest public stable OS release at invocation time, or the exact version the user names. Record its version, official ZIP URL and published SHA-256. Reuse a local ZIP when its digest matches. The [VM recipe](references/local-vm.md) gives the catalog query, checksum check and boot commands.

Use the user's stated current OS and installed plugin version for the upgrade baseline when available. Otherwise use the last OS verified in [TESTING.md](../../../TESTING.md) and the latest published `ssh-access.plg` from [Releases](https://github.com/tejassharma96/unraid-plugins/releases). Record these as assumptions. When there is no published plugin, build the checkout with `python3 build.py`, run `python3 tests/test_package.py`, and label the result as a local build. Record the plugin version and manifest digest for each artifact tested.

## Exercise the upgrade

1. On a clean baseline guest, capture account, SSH and sudo state using [the disposable-server checks](../../../TESTING.md#repeat-on-a-disposable-server). Install the manifest with Unraid's plugin manager. Enroll a disposable share user through the authenticated root WebGUI, confirm a fresh key login, and save a selected sudo grant for `/usr/bin/id`. Shut down and keep a copy of this enrolled virtual boot device for retries.
2. Boot the target OS with that saved configuration, enrollment and installed manifest. Confirm the running version in `/etc/unraid-version`, verify the plugin installed during boot, and attempt a fresh login **before** editing settings or running `ssh-access apply`. Check the same UID and public key, and verify the saved sudo grant with the user's own password. When baseline and target are identical, report a same-version reboot and test clean installation on that version.
3. Also test a fresh install on a clean target guest. Follow the SSH, reapply, rotation, rollback and uninstall checks in **TESTING.md**. Exercise the root WebGUI through an authenticated session for enrollment, key replacement and sudo changes. Verify the old key, wrong key, password-only SSH and an unenrolled account are denied while root retains its original access. Confirm a writable interactive home and the original groups.
4. Test sudo **Off**, **Selected commands**, and **All commands**. With `sudo -k` clearing cached credentials, check that the user's own password authorizes the selected executable and that another command is denied. Verify full sudo, then switch it off and confirm a new SSH login still works. Reboot with the array stopped and a saved grant, repeat a fresh login and sudo check, then uninstall and verify restoration against the clean target baseline. Use disposable storage for share-file checks when available and record any untested behavior.

## Fix and report

If a check fails, capture the first failing operation, its error, and the relevant guest configuration. Inspect the matching OS release's boot scripts or WebGUI handler. A new minor release can be refused by both the generated installer in `build.py` and the runtime check in `src/ssh-access`. Test the real version and package. For a confirmed compatibility change, edit the source, rebuild, run the package test and `php tests/policy.php`, and repeat the failing check. Keep the existing SSH and sudo access boundaries.

Retest a fix on the baseline and target. For an upgrade that requires a newer plugin first, install the fixed artifact on the enrolled baseline through the plugin manager, preserve that flash configuration and repeat the OS upgrade. Build the test manifest with a higher `--version` if needed so the plugin manager actually installs it. Record the order that passed.

Report the OS versions, plugin versions/digests, fresh-install and upgrade results, any required fix, and which installable artifact passed. Distinguish a published release from a build available only in the checkout. Mark unavailable or skipped live checks as unverified. Preserve concise results in **TESTING.md** when adding compatibility evidence, then shut down the VMs and remove disposable credentials and disks.
