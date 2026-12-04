<?php
declare(strict_types=1);

// Invoked with the share account's privileges. The parent owns the flash backup.
function dotfileName(string $name): bool {
    return strlen($name) <= 255 && $name !== '..' && preg_match('~^\.[^/\x00-\x1f\x7f]+$~D',$name) === 1;
}

const DOTFILE_LIMIT = 262144;

function captureDotfile(string $name): array|false|null {
    $info = @lstat($name);
    if (!$info) return null;
    if (($info['mode'] & 0170000) !== 0100000 || $info['uid'] !== posix_geteuid() || $info['size'] > DOTFILE_LIMIT) return false;
    $fp = @fopen($name,'rb');
    if (!$fp) return false;
    try {
        $opened = fstat($fp);
        if (!$opened || $opened['ino'] !== $info['ino'] || $opened['dev'] !== $info['dev']) return false;
        $bytes = stream_get_contents($fp,DOTFILE_LIMIT + 1);
        if ($bytes === false || strlen($bytes) !== $opened['size'] || strlen($bytes) > DOTFILE_LIMIT) return false;
        return ['mode'=>$opened['mode'] & 0777,'data'=>base64_encode($bytes)];
    } finally {
        fclose($fp);
    }
}

function restoreDotfile(string $name, array $copy): void {
    if (@lstat($name)) return;
    $bytes = base64_decode($copy['data'],true);
    if ($bytes === false || strlen($bytes) > DOTFILE_LIMIT) throw new RuntimeException("Invalid backup for $name");
    $tmp = tempnam(getcwd(),'.ssh-access-');
    if (!$tmp) throw new RuntimeException("Cannot stage $name");
    try {
        if (file_put_contents($tmp,$bytes) !== strlen($bytes) || !chmod($tmp,$copy['mode'] & 0777)
            || (!@link($tmp,$name) && !@lstat($name))) throw new RuntimeException("Cannot restore $name");
    } finally {
        unlink($tmp);
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        [$script,$action,$home,$uid] = $argv;
        if (posix_geteuid() === 0 || (string)posix_geteuid() !== $uid || !chdir($home) ||
            getcwd() !== $home || fileowner('.') !== posix_geteuid() || !is_executable('.')) throw new RuntimeException('Share user or home changed');
        $files = json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        foreach ($files as $name => &$copy) {
            if (!dotfileName($name)) throw new RuntimeException('Invalid dotfile name');
            if ($action === 'capture') $copy = captureDotfile($name);
            elseif ($action === 'restore' && $copy !== null) restoreDotfile($name,$copy);
        }
        if ($action === 'capture') echo json_encode($files,JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        fwrite(STDERR,$e->getMessage()."\n");
        exit(1);
    }
}
