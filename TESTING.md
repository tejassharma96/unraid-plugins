# Testing on Unraid 7.4.1

The test server was a disposable x86-64 QEMU VM on a Mac, booted from the official 7.4.1 kernel and release filesystem. The release ZIP matched the published SHA-256, `3372cf69676d28c31e9e92e2d6f9ebfe51b8fdabfe23d965a059a090a516c3b7`. The VM used a virtual USB boot device, a serial console, and localhost-only port forwarding. No array was started. [Release archive](https://docs.unraid.net/unraid-os/download_list/) · [7.4.1 release notes](https://docs.unraid.net/unraid-os/release-notes/7.4.1/)

## Browser management checks (2026.12.04.00000002)

The guest installed the published `ssh-access.plg` (SHA-256 `bbea75c26d45d2ced12676c4c7ad470e71033be06a8ca2f347f94b1d2c8d6fdd`). A signed-in root session used the controls in **Settings → SSH Access** in Chromium 152. All ten successful saves sent a URL-encoded POST to `save.php`, received HTTP 200 with `{"saved":true}`, and reloaded the page. The older WebGUI checks below submitted authenticated HTTP requests directly.

| Browser action | Observed result |
| --- | --- |
| Enroll a share user, add a second key, then remove the first | The page listed the keys after each save. Both keys opened fresh SSH sessions before removal. Afterward the removed key was denied and the remaining key worked. |
| Apply **Selected commands**, then **All commands** | With only `/usr/bin/id` selected, cold sudo required a password. The user's password let `id -u` return 0 and `whoami` was denied. After switching to **All commands**, the same password authorized `whoami` as root. |
| Save an existing and a missing dotfile | The missing name showed ⚠ as it was entered. The save succeeded, the list survived reload, and the existing file produced a backup on the boot device. |
| Reboot with one key, full sudo and both dotfiles selected | After a normal reboot with the array stopped, the remaining key opened a new session and the user's password authorized full sudo. Both selected files contained their latest edits, including the file created after the warning. The unlisted RAM file disappeared. The WebGUI showed the saved settings and the warning cleared. |
| Apply **Off** and clear the dotfiles list | A fresh SSH login still worked. Sudo denied the user with the correct password and the plugin's sudoers file was gone. Clearing the dotfiles list removed the flash backup and retained both live files. |
| Submit a malformed key, remove the last key, then add two keys in one submission | The invalid submission returned HTTP 422, displayed the validation error and re-enabled the button. Removing the last key disabled key login. Pasting both public keys on separate lines restored both logins. |

## Multiple SSH keys (2026.12.04.000)

Upgraded a 7.4.1 guest from a single-key enrollment with selected sudo and dotfile settings. The original key continued to work. Adding a second key through the root WebGUI preserved the other settings, and both keys opened separate SSH sessions. A batch with a malformed second line and a stale removal form were rejected. Submitting the same key with a different comment kept one entry.

Both devices reconnected after reboot. Removing one fingerprint denied new logins from that device while the other device still connected. Removing the last key left an empty authorized-keys file through reapply, and the WebGUI could authorize both devices again.

## Persistent dotfiles (2026-12-04)

On 7.4.1 with the array stopped, the root WebGUI saved an existing file, two missing names and a symlink in one list. The rendered warning code flagged missing names and the symlink. A scheduled backup captured a file created after the list was saved. An invalid path was rejected.

To isolate the shutdown hook, the test disabled the timer in RAM, edited a selected file and confirmed the boot-device backup still contained the earlier contents. A normal reboot restored the final edit, the later-created file, ownership and mode `0640`. The missing file, symlink and unlisted RAM file were absent. A further boot restored the automatic backup schedule. Reapplying preserved a newer live edit. Clearing the list removed the backup while retaining the live files. Uninstall removed the backup, schedule and shutdown hook.

## WebGUI enrollment (2026.12.03.2)

With only root on the server, **Settings → SSH Access** linked to **Users**. After creating the share user `tejas`, a root WebGUI session submitted the user's public key through the enrollment form. A fresh SSH login returned `tejas`, and the settings page showed sudo **Off**.

The save handler rejected a malformed key, an attempt to enroll root and a stale form. After enabling sudo for `/usr/bin/id`, replacing the key through the WebGUI preserved that setting. A fresh login with the replacement key succeeded and the old key was denied. After reboot, the replacement key opened a new session in `/home/tejas` and `visudo -c` validated the restored grant.

## WebGUI sudo checks (2026.12.03.1)

On a disposable 7.4.1 guest, a freshly enrolled share user had no sudo grant. The Settings page displayed **Off**. Tests submitted the rendered form to the real PHP endpoint with a root WebGUI session. An unauthenticated request, a wrong CSRF token, a stale form, an empty allowlist, an invalid path and a missing executable all failed.

With only `/usr/bin/id` selected, cold noninteractive sudo failed. Entering Tejas's own password let `sudo id -u` return 0. Even with credentials cached, sudo denied `whoami`. After switching to **All commands**, a new password prompt authorized `sudo whoami` and it returned `root`. The grant returned after reboot with the array stopped. Switching to **Off** revoked sudo while a fresh SSH login still returned UID 1000.

Removing the plugin with full sudo enabled removed the grant, settings page and save handler. An independent administrator-owned sudoers file matched its original contents, and `visudo -c` passed.

## Earlier SSH Access results

On a stock 7.4.1 guest, the plugin manager installed `ssh-access.plg` with Compose absent. Enrollment and reapply both succeeded in a private mount namespace with the Docker, sudo and visudo executables masked. A fresh SSH connection from the Mac returned UID 1000 and home `/home/tejas`. The array was stopped, `/etc/sudoers` matched its original contents and `/etc/sudoers.d` remained empty.

The VM rebooted with Compose still absent. Unraid restored the enrollment, and the same key opened a new session. In a separate check, the administrator then installed Compose and a password-required rule for `/usr/bin/docker compose version`. The SSH user ran that command with their own password. Both reapply and uninstall preserved the administrator's rule byte for byte. Uninstall restored the original account, login profile and SSH configuration, and a fresh user login was denied.

## Baseline

| Component | Observed on the guest |
| --- | --- |
| Accounts | Unraid's `cmdUserEdit=Add` created test share users `tejas` (1000) and `guesttest` (1001), both with primary group `users` (100), home `/` and shell `/bin/false`. The Unix and Samba records were present on the boot device. |
| SSH | The active global access list was `AllowUsers root`. Root's public key opened a session. The final stock block was `Match Group root` with `AllowTcpForwarding yes`. No Include directive was active in the stock server configuration. |
| Login profile | Stock `/etc/profile` sets `HOME=/root` and changes directory. Testing a remote command alone missed this. The interactive login check below covers it. |

## Previous SSH regression coverage

The earlier prototype was tested on this release for key rotation, wrong-key and password-only denial, preservation of root access, a writable interactive home, SSH disabled during apply, and rollback after a partial write. The Plugins tab removed the prototype and the original account settings survived reboot. These are historical results for the SSH implementation.

## Repeat on a disposable server

Create two share users in **Users**, set a password for each, and identify an existing share file that Tejas can read. Keep a root console open and turn off array auto-start for the reboot check. In the examples, replace `nas` and the key paths with your test values.

1. **Capture baseline.** In the root console, run the following commands. Save test records on the boot device for the reboot comparison.

   ```sh
   b=/boot/config/ssh-access-test
   mkdir -m 700 "$b"
   cat /etc/unraid-version
   getent passwd tejas guesttest > "$b/accounts"
   id tejas
   cp /etc/profile /etc/ssh/sshd_config "$b/"
   cp -a /etc/sudoers /etc/sudoers.d "$b/"
   for u in root guesttest; do
     sshd -T -C "user=$u,host=localhost,addr=127.0.0.1" > "$b/$u"
   done
   sudo -l -U tejas
   ```

   Record the checksum of an existing disposable share file and the corresponding share configuration. Verify root SSH from the Mac with its original credentials.

2. **Install and log in.** Follow [the installation and enrollment steps](README.md). Click **Enroll user** in the browser with the Network panel open. Verify the POST to `save.php` uses `application/x-www-form-urlencoded`, returns `{"saved":true}`, and the reloaded page lists the submitted fingerprint. On the Mac, start a fresh session with `ssh -o IdentitiesOnly=yes -i ~/.ssh/id_ed25519 tejas@nas` and run these commands interactively.

   ```sh
   whoami
   id
   pwd
   echo "$HOME"
   touch ~/keep-until-reboot
   ```

   Expect `tejas`, a nonzero UID and a writable `/home/tejas`. In the root console, run `sshd -t` and compare `sshd -T -C` for root and the unenrolled account against the saved files.

3. **SSH boundaries and rotation.** From the Mac, use fresh connections with multiplexing and the agent disabled. Substitute a second disposable key for `wrong_key`. The following three logins should fail and the original root login should still succeed. Then add the second public key in the WebGUI and verify each key opens a fresh session. Reboot, test both again, remove the first fingerprint and verify only the second key still works. Rapid failed logins can temporarily trigger OpenSSH's source penalties. Allow that delay before judging an independent root connection.

   ```sh
   ssh -S none -o IdentityAgent=none -o IdentitiesOnly=yes -o BatchMode=yes -i ./wrong_key tejas@nas
   ssh -S none -o PubkeyAuthentication=no -o PreferredAuthentications=password tejas@nas
   ssh -S none -o IdentityAgent=none -o IdentitiesOnly=yes -o BatchMode=yes -i ~/.ssh/id_ed25519 guesttest@nas
   ```

4. **Host permissions.** Compare `id tejas`, `sudo -l -U tejas`, `/etc/sudoers` and the contents of `/etc/sudoers.d/` with baseline. Test the share file as Tejas. Existing privileges should be the same before and after enrollment.

5. **Reapply, failures and SSH disabled.** In the root console run `ssh-access apply` twice. Check that `grep -c '^# BEGIN ssh-access$' /etc/ssh/sshd_config` prints 1. Check that `echo invalid > /tmp/bad.pub; ssh-access enroll tejas /tmp/bad.pub` fails and the previous key still works. On this disposable host, add a conflicting `DenyUsers tejas` to a copy of the baseline SSH config saved at `/boot/config/ssh/sshd_config`. Save any previous file first. Apply should name the conflict and preserve the live config. Restore the saved file before restarting SSH. Disable SSH in **Settings → Management Access**, run `ssh-access apply` from the console, and verify `ss -ltnp` shows no SSH listener. Enable SSH again.

6. **Reboot with the array stopped.** Reboot from the WebGUI, leave the array stopped and repeat the interactive login and home checks. Check `mdState` in `/var/local/emhttp/var.ini`. Expect the RAM-home sentinel to be gone. Repeat step 4.

   For dotfile persistence, create a regular dotfile as the enrolled user before reboot. Add it and a second, missing name under **Persistent dotfiles**. Verify the missing name shows ⚠ and saves successfully. Create that file later, verify the scheduled backup captures it, then edit the first file and reboot normally. Check both files' contents, ownership and modes. Leave a third, unlisted file in the home and verify it disappears. Check that `crontab -c /etc/cron.d -l` includes `ssh-access sync-dotfiles` after boot with the array stopped. Removing a name from the list should leave the RAM copy in place.

7. **Remove and reboot.** Close Tejas's sessions after creating another home sentinel. Remove **ssh-access** in the Plugins tab. Verify the sentinel still exists immediately after removal. Check `getent passwd tejas`, `sudo -l -U tejas`, `visudo -c`, the SSH baseline and `/etc/profile`. Fresh Tejas connections must fail and root must still work. Reboot, repeat the access checks, compare the saved share configuration and file checksum, and test access through the share's usual client.
