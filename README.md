# SSH Access for Unraid 7.4

> **AI disclosure:** AI was used to create this plugin. Don’t rely on it as your only way to access or recover your server.

Give an existing Unraid share user a key-only SSH login and a bash shell. The account keeps its UID, groups, password and share permissions. Login works with the array stopped. Commands run with the account’s existing Unix permissions. Sudo access is off by default.

## Install

1. Choose the release you want from [GitHub Releases](https://github.com/tejassharma96/unraid-plugins/releases).
2. Under **Assets**, right-click **ssh-access.plg** and choose **Copy Link Address**. This file contains the entire plugin.
3. Sign in to the Unraid WebGUI as **root**, open **Plugins → Install Plugin**, paste the copied URL and click **Install**.

Enable SSH under **Settings → Management Access** when you want to accept connections. Unraid controls the port and listener.

## Enroll and manage SSH keys

> **`ssh-copy-id` won’t authorize a key for the enrolled user.** It writes to `~/.ssh/authorized_keys`, but sshd reads this user’s keys only from the plugin-managed list. Manage public keys under **Settings → SSH Access** or with the plugin’s root CLI.

Sign in to the Unraid WebGUI as **root** and open **Settings → SSH Access**. Select an existing share user, paste the contents of the user's **public** key file (such as `~/.ssh/id_ed25519.pub`) and click **Enroll user**. If you need to create the account first, use **Users → Add User**. Enrollment starts with sudo off.

Then open a new connection from the Mac.

```sh
ssh -o IdentitiesOnly=yes -i ~/.ssh/id_ed25519 tejas@nas
whoami
id
pwd
```

Enrollment supports one share user with a separate OpenSSH public key for each computer. The login shell is `/bin/bash`.

> **Your SSH home directory lives in RAM.** The plugin recreates `/home/<username>` at boot and restores the dotfiles you select below. Keep projects and other files you want to retain on a persistent share.

To authorize another computer, paste its public key on the same page and click **Add keys**. You can paste several keys, one per line. Existing keys keep working. **Authorized keys** shows each key's comment and SHA-256 fingerprint. To rotate a key, add its replacement, test a fresh login, then click **Remove key** beside the old fingerprint. Removing the last key disables new SSH logins until you add another. Existing sessions stay open.

From the root console, `ssh-access add-keys tejas /path/to/key.pub` appends keys and `ssh-access remove-key SHA256:FINGERPRINT` removes one. The original `ssh-access enroll tejas /path/to/keys.pub` command replaces the entire list with the keys in that file. To switch users, close the enrolled user's sessions, run `ssh-access revoke` from the WebGUI terminal, then enroll the next account.

## Persistent dotfiles

In **Settings → SSH Access → Persistent dotfiles**, enter one name per line, such as `.bashrc` or `.gitconfig`, then click **Save dotfiles**. A ⚠ beside a missing name is informational. You can save the list now and create the file later.

The plugin copies selected files to the boot device on save, checks for changes every minute, and takes a final copy on normal shutdown or reboot. A sudden power loss can lose edits made since the last copy. At boot it restores the saved contents and permissions as the enrolled user. Deleting a file from the home directory clears its backup at the next check. Removing a name from the list clears its backup immediately and leaves the live file in place.

Select up to 32 regular files directly in your home directory, each at most 256 KiB and readable by its owner. Directories and symlinks are skipped. The backup stores file contents unencrypted on the boot device.

## Sudo access

Sign in to the Unraid WebGUI as **root**, open **Settings → SSH Access**, choose the access level for the displayed account and click **Apply**.

| Sudo access | What the enrolled user can run |
| --- | --- |
| Off (default) | The plugin grants no commands. Independent host sudoers rules still apply. |
| Selected commands | The listed executables as root, with any arguments. Enter one absolute path per line, such as `/usr/bin/id`. |
| All commands | Any command as root, including a root shell. |

Both enabled modes require the user's own Unraid password and retain normal sudo credential caching. SSH login stays key-only. A selected program that can start a shell, write arbitrary files or control privileged services can itself grant full root access.

SSH Access validates the complete proposed sudoers configuration before activating its drop-in. If an existing host rule already grants the account sudo access, the page reports the conflict. Switching to **Off** removes the plugin's grant and keeps SSH access. The saved mode survives reboot.

## Apply, upgrade and remove

`ssh-access apply` reconciles the saved enrollment. Unraid also runs it when it installs the manifest at boot. On 7.4.1, `rc.S.cont` restores share users with home `/` and shell `/bin/false`. Later, `rc.inet2` starts SSH if enabled. Finally, `rc.local` installs plugins before the array starts. The plugin uses this existing sequence. [Account restore](https://github.com/unraid/webgui/blob/7.4.1/etc/rc.d/rc.S.cont) · [SSH startup](https://github.com/unraid/webgui/blob/7.4.1/etc/rc.d/rc.sshd) · [Plugin installation](https://github.com/unraid/webgui/blob/7.4.1/etc/rc.d/rc.local)

If you installed the earlier `ssh-compose` prototype, close the enrolled user’s sessions and remove it through the Plugins tab first. Install SSH Access and re-enroll with the same public key.

For an upgrade, use **Check for Updates** on the **Plugins** tab and apply the SSH Access update. The plugin checks the latest GitHub release and reapplies your saved enrollment. If you installed a local build before releases were available, use the install steps above once to switch to the release update URL.

Close the enrolled user's sessions before uninstalling so Linux can restore the account home. Select **Plugins → Installed Plugins → Remove**, or run `plugin remove ssh-access.plg` from the root console. Use `ssh-access revoke` to remove just the enrollment. Removal clears all authorized keys and any plugin-managed sudo grant, removes the plugin's SSH directives, and restores each shell/home field that still has its plugin-assigned value. It leaves the share account and files in its home in place.

## What changes on the host

| Path | Purpose |
| --- | --- |
| `/boot/config/plugins/ssh-access/enrollment.json` | Root-controlled username, UID, authorized keys and original account fields. Contains no password or private key. |
| `/boot/config/plugins/ssh-access/dotfiles.json` | Root-controlled backup of the enrolled user's selected dotfiles. Revoking enrollment or uninstalling clears the backup. |
| `/etc/ssh-access/authorized_keys` | Authorized public keys, readable by sshd as the enrolled user and writable by root. |
| `/etc/ssh/sshd_config` | A marked `Match User` block allows the enrolled user’s keys. Other users keep their effective SSH configuration. If a saved `/boot/config/ssh/sshd_config` already exists, the plugin validates and updates that copy too. |
| `/etc/sudoers.d/ssh-access` | Optional, password-required sudo rule for the enrolled account. |
| `/etc/passwd` | Live shell and home. Unraid continues to own account creation and password management. |
| `/etc/profile` | Stock 7.4.1 forces every interactive login's HOME to `/root`. A marked conditional sets `/home/tejas` for the enrolled UID before the profile changes directory. Uninstall removes the conditional. |

The plugin checks both SSH configurations with `sshd -t` and compares `sshd -T -C` for root and an unenrolled user. It checks Tejas's resulting authentication rules separately. A running SSH listener receives SIGHUP. You can apply with SSH disabled. [OpenSSH configuration tests and SIGHUP](https://man.openbsd.org/sshd.8)

If you have a custom SSH configuration, the CLI reports the file and directive when it cannot prove a rule safe for all client addresses. It accepts the stock `AllowUsers root` and `Match Group root`, and checks simple user and group lists. Conditional rules that may match the enrolled account and ambiguous includes require administrator review.

## Console recovery

1. From the root console, run `sshd -t`, then `ssh-access apply`. Read the path and directive in the first error. Fix an invalid administrator-owned policy before retrying. For an edited plugin block, save a copy of the administrator's changes and restore the original marked block before revoking.
2. Run `ssh-access revoke` to return to the recorded account settings. Test root access with a fresh connection before closing the console.
3. If plugins prevent normal boot, choose **Unraid OS Safe Mode (no plugins)**. The stock boot process restores share users to `/bin/false`. From the console, move the manifest outside `/boot/config/plugins/` to keep it disabled. If an existing saved SSH configuration contains the plugin's marked block, back up the file and remove only that block from both the saved and live copy. Run `sshd -t` before reloading the existing listener or rebooting. Keep the enrollment JSON until you have recovered any original account-field values you need. [Unraid Safe Mode](https://docs.unraid.net/unraid-os/using-unraid-to/customize-your-experience/plugins/)

## Build and verify

Before upgrading your NAS, run `$test-unraid-upgrade` in Codex from this repository. It checks SSH Access against the latest stable Unraid image in a disposable local VM. You can also specify your current and target OS versions to test that upgrade path. [Pre-upgrade testing skill](.agents/skills/test-unraid-upgrade/SKILL.md)

```sh
python3 build.py
python3 tests/test_package.py
```

Each push to `main` builds and tests the pushed revision. GitHub Actions tags that revision with the UTC run date and a zero-padded run number, then publishes `ssh-access.plg` as a release asset.

Local builds use the Python standard library and write the manifest and its embedded tar.gz payload to the ignored `dist/` directory. To reproduce a release, check out its tag and pass its version without the leading `v` to `python3 build.py --version`. Use the same Python and zlib versions for byte-identical output. With PHP CLI installed, run `php tests/policy.php` for the SSH policy and login-profile regression checks.

See [the 7.4.1 test record](TESTING.md) for results and steps to repeat the checks. [DocGyver's earlier SSH plugin](https://github.com/docgyver/unraid-v6-plugins/blob/master/ssh.plg) supplied the existing-share-user enrollment model. This implementation uses Unraid's native listener and a per-user SSH policy.
