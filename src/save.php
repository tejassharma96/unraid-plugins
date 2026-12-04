<?php
declare(strict_types=1);

// Unraid 7.4's PHP auto_prepend_file checks the CSRF token on every POST.
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reject(int $status, string $message): never {
    http_response_code($status);
    exit(json_encode(['error'=>$message]));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    reject(405,'POST required');
}
if (!isset($_COOKIE[session_name()]) || !session_start(['read_and_close'=>true]) ||
    empty($_SESSION['unraid_login']) || ($_SESSION['unraid_user'] ?? '') !== 'root') {
    reject(403,'Sign in to the WebGUI as root');
}
$revision = $_POST['revision'] ?? null;
if (!is_string($revision) || !preg_match('/^[a-f0-9]{64}$/D',$revision)) reject(400,'Invalid revision');
$action = $_POST['operation'] ?? 'sudo';
$stdin = ['file','/dev/null','r'];
if ($action === 'enroll' || $action === 'add-keys') {
    $user = $_POST['user'] ?? null;
    $key = $_POST['key'] ?? null;
    if (!is_string($user) || !preg_match('/^[a-z_][a-z0-9_-]{0,31}$/D',$user)
        || !is_string($key) || $key === '' || strlen($key) > 131072) reject(400,'Select a share user and paste one or more public keys');
    $stdin = tmpfile();
    if (!$stdin || fwrite($stdin,$key) !== strlen($key) || !rewind($stdin)) reject(500,'Unable to read public key');
    $args = ['/usr/local/sbin/ssh-access',$action === 'enroll' ? 'save-enrollment' : 'save-add-keys',$revision,$user];
} elseif ($action === 'remove-key') {
    $fingerprint = $_POST['fingerprint'] ?? null;
    if (!is_string($fingerprint) || !preg_match('~^SHA256:[A-Za-z0-9+/]{43}$~D',$fingerprint)) reject(400,'Invalid key fingerprint');
    $args = ['/usr/local/sbin/ssh-access','save-remove-key',$revision,$fingerprint];
} elseif ($action === 'dotfiles') {
    $input = $_POST['names'] ?? null;
    if (!is_string($input) || strlen($input) > 16384 || str_contains($input,"\0")) reject(400,'Invalid dotfile list');
    $names = array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',$input)),static fn($name) => $name !== '');
    $args = array_merge(['/usr/local/sbin/ssh-access','save-dotfiles',$revision],$names);
} elseif ($action === 'sudo') {
    $mode = $_POST['mode'] ?? null;
    $input = $_POST['commands'] ?? '';
    if (!in_array($mode,['off','all','selected'],true) || !is_string($input) || strlen($input) > 16384 || str_contains($input,"\0")) {
        reject(400,'Invalid sudo settings');
    }
    $commands = preg_split('/\r\n|\r|\n/',trim($input),-1,PREG_SPLIT_NO_EMPTY);
    $args = array_merge(['/usr/local/sbin/ssh-access','save-sudo',$revision,$mode],array_map('trim',$commands));
} else {
    reject(400,'Unknown action');
}
$proc = proc_open($args,[0=>$stdin,1=>['pipe','w'],2=>['redirect',1]],$pipes);
if (!is_resource($proc)) reject(500,'Unable to start SSH Access');
$output = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($proc) !== 0) reject(422,trim($output));
echo json_encode(['saved'=>true]);
