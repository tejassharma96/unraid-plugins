<?php
declare(strict_types=1);
require __DIR__.'/../src/ssh-access';

$stock = "# stock\nexport HOME=/root\ncd \$HOME\n";
$profile = loginProfile($stock,'tejas','1000',false,false);
need(str_contains($profile,"/usr/bin/id -u") && str_contains($profile,"HOME='/home/tejas'"),'Missing per-user home');
need(loginProfile($profile,'tejas','1000',true,false) === $profile,'Duplicate home override');
need(loginProfile($profile."# admin\n",'tejas','1000',true,true) === $stock."# admin\n",'Lost profile edit');

$base = "AllowUsers root\nMatch Group root\n    AllowTcpForwarding yes\n";
inspectSSH($base,'fixture','tejas',['users']);
$managed = block('tejas');
$after = "Match User other\n    PermitTTY no\n";
need(withoutBlock($base.$managed.$after,'tejas',$managed) === $base.$after,'Lost later Match');
foreach (["DenyUsers tejas\n", "Match Address 192.0.2.0/24\n    PasswordAuthentication yes\n"] as $conflict) {
    try {
        inspectSSH($conflict,'fixture','tejas',['users']);
    } catch (RuntimeException $error) {
        need(str_contains($error->getMessage(),'fixture:1'),'Missing conflicting line');
        continue;
    }
    throw new RuntimeException('Accepted conflicting configuration');
}
need(sudoPolicy('off',[]) === null,'Sudo must default to off');
$selected = sudoPolicy('selected',['/usr/bin/id','/usr/bin/id']);
need($selected['commands'] === ['/usr/bin/id'],'Duplicate executable');
need(str_contains(sudoText('tejas',$selected),'(root) PASSWD: NOSETENV: /usr/bin/id'),'Selected grant');
need(str_contains(sudoText('tejas',sudoPolicy('all',[])),'(root) PASSWD: NOSETENV: ALL'),'Full grant');
foreach ([['selected',[]],['selected',['id']],['selected',['/usr/bin/id -u']],['selected',['/usr/bin/*']],
    ['selected',['/usr/bin/../bin/id']],['off',['/usr/bin/id']],['all',['/usr/bin/id']],['unknown',[]]] as [$mode,$paths]) {
    try {
        sudoPolicy($mode,$paths);
    } catch (RuntimeException $e) {
        continue;
    }
    throw new RuntimeException('Invalid sudo configuration accepted');
}
echo "Policy checks passed\n";

$cwd = getcwd();
$dir = sys_get_temp_dir().'/ssh-access-dotfiles-'.bin2hex(random_bytes(8));
need(mkdir($dir,0700) && chdir($dir),'Create dotfile fixture');
try {
    foreach (['bashrc','.','..','../outside','.config/file',".line\nbreak"] as $invalid) {
        need(!dotfileName($invalid),'Accepted invalid dotfile name');
    }
    need(dotfileNames(['.bashrc','.bashrc','.gitconfig']) === ['.bashrc','.gitconfig'],'Dotfile list');
    need(captureDotfile('.later') === null,'Missing file must be optional');
    $data = "config\n\0\xff";
    file_put_contents('.test',$data);
    chmod('.test',0640);
    symlink('.test','.link');
    need(captureDotfile('.link') === false,'Followed symlink');
    $copy = captureDotfile('.test');
    file_put_contents('.test','newer');
    restoreDotfile('.test',$copy);
    need(file_get_contents('.test') === 'newer','Reapply overwrote live edits');
    unlink('.test');
    restoreDotfile('.test',$copy);
    clearstatcache();
    need(file_get_contents('.test') === $data && (fileperms('.test') & 0777) === 0640,'Dotfile restore lost data or mode');
    file_put_contents('.test',str_repeat('x',DOTFILE_LIMIT + 1));
    clearstatcache();
    need(captureDotfile('.test') === false,'Backed up an oversized file');
} finally {
    @unlink('.link');
    @unlink('.test');
    chdir($cwd);
    rmdir($dir);
}
echo "Dotfile checks passed\n";

$dir = sys_get_temp_dir().'/ssh-access-keys-'.bin2hex(random_bytes(8));
need(mkdir($dir,0700),'Create key fixture');
try {
    foreach (['one','two'] as $device) {
        invoke(['ssh-keygen','-q','-t','ed25519','-N','','-C',$device,'-f',"$dir/$device"]);
    }
    $one = trim(readFileText("$dir/one.pub"));
    $two = trim(readFileText("$dir/two.pub"));
    $legacy = substr($one,0,strrpos($one,' '));
    $keys = publicKeys("$legacy\r\n$two\n$one\n",$dir);
    need(array_values($keys) === [$legacy,$two],'Lost a key, label or duplicate identity');
    $fingerprint = explode(' ',invoke(['ssh-keygen','-lf',"$dir/one.pub"]))[1];
    need($keys[$fingerprint] === $legacy,'Legacy key fingerprint changed');
    foreach (['invalid','ssh-ed25519 Zg==','restrict '.$two] as $invalid) {
        try {
            publicKeys("$one\n$invalid\n",$dir);
            throw new LogicException('Accepted a partly invalid key list');
        } catch (RuntimeException $error) {
            need(str_contains($error->getMessage(),'line 2'),'Missing invalid line number');
        }
    }
} finally {
    foreach (glob("$dir/*") as $file) unlink($file);
    rmdir($dir);
}
echo "SSH key checks passed\n";
